@extends('layouts.admin')

@section('page_title', 'Check the theme settings')
@section('page_eyebrow', 'Menu preview')
@section('page_description', 'Correct these settings before refreshing the preview.')

@section('content_body')
<x-admin.card title="Preview could not be refreshed">
    <ul class="mb-0" role="alert">
        @foreach ($validationErrors as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
</x-admin.card>
@endsection
