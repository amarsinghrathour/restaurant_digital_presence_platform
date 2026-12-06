@extends('layouts.admin')

@section('page_title', 'Restaurants')
@section('page_eyebrow', 'Platform administration')
@section('page_description', 'Onboard restaurants and review the current customer accounts.')

@section('content_body')
    <div class="row g-4">
        <div class="col-12 col-xl-5">
            <x-admin.card title="Onboard a restaurant" description="Create the restaurant workspace and its owner account.">
                <form method="post" action="{{ route('platform.admin.restaurants.store') }}" class="tableleaf-form-grid">
                    @csrf
                    <div><label class="form-label" for="restaurant-name">Restaurant name</label><input class="form-control" id="restaurant-name" name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="organization"></div>
                    <div><label class="form-label" for="restaurant-slug">Public slug <span class="text-body-secondary fw-normal">(optional)</span></label><input class="form-control" id="restaurant-slug" name="slug" value="{{ old('slug') }}" maxlength="100" placeholder="Created from the name" autocomplete="off"></div>
                    <div><label class="form-label" for="owner-name">Owner name</label><input class="form-control" id="owner-name" name="owner_name" value="{{ old('owner_name') }}" required maxlength="255" autocomplete="name"></div>
                    <div><label class="form-label" for="owner-email">Owner email</label><input class="form-control" id="owner-email" name="owner_email" type="email" value="{{ old('owner_email') }}" required maxlength="255" autocomplete="email"></div>
                    <div class="tableleaf-form-wide"><label class="form-label" for="owner-password">Initial password</label><input class="form-control" id="owner-password" name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password"><div class="form-text">Use at least 12 characters. The password is not saved in this form after submission.</div></div>
                    <div class="tableleaf-form-wide tableleaf-form-actions"><button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Create restaurant</button></div>
                </form>
            </x-admin.card>
        </div>

        <div class="col-12 col-xl-7">
            <x-admin.card title="Restaurants" :description="$restaurants->count().' latest workspaces'">
                @if ($restaurants->isEmpty())
                    <div class="tableleaf-empty-state"><p>No restaurants yet. Create the first workspace using the onboarding form.</p></div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead><tr><th scope="col">Restaurant</th><th scope="col">Owner accounts</th><th scope="col">Website</th></tr></thead>
                            <tbody>
                                @foreach ($restaurants as $restaurant)
                                    <tr>
                                        <td><strong>{{ $restaurant->name }}</strong><div class="small text-body-secondary">/{{ $restaurant->slug }}</div></td>
                                        <td>{{ $restaurant->users->pluck('email')->join(', ') ?: 'No owner account' }}</td>
                                        <td><span class="badge {{ $restaurant->published_at ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $restaurant->published_at ? 'Published' : 'Draft' }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin.card>
        </div>
    </div>
@stop
