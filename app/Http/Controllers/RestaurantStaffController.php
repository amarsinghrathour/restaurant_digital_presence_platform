<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\ManageRestaurantStaff;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantInvitation;
use App\Notifications\RestaurantStaffInvitation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RestaurantStaffController extends Controller
{
    public function __construct(private readonly ManageRestaurantStaff $staff) {}

    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $roles = $this->staff->manageableRoles($request->user(), $restaurant);
        $members = $restaurant->users()->orderBy('name')->get();
        $invitations = RestaurantInvitation::where('restaurant_id', $restaurant->id)
            ->whereNull('accepted_at')->whereNull('revoked_at')->latest()->get();

        return view('staff.index', compact('restaurant', 'roles', 'members', 'invitations'));
    }

    public function invite(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $this->staff->manageableRoles($request->user(), $restaurant);
        $data = $request->validate([
            'email' => 'required|email:rfc|max:255',
            'role' => ['required', Rule::enum(RestaurantRole::class)],
        ]);
        [$invitation, $token] = $this->staff->invite(
            $restaurant, $request->user(), Str::lower($data['email']), RestaurantRole::from($data['role']),
        );

        return $this->deliver($restaurant, $invitation, $token);
    }

    public function resend(Request $request, string $slug, int $invitation): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $this->staff->manageableRoles($request->user(), $restaurant);
        [$replacement, $token] = $this->staff->resend($restaurant, $request->user(), $invitation);

        return $this->deliver($restaurant, $replacement, $token);
    }

    public function revokeInvitation(Request $request, string $slug, int $invitation): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $this->staff->manageableRoles($request->user(), $restaurant);
        $this->staff->revokeInvitation($restaurant, $request->user(), $invitation);

        return $this->back($restaurant, 'Invitation revoked.');
    }

    public function role(Request $request, string $slug, int $member): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $this->staff->manageableRoles($request->user(), $restaurant);
        $data = $request->validate(['role' => ['required', Rule::enum(RestaurantRole::class)]]);
        $this->staff->changeRole($restaurant, $request->user(), $member, RestaurantRole::from($data['role']));

        return $this->back($restaurant, 'Staff role updated.');
    }

    public function revokeMember(Request $request, string $slug, int $member): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $this->staff->manageableRoles($request->user(), $restaurant);
        $this->staff->revokeMember($restaurant, $request->user(), $member);

        return $this->back($restaurant, 'Staff access revoked.');
    }

    private function restaurant(Request $request, string $slug): Restaurant
    {
        return $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
    }

    private function deliver(Restaurant $restaurant, RestaurantInvitation $invitation, #[\SensitiveParameter] string $token): RedirectResponse
    {
        $url = rtrim(config('app.url'), '/').route('staff.invitation.show', $token, absolute: false);

        try {
            Notification::route('mail', $invitation->email)->notify(new RestaurantStaffInvitation($restaurant->name, $url));
        } catch (TransportExceptionInterface) {
            Log::warning('Could not deliver restaurant staff invitation.', ['invitation_id' => $invitation->id]);

            return $this->back($restaurant, 'Invitation saved. Email delivery failed. Use Resend to try again.');
        }

        return $this->back($restaurant, 'Invitation sent.');
    }

    private function back(Restaurant $restaurant, string $message): RedirectResponse
    {
        return redirect()->route('staff.index', $restaurant->slug)->with('status', $message);
    }
}
