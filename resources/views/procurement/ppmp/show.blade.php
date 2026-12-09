@extends('BackEnd.layouts.master')

@section('content')
@php
    $statusColors = ['draft' => 'secondary', 'submitted' => 'primary', 'returned' => 'warning',
                     'approved' => 'success', 'superseded' => 'dark'];
    $budgetOver = $budgetRows->where('over', true)->isNotEmpty();
    $pesoC = fn ($c) => number_format($c / 100, 2);
@endphp

<div class="mb-3">
    <a href="{{ route('procurement.ppmp.index') }}" class="text-decoration-none small text-muted">
        <i class="fas fa-arrow-left me-1"></i> Back to PPMP List
    </a>
</div>

{{-- Redrawn in place after adding / editing / removing PAPs and projects (no full reload) --}}
<div id="ppmp_view">
{{-- One card: header, the PAPs and projects, then the budget allocation --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 12px; overflow: hidden;">
{{-- Header --}}
<div>
    <div class="card-body p-4">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
                <div class="small text-muted text-uppercase fw-semibold" style="letter-spacing: .5px;">Project Procurement Management Plan</div>
                <h4 class="fw-bold mb-1">
                    {{ $ppmp->ppmp_no }}
                    <span class="badge bg-{{ $statusColors[$ppmp->status->value] ?? 'secondary' }} align-middle ms-1" style="font-size: .7rem;">{{ $ppmp->status->label() }}</span>
                    <span class="badge {{ $ppmp->type === \App\Enums\PpmpType::Indicative ? 'bg-info text-dark' : 'bg-light text-dark border' }} align-middle" style="font-size: .7rem;">{{ $ppmp->type->label() }}</span>
                </h4>
                <div class="text-muted small">{{ $ppmp->office->label() }} · {{ $ppmp->region->label() }}</div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('procurement.ppmp.print', $ppmp) }}" target="_blank" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-print me-1"></i> Print
                </a>
                @if ($ppmp->items->isNotEmpty())
                    <a href="{{ route('procurement.ppmp.market-scoping', $ppmp) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Every project's Market Scoping Checklist, one per page">
                        <i class="fas fa-clipboard-check me-1"></i> Print Checklists
                    </a>
                @endif
                @if ($canSetSignatories)
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#PPMP_SIGNATORIES_MODAL" title="Prepared by / Submitted by printed on the PPMP">
                        <i class="fas fa-signature me-1"></i> Signatories
                    </button>
                @endif
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#PPMP_HISTORY_MODAL">
                    <i class="fas fa-history me-1"></i> History <span class="badge bg-secondary ms-1">{{ $ppmp->signatories->count() }}</span>
                </button>
                @if ($canEdit)
                    @php $amendClosed = $ppmp->amended_from_id && ! $amendmentPeriod; @endphp
                    <button class="btn btn-sm btn-primary" id="btn_submit" @disabled($budgetOver || $amendClosed)
                            title="{{ $budgetOver ? 'Over budget allocation' : ($amendClosed ? 'The amendment period is closed' : ($ppmp->amended_from_id ? 'Submit by ' . $amendmentPeriod->closes_on->format('M d, Y') . ' (' . $amendmentPeriod->name . ')' : '')) }}"><i class="fas fa-paper-plane me-1"></i> Submit for Approval</button>
                @endif
                @if ($canReturn)
                    @if (auth()->user()->canAccessPermission('menu.division-ppmp'))
                        <a href="{{ route('procurement.division-ppmp.index', ['fy' => $ppmp->fiscal_year]) }}" class="btn btn-sm btn-success"><i class="fas fa-check me-1"></i> Approve in Division PPMP</a>
                    @endif
                    <button class="btn btn-sm btn-warning" id="btn_return"><i class="fas fa-undo me-1"></i> Return</button>
                @endif
                @if ($canAmend && $amendmentPeriod)
                    <button class="btn btn-sm btn-outline-primary" id="btn_amend" title="{{ $amendmentPeriod->name }}: {{ $amendmentPeriod->range() }}"><i class="fas fa-code-branch me-1"></i> Amend</button>
                @elseif ($canAmend)
                    {{-- Approved, but no amendment period is open now --}}
                    <span class="d-inline-block" tabindex="0" title="Amendments are closed. The budget officer opens an amendment period."><button class="btn btn-sm btn-outline-secondary" disabled><i class="fas fa-lock me-1"></i> Amend</button></span>
                @endif
                @if ($canDelete)
                    <button class="btn btn-sm btn-outline-danger" id="btn_delete_ppmp"><i class="fas fa-trash-alt me-1"></i> Delete</button>
                @endif
            </div>
        </div>

        <hr class="my-3">

        <div class="row g-3 small">
            <div class="col-6 col-md-2">
                <div class="text-muted">Fiscal Year</div>
                <div class="fw-semibold">{{ $ppmp->fiscal_year }}</div>
            </div>
            <div class="col-6 col-md-2">
                <div class="text-muted">Included in</div>
                <div class="fw-semibold">
                    @forelse ($ppmp->divisionPpmps as $divisionPpmp)
                        <a href="{{ route('procurement.division-ppmp.show', $divisionPpmp) }}" class="badge {{ $divisionPpmp->isCurrent() ? 'bg-success' : 'bg-light text-dark border' }} text-decoration-none">PPMP No. {{ $divisionPpmp->ppmp_number }}</a>
                    @empty
                        <span class="text-muted fw-normal">Not yet approved</span>
                    @endforelse
                </div>
            </div>
            <div class="col-6 col-md-2">
                <div class="text-muted">Version</div>
                <div class="fw-semibold">
                    @foreach ($versions as $version)
                        @if ($version->uuid === $ppmp->uuid)
                            <span class="badge bg-dark">{{ str_pad($version->version, 2, '0', STR_PAD_LEFT) }}</span>
                        @else
                            <a href="{{ route('procurement.ppmp.show', $version->uuid) }}" class="badge bg-light text-dark border text-decoration-none"
                               title="{{ $version->ppmp_no }} ({{ $version->status->label() }})">{{ str_pad($version->version, 2, '0', STR_PAD_LEFT) }}</a>
                        @endif
                    @endforeach
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Division / Approving Head</div>
                <div class="fw-semibold">{{ $approver?->fullname ?? 'Not set — set the head in Offices' }}</div>
                @if ($division && $division->id !== $ppmp->office_id)<div class="text-muted">{{ $division->shortName() }}</div>@endif
            </div>
            <div class="col-12 col-md-3 text-md-end">
                <div class="text-muted">Total Estimated Budget</div>
                <div class="fw-bold fs-5">₱ {{ number_format((float) $ppmp->total_budget, 2) }}</div>
            </div>
        </div>

        @if ($budgetOver && $canEdit)
            <div class="alert alert-danger small mt-3 mb-0">
                <i class="fas fa-exclamation-triangle me-1"></i>
                @foreach ($budgetRows->where('over', true)->where('wrong_fund', true) as $row)
                    <strong>No {{ $row['fund']->label() }} budget.</strong> {{ $row['department']->shortName() }} is budgeted under {{ $row['department']->budget_fund?->label() }};
                    change the source of funds of its {{ $row['fund']->label() }} projects.
                @endforeach
                @if ($budgetRows->where('over', true)->where('wrong_fund', false)->isNotEmpty())
                    <strong>Over budget.</strong> This PPMP goes over its department's budget, so it cannot be submitted.
                    <a href="#budget_card" class="alert-link">See the budget summary</a> and lower the estimated budgets.
                @endif
            </div>
        @endif
        @php $noScoping = $ppmp->paps->flatMap->items->reject->marketScopingComplete()->count(); @endphp
        @if ($canEdit && $noScoping)
            <div class="alert alert-info small mt-3 mb-0">
                <i class="fas fa-clipboard-check me-1"></i>
                {{ $noScoping }} {{ \Illuminate\Support\Str::plural('project', $noScoping) }} still {{ $noScoping === 1 ? 'needs' : 'need' }} the Market Scoping Checklist (RA 12009 Sec. 10). Open a project and fill in its checklist; attach the market survey there too.
            </div>
        @endif
        @if ($ppmp->status === \App\Enums\PpmpStatus::Superseded)
            <div class="alert alert-secondary small mt-3 mb-0">
                <i class="fas fa-info-circle me-1"></i> This version was replaced by a newer approved amendment.
            </div>
        @endif
    </div>
