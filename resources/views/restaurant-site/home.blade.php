@extends('restaurant-site.layout')

@section('body-class', 'restaurant-home')

@section('content')
<main class="site-content site-home-content">
    @php
        $homeSectionViews = [
            'hero' => 'restaurant-site.sections.hero',
            'browse_categories' => 'restaurant-site.sections.browse-categories',
            'kitchen_craft' => 'restaurant-site.sections.kitchen-craft',
            'featured_dishes' => 'restaurant-site.sections.featured-dishes',
            'story' => 'restaurant-site.sections.story',
            'gallery' => 'restaurant-site.sections.gallery',
            'visit' => 'restaurant-site.sections.visit',
        ];
    @endphp
    @foreach ($theme['home_sections'] as $homeSection)
        @include($homeSectionViews[$homeSection])
    @endforeach
</main>
@endsection
