<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\ManageRestaurantStaff;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class RestaurantInvitationController extends Controller
{
    public function __construct(private readonly ManageRestaurantStaff $staff) {}

    public function show(Request $request, #[\SensitiveParameter] string $token): Response
    {
        $invitation = $this->staff->findInvitation($token);
        $actor = $request->user('web');
        abort_if($actor !== null && strcasecmp($actor->email, $invitation->email) !== 0, 403);

        return response()->view('staff.accept', [
            'invitation' => $invitation,
            'token' => $token,
            'signedIn' => $actor !== null,
            'hasAccount' => User::where('email', $invitation->email)->exists(),
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function accept(Request $request, #[\SensitiveParameter] string $token): RedirectResponse
    {
        $credentials = $request->validate([
            'name' => 'nullable|string|max:255',
            'password' => 'nullable|string|max:1024',
            'password_confirmation' => 'nullable|string|max:1024',
        ]);
        [$user, $restaurantSlug] = $this->staff->accept($token, $request->user('web'), $credentials);

        if ($request->user('web') === null) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        return redirect()->route('filament.restaurant.pages.workspace', ['restaurant' => $restaurantSlug])->with('status', 'Staff invitation accepted.')
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
