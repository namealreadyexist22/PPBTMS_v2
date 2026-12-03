<div class="modal fade" id="{{ $modalName }}" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">

            <div class="modal-header bg-primary py-3 border-bottom border-light">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center">
                    @if ($item)
                        <i class="fas fa-edit text-warning me-2"></i> Edit Procurement Project
                    @else
                        <i class="fas fa-plus-circle text-light me-2"></i> 
                        <label for="" class="text-light">
                        Add Procurement Project</label> 
                    @endif
                </h5>
                <button type="button" class="btn-close shadow-none bg-light" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="form_ppmp_item" autocomplete="off" novalidate enctype="multipart/form-data">
                @csrf
                @if ($item)
                    <input type="hidden" name="id" value="{{ $item->id }}">
                @endif

                <div class="modal-body p-4">

                    {{-- Budget allocation left for this PPMP, before and after this project --}}
                    <div id="budget_left" class="alert py-2 px-3 small mb-3 d-none"></div>

                    <div id="item_error_summary" class="alert alert-danger d-none py-2 px-3 small rounded mb-3 shadow-sm">
                        <i class="fas fa-exclamation-triangle me-1"></i> <span>Please correct the highlighted errors below.</span>
                    </div>

                    {{-- 1. Procurement project --}}
                    <small class="text-uppercase fw-bold text-secondary d-block mb-2" style="font-size: 0.72rem;">Procurement Project</small>
                    <div class="row g-3 mb-3">
                        @if ($catalog->isNotEmpty())
                            <div class="col-md-12">
                                <label class="form-label small fw-semibold text-muted mb-1">Standard Item <span class="fw-normal">(optional — articles the agency regularly buys, with a standard cost and TWG specs)</span></label>
                                <select name="item_id" class="form-select form-select-sm" id="standard_item">
                                    <option value="">— Not a standard item —</option>
                                    @foreach ($catalog->groupBy(fn ($c) => $c->category?->name ?? 'Uncategorized') as $categoryName => $group)
                                        <optgroup label="{{ $categoryName }}">
                                            @foreach ($group as $catalogItem)
                                                <option value="{{ $catalogItem->id }}" @selected(($item->item_id ?? null) == $catalogItem->id)>
                                                    {{ $catalogItem->code }} — {{ $catalogItem->name }}{{ $catalogItem->isStandard() ? ' (₱' . number_format((float) $catalogItem->standard_unit_cost, 2) . ' / ' . ($catalogItem->unit?->name ?? 'unit') . ')' : '' }}{{ $catalogItem->is_active ? '' : ' [inactive]' }}
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                <div class="invalid-feedback"></div>
                                <div class="alert alert-secondary small py-2 px-3 mt-2 mb-0 d-none" id="standard_item_info"></div>
                            </div>
                        @endif
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold text-muted mb-1">PAP</label>
                            <select name="ppmp_pap_id" class="form-select form-select-sm" required>
                                @foreach ($paps as $pap)
                                    <option value="{{ $pap->id }}" @selected(($item->ppmp_pap_id ?? $selectedPap) == $pap->id)>{{ $pap->label() }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted mb-1">Type of Project</label>
                            <select name="project_type" class="form-select form-select-sm" required>
                                @foreach ($projectTypes as $type)
                                    <option value="{{ $type->value }}" @selected(($item?->project_type) === $type)>{{ $type->label() }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-semibold text-muted mb-1">General Description and Objective</label>
                            <textarea name="description" class="form-control form-control-sm" rows="2" style="resize: none;" required
                                placeholder="e.g. Procurement of office supplies for the operations of the Planning Section">{{ $item->description ?? '' }}</textarea>
                            <div class="invalid-feedback"></div>
                        </div>
                        
                    </div>

                    {{-- 2. Quantity and size --}}
                    {{-- <small class="text-uppercase fw-bold text-secondary d-block mb-2" style="font-size: 0.72rem;">Quantity and Size (QTY and Specs)</small> --}}
                    <div class="row g-3 mb-3">
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold text-muted mb-1">Quantity</label>
                            <input type="number" step="0.01" min="0" name="quantity" class="form-control form-control-sm js-budget-calc" value="{{ $item?->quantity !== null ? (float) $item->quantity : '' }}">
                            <div class="invalid-feedback"></div>
                            @if ($item && $item->committedHundredths() > 0)
                                <div class="form-text text-warning">Requested by PRs: {{ \App\Support\Quantity::text($item->committedHundredths()) }}. Cannot go lower.</div>
                            @endif
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold text-muted mb-1">Unit</label>
                            <select name="unit_id" class="form-select form-select-sm">
                                <option value="">—</option>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->id }}" @selected(($item->unit_id ?? null) == $unit->id)>{{ $unit->name }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted mb-1">Unit Price (PHP)</label>
                            <input type="text" inputmode="decimal" name="unit_cost" class="form-control form-control-sm text-end js-budget-calc js-money"
                                value="{{ $item?->unit_cost !== null ? number_format((float) $item->unit_cost, 2) : '' }}" placeholder="0.00">
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-muted mb-1">
                                Estimated Budget / ABA (PHP)
                            </label>
                            <input type="text" inputmode="decimal" name="estimated_budget" class="form-control form-control-sm text-end js-money" required
                                value="{{ $item ? number_format((float) $item->estimated_budget, 2) : '' }}" placeholder="0.00">
                            <div class="invalid-feedback"></div>
                            
                            @if ($item && (float) $item->committed_amount > 0)
                                <div class="form-text text-warning">Already charged by PRs: {{ number_format((float) $item->committed_amount, 2) }}. The budget cannot go below this.</div>
                            @endif
                        </div>

                        <div class="col-md-12">
                            <div class="form-text" id="budget_formula"></div>
                        </div>
                        
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-12">
                            <label class="form-label small fw-semibold text-muted mb-1">
                                Size / brief specs <span class="fw-normal">(optional)</span>
                            </label>
                            <textarea name="quantity_size" class="form-control form-control-sm" rows="2" style="resize: none;" placeholder="e.g. 3.5&quot; HDD, SATA, 7200 RPM">{{ $item->quantity_size ?? '' }}</textarea>
                            <div class="invalid-feedback"></div>
                            {{-- Kept with the project either way; only the printed PPMP leaves it out --}}
                            <div class="form-check mt-2">
                                <input type="hidden" name="print_brief_specs" value="0">
                                <input class="form-check-input" type="checkbox" name="print_brief_specs" value="1" id="print_brief_specs" @checked($item->print_brief_specs ?? true)>
                                <label class="form-check-label small" for="print_brief_specs">Print the brief specs on the PPMP</label>
                            </div>
                            <div class="form-text">Full specifications, TOR or scope of work: attach the file below.</div>
                        </div>
                    </div>

                    {{-- 3. Procurement details --}}
                    <small class="text-uppercase fw-bold text-secondary d-block mb-2" style="font-size: 0.72rem;">Procurement Details</small>
                    <div class="row g-3 mb-3">

                        <div class="col-md-12 d-flex align-items-end flex-wrap">
                            <div class="form-check form-switch mb-1">
                                <input class="form-check-input" type="checkbox" name="pre_proc_conference" value="1" id="pre_proc_conference"
                                    @checked($item->pre_proc_conference ?? false)>
                                <label class="form-check-label small" for="pre_proc_conference">Pre-Procurement Conference required</label>
                            </div>
                            <div class="form-check form-switch mb-1 ms-4">
                                <input class="form-check-input" type="checkbox" name="is_epa" value="1" id="is_epa" @checked($item->is_epa ?? false)>
                                <label class="form-check-label small" for="is_epa" title="RA 12009 Sec. 12: may start before the budget is approved, once the Indicative APP is approved; no award until the funds are effective">Early Procurement Activity (EPA)</label>
                            </div>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label small fw-semibold text-muted mb-1">Recommended Mode of Procurement</label>
                            <select name="procurement_mode_id" class="form-select form-select-sm" required>
                                <option value="">Choose...</option>
                                @foreach ($modes as $mode)
                                    <option value="{{ $mode->id }}" @selected(($item->procurement_mode_id ?? null) == $mode->id)>{{ $mode->name }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted mb-1">Start of Procurement Activity</label>
                            <input type="month" name="proc_start" class="form-control form-control-sm" required value="{{ $item?->proc_start?->format('Y-m') ?? $ppmp->fiscal_year . '-01' }}">
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted mb-1">End of Procurement Activity</label>
                            <input type="month" name="proc_end" class="form-control form-control-sm" required value="{{ $item?->proc_end?->format('Y-m') ?? $ppmp->fiscal_year . '-01' }}">
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-muted mb-1">Expected Delivery / Implementation</label>
                            <input type="text" name="delivery_period" class="form-control form-control-sm" value="{{ $item->delivery_period ?? '' }}" placeholder="e.g. March {{ $ppmp->fiscal_year }}">
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted mb-1">Source of Funds</label>
                            <select name="fund_source_id" class="form-select form-select-sm" required>
                                @foreach ($fundSources as $fund)
                                    <option value="{{ $fund->id }}" data-group="{{ $fund->fund_group?->value }}" @selected($defaultFundId == $fund->id)>{{ $fund->name }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted mb-1">
                                Allotment Class
                                {{-- Shown when the class was suggested from the unit price: why, on hover / focus --}}
                                <a tabindex="0" role="button" class="text-warning ms-1 d-none" id="allotment_hint" data-bs-toggle="popover" data-bs-trigger="hover focus" data-bs-placement="top"
                                   title="Suggested allotment class" data-bs-content="." aria-label="Why this allotment class"><i class="fas fa-lightbulb"></i></a>
                            </label>
                            <select name="allotment_class" class="form-select form-select-sm" required>
                                @foreach ($allotments as $allotment)
                                    <option value="{{ $allotment->value }}" @selected(($item?->allotment_class ?? \App\Enums\AllotmentClass::Mooe) === $allotment)>{{ $allotment->label() }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                    </div>

                    {{-- 4. Corporate Operating Budget: Form B column (MOOE) or Form C details (CO), and where the budget is spent --}}
                    <small class="text-uppercase fw-bold text-secondary d-block mb-2" style="font-size: 0.72rem;">Budget Proposal (COB)</small>
                    <div class="row g-3 mb-3">
                        {{-- Form A: the indicator of the PAP this project counts toward; its quantity becomes that indicator's
                             physical target in the quarter the procurement activity ends --}}
                        <div class="col-md-12">
                            <label class="form-label small fw-semibold text-muted mb-1">Performance Indicator <span class="fw-normal">(Performance Contract, optional)</span></label>
                            <select name="budget_pap_indicator_id" class="form-select form-select-sm" id="indicator_select">
                                <option value="">— Not counted toward an indicator —</option>
                                @foreach ($paps as $pap)
                                    @foreach ($pap->budgetPap?->indicators ?? [] as $indicator)
                                        <option value="{{ $indicator->id }}" data-pap="{{ $pap->id }}" @selected(($item->budget_pap_indicator_id ?? null) == $indicator->id)>
                                            {{ \Illuminate\Support\Str::limit($indicator->indicator, 110) }}{{ $indicator->isMaintained() ? ' (maintained)' : '' }}
                                        </option>
                                    @endforeach
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                            <div class="form-text" id="indicator_help">Its quantity becomes the indicator's physical target in the quarter the procurement activity ends. Indicators are written on the PAP's Performance Targets page of the Budget Proposal.</div>
                        </div>
                        <div class="col-md-7" id="expense_class_group">
                            <label class="form-label small fw-semibold text-muted mb-1">Expense Class <span class="fw-normal">(Details of MOOE column)</span></label>
                            <select name="expense_class_id" class="form-select form-select-sm">
                                <option value="">— Not set —</option>
                                @foreach ($expenseClasses as $class)
                                    <option value="{{ $class->id }}" data-code="{{ $class->code }}" @selected(($item->expense_class_id ?? null) == $class->id)>{{ $class->name }}{{ $class->is_active ? '' : ' [inactive]' }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold text-muted mb-1">Location <span class="fw-normal">(optional)</span></label>
                            <select name="location_id" class="form-select form-select-sm">
                                <option value="">—</option>
                                @foreach ($locations as $location)
                                    <option value="{{ $location->id }}" @selected(($item->location_id ?? null) == $location->id)>{{ $location->name }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-5 co-only">
                            <label class="form-label small fw-semibold text-muted mb-1">Deployment <span class="fw-normal">(Details of CO)</span></label>
                            <input type="text" name="deployment" class="form-control form-control-sm" maxlength="500" value="{{ $item->deployment ?? '' }}" placeholder="e.g. Bacolod: AFD, RD, RDE">
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-7 co-only">
                            <label class="form-label small fw-semibold text-muted mb-1">Justification <span class="fw-normal">(Details of CO)</span></label>
                            <textarea name="justification" class="form-control form-control-sm" rows="1" style="resize: vertical;" placeholder="e.g. Replacement of units more than 5 years old">{{ $item->justification ?? '' }}</textarea>
                            <div class="invalid-feedback"></div>
                        </div>
                    </div>

                    {{-- <div class="small text-muted mb-3"><i class="fas fa-clipboard-check me-1"></i>The Market Scoping Checklist is filled in from the project's <i class="fas fa-ellipsis-h"></i> menu in the table, after saving.</div> --}}

                    {{-- 6. Attachments (market survey, specifications, ...) --}}
                    <small class="text-uppercase fw-bold text-secondary d-block mb-2" style="font-size: 0.72rem;"><i class="fas fa-paperclip me-1"></i> Attached Supporting Documents</small>
                    @if ($item && $item->attachments->isNotEmpty())
                        <ul class="list-group list-group-flush small mb-2 border rounded" id="attachment_list">
                            @foreach ($item->attachments as $attachment)
                                <li class="list-group-item d-flex align-items-center gap-2 py-1">
                                    <i class="fas {{ str_contains((string) $attachment->mime_type, 'pdf') ? 'fa-file-pdf text-danger' : 'fa-file text-muted' }}"></i>
                                    <a href="{{ route('procurement.ppmp.attachments.show', [$ppmp, $attachment]) }}" target="_blank">{{ $attachment->original_name }}</a>
                                    <span class="badge bg-light text-dark border">{{ $attachment->kindLabel() }}</span>
                                    <span class="text-muted">{{ $attachment->sizeLabel() }}</span>
                                    <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-auto btn-delete-attachment" data-id="{{ $attachment->id }}" title="Remove"><i class="fas fa-times"></i></button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($item?->supporting_documents)
                        <div class="small text-muted mb-2"><i class="fas fa-sticky-note me-1"></i>Earlier note: {{ $item->supporting_documents }}</div>
                    @endif
                    <div id="new_attachments"></div>
                    <button type="button" class="btn btn-sm btn-outline-secondary mb-1" id="btn_add_attachment"><i class="fas fa-plus me-1"></i> Attach a file</button>
                    <div class="form-text mb-3">PDF up to {{ config('market_scoping.max_file_kb') / 1024 }} MB each. Files are saved with the project.</div>

                    {{-- 7. Remarks --}}
                    <div class="mb-1">
                        <label class="form-label small fw-semibold text-muted mb-1">Remarks</label>
                        <textarea name="remarks" class="form-control form-control-sm" rows="2" style="resize: none;">{{ $item->remarks ?? '' }}</textarea>
                        <div class="invalid-feedback"></div>
                    </div>
                </div>

                <div class="modal-footer bg-light border-top border-light py-2">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btn_save_item" class="btn btn-sm btn-primary px-3">
                        <i class="fas fa-save me-1"></i> Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    (function () {
        const form = document.getElementById('form_ppmp_item');
        const qty = form.querySelector('[name="quantity"]');
        const price = form.querySelector('[name="unit_cost"]');
        const budget = form.querySelector('[name="estimated_budget"]');
        const formula = document.getElementById('budget_formula');
        const peso = (n) => n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const toNumber = (value) => parseFloat(String(value).replace(/,/g, ''));

        // Money fields: add thousands commas while typing (1234567.5 -> 1,234,567.5), keep the cursor in place
        function formatMoney(el) {
            const caret = el.selectionStart;
            const digitsBeforeCaret = el.value.slice(0, caret).replace(/[^0-9.]/g, '').length;

            let raw = el.value.replace(/[^0-9.]/g, '');
            const dot = raw.indexOf('.');
            if (dot !== -1) {
                raw = raw.slice(0, dot + 1) + raw.slice(dot + 1).replace(/\./g, '').slice(0, 2);   // one dot, 2 decimals
            }
            const [whole, decimals] = raw.split('.');
            const grouped = (whole || '').replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            el.value = grouped + (decimals !== undefined ? '.' + decimals : '');

            let pos = 0, seen = 0;
            while (pos < el.value.length && seen < digitsBeforeCaret) {
                if (/[0-9.]/.test(el.value[pos])) seen++;
                pos++;
            }
            el.setSelectionRange(pos, pos);
        }

        form.querySelectorAll('.js-money').forEach(function (el) {
            el.addEventListener('input', function () { if (!el.readOnly) formatMoney(el); });
            el.addEventListener('blur', function () {   // 1,234 -> 1,234.00
                if (el.value !== '' && !isNaN(toNumber(el.value))) el.value = peso(toNumber(el.value));
            });
        });

        // Computed budget: read-only, skipped by Tab, and not focusable or selectable by clicking
        function lockBudget(locked) {
            budget.readOnly = locked;
            budget.tabIndex = locked ? -1 : 0;
            budget.classList.toggle('bg-light', locked);
            budget.style.userSelect = locked ? 'none' : '';
            budget.style.pointerEvents = locked ? 'none' : '';
            if (locked && document.activeElement === budget) budget.blur();
        }

        // Estimated budget = quantity x unit price (locked while both are filled; type it for lot budgets)
        function recalc() {
            const q = parseFloat(qty.value);
            const p = toNumber(price.value);

            if (!isNaN(q) && !isNaN(p) && price.value !== '') {
                const total = Math.round(q * Math.round(p * 100)) / 100;
                budget.value = peso(total);
                lockBudget(true);
                formula.textContent = '= ' + q.toLocaleString('en-PH') + ' × ₱' + peso(p) + ' = ₱' + peso(total);
            } else {
                lockBudget(false);
                formula.textContent = 'Enter quantity and unit price to compute, or type the budget (e.g. for a lot).';
            }
        }

        // Allotment class suggested from the unit price (capitalization threshold), when the price changes;
        // the user can still pick another class
        const threshold = {{ (float) config('procurement.capitalization_threshold') }};
        const allotment = form.querySelector('[name="allotment_class"]');
        const typeSelect = form.querySelector('[name="project_type"]');
        // The why, as a popover on the lightbulb by the label (kept in the modal; hidden when nothing was suggested)
        const allotmentHint = document.getElementById('allotment_hint');
        const hintPopover = bootstrap.Popover.getOrCreateInstance(allotmentHint, { container: form.closest('.modal') || 'body' });
        let suggested = null;   // the class suggested, while it stands
        function showHint(cls, text) {
            hintPopover.hide();
            suggested = cls;
            allotmentHint.classList.toggle('d-none', !cls);
            if (cls) hintPopover.setContent({ '.popover-header': 'Suggested allotment class', '.popover-body': text });   // both: setContent replaces the title too
        }
        function suggestAllotment() {
            const p = toNumber(price.value);
            if (typeSelect.value !== 'goods' || isNaN(p) || p <= 0) { showHint(null); return; }
            if (p >= threshold && allotment.value !== 'co') {
                allotment.value = 'co';
                showHint('co', 'Suggested: Capital Outlay (unit price ₱' + peso(threshold) + ' or more). Change it if this does not apply.');
            } else if (p < threshold && allotment.value === 'co') {
                allotment.value = 'semi';
                showHint('semi', 'Suggested: Semi-Expendable (unit price below ₱' + peso(threshold) + '); choose MOOE for consumables.');
            } else if ((suggested === 'co') !== (p >= threshold)) {
                showHint(null);   // the price crossed back: the earlier suggestion no longer applies
            }
        }
        price.addEventListener('input', suggestAllotment);
        typeSelect.addEventListener('change', suggestAllotment);
        allotment.addEventListener('change', () => showHint(null));   // chosen by the user

        // COB fields follow the allotment class: MOOE / semi-expendable have an expense class (Form B column),
        // CO has deployment and justification (Form C). Semi-expendable starts on Semi-Expendable Expenses.
        const expenseSelect = form.querySelector('[name="expense_class_id"]');
        const semiOption = expenseSelect.querySelector('option[data-code="{{ \App\Models\Procurement\ExpenseClass::SEMI_EXPENDABLE }}"]');
        let lastClass = allotment.value;
        function syncCobFields() {
            const co = allotment.value === 'co';
            document.getElementById('expense_class_group').classList.toggle('d-none', co);
            form.querySelectorAll('.co-only').forEach((el) => el.classList.toggle('d-none', !co));
            if (allotment.value === 'semi' && lastClass !== 'semi' && semiOption) expenseSelect.value = semiOption.value;
            if (allotment.value === 'mooe' && lastClass === 'semi' && semiOption && expenseSelect.value === semiOption.value) expenseSelect.value = '';
            lastClass = allotment.value;
        }
        // set by suggestAllotment too (no change event then), so also re-check after price / type input
        allotment.addEventListener('change', syncCobFields);
        price.addEventListener('input', syncCobFields);
        typeSelect.addEventListener('change', syncCobFields);

        // Performance indicators: only the chosen PAP's; one of another PAP is cleared
        const papSelect = form.querySelector('[name="ppmp_pap_id"]');
        const indicatorSelect = document.getElementById('indicator_select');
        function syncIndicators() {
            let any = false;
            indicatorSelect.querySelectorAll('option[data-pap]').forEach((opt) => {
                const mine = opt.dataset.pap === papSelect.value;
                opt.hidden = !mine;
                opt.disabled = !mine;
                any = any || mine;
            });
            if (indicatorSelect.selectedOptions[0]?.disabled) indicatorSelect.value = '';
            indicatorSelect.disabled = !any;
            indicatorSelect.options[0].textContent = any ? '— Not counted toward an indicator —' : '— This PAP has no performance indicators yet —';
        }
        papSelect.addEventListener('change', syncIndicators);
        syncIndicators();

        // Budget left for this PPMP per fund (COB / SIDA), from the tightest allocation above the office
        const budgetBase = @json($budgetBase);
        const fundSelect = form.querySelector('[name="fund_source_id"]');
        const fundLabels = @json(collect(\App\Enums\FundGroup::cases())->mapWithKeys(fn ($f) => [$f->value => $f->label()]));
        const leftBox = document.getElementById('budget_left');

        function showBudgetLeft() {
            const group = fundSelect.selectedOptions[0]?.dataset.group || '';
            if (!group) { leftBox.classList.add('d-none'); return; }

            const label = fundLabels[group] || group;
            leftBox.classList.remove('d-none', 'alert-success', 'alert-danger', 'alert-secondary');

            if (!budgetBase[group]) {
                leftBox.classList.add('alert-secondary');
                leftBox.innerHTML = '<i class="fas fa-coins me-1"></i> No ' + label + ' budget allocation set for this office yet — not checked.';
                return;
            }

            const before = budgetBase[group].left / 100;
            const amount = toNumber(budget.value) || 0;
            const after = Math.round((before - amount) * 100) / 100;

            leftBox.classList.add(after < 0 ? 'alert-danger' : 'alert-success');
            leftBox.innerHTML = '<i class="fas fa-coins me-1"></i> ' + label + ' budget left for this PPMP (' + budgetBase[group].office + '): <strong>₱' + peso(before) + '</strong>'
                + ' → after this project: <strong>' + (after < 0 ? '−₱' + peso(-after) + ' (over budget; the PPMP cannot be submitted)' : '₱' + peso(after)) + '</strong>';
        }

        // Standard item: unit, unit price, specs and type come from the catalog (set by the TWG) and are locked
        const standardItems = @json($standardItems);
        const standardSelect = document.getElementById('standard_item');
        const lockable = ['unit_id', 'unit_cost', 'quantity_size', 'project_type'].map((n) => form.querySelector('[name="' + n + '"]'));
        function applyStandardItem(fromUser) {
            const info = document.getElementById('standard_item_info');
            const s = standardSelect ? standardItems[standardSelect.value] : null;
            const locked = !!(s && s.cost !== null);
            lockable.forEach((el) => {
                if (!el) return;
                el.classList.toggle('bg-light', locked);
                el.tagName === 'SELECT' ? el.style.pointerEvents = locked ? 'none' : '' : el.readOnly = locked;
                el.tabIndex = locked ? -1 : 0;
            });
            if (!s) { info?.classList.add('d-none'); recalc(); return; }
            if (locked) {
                form.querySelector('[name="unit_id"]').value = s.unit_id;
                form.querySelector('[name="unit_cost"]').value = peso(s.cost);
                form.querySelector('[name="quantity_size"]').value = s.specs || '';
                if (s.type) form.querySelector('[name="project_type"]').value = s.type;
            }
            const desc = form.querySelector('[name="description"]');
            if (fromUser && !desc.value.trim()) desc.value = 'Procurement of ' + s.name;
            if (fromUser && locked) suggestAllotment();
            // The category's expense class, for a project not yet classed
            if (fromUser && s.expense && !expenseSelect.value && allotment.value === 'mooe') expenseSelect.value = s.expense;
            syncCobFields();
            info.classList.remove('d-none');
            info.innerHTML = locked
                ? '<i class="fas fa-lock me-1"></i> Standard item: <strong>₱' + peso(s.cost) + ' per ' + (s.unit || 'unit') + '</strong>; unit, price and specifications are set by the TWG' + (s.twg ? ' (' + s.twg + ')' : '') + '. Enter the quantity.'
                : '<i class="fas fa-info-circle me-1"></i> Catalog item without a standard cost: enter the unit price.';
            recalc();
            showBudgetLeft();
        }
        standardSelect?.addEventListener('change', () => applyStandardItem(true));

        // Attach a file: one row per file, with its kind
        const kinds = @json(config('market_scoping.attachment_kinds'));
        document.getElementById('btn_add_attachment').addEventListener('click', function () {
            const row = document.createElement('div');
            row.className = 'd-flex gap-2 mb-2 align-items-center';
            row.innerHTML = '<select name="attachment_kinds[]" class="form-select form-select-sm" style="max-width: 260px;">'
                + Object.entries(kinds).map(([value, label]) => '<option value="' + value + '">' + label + '</option>').join('')
                + '</select><input type="file" name="attachments[]" class="form-control form-control-sm" accept="{{ collect(config('market_scoping.allowed_types'))->map(fn ($t) => '.' . $t)->join(',') }}">'
                + '<button type="button" class="btn btn-sm btn-link text-danger p-0" title="Remove"><i class="fas fa-times"></i></button>';
            row.querySelector('button').addEventListener('click', () => row.remove());
            document.getElementById('new_attachments').appendChild(row);
            row.querySelector('input[type=file]').click();
        });

        form.querySelectorAll('.js-budget-calc').forEach((el) => el.addEventListener('input', recalc));
        form.querySelectorAll('.js-budget-calc, [name="estimated_budget"]').forEach((el) => el.addEventListener('input', showBudgetLeft));
        fundSelect.addEventListener('change', showBudgetLeft);
        recalc();
        showBudgetLeft();
        applyStandardItem(false);
        syncCobFields();
    })();
</script>
