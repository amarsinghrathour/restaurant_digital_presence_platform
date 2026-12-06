@extends('layouts.admin')

@section('page_title', 'Website settings')
@section('page_eyebrow', 'Restaurant website')
@section('page_description', 'Manage public pages and contact details for '.$restaurant->name.'.')

@section('content_body')
@include('website-admin.profile')

<x-admin.card title="Website pages" description="Enable the pages guests can visit and set their order in the website navigation.">
    <div class="d-grid gap-3">
        @foreach ($pageTypes as $type)
            @include('website-admin.page', ['type' => $type, 'page' => $pages->get($type->value)])
        @endforeach
    </div>
</x-admin.card>
@endsection
