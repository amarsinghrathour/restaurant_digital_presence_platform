@extends('layouts.admin')

@section('page_title', 'Staff')
@section('page_eyebrow', 'Restaurant settings')
@section('page_description', $restaurant->name)

@section('content_body')
<x-admin.card title="Invite staff" id="invite">
    <form method="post" action="{{ route('staff.invite', $restaurant->slug) }}" class="tableleaf-form-grid">
        @csrf
        <label class="form-label">Email
            <input class="form-control" type="email" name="email" value="{{ old('email') }}" maxlength="255" required>
        </label>
        <label class="form-label">Role
            <select class="form-select" name="role">
                @foreach ($roles as $role)
                    <option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ str($role->value)->headline() }}</option>
                @endforeach
            </select>
        </label>
        <div class="tableleaf-form-wide"><button class="btn btn-primary" type="submit">Send invitation</button></div>
    </form>
</x-admin.card>

<x-admin.card title="Members" id="members">
    <div class="list-group list-group-flush">
        @foreach ($members as $member)
            @php($memberRole = \App\Domain\Restaurants\RestaurantRole::tryFrom((string) $member->pivot->role))
            <article class="list-group-item px-0">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div>
                        <strong>{{ $member->name }}</strong>
                        <div class="small text-body-secondary">{{ $member->email }}</div>
                    </div>
                    <span class="badge text-bg-light border">{{ str($memberRole?->value ?? 'Unknown')->headline() }}</span>
                </div>
                @if (in_array($memberRole, $roles, true))
                    <div class="tableleaf-actions mt-3">
                        <form method="post" action="{{ route('staff.role', [$restaurant->slug, $member->id]) }}" class="d-flex flex-wrap align-items-end gap-2">
                            @csrf @method('PATCH')
                            <label class="form-label mb-0">Role for {{ $member->name }}
                                <select class="form-select" name="role">
                                    @foreach ($roles as $role)
                                        <option value="{{ $role->value }}" @selected($role === $memberRole)>{{ str($role->value)->headline() }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <button class="btn btn-outline-primary" type="submit">Save role</button>
                        </form>
                        <form method="post" action="{{ route('staff.revoke-member', [$restaurant->slug, $member->id]) }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-outline-danger" type="submit">Revoke access for {{ $member->name }}</button>
                        </form>
                    </div>
                @endif
            </article>
        @endforeach
    </div>
</x-admin.card>

<x-admin.card title="Invitations" id="invitations">
    <div class="list-group list-group-flush">
        @forelse ($invitations as $invitation)
            <article class="list-group-item px-0">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <strong>{{ $invitation->email }}</strong>
                        <div class="small text-body-secondary">{{ str($invitation->role->value)->headline() }}</div>
                    </div>
                    <span class="badge {{ $invitation->isRedeemable() ? 'text-bg-warning' : 'text-bg-secondary' }}">{{ $invitation->isRedeemable() ? 'Pending' : 'Expired' }}</span>
                </div>
                @if (in_array($invitation->role, $roles, true))
                    <div class="tableleaf-actions mt-3">
                        <form method="post" action="{{ route('staff.resend', [$restaurant->slug, $invitation->id]) }}">
                            @csrf
                            <button class="btn btn-outline-primary" type="submit">Resend</button>
                        </form>
                        <form method="post" action="{{ route('staff.revoke-invitation', [$restaurant->slug, $invitation->id]) }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-outline-danger" type="submit">Revoke invitation</button>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            <div class="tableleaf-empty-state"><p>No invitations to manage.</p></div>
        @endforelse
    </div>
</x-admin.card>
@endsection
