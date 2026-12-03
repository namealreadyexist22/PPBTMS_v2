{{-- The year's budget call: open with the days left, upcoming, or past its deadline. Expects $period, $returned (optional). --}}
@php
    $state = $period->state();
    $days = $state === 'open' ? $period->daysLeft() : null;
    $tone = match (true) {
        $state === 'closed' => 'secondary',
        $state === 'upcoming' => 'info',
        $days <= 7 => 'warning',
        default => 'success',
    };
@endphp
<div class="alert alert-{{ $tone }} d-flex align-items-center gap-2 py-2 px-3 small mb-3" role="status">
    <i class="fas {{ $state === 'closed' ? 'fa-lock' : 'fa-calendar-alt' }}"></i>
    <div>
        <strong>FY {{ $period->fiscal_year }} budget call: {{ $period->range() }}.</strong>
        @if ($state === 'open')
            {{ $days === 1 ? 'Today is the deadline.' : "{$days} days left to write and submit." }}
        @elseif ($state === 'upcoming')
            Proposals can be started and written from {{ $period->opens_on->format('M d, Y') }}.
        @elseif ($returned ?? false)
            The deadline has passed, but a proposal returned by the evaluator can still be corrected and resubmitted.
        @else
            The deadline has passed: proposals are locked. Ask the budget office to extend it.
        @endif
    </div>
</div>
