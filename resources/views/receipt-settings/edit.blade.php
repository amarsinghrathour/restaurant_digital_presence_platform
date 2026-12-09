@extends('layouts.admin')

@section('page_title', 'Receipt and tax settings')
@section('page_eyebrow', 'Restaurant settings')
@section('page_description', $restaurant->name)

@section('content_body')
    <form method="post" action="{{ route('workspace.receipt-settings.update', $restaurant->slug) }}" class="receipt-settings-form" data-receipt-settings-form>
        @csrf
        @method('PUT')

        <x-admin.card title="Business details" description="These details are copied onto new order receipts. Existing orders keep the details captured when they were placed.">
            <div class="tableleaf-form-grid">
                <div>
                    <label class="form-label" for="receipt-legal-name">Registered business name</label>
                    <input class="form-control" id="receipt-legal-name" name="profile[legal_name]" maxlength="150" value="{{ old('profile.legal_name', $profile['legal_name'] ?? '') }}" autocomplete="organization">
                    @error('profile.legal_name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label" for="receipt-gstin">GSTIN</label>
                    <input class="form-control text-uppercase" id="receipt-gstin" name="profile[gstin]" maxlength="15" value="{{ old('profile.gstin', $profile['GSTIN'] ?? $profile['gstin'] ?? '') }}" autocomplete="off" spellcheck="false">
                    @error('profile.gstin')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="tableleaf-form-wide">
                    <label class="form-label" for="receipt-address">Registered supplier address</label>
                    <textarea class="form-control" id="receipt-address" name="profile[supplier_address]" rows="2" maxlength="500" autocomplete="street-address">{{ old('profile.supplier_address', $profile['supplier_address'] ?? '') }}</textarea>
                    @error('profile.supplier_address')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label" for="receipt-state-code">Supplier state code</label>
                    <input class="form-control" id="receipt-state-code" name="profile[state_code]" inputmode="numeric" maxlength="2" value="{{ old('profile.state_code', $profile['state_code'] ?? '') }}">
                    @error('profile.state_code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label" for="receipt-invoice-prefix">Invoice series prefix</label>
                    <input class="form-control" id="receipt-invoice-prefix" name="profile[invoice_prefix]" maxlength="8" value="{{ old('profile.invoice_prefix', $profile['invoice_prefix'] ?? '') }}" autocomplete="off">
                    <div class="form-text">Saved for your invoice workflow. This does not create sequential invoice numbers.</div>
                    @error('profile.invoice_prefix')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label" for="receipt-business-phone">Business phone</label>
                    <input class="form-control" id="receipt-business-phone" name="profile[business_phone]" maxlength="30" value="{{ old('profile.business_phone', $profile['business_phone'] ?? '') }}" autocomplete="tel">
                    @error('profile.business_phone')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="alert alert-info mt-3 mb-0" role="note">
                Current downloads are order/tax receipts. Statutory GST tax invoices are not issued yet because financial-year sequential invoice numbering, item HSN/SAC and place-of-supply details are not implemented.
            </div>
        </x-admin.card>

        <x-admin.card title="Tax breakdown" description="Create the tax keys and rates your restaurant uses. Tax changes apply to new orders only.">
            <div class="mb-3">
                <label class="form-label" for="receipt-tax-mode">Menu price treatment</label>
                <select class="form-select" id="receipt-tax-mode" name="tax_mode">
                    <option value="inclusive" @selected(old('tax_mode', $restaurant->receipt_tax_mode ?? 'inclusive') === 'inclusive')>Prices include these taxes</option>
                    <option value="exclusive" @selected(old('tax_mode', $restaurant->receipt_tax_mode ?? 'inclusive') === 'exclusive')>Add these taxes to menu prices</option>
                </select>
                @error('tax_mode')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>

            <div class="table-responsive">
                <table class="table align-middle" data-receipt-repeater="taxes">
                    <thead><tr><th scope="col">Tax key</th><th scope="col">Receipt label</th><th scope="col">Rate (%)</th><th scope="col">Active</th><th><span class="visually-hidden">Row actions</span></th></tr></thead>
                    <tbody data-receipt-rows>
                        @php
                            $taxRows = old('taxes', $taxes->map(fn ($tax) => ['key' => $tax->key, 'label' => $tax->label, 'rate' => number_format($tax->rate_basis_points / 100, 2, '.', ''), 'active' => $tax->active ? '1' : '0'])->all());
                            if ($taxRows === []) { $taxRows = [['key' => '', 'label' => '', 'rate' => '', 'active' => '1']]; }
                        @endphp
                        @foreach ($taxRows as $index => $tax)
                            <tr data-receipt-row>
                                <td><input class="form-control" name="taxes[{{ $index }}][key]" value="{{ $tax['key'] ?? '' }}" maxlength="40" placeholder="e.g. cgst" aria-label="Tax key"></td>
                                <td><input class="form-control" name="taxes[{{ $index }}][label]" value="{{ $tax['label'] ?? '' }}" maxlength="80" placeholder="e.g. CGST" aria-label="Tax label"></td>
                                <td><input class="form-control" name="taxes[{{ $index }}][rate]" value="{{ $tax['rate'] ?? '' }}" type="number" min="0" max="100" step="0.01" inputmode="decimal" placeholder="0.00" aria-label="Tax rate percent"></td>
                                <td><input type="hidden" name="taxes[{{ $index }}][active]" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="taxes[{{ $index }}][active]" value="1" @checked((string) ($tax['active'] ?? '0') === '1') aria-label="Enable tax"></div></td>
                                <td><button class="btn btn-sm btn-outline-danger" type="button" data-remove-row>Remove</button></td>
                            </tr>
                            @foreach (['key', 'label', 'rate', 'active'] as $taxField)
                                @error('taxes.'.$index.'.'.$taxField)<tr><td colspan="5"><span class="text-danger small">{{ $message }}</span></td></tr>@enderror
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button class="btn btn-outline-primary btn-sm" type="button" data-add-row="taxes">Add tax</button>
        </x-admin.card>

        <x-admin.card title="Extra receipt fields" description="Add the restaurant information guests should see on a receipt, such as a short thank-you note, phone number or policy. These values are captured for new orders.">
            <div class="table-responsive">
                <table class="table align-middle" data-receipt-repeater="receipt_fields">
                    <thead><tr><th scope="col">Field key</th><th scope="col">Receipt label</th><th scope="col">Value</th><th scope="col">Show</th><th><span class="visually-hidden">Row actions</span></th></tr></thead>
                    <tbody data-receipt-rows>
                        @php
                            $fieldRows = old('receipt_fields', $receiptFields->map(fn ($field) => ['key' => $field->key, 'label' => $field->label, 'value' => $field->value, 'active' => $field->active ? '1' : '0'])->all());
                            if ($fieldRows === []) { $fieldRows = [['key' => '', 'label' => '', 'value' => '', 'active' => '1']]; }
                        @endphp
                        @foreach ($fieldRows as $index => $field)
                            <tr data-receipt-row>
                                <td><input class="form-control" name="receipt_fields[{{ $index }}][key]" value="{{ $field['key'] ?? '' }}" maxlength="40" placeholder="e.g. note" aria-label="Field key"></td>
                                <td><input class="form-control" name="receipt_fields[{{ $index }}][label]" value="{{ $field['label'] ?? '' }}" maxlength="80" placeholder="e.g. Note" aria-label="Field label"></td>
                                <td><input class="form-control" name="receipt_fields[{{ $index }}][value]" value="{{ $field['value'] ?? '' }}" maxlength="255" placeholder="Thanks for visiting" aria-label="Field value"></td>
                                <td><input type="hidden" name="receipt_fields[{{ $index }}][active]" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="receipt_fields[{{ $index }}][active]" value="1" @checked((string) ($field['active'] ?? '0') === '1') aria-label="Show field on receipt"></div></td>
                                <td><button class="btn btn-sm btn-outline-danger" type="button" data-remove-row>Remove</button></td>
                            </tr>
                            @foreach (['key', 'label', 'value', 'active'] as $fieldName)
                                @error('receipt_fields.'.$index.'.'.$fieldName)<tr><td colspan="5"><span class="text-danger small">{{ $message }}</span></td></tr>@enderror
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button class="btn btn-outline-primary btn-sm" type="button" data-add-row="receipt_fields">Add receipt field</button>
        </x-admin.card>

        <div class="tableleaf-form-actions">
            <button class="btn btn-primary" type="submit">Save receipt settings</button>
        </div>
    </form>
@endsection

@push('admin_js')
    <script>
        (() => {
            const form = document.querySelector('[data-receipt-settings-form]');
            if (!form) return;
            const templates = {
                taxes: '<td><input class="form-control" data-name="key" maxlength="40" placeholder="e.g. cgst" aria-label="Tax key"></td><td><input class="form-control" data-name="label" maxlength="80" placeholder="e.g. CGST" aria-label="Tax label"></td><td><input class="form-control" data-name="rate" type="number" min="0" max="100" step="0.01" inputmode="decimal" placeholder="0.00" aria-label="Tax rate percent"></td><td><input type="hidden" data-name="active" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" data-name="active" value="1" checked aria-label="Enable tax"></div></td><td><button class="btn btn-sm btn-outline-danger" type="button" data-remove-row>Remove</button></td>',
                receipt_fields: '<td><input class="form-control" data-name="key" maxlength="40" placeholder="e.g. note" aria-label="Field key"></td><td><input class="form-control" data-name="label" maxlength="80" placeholder="e.g. Note" aria-label="Field label"></td><td><input class="form-control" data-name="value" maxlength="255" placeholder="Thanks for visiting" aria-label="Field value"></td><td><input type="hidden" data-name="active" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" data-name="active" value="1" checked aria-label="Show field on receipt"></div></td><td><button class="btn btn-sm btn-outline-danger" type="button" data-remove-row>Remove</button></td>'
            };
            const reindex = (table) => {
                table.querySelectorAll('[data-receipt-row]').forEach((row, index) => {
                    row.querySelectorAll('[data-name]').forEach((input) => {
                        input.name = `${table.dataset.receiptRepeater}[${index}][${input.dataset.name}]`;
                    });
                });
            };
            form.addEventListener('click', (event) => {
                const add = event.target.closest('[data-add-row]');
                if (add) {
                    const table = form.querySelector(`[data-receipt-repeater="${add.dataset.addRow}"]`);
                    const body = table?.querySelector('[data-receipt-rows]');
                    if (!body || body.querySelectorAll('[data-receipt-row]').length >= 20) return;
                    const row = document.createElement('tr');
                    row.dataset.receiptRow = '';
                    row.innerHTML = templates[add.dataset.addRow];
                    body.append(row);
                    reindex(table);
                }
                const remove = event.target.closest('[data-remove-row]');
                if (remove) {
                    const table = remove.closest('[data-receipt-repeater]');
                    const body = remove.closest('[data-receipt-rows]');
                    remove.closest('[data-receipt-row]')?.remove();
                    if (body && body.children.length === 0) {
                        const row = document.createElement('tr');
                        row.dataset.receiptRow = '';
                        row.innerHTML = templates[table.dataset.receiptRepeater];
                        body.append(row);
                    }
                    if (table) reindex(table);
                }
            });
        })();
    </script>
@endpush
