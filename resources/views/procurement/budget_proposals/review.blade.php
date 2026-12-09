@extends('BackEnd.layouts.master')

@section('content')
@php
    use App\Enums\BudgetProposalStatus;
    $peso = fn ($cents) => number_format($cents / 100, 2);
@endphp
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h5 class="fw-bold mb-0"><i class="fas fa-clipboard-check text-muted me-2"></i>Budget Proposal Review</h5>
    <form method="GET" class="d-flex align-items-center gap-2" id="review_fy_form">
        <a href="{{ route('procurement.budget-proposals.index', ['fy' => $fiscalYear]) }}" class="btn btn-sm btn-outline-primary me-2" id="review_all_link"><i class="fas fa-list me-1"></i> All departments</a>
        <input type="hidden" name="status" value="{{ $status->value }}">
        <label class="small text-muted" for="review_fy">Fiscal Year</label>
        <select name="fy" id="review_fy" class="form-select form-select-sm" style="width: 110px;">
            @foreach ($years as $year)<option value="{{ $year }}" @selected($year === $fiscalYear)>{{ $year }}</option>@endforeach
        </select>
    </form>
</div>

{{-- Swapped in place when a tab or the year changes (no full reload) --}}
<div id="review_view" data-fy="{{ $fiscalYear }}" data-status="{{ $status->value }}" data-all="{{ route('procurement.budget-proposals.index', ['fy' => $fiscalYear]) }}">
@if ($archived)
    <div class="alert alert-secondary small py-2"><i class="fas fa-archive me-1"></i> FY {{ $fiscalYear }} has ended: its proposals are archived, for viewing only.</div>
@endif

<ul class="nav nav-tabs small mb-0">
    @foreach ($statuses as $s)
        <li class="nav-item">
            <a class="nav-link js-review-tab {{ $s === $status ? 'active fw-semibold' : '' }}" href="{{ route('procurement.budget-proposals.review', ['status' => $s->value, 'fy' => $fiscalYear]) }}">
                {{ $s === BudgetProposalStatus::Submitted ? 'To evaluate' : $s->label() }}
                <span class="badge {{ $s === BudgetProposalStatus::Submitted && ($counts[$s->value] ?? 0) ? 'bg-warning text-dark' : 'bg-light text-muted border' }} ms-1">{{ $counts[$s->value] ?? 0 }}</span>
            </a>
        </li>
    @endforeach
</ul>

<div class="card border-0 shadow-sm" style="border-radius: 0 0 12px 12px; overflow: hidden;">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr class="text-nowrap">
                    <th class="ps-4">Department</th>
                    <th class="text-center">PAPs</th>
                    <th class="text-end">Budget lines</th>
                    <th class="text-end" title="The department's allocation less its PPMPs and budget lines">Budget left</th>
                    <th>{{ $status === BudgetProposalStatus::Evaluated ? 'Evaluated' : 'Submitted' }}</th>
                    <th class="text-center" title="Your notes on its PAPs and budget lines">Notes</th>
                    <th class="pe-4"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php $p = $row['proposal']; $d = $p->department; $at = $status === BudgetProposalStatus::Evaluated ? $p->evaluated_at : $p->submitted_at; @endphp
                    <tr>
                        <td class="ps-4"><span class="fw-semibold">{{ $d->acronym ?: $d->code }}</span>@if ($d->acronym) <span class="text-muted">—</span> {{ $d->name }}@endif</td>
                        <td class="text-center">{{ $p->paps_count }}</td>
                        <td class="text-end">{{ $row['lines'] ? $peso($row['lines']) : '' }}</td>
                        <td class="text-end text-nowrap">
                            @if ($row['budget'])
                                <span class="{{ $row['budget']['left'] < 0 ? 'text-danger fw-semibold' : '' }}" title="of ₱{{ $peso($row['budget']['amount']) }}">{{ $peso($row['budget']['left']) }}</span>
                            @else<span class="text-muted">not set</span>@endif
                        </td>
                        <td class="text-nowrap text-muted">
                            {{ $at?->format('M d, Y') }}
                            @if ($status === BudgetProposalStatus::Submitted && $at)<span class="ms-1">· {{ (int) $at->copy()->startOfDay()->diffInDays(today()) }}d waiting</span>@endif
                        </td>
                        <td class="text-center">{{ $row['notes'] ?: '' }}</td>
                        <td class="pe-4 text-end">
                            <a href="{{ route('procurement.budget-proposals.show', $p) }}" class="btn btn-sm btn-outline-primary py-0">{{ $status === BudgetProposalStatus::Submitted && ! $archived ? 'Evaluate' : 'Open' }}</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-5">{{ $status === BudgetProposalStatus::Submitted ? 'Nothing to evaluate.' : 'None.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>{{-- #review_view --}}
@endsection

@push('script')
<script type="text/javascript">
document.addEventListener('DOMContentLoaded', function () {
    // A tab or another year: only the tabs and the table are reloaded; the address keeps ?status=&fy= for refresh and back
    function loadView(url, push = true) {
        const view = $('#review_view').css({ opacity: .5, pointerEvents: 'none' });
        $.get(url)
            .done(function (html) {
                const fresh = $('<div>').append($.parseHTML(html)).find('#review_view');
                if (!fresh.length) { window.location.href = url; return; }
                view.replaceWith(fresh);
                $('#review_fy').val(fresh.data('fy'));
                $('#review_fy_form [name="status"]').val(fresh.data('status'));
                $('#review_all_link').attr('href', fresh.data('all'));
                if (push) history.pushState({ review: true }, '', url);
            })
            .fail(() => { window.location.href = url; })
            .always(() => $('#review_view').css({ opacity: '', pointerEvents: '' }));
    }
    $(document).on('click', '.js-review-tab', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey) return;   // new tab / window: as a link
        e.preventDefault();
        loadView(this.href);
    });
    $('#review_fy').on('change', () => loadView('{{ route("procurement.budget-proposals.review") }}?' + $('#review_fy_form').serialize()));
    window.addEventListener('popstate', () => loadView(window.location.href, false));
});
</script>
@endpush
