<?php

namespace App\Domain\Restaurants;

use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class StoreRestaurantSiteImage
{
    private const MAX_SOURCE_PIXELS = 12_000_000;

    /** @param array{kind: string, alt?: string|null, position: int, menu_category_id?: int|null, menu_item_id?: int|null} $attributes */
    public function create(Restaurant $restaurant, UploadedFile $upload, array $attributes): RestaurantSiteImage
    {
        [$bytes, $width, $height] = $this->normalize($upload, $attributes['kind'] === 'logo' ? 600 : 1600);
        $image = new RestaurantSiteImage([
            'restaurant_id' => $restaurant->id,
            'key' => (string) Str::ulid(),
            'width' => $width,
            'height' => $height,
        ] + $attributes);
        $disk = Storage::disk('local');
        abort_unless($disk->put($image->path(), $bytes, 'private'), 503, 'Image storage is temporarily unavailable.');

        try {
            $replaced = DB::transaction(function () use ($restaurant, $image) {
                $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->id);
                if ($image->kind === 'category') {
                    $restaurant->categories()->findOrFail($image->menu_category_id);
                }
                if ($image->kind === 'dish') {
                    $restaurant->items()->findOrFail($image->menu_item_id);
                }
                $slot = RestaurantSiteImage::forRestaurant($restaurant)->where('kind', $image->kind);
                $old = match ($image->kind) {
                    'logo', 'cover' => $slot->first(),
                    'category' => $slot->where('menu_category_id', $image->menu_category_id)->first(),
                    default => null,
                };
                if ($image->kind === 'dish' && $slot->where('menu_item_id', $image->menu_item_id)->count() >= 8) {
                    throw ValidationException::withMessages(['image' => 'Each dish can have up to eight photos.']);
                }
                if ($image->kind === 'gallery' && $slot->count() >= 30) {
                    throw ValidationException::withMessages(['image' => 'The gallery can have up to 30 photos.']);
                }

                $old?->delete();
                $image->save();

                return $old;
            });
        } catch (Throwable $error) {
            $disk->delete($image->path());

            throw $error;
        }

        if ($replaced !== null) {
            $disk->delete($replaced->path());
        }

        return $image;
    }

    /** @return array{string, int, int} */
    private function normalize(UploadedFile $upload, int $maximumEdge): array
    {
        $path = $upload->getPathname();
        $properties = @getimagesize($path);
        if ($properties === false || ! in_array($properties[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['image' => 'Upload a valid JPEG, PNG or WebP image.']);
        }

        [$width, $height] = $properties;
        if ($width > 6000 || $height > 6000 || $width * $height > self::MAX_SOURCE_PIXELS) {
            throw ValidationException::withMessages(['image' => 'The image exceeds the 12 megapixel limit.']);
        }

        abort_unless(function_exists('imagewebp'), 503, 'Image processing is temporarily unavailable.');
        $data = file_get_contents($path);
        $pixels = $data === false ? false : @imagecreatefromstring($data);
        if ($pixels === false) {
            throw ValidationException::withMessages(['image' => 'The image could not be read.']);
        }

        imagepalettetotruecolor($pixels);
        if (max($width, $height) > $maximumEdge) {
            $ratio = $maximumEdge / max($width, $height);
            $width = max(1, (int) round($width * $ratio));
            $height = max(1, (int) round($height * $ratio));
            $pixels = imagescale($pixels, $width, $height);
            abort_if($pixels === false, 503, 'Image processing is temporarily unavailable.');
        }

        imagealphablending($pixels, false);
        imagesavealpha($pixels, true);
        $buffer = fopen('php://temp', 'w+b');
        abort_if($buffer === false, 503, 'Image processing is temporarily unavailable.');

        try {
            $written = @imagewebp($pixels, $buffer, 82);
            rewind($buffer);
            $bytes = stream_get_contents($buffer);
        } finally {
            fclose($buffer);
        }

        abort_unless(
            $written && is_string($bytes) && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP',
            503,
            'Image processing is temporarily unavailable.',
        );

        return [$bytes, $width, $height];
    }
}
