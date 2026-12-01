<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\RenderRestaurantQrExport;
use App\Models\Restaurant;
use App\Models\RestaurantQrCode;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

class RestaurantQrPrintController extends Controller
{
    public function __construct(private readonly RenderRestaurantQrExport $export) {}

    public function show(Request $request, string $slug, string $key): Response
    {
        [$restaurant, $code] = $this->resolve($request, $slug, $key);
        $key = $code?->key ?? $restaurant->qr_key;
        $qr = $this->export->image($restaurant, $key, $code, 'png');

        return response()->view('qr-print.card', [
            'restaurant' => $restaurant,
            'key' => $key,
            'label' => $this->export->label($code),
            'destination' => $this->export->url($key),
            'image' => $qr->getDataUri(),
            'imageSize' => $qr->getMatrix()->getOuterSize(),
        ], headers: [
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function download(Request $request, string $slug, string $key, string $format): Response
    {
        [$restaurant, $code] = $this->resolve($request, $slug, $key);
        $key = $code?->key ?? $restaurant->qr_key;
        if ($format === 'pdf') {
            $content = $this->export->pdf($restaurant, $key, $code);
            $type = 'application/pdf';
        } else {
            $result = $this->export->image($restaurant, $key, $code, $format);
            $content = $result->getString();
            $type = $result->getMimeType();
        }

        $filename = Str::limit(Str::slug($restaurant->slug.'-'.$this->export->label($code)), 100, '').'-qr.'.$format;

        return response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src data:",
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /** @return array{Restaurant, RestaurantQrCode|null} */
    private function resolve(Request $request, string $slug, string $key): array
    {
        $user = $request->user('web');
        $restaurant = $user->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($user->restaurantRole($restaurant)?->canEditAppearance(), 403);

        if (hash_equals(strtoupper($restaurant->qr_key), strtoupper($key))) {
            return [$restaurant, null];
        }

        return [$restaurant, RestaurantQrCode::forRestaurant($restaurant)->where('key', strtoupper($key))->where('active', true)->firstOrFail()];
    }
}
