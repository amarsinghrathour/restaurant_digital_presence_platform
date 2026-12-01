<?php

namespace App\Domain\Themes;

use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use App\Models\ThemePublication;
use App\Models\User;
use Closure;

class ManageRestaurantTheme
{
    public function __construct(private readonly RecordRestaurantAudit $audit) {}

    public function saveDraft(Restaurant $restaurant, User $actor, int $expectedRevision, array $input): Restaurant
    {
        return $this->mutate($restaurant, $actor, $expectedRevision, function (Restaurant $current) use ($actor, $input): void {
            $current->forceFill(['theme_draft' => MenuTheme::validate($input)])->save();
            ($this->audit)($current, $actor, 'theme.draft_saved', ['revision' => $current->theme_revision]);
        });
    }

    public function publish(Restaurant $restaurant, User $actor, int $expectedRevision, array $input): Restaurant
    {
        return $this->mutate($restaurant, $actor, $expectedRevision, function (Restaurant $current) use ($actor, $input): void {
            $configuration = MenuTheme::validate($input);
            $description = $configuration['description'];
            unset($configuration['description']);
            $this->recordPublication($current, $actor, $configuration, $description);
        });
    }

    public function rollback(Restaurant $restaurant, User $actor, int $expectedRevision, int $publicationId): Restaurant
    {
        return $this->mutate($restaurant, $actor, $expectedRevision, function (Restaurant $current) use ($actor, $publicationId): void {
            $publication = ThemePublication::where('restaurant_id', $current->id)->findOrFail($publicationId);
            $this->recordPublication($current, $actor, $publication->configuration, $publication->description, $publication);
        });
    }

    /** @param Closure(Restaurant): void $operation */
    private function mutate(Restaurant $restaurant, User $actor, int $expectedRevision, Closure $operation): Restaurant
    {
        return $restaurant->getConnection()->transaction(function () use ($restaurant, $actor, $expectedRevision, $operation): Restaurant {
            $current = $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->getKey());
            abort_unless($actor->restaurantRole($current)?->canEditAppearance(), 403);
            abort_if((int) $current->theme_revision !== $expectedRevision, 409, 'The theme changed since you opened it. Reload before applying your changes.');

            $current->forceFill(['theme_revision' => $expectedRevision + 1]);
            $operation($current);

            return $current;
        });
    }

    private function recordPublication(Restaurant $restaurant, User $actor, array $configuration, ?string $description, ?ThemePublication $source = null): void
    {
        $restaurant->forceFill([
            'theme_draft' => $configuration + ['description' => $description],
            'theme_published' => $configuration,
            'description' => $description,
            'published_at' => now(),
        ])->save();

        $publication = ThemePublication::create([
            'restaurant_id' => $restaurant->id,
            'revision' => $restaurant->theme_revision,
            'configuration' => $configuration,
            'description' => $description,
            'published_by' => $actor->id,
            'restored_from_id' => $source?->id,
        ]);

        ($this->audit)($restaurant, $actor, $source ? 'theme.rolled_back' : 'theme.published', [
            'revision' => $restaurant->theme_revision,
            'publication_id' => $publication->id,
            'restored_from_id' => $source?->id,
        ]);
    }
}
