<?php

namespace App\Domain\Availability;

use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\AvailabilityWindow;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageAvailability
{
    public function __construct(private readonly RecordRestaurantAudit $audit) {}

    /** @return Builder<AvailabilityWindow> */
    public function windows(Restaurant $restaurant, Menu|MenuCategory $subject): Builder
    {
        abort_unless((int) $subject->restaurant_id === (int) $restaurant->id, 404);

        return AvailabilityWindow::where('restaurant_id', $restaurant->id)
            ->where($subject instanceof Menu ? 'menu_id' : 'menu_category_id', $subject->id);
    }

    /** @param array{kind: string, iso_weekday?: int, local_date?: string, starts_at?: string, ends_at?: string} $data */
    public function create(Restaurant $restaurant, User $actor, Menu|MenuCategory $subject, array $data): void
    {
        DB::transaction(function () use ($restaurant, $actor, $subject, $data) {
            $this->authorizeUpdate($restaurant, $actor);
            $windows = $this->windows($restaurant, $subject);
            $date = $data['local_date'] ?? null;
            $isClosure = $data['kind'] === 'closure';
            $starts = $isClosure ? null : $this->minute($data['starts_at']);
            $ends = $isClosure ? null : $this->minute($data['ends_at']);

            if (! $isClosure && $starts === $ends) {
                throw ValidationException::withMessages(['ends_at' => 'Choose an end time different from the start time. Use 24:00 for end-of-day midnight.']);
            }

            if ($date !== null) {
                $day = (clone $windows)->where('local_date', $date);
                $conflicts = $isClosure ? $day->exists() : $day->whereNull('starts_at_minute')->exists();
                if ($conflicts) {
                    throw ValidationException::withMessages(['local_date' => 'Remove the conflicting opening or closure on this date first.']);
                }
            }

            $attributes = [
                'restaurant_id' => $restaurant->id,
                'menu_id' => $subject instanceof Menu ? $subject->id : null,
                'menu_category_id' => $subject instanceof MenuCategory ? $subject->id : null,
                'iso_weekday' => $data['iso_weekday'] ?? null,
                'local_date' => $date,
                'starts_at_minute' => $starts,
                'ends_at_minute' => $ends,
            ];

            if ((clone $windows)->where($attributes)->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'This availability window already exists.']);
            }

            $window = AvailabilityWindow::create($attributes);
            ($this->audit)($restaurant, $actor, 'menu.availability_added', [
                'subject' => MenuAvailability::key($subject),
                'window_id' => $window->id,
                'kind' => $data['kind'],
            ]);
        });
    }

    public function delete(Restaurant $restaurant, User $actor, Menu|MenuCategory $subject, int $windowId): void
    {
        DB::transaction(function () use ($restaurant, $actor, $subject, $windowId) {
            $this->authorizeUpdate($restaurant, $actor);
            $this->windows($restaurant, $subject)->findOrFail($windowId)->delete();
            ($this->audit)($restaurant, $actor, 'menu.availability_removed', [
                'subject' => MenuAvailability::key($subject),
                'window_id' => $windowId,
            ]);
        });
    }

    public function timezone(Restaurant $restaurant, User $actor, string $timezone): void
    {
        DB::transaction(function () use ($restaurant, $actor, $timezone) {
            $current = $this->authorizeUpdate($restaurant, $actor);
            if ($current->timezone === $timezone) {
                return;
            }

            $previousTimezone = $current->timezone;
            $current->forceFill(['timezone' => $timezone])->save();
            ($this->audit)($restaurant, $actor, 'menu.timezone_changed', [
                'timezone' => $timezone,
                'previous_timezone' => $previousTimezone,
            ]);
        });
    }

    private function authorizeUpdate(Restaurant $restaurant, User $actor): Restaurant
    {
        $current = Restaurant::whereKey($restaurant->id)->lockForUpdate()->firstOrFail();
        abort_unless($actor->restaurantRole($current)?->canEditMenu(), 403);

        return $current;
    }

    private function minute(string $time): int
    {
        [$hour, $minute] = explode(':', $time);

        return (int) $hour * 60 + (int) $minute;
    }
}
