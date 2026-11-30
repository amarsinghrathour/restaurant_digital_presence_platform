<?php

namespace App\Domain\Availability;

use App\Models\AvailabilityWindow;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Restaurant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MenuAvailability
{
    public const DEFAULT_TIMEZONE = 'Asia/Kolkata';

    public static function key(Menu|MenuCategory $subject): string
    {
        return ($subject instanceof Menu ? 'menu:' : 'category:').$subject->id;
    }

    public function available(Restaurant $restaurant, Menu|MenuCategory $subject, ?CarbonInterface $at = null): bool
    {
        return $this->availableFor($restaurant, [$subject], $at)[self::key($subject)] ?? false;
    }

    /** @param iterable<Menu|MenuCategory> $subjects
     *  @return array<string, bool> */
    public function availableFor(Restaurant $restaurant, iterable $subjects, ?CarbonInterface $at = null): array
    {
        $subjectsInTenant = collect($subjects)->filter(
            fn (Menu|MenuCategory $subject): bool => (int) $subject->restaurant_id === (int) $restaurant->id,
        );
        if ($subjectsInTenant->isEmpty()) {
            return [];
        }

        $local = CarbonImmutable::instance($at ?? now())->setTimezone($restaurant->timezone ?? self::DEFAULT_TIMEZONE);
        $date = $local->toDateString();
        $previous = CarbonImmutable::parse($date, 'UTC')->subDay();
        $minuteOfDay = $local->hour * 60 + $local->minute;

        $windows = AvailabilityWindow::where('restaurant_id', $restaurant->id)
            ->where(fn (Builder $query) => $query
                ->whereIn('menu_id', $subjectsInTenant->whereInstanceOf(Menu::class)->pluck('id'))
                ->orWhereIn('menu_category_id', $subjectsInTenant->whereInstanceOf(MenuCategory::class)->pluck('id')))
            ->where(fn (Builder $query) => $query->whereNull('local_date')->orWhereIn('local_date', [$date, $previous->toDateString()]))
            ->get()
            ->groupBy(fn (AvailabilityWindow $window): string => $window->menu_id !== null
                ? 'menu:'.$window->menu_id
                : 'category:'.$window->menu_category_id);

        $availability = [];
        foreach ($subjectsInTenant as $subject) {
            $key = self::key($subject);
            $availability[$key] = $this->matches(
                $windows->get($key, collect()),
                $date,
                $local->isoWeekday(),
                $previous,
                $minuteOfDay,
            );
        }

        return $availability;
    }

    /** @param Collection<int, AvailabilityWindow> $windows */
    private function matches(Collection $windows, string $date, int $weekday, CarbonImmutable $previous, int $minute): bool
    {
        $weekly = $windows->whereNull('local_date');
        $todayOverrides = $windows->where('local_date', $date);
        if ($todayOverrides->isNotEmpty()) {
            return $this->matchesStartDay($todayOverrides, $minute);
        }

        $previousOverrides = $windows->where('local_date', $previous->toDateString());
        if ($previousOverrides->isNotEmpty()) {
            if ($this->matchesCarry($previousOverrides, $minute)) {
                return true;
            }
        } elseif ($this->matchesCarry($weekly->where('iso_weekday', $previous->isoWeekday()), $minute)) {
            return true;
        }

        return $weekly->isEmpty() || $this->matchesStartDay($weekly->where('iso_weekday', $weekday), $minute);
    }

    /** @param Collection<int, AvailabilityWindow> $windows */
    private function matchesStartDay(Collection $windows, int $minute): bool
    {
        return $windows->contains(fn (AvailabilityWindow $window): bool => ! $window->isClosure()
            && $minute >= $window->starts_at_minute
            && ($window->isOvernight() || $minute < $window->ends_at_minute));
    }

    /** @param Collection<int, AvailabilityWindow> $windows */
    private function matchesCarry(Collection $windows, int $minute): bool
    {
        return $windows->contains(fn (AvailabilityWindow $window): bool => $window->isOvernight()
            && $minute < $window->ends_at_minute);
    }
}
