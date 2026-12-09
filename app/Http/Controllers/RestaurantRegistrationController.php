<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\OnboardRestaurant;
use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use App\Models\User;
use App\Notifications\RestaurantRegistrationLink;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use stdClass;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RestaurantRegistrationController extends Controller
{
    public function create(Request $request): View
    {
        $this->ensurePublicRegistrationEnabled();

        $requestedSlug = $request->query('slug');
        $suggestedSlug = is_string($requestedSlug) && strlen($requestedSlug) <= 100
            ? Str::slug($requestedSlug)
            : '';

        return view('registration.create', compact('suggestedSlug'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensurePublicRegistrationEnabled();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'email', 'max:255'],
        ]);
        $data['owner_email'] = Str::lower($data['owner_email']);

        $rateLimitKey = 'restaurant-registration-email:'.hash('sha256', $data['owner_email']);
        if (RateLimiter::increment($rateLimitKey, decaySeconds: 900) <= 3
            && ! User::where('email', $data['owner_email'])->exists()) {
            $registration = (string) Str::uuid();
            $expiresAt = now()->addMinutes(30);
            DB::table('restaurant_registrations')->insert($data + [
                'id' => $registration,
                'expires_at' => $expiresAt,
            ]);

            $path = URL::temporarySignedRoute('restaurant.registration.verify', $expiresAt, [
                'registration' => $registration,
            ], absolute: false);
            $url = rtrim(config('app.url'), '/').$path;
            try {
                Notification::route('mail', $data['owner_email'])->notify(new RestaurantRegistrationLink($url));
            } catch (TransportExceptionInterface) {
                Log::warning('Restaurant registration email delivery failed.', ['registration_id' => $registration]);
            }
        }

        return redirect()->route('restaurant.registration.create')->with(
            'status',
            'If this address can be used for registration, we will email a link to continue.',
        );
    }

    public function show(Request $request, string $registration): Response
    {
        $this->ensurePublicRegistrationEnabled();
        $pending = $this->findPending($registration);

        return response()->view('registration.verify', [
            'confirmationUrl' => $request->getRequestUri(),
            'restaurantName' => $pending->name,
        ], headers: [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function confirm(
        Request $request,
        string $registration,
        OnboardRestaurant $onboard,
        RecordRestaurantAudit $recordAudit,
    ): RedirectResponse {
        $this->ensurePublicRegistrationEnabled();
        $data = $request->validate([
            'password' => ['bail', 'required', 'string', 'confirmed', Password::min(12),
                function (string $attribute, string $value, Closure $fail): void {
                    if (str_contains($value, chr(0))) {
                        $fail('The password must not contain a null character.');
                    } elseif (strlen($value) > 72) {
                        $fail('The password must be 72 bytes or fewer.');
                    }
                },
            ],
        ]);

        try {
            $created = DB::transaction(function () use ($registration, $data, $onboard, $recordAudit): bool {
                $pending = $this->findPending($registration, lockForUpdate: true);
                DB::table('restaurant_registrations')->where('id', $registration)->delete();

                if (User::where('email', $pending->owner_email)->exists()
                    || Restaurant::where('slug', $pending->slug)->exists()) {
                    return false;
                }

                $restaurant = $onboard([
                    'name' => $pending->name,
                    'slug' => $pending->slug,
                    'owner_name' => $pending->owner_name,
                    'owner_email' => $pending->owner_email,
                    'password' => $data['password'],
                ]);
                $owner = $restaurant->users()->sole();
                $owner->forceFill(['email_verified_at' => now()])->save();
                $recordAudit($restaurant, $owner, 'restaurant.registered');

                return true;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $pending = $this->findPending($registration);
            if (! User::where('email', $pending->owner_email)->exists()
                && ! Restaurant::where('slug', $pending->slug)->exists()) {
                throw $exception;
            }

            DB::table('restaurant_registrations')->where('id', $registration)->delete();
            $created = false;
        }

        if (! $created) {
            return redirect()->route('restaurant.registration.create')->withErrors([
                'registration' => 'The email address or restaurant URL is already in use.',
            ]);
        }

        return redirect()->route('filament.restaurant.auth.login')->with('registration_completed', true);
    }

    private function findPending(string $registration, bool $lockForUpdate = false): stdClass
    {
        $query = DB::table('restaurant_registrations')
            ->where('id', $registration)
            ->where('expires_at', '>', now());

        $pending = ($lockForUpdate ? $query->lockForUpdate() : $query)->first();
        abort_if($pending === null, 410, 'This registration link is no longer available.');

        return $pending;
    }

    private function ensurePublicRegistrationEnabled(): void
    {
        abort_unless(config('platform.public_registration_enabled'), 404);
    }
}
