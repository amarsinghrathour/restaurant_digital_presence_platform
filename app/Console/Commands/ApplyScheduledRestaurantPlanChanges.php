<?php

namespace App\Console\Commands;

use App\Domain\Plans\RestaurantPlanFeatures;
use App\Models\RestaurantPlanChange;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use LogicException;

class ApplyScheduledRestaurantPlanChanges extends Command
{
    protected $signature = 'plans:activate-scheduled';

    protected $description = 'Activate approved restaurant plan changes when their effective date arrives';

    public function handle(): int
    {
        $asOf = CarbonImmutable::now();
        $appliedCount = 0;

        RestaurantPlanChange::query()
            ->where('status', RestaurantPlanChange::STATUS_SCHEDULED)
            ->where('change_type', 'downgrade')
            ->whereNotNull('effective_at')
            ->where('effective_at', '<=', $asOf)
            ->orderBy('id')
            ->lazyById(100)
            ->each(function (RestaurantPlanChange $dueChange) use ($asOf, &$appliedCount): void {
                $appliedCount += (int) $this->applyDueChange((int) $dueChange->getKey(), $asOf);
            });

        $this->info("Applied {$appliedCount} scheduled restaurant plan changes.");

        return self::SUCCESS;
    }

    private function applyDueChange(int $changeId, CarbonImmutable $asOf): bool
    {
        return DB::transaction(function () use ($changeId, $asOf): bool {
            $change = RestaurantPlanChange::query()->lockForUpdate()->find($changeId);
            if ($change === null || $change->status !== RestaurantPlanChange::STATUS_SCHEDULED || $change->change_type !== 'downgrade' || $change->effective_at === null || $change->effective_at->isAfter($asOf)) {
                return false;
            }

            $restaurant = DB::table('restaurants')->where('id', $change->restaurant_id)->lockForUpdate()->first();
            if ($restaurant === null || $restaurant->plan_expires_at === null) {
                return false;
            }

            $currentPlanExpiry = CarbonImmutable::parse($restaurant->plan_expires_at);
            if ($change->source_plan_id === null || (int) $restaurant->restaurant_plan_id !== $change->source_plan_id || ! $currentPlanExpiry->equalTo($change->effective_at)) {
                $change->forceFill(['status' => RestaurantPlanChange::STATUS_CANCELLED, 'updated_at' => $asOf])->save();

                return false;
            }

            if ($currentPlanExpiry->isAfter($asOf)) {
                return false;
            }

            $snapshot = $change->target_plan_snapshot;
            $this->assertAssignmentSnapshot($snapshot);
            $snapshot['features'] = RestaurantPlanFeatures::normalize($snapshot['features'] ?? null);
            $snapshot['version'] = max(2, (int) $snapshot['version']);
            $effectiveAt = $change->effective_at;
            $snapshot['assigned_at'] = $effectiveAt->toISOString();
            $newExpiry = $effectiveAt->addDays($snapshot['duration_days']);

            DB::table('restaurants')->where('id', $restaurant->id)->update([
                'restaurant_plan_id' => $change->target_plan_id,
                'restaurant_plan_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'plan_expires_at' => $newExpiry,
                'updated_at' => $asOf,
            ]);

            $change->forceFill(['status' => RestaurantPlanChange::STATUS_APPLIED, 'updated_at' => $asOf])->save();

            return true;
        }, 3);
    }

    /** @param array<string, mixed>|null $snapshot */
    private function assertAssignmentSnapshot(?array $snapshot): void
    {
        $requiredKeys = ['version', 'plan_id', 'name', 'slug', 'description', 'duration_days', 'max_menus', 'max_dishes', 'max_staff', 'max_qr_codes', 'max_custom_domains', 'assigned_at'];
        if ($snapshot === null || array_diff($requiredKeys, array_keys($snapshot)) !== [] || ! is_int($snapshot['duration_days']) || $snapshot['duration_days'] < 1 || ! is_int($snapshot['plan_id']) || trim((string) $snapshot['name']) === '' || trim((string) $snapshot['slug']) === '') {
            throw new LogicException('A scheduled plan change must contain a complete, valid assignment snapshot.');
        }
    }
}
