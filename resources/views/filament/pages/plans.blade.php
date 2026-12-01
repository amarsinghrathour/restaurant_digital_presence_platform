<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    @if ($errors->any())
        <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif

    <x-filament::section heading="Plan catalogue">
        <p>Configure limits for restaurant records. Billing and payment collection are disabled.</p>
        <div class="record-list">
            @forelse ($plans as $plan)
                <article class="editor-card">
                    <div class="editor-actions">
                        <h2>{{ $plan->name }}</h2>
                        <span>{{ $plan->active ? 'Active' : 'Inactive' }}</span>
                    </div>
                    @if ($plan->description)<p>{{ $plan->description }}</p>@endif
                    <p>{{ $plan->slug }} · position {{ $plan->position }}</p>
                    <dl>
                        <div><dt>Menus</dt><dd>{{ $plan->max_menus ?? 'Unlimited' }}</dd></div>
                        <div><dt>Dishes</dt><dd>{{ $plan->max_dishes ?? 'Unlimited' }}</dd></div>
                        <div><dt>Staff</dt><dd>{{ $plan->max_staff ?? 'Unlimited' }}</dd></div>
                        <div><dt>QR codes</dt><dd>{{ $plan->max_qr_codes ?? 'Unlimited' }}</dd></div>
                        <div><dt>Custom domains</dt><dd>{{ $plan->max_custom_domains ?? 'Unlimited' }}</dd></div>
                    </dl>
                    <x-filament::button type="button" wire:click="editPlan({{ $plan->id }})">Edit plan</x-filament::button>
                </article>
            @empty
                <p>No plans are configured.</p>
            @endforelse
        </div>
    </x-filament::section>

    <x-filament::section :heading="$editingPlanId ? 'Edit plan' : 'Create a plan'">
        <form wire:submit="savePlan" class="editor-grid">
            <label>Plan name<input wire:model="planName" required maxlength="100"></label>
            <label>Plan slug<input wire:model="planSlug" required maxlength="80" placeholder="Generated from name if blank"></label>
            <label class="editor-wide">Description<textarea wire:model="planDescription" maxlength="1000" rows="2"></textarea></label>
            <label>Display order<input wire:model="planPosition" type="number" required min="0" max="65535"></label>
            <label>Menus<input wire:model="maxMenus" type="number" min="1"><small>Blank means unlimited</small></label>
            <label>Dishes<input wire:model="maxDishes" type="number" min="0"><small>Blank means unlimited</small></label>
            <label>Staff accounts<input wire:model="maxStaff" type="number" min="0"><small>Blank means unlimited</small></label>
            <label>QR codes<input wire:model="maxQrCodes" type="number" min="0"><small>Blank means unlimited</small></label>
            <label>Custom domains<input wire:model="maxCustomDomains" type="number" min="0"><small>Blank means unlimited</small></label>
            <label class="editor-wide"><input wire:model="planActive" type="checkbox"> Available for new assignments</label>
            <div class="editor-actions editor-wide">
                <x-filament::button type="submit">{{ $editingPlanId ? 'Save plan' : 'Create plan' }}</x-filament::button>
                @if ($editingPlanId)<x-filament::button type="button" color="gray" wire:click="cancelPlanEdit">Cancel</x-filament::button>@endif
            </div>
        </form>
    </x-filament::section>

    <x-filament::section heading="Assign a plan">
        <p>Changing a plan never deletes existing restaurant data. New record creation follows the assigned limits.</p>
        <form wire:submit="assignPlan" class="editor-grid">
            <label class="editor-wide">Find restaurants<input wire:model.live.debounce.300ms="restaurantSearch" maxlength="100" placeholder="Restaurant name or slug"></label>
            <label>Restaurant
                <select wire:model="selectedRestaurantId" required>
                    <option value="">Choose a restaurant</option>
                    @foreach ($restaurants as $option)
                        <option value="{{ $option->id }}">{{ $option->name }} · {{ $option->slug }}</option>
                    @endforeach
                </select>
            </label>
            <label>Plan
                <select wire:model="assignedPlanId" required>
                    <option value="">Choose a plan</option>
                    @foreach ($assignablePlans as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
            <div class="editor-wide"><x-filament::button type="submit">Assign plan</x-filament::button></div>
        </form>

        @if ($selectedRestaurant)
            <div class="editor-card" aria-live="polite">
                <h3>{{ $selectedRestaurant->name }} current usage</h3>
                <p>Current plan: {{ $selectedRestaurant->plan?->name ?? 'Unassigned' }}</p>
                <dl>
                    @foreach ($capacityKeys as $usageKey => $limitKey)
                        @php($limit = $selectedRestaurant->plan?->{$limitKey})
                        <div>
                            <dt>{{ str_replace('_', ' ', ucfirst($usageKey)) }}</dt>
                            <dd>{{ $selectedUsage[$usageKey] }} / {{ $limit ?? 'Unlimited' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
