<?php

namespace App\Domain\Restaurants;

use App\Domain\Plans\EnforceRestaurantPlanLimit;
use App\Models\Restaurant;
use App\Models\RestaurantInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ManageRestaurantStaff
{
    public function __construct(
        private readonly RecordRestaurantAudit $audit,
        private readonly EnforceRestaurantPlanLimit $planLimits,
    ) {}

    public function manageableRoles(User $actor, Restaurant $restaurant): array
    {
        $actorRole = $actor->restaurantRole($restaurant);
        abort_unless($actorRole?->canManageStaff(), 403);

        $staff = [RestaurantRole::MenuEditor, RestaurantRole::PricingManager, RestaurantRole::Kitchen, RestaurantRole::Waiter, RestaurantRole::Viewer];

        return $actorRole === RestaurantRole::Owner ? [RestaurantRole::Manager, ...$staff] : $staff;
    }

    /** @return array{RestaurantInvitation, string} */
    public function invite(Restaurant $restaurant, User $actor, string $email, RestaurantRole $role): array
    {
        return DB::transaction(function () use ($restaurant, $actor, $email, $role) {
            $current = $this->lockRestaurant($restaurant->id);
            $this->authorizeRole($actor, $current, $role);
            $this->validateNonMember($current, $email);

            $previous = $this->invitations($current)->where('email', $email)
                ->whereNull('accepted_at')->whereNull('revoked_at')->get();
            foreach ($previous as $invitation) {
                $this->authorizeRole($actor, $current, $invitation->role);
                $invitation->update(['revoked_at' => now()]);
            }
            $this->planLimits->ensureAvailable($current, 'staff');

            return $this->createInvitation($current, $actor, $email, $role, $previous->isEmpty() ? 'staff.invited' : 'staff.invitation_resent');
        });
    }

    /** @return array{RestaurantInvitation, string} */
    public function resend(Restaurant $restaurant, User $actor, int $invitationId): array
    {
        return DB::transaction(function () use ($restaurant, $actor, $invitationId) {
            $current = $this->lockRestaurant($restaurant->id);
            $invitation = $this->openInvitation($current, $invitationId);
            $this->authorizeRole($actor, $current, $invitation->role);
            $this->validateNonMember($current, $invitation->email);
            $invitation->update(['revoked_at' => now()]);
            $this->planLimits->ensureAvailable($current, 'staff');

            return $this->createInvitation($current, $actor, $invitation->email, $invitation->role, 'staff.invitation_resent');
        });
    }

    public function revokeInvitation(Restaurant $restaurant, User $actor, int $invitationId): void
    {
        DB::transaction(function () use ($restaurant, $actor, $invitationId) {
            $this->lockRestaurant($restaurant->id);
            $invitation = $this->openInvitation($restaurant, $invitationId);
            $this->authorizeRole($actor, $restaurant, $invitation->role);
            $invitation->update(['revoked_at' => now()]);
            ($this->audit)($restaurant, $actor, 'staff.invitation_revoked', ['invitation_id' => $invitation->id]);
        });
    }

    public function changeRole(Restaurant $restaurant, User $actor, int $targetId, RestaurantRole $role): void
    {
        DB::transaction(function () use ($restaurant, $actor, $targetId, $role) {
            $this->lockRestaurant($restaurant->id);
            $target = $restaurant->users()->findOrFail($targetId);
            $currentRole = $target->restaurantRole($restaurant);
            $this->authorizeRole($actor, $restaurant, $currentRole);
            $this->authorizeRole($actor, $restaurant, $role);
            if ($currentRole === $role) {
                return;
            }

            $restaurant->users()->updateExistingPivot($targetId, ['role' => $role->value]);
            ($this->audit)($restaurant, $actor, 'staff.role_changed', [
                'target_user_id' => $targetId,
                'previous_role' => $currentRole->value,
                'role' => $role->value,
            ]);
        });
    }

    public function revokeMember(Restaurant $restaurant, User $actor, int $targetId): void
    {
        DB::transaction(function () use ($restaurant, $actor, $targetId) {
            $this->lockRestaurant($restaurant->id);
            $target = $restaurant->users()->findOrFail($targetId);
            $this->authorizeRole($actor, $restaurant, $target->restaurantRole($restaurant));
            $restaurant->users()->detach($targetId);
            $this->invitations($restaurant)->where('email', $target->email)
                ->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            ($this->audit)($restaurant, $actor, 'staff.revoked', ['target_user_id' => $targetId]);
        });
    }

    public function findInvitation(#[\SensitiveParameter] string $token): RestaurantInvitation
    {
        $invitation = RestaurantInvitation::where('token_digest', hash('sha256', $token))->firstOrFail();
        abort_unless($invitation->isRedeemable(), 410);

        return $invitation;
    }

    /**
     * @param  array{name?: string|null, password?: string|null, password_confirmation?: string|null}  $credentials
     * @return array{User, string}
     */
    public function accept(#[\SensitiveParameter] string $token, ?User $actor, #[\SensitiveParameter] array $credentials): array
    {
        $invitation = $this->findInvitation($token);

        return DB::transaction(function () use ($invitation, $actor, $credentials) {
            $restaurant = $this->lockRestaurant($invitation->restaurant_id);
            $invitation = $this->invitations($restaurant)->lockForUpdate()->findOrFail($invitation->id);
            abort_unless($invitation->isRedeemable(), 410);
            abort_if($invitation->role === RestaurantRole::Owner, 403);

            $user = User::where('email', $invitation->email)->lockForUpdate()->first();
            if ($actor !== null) {
                abort_unless($user?->is($actor), 403);
            } elseif ($user !== null) {
                if (! Hash::check($credentials['password'] ?? '', $user->getAuthPassword())) {
                    throw ValidationException::withMessages(['password' => 'The password is incorrect.']);
                }
            } else {
                $validated = validator($credentials, [
                    'name' => 'required|string|max:255',
                    'password' => ['required', 'string', 'min:12', 'confirmed', function (string $attribute, mixed $value, \Closure $fail): void {
                        if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
                            $fail('Use a password of at most 72 bytes without null characters.');
                        }
                    }],
                ])->validate();

                $user = User::create($validated + ['email' => $invitation->email]);
            }

            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $role = $user->restaurantRole($restaurant);
            if ($role === null) {
                $restaurant->users()->attach($user, ['role' => $invitation->role->value]);
            }
            $invitation->update(['accepted_at' => now()]);
            ($this->audit)($restaurant, $user, 'staff.invitation_accepted', [
                'invitation_id' => $invitation->id,
                'target_user_id' => $user->id,
                'role' => ($role ?? $invitation->role)->value,
            ]);

            return [$user, $restaurant->slug];
        }, attempts: 3);
    }

    private function lockRestaurant(int $restaurantId): Restaurant
    {
        return Restaurant::query()->lockForUpdate()->findOrFail($restaurantId);
    }

    private function authorizeRole(User $actor, Restaurant $restaurant, ?RestaurantRole $role): void
    {
        abort_unless(in_array($role, $this->manageableRoles($actor, $restaurant), true), 403);
    }

    private function invitations(Restaurant $restaurant): Builder
    {
        return RestaurantInvitation::where('restaurant_id', $restaurant->id);
    }

    private function openInvitation(Restaurant $restaurant, int $invitationId): RestaurantInvitation
    {
        return $this->invitations($restaurant)->whereNull('accepted_at')->whereNull('revoked_at')->findOrFail($invitationId);
    }

    private function validateNonMember(Restaurant $restaurant, string $email): void
    {
        if ($restaurant->users()->where('users.email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'This email already has access to the restaurant.']);
        }
    }

    /** @return array{RestaurantInvitation, string} */
    private function createInvitation(Restaurant $restaurant, User $actor, string $email, RestaurantRole $role, string $event): array
    {
        $token = bin2hex(random_bytes(32));
        $invitation = RestaurantInvitation::create([
            'restaurant_id' => $restaurant->id,
            'invited_by' => $actor->id,
            'email' => $email,
            'role' => $role,
            'token_digest' => hash('sha256', $token),
            'expires_at' => now()->addDays(2),
        ]);
        ($this->audit)($restaurant, $actor, $event, [
            'invitation_id' => $invitation->id,
            'role' => $role->value,
        ]);

        return [$invitation, $token];
    }
}
