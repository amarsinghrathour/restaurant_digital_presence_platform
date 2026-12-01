@php
    $imageUrl = $photo
        ? (isset($siteImageUrl) ? $siteImageUrl($photo) : $photo->publicUrl($restaurant))
        : (isset($legacyImageUrl) ? $legacyImageUrl($legacyPath) : $publicUrl('menu.media', [$restaurant->slug, basename($legacyPath)]));
@endphp
<img src="{{ $imageUrl }}" alt="{{ $photoAlt ?? $photo?->alt ?? '' }}"
    width="{{ $photo?->width ?? 640 }}" height="{{ $photo?->height ?? 400 }}"
    @isset($photoClass) class="{{ $photoClass }}" @endisset
    @if ($highPriority ?? false) fetchpriority="high" @elseif ($lazy ?? true) loading="lazy" @endif>