</div>

{{-- Procurement projects, grouped by PAP --}}
@php $colspan = 11; $n = 0; @endphp
<div class="border-top">
    <div class="card-header bg-white pt-3 pb-2 px-4 d-flex flex-wrap align-items-center gap-2" style="border-bottom: 1px solid #f1f5f9;">
        <h6 class="m-0 fw-bold"><i class="fas fa-list text-muted me-2"></i>PAPs and Procurement Projects ({{ $ppmp->paps->count() }} PAP, {{ $ppmp->items->count() }} projects)</h6>
        @if ($canEdit)
            <button class="btn btn-sm btn-outline-secondary ms-auto" id="btn_rebudget" title="Projects of FY {{ $ppmp->fiscal_year - 1 }} not awarded"><i class="fas fa-redo me-1"></i> Rebudget from FY {{ $ppmp->fiscal_year - 1 }}</button>
            <button class="btn btn-sm btn-success" id="btn_add_pap"><i class="fas fa-folder-plus me-1"></i> Add PAP</button>
        @endif
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr class="text-nowrap">
                        <th class="ps-4">#</th>
                        <th style="min-width: 240px;">Procurement Project</th>
                        <th>Type</th>
                        <th>Qty &amp; Specs</th>
                        <th>Mode</th>
                        <th class="text-center" title="Pre-Procurement Conference">Pre-Proc</th>
                        <th title="Start and end of procurement activity">Proc. Period</th>
                        <th>Delivery</th>
                        <th title="Source of Funds">Funds</th>
                        <th class="text-end">Estimated Budget</th>
                        <th class="pe-3" style="width: 44px;"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ppmp->paps as $pap)
                        <tr class="table-secondary">
                            <td colspan="{{ $colspan - 2 }}" class="ps-4 fw-bold">
                                PAP CODE: {{ $pap->code ?? '(no code yet)' }} - {{ $pap->title }}
                                @if ($canEdit)
                                    <button class="btn btn-sm btn-link p-0 ms-2 btn-add-item" data-pap="{{ $pap->id }}" title="Add a project under this PAP"><i class="fas fa-plus-circle"></i> Add Project</button>
                                    <button class="btn btn-sm btn-link p-0 ms-1 text-danger btn-delete-pap" data-id="{{ $pap->id }}" title="Remove this PAP from the PPMP"><i class="fas fa-trash-alt"></i></button>
                                @endif
                            </td>
                            <td class="text-end fw-bold text-nowrap">{{ number_format($pap->items->sum(fn ($i) => (float) $i->estimated_budget), 2) }}</td>
                            <td></td>
                        </tr>
                        {{-- Projects grouped by allotment class within the PAP: CO, Semi-Expendable, MOOE --}}
                        @php
                            $classOrder = ['co' => 0, 'semi' => 1, 'mooe' => 2];
                            $classGroups = $pap->items
                                ->sortBy(fn ($i) => [$classOrder[$i->allotment_class?->value] ?? 9, $i->sort_order, $i->id])
                                ->groupBy(fn ($i) => $i->allotment_class?->value ?? '');
                        @endphp
                        @forelse ($classGroups as $classKey => $classItems)
                            @php $class = \App\Enums\AllotmentClass::tryFrom($classKey); @endphp
                            <tr class="ppmp-class-row">
                                <td colspan="{{ $colspan - 2 }}" class="ps-4 py-1 text-uppercase fw-semibold text-muted" style="font-size: .7rem; letter-spacing: .4px; background: #f8fafc;">
                                    <span class="badge {{ match ($class) { \App\Enums\AllotmentClass::Co => 'bg-warning-subtle text-warning-emphasis', \App\Enums\AllotmentClass::Semi => 'bg-info-subtle text-info-emphasis', default => 'bg-light text-dark' } }} border me-1">{{ $class?->short() ?? '—' }}</span>
                                    {{ $class?->label() ?? 'No allotment class' }} · {{ $classItems->count() }} {{ \Illuminate\Support\Str::plural('project', $classItems->count()) }}
                                </td>
                                <td class="text-end text-nowrap py-1 fw-semibold text-muted" style="background: #f8fafc;">{{ number_format($classItems->sum(fn ($i) => (float) $i->estimated_budget), 2) }}</td>
                                <td style="background: #f8fafc;"></td>
                            </tr>
                            {{-- Within it, by expense class (Details of MOOE column order) with subtotals, then location. CO has none. --}}
                            @php
                                $expenseGroups = $classItems
                                    ->sortBy(fn ($i) => [$i->expenseClass?->sort_order ?? PHP_INT_MAX, $i->location?->name ?? 'zzz', $i->sort_order, $i->id])
                                    ->groupBy(fn ($i) => $i->expense_class_id ?? 0);
                                // Semi-expendable projects are normally all one class, already named by the row above
                                $showExpenseRows = $class === \App\Enums\AllotmentClass::Mooe || $expenseGroups->count() > 1;
                            @endphp
                            @foreach ($expenseGroups as $expenseItems)
                            @if ($showExpenseRows)
                                <tr class="ppmp-class-row">
                                    <td colspan="{{ $colspan - 2 }}" class="py-1 fw-semibold text-muted" style="padding-left: 2.5rem;">{{ $expenseItems->first()->expenseClass?->name ?? 'No expense class' }}</td>
                                    <td class="text-end text-nowrap py-1 fw-semibold text-muted">{{ number_format($expenseItems->sum(fn ($i) => (float) $i->estimated_budget), 2) }}</td>
                                    <td></td>
                                </tr>
                            @endif
                            @foreach ($expenseItems as $item)
                            <tr>
                                <td class="ps-4 text-muted">{{ ++$n }}</td>
                                <td>
                                    {{ $item->description }}
                                    {{-- Status icons: hover for what each one is --}}
                                    @php $msComplete = $item->marketScopingComplete(); @endphp
                                    <div class="mt-1 d-flex flex-wrap gap-1 align-items-center ppmp-chips">
                                        @if ($item->rebudgeted_from_year)<span class="badge bg-secondary-subtle text-secondary-emphasis border" data-bs-toggle="tooltip" title="Not awarded in FY {{ $item->rebudgeted_from_year }}; charged to the FY {{ $ppmp->fiscal_year }} budget">Rebudgeted from FY {{ $item->rebudgeted_from_year }}</span>@endif
                                        @if ($item->is_epa)<span class="badge bg-info text-dark" data-bs-toggle="tooltip" title="Early Procurement Activity (RA 12009 Sec. 12): no award until the funds are effective">EPA</span>@endif
                                        @if ($item->item_id)
                                            {{-- Standard item: click for its TWG specifications (as on this project) --}}
                                            @php
                                                $std = $item->item;
                                                $stdInfo = collect([
                                                    $std?->isStandard() ? '₱' . number_format((float) $std->standard_unit_cost, 2) . ' per ' . ($std->unit?->name ?? $item->unit?->name ?? 'unit') : null,
                                                    trim(($std?->twg_reference ?? '') . ($std?->twg_approved_at ? ' · ' . $std->twg_approved_at->format('M d, Y') : ''), ' ·') ?: null,
                                                ])->filter()->implode(' · ');
                                            @endphp
                                            <a href="#" class="badge bg-light text-dark border text-decoration-none btn-standard-specs"
                                               data-title="{{ $std ? $std->code . ' — ' . $std->name : $item->description }}" data-info="{{ $stdInfo }}"
                                               data-html="{{ filled($item->specifications ?: $std?->specifications) ? view('procurement.partials.specs', ['text' => $item->specifications ?: $std?->specifications])->render() : '' }}"
                                               data-bs-toggle="tooltip" title="Standard item: click to view its TWG specifications"><i class="fas fa-tag"></i></a>
                                        @endif
                                        <a href="#" class="badge text-decoration-none btn-market-scoping {{ $msComplete ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' }}"
                                           data-url="{{ route('procurement.ppmp.items.market-scoping.entry', [$ppmp, $item]) }}"
                                           data-bs-toggle="tooltip" title="Market Scoping Checklist: {{ $msComplete ? 'complete' : 'not complete' }}"><i class="fas fa-clipboard-check"></i></a>
                                        @if ($item->quantity !== null)
                                            <a href="#" class="badge bg-light text-dark border text-decoration-none btn-distribution" data-url="{{ route('procurement.ppmp.items.distribution', [$ppmp, $item]) }}"
                                               data-bs-toggle="tooltip" title="Distribution: {{ $item->distributions->isNotEmpty() ? $item->distributions->count() . ' ' . \Illuminate\Support\Str::plural('office', $item->distributions->count()) : 'not set' }}">
                                                <i class="fas fa-people-carry"></i>@if ($item->distributions->isNotEmpty()) {{ $item->distributions->count() }}@endif
                                            </a>
                                        @endif
                                        @if ($item->attachments->isNotEmpty())
                                            <span class="dropdown">
                                                <a href="#" class="badge bg-light text-dark border text-decoration-none" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}'
                                                   title="Attachments: {{ $item->attachments->pluck('original_name')->join(', ') }}"><i class="fas fa-paperclip"></i> {{ $item->attachments->count() }}</a>
                                                <ul class="dropdown-menu shadow small">
                                                    @foreach ($item->attachments as $attachment)
                                                        <li><a class="dropdown-item" href="{{ route('procurement.ppmp.attachments.show', [$ppmp, $attachment]) }}" target="_blank">
                                                            <i class="fas fa-file me-1 text-muted"></i>{{ \Illuminate\Support\Str::limit($attachment->original_name, 40) }} <span class="text-muted">· {{ $attachment->kindLabel() }}</span></a></li>
                                                    @endforeach
                                                </ul>
                                            </span>
                                        @endif
                                        @if ($item->supporting_documents)<span class="badge bg-light text-muted border" data-bs-toggle="tooltip" title="{{ $item->supporting_documents }}"><i class="fas fa-sticky-note"></i></span>@endif
                                        @if ($item->remarks)<span class="badge bg-light text-muted border" data-bs-toggle="tooltip" title="Remarks: {{ $item->remarks }}"><i class="fas fa-comment-alt"></i></span>@endif
                                    </div>
                                </td>
                                <td class="text-nowrap" title="{{ $item->project_type->label() }}">{{ ucfirst(\Illuminate\Support\Str::before($item->project_type->label(), ' ')) }}</td>
                                <td style="min-width: 120px;">
                                    @if ($item->quantity !== null)
                                        <span class="text-nowrap">QTY: {{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }} {{ $item->unit?->name }}</span>
                                        @if ($item->unit_cost !== null)<span class="text-nowrap text-muted">@ ₱{{ number_format((float) $item->unit_cost, 2) }}</span>@endif
                                    @endif
                                    @if ($item->quantity_size)<div class="text-muted" style="white-space: pre-line;">{{ $item->quantity_size }}@unless ($item->print_brief_specs) <span class="badge bg-light text-muted border fw-normal" title="Left out of the printed PPMP">not printed</span>@endunless</div>@endif
                                </td>
                                @php $bacMode = $item->appMode(); @endphp
                                @if ($bacMode && $bacMode->id !== $item->procurement_mode_id)
                                    {{-- The BAC set another mode in the approved APP; it applies to PRs and RFQs --}}
                                    <td class="text-nowrap">
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" data-bs-toggle="tooltip"
                                              title="Set by the BAC in the APP: {{ $bacMode->name }} (PPMP: {{ $item->procurementMode->name }})">{{ $bacMode->code }}</span>
                                        <div class="text-muted text-decoration-line-through small">{{ $item->procurementMode->code }}</div>
                                    </td>
                                @else
                                    <td class="text-nowrap" title="{{ $item->procurementMode->name }}">{{ $item->procurementMode->code }}</td>
                                @endif
                                <td class="text-center">{!! $item->pre_proc_conference ? '<i class="fas fa-check text-success"></i>' : '—' !!}</td>
                                <td class="text-nowrap">
                                    @if ($item->proc_start->year === $item->proc_end->year)
                                        {{ $item->proc_start->format('M') }}{{ $item->proc_start->month !== $item->proc_end->month ? '–' . $item->proc_end->format('M') : '' }} {{ $item->proc_end->format('Y') }}
                                    @else
                                        {{ $item->proc_start->format('M Y') }}–{{ $item->proc_end->format('M Y') }}
                                    @endif
                                </td>
                                <td>{{ $item->delivery_period }}</td>
                                <td class="text-nowrap" title="{{ $item->fundSource->name }} · {{ $item->allotment_class->label() }}">
                                    {{ $item->fundSource->code }}
                                    {{-- <span class="badge {{ match ($item->allotment_class) { \App\Enums\AllotmentClass::Co => 'bg-warning-subtle text-warning-emphasis', \App\Enums\AllotmentClass::Semi => 'bg-info-subtle text-info-emphasis', default => 'bg-light text-dark' } }} border">{{ $item->allotment_class->short() }}</span> --}}
                                </td>
                                <td class="text-end text-nowrap fw-semibold">
                                    {{ number_format((float) $item->estimated_budget, 2) }}
                                    @if ((float) $item->committed_amount > 0)
                                        <div class="text-muted fw-normal" title="Charged by PRs">PR: {{ number_format((float) $item->committed_amount, 2) }}</div>
                                    @endif
                                </td>
                                <td class="pe-3 text-end">
                                    <div class="dropdown">
                                        <button class="btn btn-sm btn-light border py-0 px-2" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-label="Actions"><i class="fas fa-ellipsis-h"></i></button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow small">
                                            @if ($canEdit)
                                                <li><a class="dropdown-item btn-edit-item" href="#" data-id="{{ $item->id }}"><i class="fas fa-edit me-2 text-primary"></i>Edit project</a></li>
                                            @endif
                                            <li><a class="dropdown-item btn-market-scoping" href="#" data-url="{{ route('procurement.ppmp.items.market-scoping.entry', [$ppmp, $item]) }}"><i class="fas fa-clipboard-check me-2 text-success"></i>Market Scoping Checklist</a></li>
                                            <li><a class="dropdown-item" href="{{ route('procurement.ppmp.items.market-scoping', [$ppmp, $item]) }}" target="_blank"><i class="fas fa-print me-2 text-muted"></i>Print checklist</a></li>
                                            @if ($item->quantity !== null)
                                                <li><a class="dropdown-item btn-distribution" href="#" data-url="{{ route('procurement.ppmp.items.distribution', [$ppmp, $item]) }}"><i class="fas fa-people-carry me-2 text-muted"></i>Distribution</a></li>
                                            @endif
                                            @if ($canEdit)
                                                <li><hr class="dropdown-divider"></li>
                                                <li><a class="dropdown-item text-danger btn-delete-item" href="#" data-id="{{ $item->id }}"><i class="fas fa-trash-alt me-2"></i>Remove</a></li>
                                            @endif
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                            @endforeach
                        @empty
                            <tr><td colspan="{{ $colspan }}" class="ps-5 text-muted fst-italic">No projects under this PAP yet.</td></tr>
                        @endforelse
                    @empty
                        <tr>
                            <td colspan="{{ $colspan }}" class="text-center text-muted py-5">
                                <i class="fas fa-inbox fa-2x mb-2 d-block opacity-50"></i>
                                No PAPs yet.
                                @if ($canEdit) Click <strong>Add PAP</strong> and pick one of your office's PAPs from the Budget Proposal, then add its projects. @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($ppmp->items->isNotEmpty())
                    <tfoot class="table-light">
                        <tr>
                            <td colspan="{{ $colspan - 2 }}" class="text-end fw-bold ps-4">TOTAL BUDGET</td>
                            <td class="text-end fw-bold text-nowrap">{{ number_format((float) $ppmp->total_budget, 2) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

{{-- Budget allocation: the department's budget, shared by its offices --}}
@php $department = $ppmp->office->department; @endphp
@if ($budgetRows->isNotEmpty() || $canEdit)
    <div class="border-top {{ $budgetOver ? 'border-danger border-2' : '' }}" id="budget_card">
        <div class="card-header bg-white pt-3 pb-2 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2" style="border-bottom: 1px solid #f1f5f9;">
            <div>
                <h6 class="m-0 fw-bold">
                    <i class="fas fa-coins text-muted me-2"></i>
                    Budget Allocation — FY {{ $ppmp->fiscal_year }}
                    <a tabindex="0" role="button" class="text-muted ms-1" data-bs-toggle="popover" data-bs-trigger="hover focus" data-bs-placement="right"
                       title="How the budget is checked"
                       data-bs-content="The budget covers MOOE, CO and semi-expendable together. Used by other offices = their latest submitted or approved PPMPs (drafts do not hold budget), first come, first served."><i class="far fa-question-circle"></i></a>
                </h6>
                {{-- @if ($department)<div class="small text-muted">{{ $department->shortName() }} — {{ $department->name }} budget, shared by its units</div>@endif --}}
            </div>
        </div>
        @if (! $department)
            <div class="small text-muted px-4 py-3">{{ $ppmp->office->shortName() }} is not under a department, so it has no budget allocation. Fix it in Settings → Organization.</div>
        @elseif ($budgetRows->isEmpty())
            <div class="small text-muted px-4 py-3">No budget allocation set for {{ $department->shortName() }} for FY {{ $ppmp->fiscal_year }} yet. The PPMP is not checked against a budget until the Budget officer sets one.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle small mb-0">
                    <thead class="table-light"><tr class="text-nowrap"><th class="ps-4">Fund</th><th class="text-end">Department budget</th><th class="text-end">Used by other offices</th><th class="text-end">This PPMP</th><th class="text-end pe-4">Remaining</th></tr></thead>
                    <tbody>
                        @foreach ($budgetRows as $row)
                            <tr class="{{ $row['over'] ? 'table-danger' : '' }}">
                                <td class="ps-4 fw-semibold">{{ $row['fund']->label() }}</td>
                                @if ($row['allocation'])
                                    <td class="text-end">{{ $pesoC($row['amount']) }}</td>
                                    <td class="text-end">{{ $pesoC($row['others']) }}</td>
                                    <td class="text-end">{{ $pesoC($row['mine']) }}</td>
                                    <td class="text-end pe-4 fw-semibold {{ $row['over'] ? 'text-danger' : 'text-success' }}">{{ $pesoC($row['remaining']) }}</td>
                                @elseif ($row['wrong_fund'])
                                    <td class="text-end text-danger" colspan="2">No {{ $row['fund']->label() }} budget (department is {{ $department->budget_fund?->label() }})</td>
                                    <td class="text-end">{{ $pesoC($row['mine']) }}</td>
                                    <td class="text-danger pe-4 text-end fw-semibold">Not allowed</td>
                                @else
                                    <td class="text-end text-muted">Not set</td>
                                    <td></td>
                                    <td class="text-end">{{ $pesoC($row['mine']) }}</td>
                                    <td class="text-muted pe-4 text-end">Not checked</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif
</div>{{-- one card --}}

{{-- Signatories / history, opened from the History button --}}
<div class="modal fade" id="PPMP_HISTORY_MODAL" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="fas fa-history text-muted me-2"></i>History — {{ $ppmp->ppmp_no }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <ul class="list-group list-group-flush small">
                    @foreach ($ppmp->signatories->sortBy('signed_at') as $signatory)
                        <li class="list-group-item px-4">
                            <span class="badge bg-light text-dark border text-capitalize me-2">{{ $signatory->role }}</span>
                            <strong>{{ $signatory->name_snapshot }}</strong>
                            @if ($signatory->designation_snapshot)<span class="text-muted">, {{ $signatory->designation_snapshot }}</span>@endif
                            <span class="text-muted ms-2">{{ $signatory->signed_at->format('M d, Y h:i A') }}</span>
                            @if ($signatory->remarks)<div class="text-muted mt-1"><i class="fas fa-comment-alt me-1"></i>{{ $signatory->remarks }}</div>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

</div>{{-- /#ppmp_view --}}

{{-- Prepared by / Submitted by printed on the PPMP and its checklists --}}
@if ($canSetSignatories)
    @include('procurement.partials.signatories_modal', [
        'modalId' => 'PPMP_SIGNATORIES_MODAL', 'action' => route('procurement.ppmp.signatories', $ppmp), 'record' => $ppmp,
        'defaults' => $printSignatories, 'people' => $signatoryPeople,
        'note' => 'Names printed on the PPMP and its Market Scoping Checklists. They carry over to amendments.',
    ])
@endif

{{-- A standard item's TWG specifications (from its badge) --}}
<div class="modal fade" id="STANDARD_SPECS_MODAL" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3">
                <div>
                    <h5 class="modal-title fw-bold"><i class="fas fa-tag text-muted me-2"></i>Specifications (TWG)</h5>
                    <div class="small text-muted" id="std_specs_title"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 small">
                <div class="text-muted mb-3 d-none" id="std_specs_info"><i class="fas fa-stamp me-1"></i><span></span></div>
                <div id="std_specs_body"></div>
            </div>
            <div class="modal-footer bg-light py-2"><button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Close</button></div>
        </div>
    </div>
</div>

<div id="modal-body"></div>
@endsection

@push('script')
<script type="text/javascript">
document.addEventListener('DOMContentLoaded', function () {
    const csrf = '{{ csrf_token() }}';
    const itemModalName = 'PPMP_ITEM_MODAL';
    let isModalOpen = false;

    // Hover hints on the project icons
    function initTooltips() {
        document.querySelectorAll('#ppmp_view [data-bs-toggle="tooltip"]').forEach((el) => bootstrap.Tooltip.getOrCreateInstance(el));
        document.querySelectorAll('#ppmp_view [data-bs-toggle="popover"]').forEach((el) => bootstrap.Popover.getOrCreateInstance(el));
    }
    initTooltips();

    // Redraw the header, budget and projects from the server, keeping the scroll position
    function refreshView() {
        const y = window.scrollY;
        $('#ppmp_view').css({ opacity: .6, pointerEvents: 'none' });   // reloading just the PPMP, not the page
        return $.get(window.location.href).done(function (html) {
            const fresh = $('<div>').append($.parseHTML(html)).find('#ppmp_view');
            if (!fresh.length) { window.location.reload(); return; }
            $('.tooltip, .popover').remove();
            $('#ppmp_view').replaceWith(fresh);
            initTooltips();
            window.scrollTo(0, y);
        }).fail(() => window.location.reload())
          .always(() => $('#ppmp_view').css({ opacity: '', pointerEvents: '' }));
    }
    window.refreshPpmpView = refreshView;   // used by the distribution dialog

    // Changes to PAPs / projects: show the message and redraw the tables in place
    function sendEdit(url, data, method = 'POST') {
        return $.ajax({
            url: url, type: 'POST',
            data: Object.assign({ _token: csrf, _method: method }, data || {}),
            success: function (response) { toastr.success(response.message, 'Success'); refreshView(); },
            error: function (xhr) {
                const res = xhr.responseJSON || {};
                toastr.error((res.errors ? Object.values(res.errors)[0][0] : null) || res.message || 'Something went wrong.', 'Error');
            }
        });
    }

    // Workflow (submit, return, amend): show the message, then reload (or go to `url`)
    function sendAction(url, data, method = 'POST') {
        return $.ajax({
            url: url,
            type: 'POST',
            data: Object.assign({ _token: csrf, _method: method }, data || {}),
            success: function (response) {
                toastr.success(response.message, 'Success');
                setTimeout(function () { window.location.href = response.url || window.location.href; }, 600);
            },
            error: function (xhr) {
                const res = xhr.responseJSON || {};
                const firstError = res.errors ? Object.values(res.errors)[0][0] : null;
                toastr.error(firstError || res.message || 'Something went wrong.', 'Error');
            }
        });
    }

    // ---------- Add / edit procurement project ----------
    function loadItemModal(itemId = null, papId = null) {
        if (isModalOpen) return;
        isModalOpen = true;

        $.ajax({
            url: '{{ route("procurement.ppmp.items.entry", $ppmp) }}',
            type: 'GET',
            data: itemId ? { id: itemId } : { pap_id: papId },
            success: function (html) {
                $('#modal-body').html(html);
                const modalElement = document.getElementById(itemModalName);
                new bootstrap.Modal(modalElement).show();
                modalElement.addEventListener('hidden.bs.modal', function () {
                    isModalOpen = false;
                    $('#modal-body').html('');
                });
            },
            error: function (xhr) {
                isModalOpen = false;
                toastr.error(xhr.responseJSON?.message ?? 'Could not open form.', 'Error');
            }
        });
    }

    $(document).on('click', '.btn-add-item', function (e) { e.preventDefault(); loadItemModal(null, $(this).data('pap')); });
    $(document).on('click', '.btn-edit-item', function (e) { e.preventDefault(); loadItemModal($(this).data('id')); });

    $(document).off('submit', '#form_ppmp_item').on('submit', '#form_ppmp_item', function (e) {
        e.preventDefault();

        const form = $(this);
        const saveBtn = $('#btn_save_item');
        const originalBtnHtml = saveBtn.html();
        const errorSummary = $('#item_error_summary');

        form.find('.is-invalid').removeClass('is-invalid');
        form.find('.invalid-feedback').text('');
        errorSummary.addClass('d-none');
        saveBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Saving...');

        $.ajax({
            url: '{{ route("procurement.ppmp.items.store", $ppmp) }}',
            type: 'POST',
            data: new FormData(this),   // includes attached files
            processData: false,
            contentType: false,
            success: function (response) {
                toastr.success(response.message, 'Success');
                bootstrap.Modal.getInstance(document.getElementById(itemModalName)).hide();
                refreshView();
            },
            error: function (xhr) {
                saveBtn.prop('disabled', false).html(originalBtnHtml);
                const res = xhr.responseJSON || {};

                if (xhr.status === 422 && res.errors) {
                    errorSummary.removeClass('d-none').find('span').text('Please correct the highlighted errors below.');
                    $.each(res.errors, function (key, messages) {
                        // "market_scoping.period_from" -> market_scoping[period_from]; "attachments.1" -> 2nd file
                        const parts = key.split('.');
                        let input = parts[0] === 'attachments' && parts.length === 2
                            ? form.find('input[name="attachments[]"]').eq(parseInt(parts[1], 10))
                            : form.find('[name="' + parts[0] + parts.slice(1).map((p) => '[' + p + ']').join('') + '"]');
                        if (!input.length) input = form.find('[name="' + key + '"]');
                        input.addClass('is-invalid');
                        input.siblings('.invalid-feedback').text(messages[0]);
                        if (!input.siblings('.invalid-feedback').length) toastr.error(messages[0]);
                    });
                } else if (xhr.status === 422 && res.message) {
                    errorSummary.removeClass('d-none').find('span').text(res.message);
                } else {
                    toastr.error(res.message ?? 'Something went wrong.', 'Error');
                }
            }
        });
    });

    // Market Scoping Checklist of a project (from its menu or its checklist icon)
    // Standard item badge: its TWG specifications (rendered by the server, escaped)
    $(document).on('click', '.btn-standard-specs', function (e) {
        e.preventDefault();
        bootstrap.Tooltip.getInstance(this)?.hide();
        const data = $(this).data();
        $('#std_specs_title').text(data.title);
        $('#std_specs_info').toggleClass('d-none', !data.info).find('span').text(data.info || '');
        $('#std_specs_body').html(data.html || '<span class="text-muted">No specifications set by the TWG.</span>');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('STANDARD_SPECS_MODAL')).show();
    });

    $(document).on('click', '.btn-market-scoping', function (e) {
        e.preventDefault();
        if (isModalOpen) return;
        isModalOpen = true;
        bootstrap.Tooltip.getInstance(this)?.hide();
        $.get($(this).data('url'), function (html) {
            $('#modal-body').html(html);
            const el = document.getElementById('MARKET_SCOPING_MODAL');
            new bootstrap.Modal(el).show();
            el.addEventListener('hidden.bs.modal', function () { isModalOpen = false; $('#modal-body').html(''); });
        }).fail(function (xhr) { isModalOpen = false; toastr.error(xhr.responseJSON?.message ?? 'Could not open the checklist.', 'Error'); });
    });

    $(document).off('submit', '#form_market_scoping').on('submit', '#form_market_scoping', function (e) {
        e.preventDefault();
        const form = $(this);
        const btn = $('#btn_save_ms').prop('disabled', true);
        form.find('.is-invalid').removeClass('is-invalid');
        $('#ms_error_summary').addClass('d-none');
        $.post(btn.data('url'), form.serialize() + '&_token=' + csrf)
            .done(function (res) {
                toastr.success(res.message, 'Saved');
                bootstrap.Modal.getInstance(document.getElementById('MARKET_SCOPING_MODAL')).hide();
                refreshView();
            })
            .fail(function (xhr) {
                btn.prop('disabled', false);
                const res = xhr.responseJSON || {};
                $('#ms_error_summary').removeClass('d-none').find('span').text(res.errors ? Object.values(res.errors)[0][0] : (res.message || 'Something went wrong.'));
                $.each(res.errors || {}, function (key, messages) {
                    const parts = key.split('.');
                    const input = form.find('[name="' + parts[0] + parts.slice(1).map((p) => '[' + p + ']').join('') + '"]');
                    input.addClass('is-invalid').siblings('.invalid-feedback').text(messages[0]);
                });
            });
    });

    // Distribution: which offices get the project's items
    $(document).on('click', '.btn-distribution', function (e) {
        e.preventDefault();
        $.get($(this).data('url'), function (html) {
            $('#modal-body').html(html);
            const el = document.getElementById('DISTRIBUTION_MODAL');
            new bootstrap.Modal(el).show();
            el.addEventListener('hidden.bs.modal', () => $('#modal-body').html(''));
        });
    });

    // Remove an attachment (draft / returned PPMPs only)
    $(document).on('click', '.btn-delete-attachment', function (e) {
        e.preventDefault();
        const button = $(this);
        Swal.fire({ title: 'Remove this file?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#ef4444', confirmButtonText: 'Remove' }).then((result) => {
            if (!result.isConfirmed) return;
            $.ajax({
                url: '{{ route("procurement.ppmp.attachments.destroy", $ppmp) }}',
                type: 'POST',
                data: { _token: '{{ csrf_token() }}', _method: 'DELETE', id: button.data('id') },
                success: (res) => { toastr.success(res.message); button.closest('li').remove(); },
                error: (xhr) => toastr.error(xhr.responseJSON?.message ?? 'Could not remove the file.')
            });
        });
    });

    $(document).on('click', '.btn-delete-item', function (e) {
        e.preventDefault();
        const itemId = $(this).data('id');

        Swal.fire({
            title: 'Remove this project?', icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#ef4444', cancelButtonColor: '#64748b',
            confirmButtonText: 'Yes, remove', reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) sendEdit('{{ route("procurement.ppmp.items.destroy", $ppmp) }}', { id: itemId }, 'DELETE');
        });
    });

    // ---------- PAPs ----------
    function loadPapModal(papId = null) {
        if (isModalOpen) return;
        isModalOpen = true;

        $.ajax({
            url: '{{ route("procurement.ppmp.paps.entry", $ppmp) }}',
            type: 'GET',
            data: papId ? { id: papId } : {},
            success: function (html) {
                $('#modal-body').html(html);
                const modalElement = document.getElementById('PPMP_PAP_MODAL');
                new bootstrap.Modal(modalElement).show();
                modalElement.addEventListener('hidden.bs.modal', function () {
                    isModalOpen = false;
                    $('#modal-body').html('');
                });
            },
            error: function (xhr) {
                isModalOpen = false;
                toastr.error(xhr.responseJSON?.message ?? 'Could not open form.', 'Error');
            }
        });
    }

    $(document).on('click', '#btn_add_pap', function (e) { e.preventDefault(); loadPapModal(); });

    // ---------- Rebudget: last year's projects not awarded ----------
    $(document).on('click', '#btn_rebudget', function (e) {
        e.preventDefault();
        if (isModalOpen) return;
        isModalOpen = true;
        $.get('{{ route("procurement.ppmp.rebudget.entry", $ppmp) }}', function (html) {
            $('#modal-body').html(html);
            const el = document.getElementById('PPMP_REBUDGET_MODAL');
            new bootstrap.Modal(el).show();
            el.addEventListener('hidden.bs.modal', function () { isModalOpen = false; $('#modal-body').html(''); refreshView(); });
        }).fail(function (xhr) { isModalOpen = false; toastr.error(xhr.responseJSON?.message ?? 'Could not open the list.', 'Error'); });
    });
    $(document).on('click', '.btn-rebudget-item', function () {
        const btn = $(this).prop('disabled', true), row = btn.closest('tr');
        $.post('{{ route("procurement.ppmp.rebudget.store", $ppmp) }}', { _token: '{{ csrf_token() }}', item_id: btn.data('id'), ppmp_pap_id: row.find('.js-rebudget-pap').val() })
            .done(function (res) { toastr.success(res.message, 'Success'); row.find('td:last').html('<span class="text-success"><i class="fas fa-check me-1"></i>Added</span>'); row.find('select').prop('disabled', true); })
            .fail(function (xhr) { btn.prop('disabled', false); toastr.error(xhr.responseJSON?.message ?? 'Could not rebudget it.', 'Error'); });
    });

    $(document).off('submit', '#form_ppmp_pap').on('submit', '#form_ppmp_pap', function (e) {
        e.preventDefault();
        const form = $(this);
        const errorSummary = $('#pap_error_summary');
        form.find('.is-invalid').removeClass('is-invalid');
        form.find('.invalid-feedback').text('');
        errorSummary.addClass('d-none');
        $('#btn_save_pap').prop('disabled', true);

        $.ajax({
            url: '{{ route("procurement.ppmp.paps.store", $ppmp) }}',
            type: 'POST',
            data: form.serialize(),
            success: function (response) {
                toastr.success(response.message, 'Success');
                bootstrap.Modal.getInstance(document.getElementById('PPMP_PAP_MODAL')).hide();
                refreshView();
            },
            error: function (xhr) {
                $('#btn_save_pap').prop('disabled', false);
                const res = xhr.responseJSON || {};
                errorSummary.removeClass('d-none');
                if (res.errors) {
                    $.each(res.errors, function (key, messages) {
                        const input = form.find('[name="' + key + '"]');
                        input.addClass('is-invalid');
                        input.siblings('.invalid-feedback').text(messages[0]);
                    });
                } else {
                    errorSummary.find('span').text(res.message ?? 'Something went wrong.');
                }
            }
        });
    });

    $(document).on('click', '.btn-delete-pap', function (e) {
        e.preventDefault();
        const papId = $(this).data('id');
        Swal.fire({
            title: 'Remove this PAP?', text: 'Only a PAP with no projects can be removed.', icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#ef4444', cancelButtonColor: '#64748b', confirmButtonText: 'Yes, remove', reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) sendEdit('{{ route("procurement.ppmp.paps.destroy", $ppmp) }}', { id: papId }, 'DELETE');
        });
    });

    // ---------- Workflow ----------
    $(document).on('click', '#btn_submit', function () {
        Swal.fire({
            title: 'Submit for approval?',
            html: 'The PPMP will be locked and sent to <b>{{ $approver?->fullname ?? "the approving head" }}</b> to be combined into the Division PPMP.',
            input: 'textarea', inputPlaceholder: 'Remarks (optional)',
            icon: 'question', showCancelButton: true,
            confirmButtonColor: '#0d6efd', cancelButtonColor: '#64748b',
            confirmButtonText: 'Submit', reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) sendAction('{{ route("procurement.ppmp.submit", $ppmp) }}', { remarks: result.value });
        });
    });

    $(document).on('click', '#btn_return', function () {
        Swal.fire({
            title: 'Return to office', input: 'textarea', inputPlaceholder: 'Reason for returning (required)',
            inputValidator: (value) => !value ? 'Please state the reason.' : undefined,
            icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#f59e0b', cancelButtonColor: '#64748b',
            confirmButtonText: 'Return', reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) sendAction('{{ route("procurement.ppmp.return", $ppmp) }}', { remarks: result.value });
        });
    });

    $(document).on('click', '#btn_amend', function () {
        const indicative = {{ $ppmp->type === \App\Enums\PpmpType::Indicative ? 'true' : 'false' }};
        Swal.fire({
            title: 'Amend this PPMP?',
            html: 'A new draft version will be created from this approved PPMP. This version stays in effect until the amendment is approved.'
                + (indicative ? '<div class="text-start small mt-3"><label class="fw-semibold mb-1">New version is</label>'
                    + '<select id="amend_type" class="form-select form-select-sm">'
                    + '<option value="final">Final PPMP (the GAA is approved)</option>'
                    + '<option value="indicative">Still Indicative (changes to the indicative plan)</option></select></div>' : ''),
            input: 'textarea', inputPlaceholder: 'Reason for amendment (optional)',
            icon: 'question', showCancelButton: true,
            confirmButtonColor: '#0d6efd', cancelButtonColor: '#64748b',
            confirmButtonText: 'Create amendment', reverseButtons: true,
            preConfirm: (remarks) => ({ remarks: remarks, type: indicative ? document.getElementById('amend_type').value : '' })
        }).then((result) => {
            if (result.isConfirmed) sendAction('{{ route("procurement.ppmp.amend", $ppmp) }}', result.value);
        });
    });

    $(document).on('click', '#btn_delete_ppmp', function () {
        Swal.fire({
            title: 'Delete this draft PPMP?', text: 'All its procurement projects will be removed.',
            icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#ef4444', cancelButtonColor: '#64748b',
            confirmButtonText: 'Yes, delete', reverseButtons: true
        }).then((result) => {
            if (!result.isConfirmed) return;
            $.ajax({
                url: '{{ route("procurement.ppmp.destroy") }}', type: 'POST',
                data: { _token: csrf, _method: 'DELETE', id: '{{ $ppmp->uuid }}' },
                success: function (response) {
                    toastr.success(response.message, 'Deleted');
                    setTimeout(function () { window.location.href = '{{ route("procurement.ppmp.index") }}'; }, 600);
                },
                error: function (xhr) { toastr.error(xhr.responseJSON?.message ?? 'Could not delete.', 'Error'); }
            });
        });
    });
});
</script>
@endpush
