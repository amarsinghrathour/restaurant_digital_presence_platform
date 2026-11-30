<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Staff | {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body>
<main>
    <p><a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]) }}">Back to workspace</a></p>
    <h1>{{ $restaurant->name }} staff</h1>
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    @if ($errors->any())
        <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif

    <section aria-labelledby="invite-heading">
        <h2 id="invite-heading">Invite staff</h2>
        <form method="post" action="{{ route('staff.invite', $restaurant->slug) }}" class="editor-actions">
            @csrf
            <label>Email <input type="email" name="email" value="{{ old('email') }}" maxlength="255" required></label>
            <label>Role <select name="role">
                @foreach ($roles as $role)
                    <option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ str($role->value)->headline() }}</option>
                @endforeach
            </select></label>
            <button type="submit">Send invitation</button>
        </form>
    </section>

    <section aria-labelledby="members-heading">
        <h2 id="members-heading">Members</h2>
        <ul class="record-list">
            @foreach ($members as $member)
                @php($memberRole = \App\Domain\Restaurants\RestaurantRole::tryFrom((string) $member->pivot->role))
                <li>
                    <strong>{{ $member->name }}</strong> · {{ $member->email }}
                    <span>{{ str($memberRole?->value ?? 'Unknown')->headline() }}</span>
                    @if (in_array($memberRole, $roles, true))
                        <div class="editor-actions">
                            <form method="post" action="{{ route('staff.role', [$restaurant->slug, $member->id]) }}">
                                @csrf @method('PATCH')
                                <label>Role for {{ $member->name }} <select name="role">
                                    @foreach ($roles as $role)
                                        <option value="{{ $role->value }}" @selected($role === $memberRole)>{{ str($role->value)->headline() }}</option>
                                    @endforeach
                                </select></label>
                                <button type="submit">Save role</button>
                            </form>
                            <form method="post" action="{{ route('staff.revoke-member', [$restaurant->slug, $member->id]) }}">
                                @csrf @method('DELETE')
                                <button type="submit">Revoke access for {{ $member->name }}</button>
                            </form>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    <section aria-labelledby="invitations-heading">
        <h2 id="invitations-heading">Invitations</h2>
        <ul class="record-list">
            @forelse ($invitations as $invitation)
                <li>
                    {{ $invitation->email }} · {{ str($invitation->role->value)->headline() }}
                    <span>{{ $invitation->isRedeemable() ? 'Pending' : 'Expired' }}</span>
                    @if (in_array($invitation->role, $roles, true))
                        <div class="editor-actions">
                            <form method="post" action="{{ route('staff.resend', [$restaurant->slug, $invitation->id]) }}">
                                @csrf
                                <button type="submit">Resend</button>
                            </form>
                            <form method="post" action="{{ route('staff.revoke-invitation', [$restaurant->slug, $invitation->id]) }}">
                                @csrf @method('DELETE')
                                <button type="submit">Revoke invitation</button>
                            </form>
                        </div>
                    @endif
                </li>
            @empty
                <li>No invitations to manage.</li>
            @endforelse
        </ul>
    </section>
</main>
</body>
</html>
