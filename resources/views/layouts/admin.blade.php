@php
    $isPlatformAdmin = request()->is('platform*');
    $adminGuard = $isPlatformAdmin ? 'platform' : 'web';
    $adminUser = auth($adminGuard)->user();
    $logoutRoute = $isPlatformAdmin ? 'filament.platform.auth.logout' : 'filament.restaurant.auth.logout';
    \Illuminate\Support\Facades\Auth::shouldUse($adminGuard);
    $adminDashboardUrl = $isPlatformAdmin && Route::has('platform.admin.restaurants')
        ? route('platform.admin.restaurants')
        : (Route::has('workspace.overview')
            ? route('workspace.overview', request()->query('restaurant') ? ['restaurant' => request()->query('restaurant')] : [])
            : url('/app'));
    $adminLogoutUrl = Route::has($logoutRoute)
        ? route($logoutRoute)
        : url($isPlatformAdmin ? '/platform/logout' : '/app/logout');
@endphp

@extends('adminlte::page')

@section('title')
    @yield('page_title', 'Workspace')
@stop

@section('dashboard_url', $adminDashboardUrl)

@section('logout_url', $adminLogoutUrl)

@section('content_header')
    <div class="container-fluid tableleaf-content-width">
        <x-admin.page-header
            :title="trim($__env->yieldContent('page_title', 'Workspace'))"
            :eyebrow="trim($__env->yieldContent('page_eyebrow')) ?: null"
            :description="trim($__env->yieldContent('page_description')) ?: null"
        >
            @yield('page_actions')
        </x-admin.page-header>
    </div>
@stop

@section('content')
    <div class="container-fluid tableleaf-content-width">
        <x-admin.back-link />
        <x-admin.feedback />
        @yield('content_body')
    </div>
@stop

@section('content_top_nav_right')
    @if ($adminUser)
        <li class="nav-item tableleaf-user-name"><span class="nav-link">{{ $adminUser->name }}</span></li>
    @endif
@stop

@section('css')
    <link rel="stylesheet" href="{{ asset('css/tableleaf-admin.css') }}?v={{ filemtime(public_path('css/tableleaf-admin.css')) }}">
    @stack('admin_css')
@stop

@section('js')
    @stack('admin_js')
@stop
