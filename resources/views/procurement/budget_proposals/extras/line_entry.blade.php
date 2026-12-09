{{-- Budget-only line of a PAP: MOOE that is not procured (travel, training, representation, subsidies, ...) --}}
<div class="modal fade" id="BUDGET_LINE_MODAL" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold">
                    <i class="fas {{ $line ? 'fa-edit text-warning' : 'fa-receipt text-muted' }} me-2"></i>{{ $line ? 'Edit Budget Line' : 'Add Budget Line' }}
                    {{-- Hover only: the dialog focuses its first focusable element when it opens, which would show it --}}
                    <a role="button" class="text-muted ms-1 fs-6" data-bs-toggle="popover" data-bs-trigger="hover" data-bs-placement="bottom"
                       title="Budget-only line" data-bs-content="MOOE this PAP needs that is not procured: traveling, training, representation, subsidies and the like. It counts toward the department's budget and the Corporate Operating Budget, but never goes to the APP, PRs or RFQs."><i class="far fa-question-circle"></i></a>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="form_budget_line" autocomplete="off" novalidate>
                @csrf
                @if ($line)<input type="hidden" name="id" value="{{ $line->id }}">@endif
                <div class="modal-body p-4">
                    {{-- The department's budget left before this line, and after it as the amount is typed --}}
                    <div id="line_budget_left" class="alert py-2 px-3 small mb-3 {{ $budgetLeft === null ? 'alert-secondary' : '' }}" data-left="{{ $budgetLeft }}">
                        @if ($budgetLeft === null)<i class="fas fa-coins me-1"></i> No budget allocation set for this department yet — not checked.@endif
                    </div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted mb-1">PAP</label>
                            <select name="budget_pap_id" class="form-select form-select-sm" required>
                                @foreach ($paps as $item)
                                    <option value="{{ $item->id }}" @selected(($line->budget_pap_id ?? $pap->id) == $item->id)>{{ $item->label() }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted mb-1">Expense Class</label>
                            <select name="expense_class_id" class="form-select form-select-sm" required>
                                <option value="">Choose...</option>
                                @foreach ($expenseClasses as $class)
                                    <option value="{{ $class->id }}" data-code="{{ $class->code }}" @selected(($line->expense_class_id ?? null) == $class->id)>{{ $class->name }}{{ $class->is_active ? '' : ' [inactive]' }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted mb-1">Description <span class="fw-normal">(optional: not printed; tells the PAP's lines apart)</span></label>
                            <input type="text" name="description" class="form-control form-control-sm" maxlength="1000" value="{{ $line->description ?? '' }}" placeholder="e.g. Travel for the regional consultations">
                            <div class="invalid-feedback"></div>
                        </div>
                        {{-- Traveling Expenses: the evaluators see how much is airfare and how much TEV --}}
                        <div class="col-12 d-none" id="travel_split">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold text-muted mb-1">Airfare (PHP)</label>
                                    <input type="text" inputmode="decimal" name="airfare" class="form-control form-control-sm text-end js-money"
                                           value="{{ $line?->airfare !== null ? number_format((float) $line->airfare, 2) : '' }}" placeholder="0.00">
                                    <div class="invalid-feedback"></div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold text-muted mb-1"><abbr title="Travel expense voucher" class="text-decoration-none">TEV</abbr> (PHP)</label>
                                    <input type="text" inputmode="decimal" name="tev" class="form-control form-control-sm text-end js-money"
                                           value="{{ $line?->tev !== null ? number_format((float) $line->tev, 2) : '' }}" placeholder="0.00">
                                    <div class="invalid-feedback"></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted mb-1">Amount (PHP) <span class="fw-normal js-travel-only d-none">(airfare + TEV)</span></label>
                            <input type="text" inputmode="decimal" name="amount" class="form-control form-control-sm text-end js-money" required
                                   value="{{ $line ? number_format((float) $line->amount, 2) : '' }}" placeholder="0.00">
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted mb-1">Location <span class="fw-normal">(optional)</span></label>
                            <select name="location_id" class="form-select form-select-sm">
                                <option value="">—</option>
                                @foreach ($locations as $location)
                                    <option value="{{ $location->id }}" @selected(($line->location_id ?? null) == $location->id)>{{ $location->name }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted mb-1">Source of Funds</label>
                            <select name="fund_source_id" class="form-select form-select-sm" required>
                                @foreach ($fundSources as $fund)
                                    <option value="{{ $fund->id }}" @selected($defaultFundId == $fund->id)>{{ $fund->name }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-muted mb-1">Remarks <span class="fw-normal">(optional)</span></label>
                            <input type="text" name="remarks" class="form-control form-control-sm" maxlength="1000" value="{{ $line->remarks ?? '' }}">
                            <div class="invalid-feedback"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary px-3"><i class="fas fa-save me-1"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    (function () {
        const form = document.getElementById('form_budget_line');
        const peso = (n) => n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        form.closest('.modal').querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => bootstrap.Popover.getOrCreateInstance(el, { container: form.closest('.modal') }));
        // Money: thousands commas while typing, two decimals on leaving the field
        const amount = form.querySelector('[name="amount"]');
        const num = (el) => parseFloat(el.value.replace(/,/g, '')) || 0;
        form.querySelectorAll('.js-money').forEach((el) => {
            el.addEventListener('input', function () {
                const raw = this.value.replace(/[^0-9.]/g, '');
                const [w, d] = raw.split('.');
                this.value = (w || '').replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (d !== undefined ? '.' + d.slice(0, 2) : '');
            });
            el.addEventListener('blur', function () {
                const n = parseFloat(this.value.replace(/,/g, ''));
                if (!isNaN(n)) this.value = peso(n);
            });
        });

        // Traveling Expenses: airfare and TEV shown, the amount is their sum
        const cls = form.querySelector('[name="expense_class_id"]');
        const airfare = form.querySelector('[name="airfare"]'), tev = form.querySelector('[name="tev"]');
        const isTravel = () => cls.selectedOptions[0]?.dataset.code === 'TRV';
        const sum = () => {
            if (!isTravel()) return;
            amount.value = (airfare.value || tev.value) ? peso(Math.round((num(airfare) + num(tev)) * 100) / 100) : '';
            amount.dispatchEvent(new Event('input'));   // updates the budget left
        };
        const toggleTravel = () => {
            const on = isTravel();
            document.getElementById('travel_split').classList.toggle('d-none', !on);
            form.querySelector('.js-travel-only').classList.toggle('d-none', !on);
            amount.readOnly = on;
            airfare.disabled = tev.disabled = !on;   // not sent for other classes
            sum();
        };
        [airfare, tev].forEach((el) => el.addEventListener('input', sum));
        cls.addEventListener('change', toggleTravel);
        toggleTravel();

        // Budget left: before this line, and after it (red when it would go over)
        const box = document.getElementById('line_budget_left');
        if (box.dataset.left !== '') {
            const before = parseInt(box.dataset.left, 10) / 100;
            const show = () => {
                const after = Math.round((before - (parseFloat(amount.value.replace(/,/g, '')) || 0)) * 100) / 100;
                box.classList.toggle('alert-danger', after < 0);
                box.classList.toggle('alert-success', after >= 0);
                box.innerHTML = '<i class="fas fa-coins me-1"></i> Department budget left: <strong>₱' + peso(before) + '</strong> → after this line: <strong>'
                    + (after < 0 ? '−₱' + peso(-after) + ' (over budget; the proposal cannot be submitted)' : '₱' + peso(after)) + '</strong>';
            };
            amount.addEventListener('input', show);
            show();
        }
    })();
</script>
