<?php

namespace App\Http\Controllers;

use App\Models\Restaurant;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function restaurantIndex(Request $request, string $slug): View
    {
        $restaurant = $this->restaurantForUser($request, $slug);
        $tickets = SupportTicket::query()
            ->where('restaurant_id', $restaurant->id)
            ->with('creator')
            ->withCount('messages')
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('support.restaurant-index', compact('restaurant', 'tickets'));
    }

    public function restaurantCreate(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->restaurantForUser($request, $slug);
        $this->trimStringInput($request, 'subject');
        $this->trimStringInput($request, 'message');
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:10000'],
        ]);

        $ticket = DB::transaction(function () use ($restaurant, $request, $data): SupportTicket {
            $ticket = SupportTicket::query()->create([
                'restaurant_id' => $restaurant->id,
                'created_by' => $request->user()->id,
                'subject' => $data['subject'],
                'status' => 'open',
            ]);
            $ticket->messages()->create([
                'author_id' => $request->user()->id,
                'author_type' => 'restaurant',
                'body' => $data['message'],
            ]);

            return $ticket;
        });

        return redirect()->route('support.restaurant.show', [$restaurant->slug, $ticket->id])
            ->with('status', 'Your support request has been sent.');
    }

    public function restaurantShow(Request $request, string $slug, int $ticketId): View
    {
        $restaurant = $this->restaurantForUser($request, $slug);
        $ticket = SupportTicket::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['creator', 'messages.author'])
            ->findOrFail($ticketId);

        return view('support.restaurant-show', compact('restaurant', 'ticket'));
    }

    public function restaurantReply(Request $request, string $slug, int $ticketId): RedirectResponse
    {
        $restaurant = $this->restaurantForUser($request, $slug);
        $this->trimStringInput($request, 'message');
        $data = $request->validate(['message' => ['required', 'string', 'max:10000']]);

        DB::transaction(function () use ($restaurant, $request, $ticketId, $data): void {
            $ticket = SupportTicket::query()
                ->where('restaurant_id', $restaurant->id)
                ->lockForUpdate()
                ->findOrFail($ticketId);

            $ticket->messages()->create([
                'author_id' => $request->user()->id,
                'author_type' => 'restaurant',
                'body' => $data['message'],
            ]);
            if ($ticket->status === 'resolved') {
                $ticket->status = 'open';
            }
            $this->advanceActivityTimestamp($ticket);
        });

        return redirect()->route('support.restaurant.show', [$restaurant->slug, $ticketId])
            ->with('status', 'Your reply has been sent.');
    }

    public function platformIndex(Request $request): View
    {
        $this->requirePlatformAdmin();
        $status = $request->query('status');
        $searchValue = $request->query('search');
        $search = is_string($searchValue) ? trim($searchValue) : '';
        $tickets = SupportTicket::query()
            ->with(['restaurant', 'creator'])
            ->withCount('messages')
            ->withStatus(is_string($status) ? $status : null)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('subject', 'like', '%'.$search.'%')
                        ->orWhereHas('restaurant', fn (Builder $restaurantQuery) => $restaurantQuery
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('slug', 'like', '%'.$search.'%'));
                });
            })
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('support.platform-index', compact('tickets', 'status', 'search'));
    }

    public function platformShow(int $ticketId): View
    {
        $this->requirePlatformAdmin();
        $ticket = SupportTicket::query()
            ->with(['restaurant', 'creator', 'messages.author'])
            ->findOrFail($ticketId);

        return view('support.platform-show', compact('ticket'));
    }

    public function platformReply(Request $request, int $ticketId): RedirectResponse
    {
        $admin = $this->requirePlatformAdmin();
        $this->trimStringInput($request, 'message');
        $data = $request->validate([
            'message' => ['required', 'string', 'max:10000'],
            'status' => ['required', 'in:open,in_progress,resolved'],
        ]);

        DB::transaction(function () use ($admin, $ticketId, $data): void {
            $ticket = SupportTicket::query()->lockForUpdate()->findOrFail($ticketId);
            $ticket->messages()->create([
                'author_id' => $admin->id,
                'author_type' => 'platform',
                'body' => $data['message'],
            ]);
            $ticket->status = $data['status'];
            $this->advanceActivityTimestamp($ticket);
        });

        return redirect()->route('support.platform.show', $ticketId)
            ->with('status', 'Your response has been sent.');
    }

    public function platformStatus(Request $request, int $ticketId): RedirectResponse
    {
        $this->requirePlatformAdmin();
        $data = $request->validate(['status' => ['required', 'in:open,in_progress,resolved']]);
        DB::transaction(function () use ($ticketId, $data): void {
            $ticket = SupportTicket::query()->lockForUpdate()->findOrFail($ticketId);
            $ticket->status = $data['status'];
            $this->advanceActivityTimestamp($ticket);
        });

        return redirect()->route('support.platform.show', $ticketId)
            ->with('status', 'Ticket status updated.');
    }

    private function restaurantForUser(Request $request, string $slug): Restaurant
    {
        return $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
    }

    private function advanceActivityTimestamp(SupportTicket $ticket): void
    {
        $activityAt = now();
        $previousActivity = $ticket->updated_at;
        if ($previousActivity !== null && $activityAt->lessThanOrEqualTo($previousActivity)) {
            $activityAt = $previousActivity->copy()->addMicrosecond();
        }

        $ticket->updated_at = $activityAt;
        $ticket->save();
    }

    private function trimStringInput(Request $request, string $key): void
    {
        $value = $request->input($key);
        if (is_string($value)) {
            $request->merge([$key => trim($value)]);
        }
    }

    private function requirePlatformAdmin(): User
    {
        $user = auth('platform')->user();
        abort_unless($user instanceof User && $user->is_platform_admin, 403);

        if (config('platform.mfa_required') && blank($user->getAppAuthenticationSecret())) {
            throw new HttpResponseException(redirect('/platform/multi-factor-authentication/set-up'));
        }

        return $user;
    }
}
