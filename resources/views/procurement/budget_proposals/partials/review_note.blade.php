{{-- The evaluator's note on a PAP or budget line ($item, $type: pap|line); the evaluator adds or changes it while under review --}}
@if ($canEvaluate)
    <a href="#" class="btn-review-note ms-1 {{ $item->review_note ? 'text-warning' : 'text-muted' }}" data-type="{{ $type }}" data-id="{{ $item->id }}" data-note="{{ $item->review_note }}"
       title="{{ $item->review_note ? 'Edit your note' : 'Add a note for the department' }}" aria-label="Review note"><i class="{{ $item->review_note ? 'fas' : 'far' }} fa-sticky-note"></i></a>
@endif
@if ($item->review_note)
    <span class="d-block small mt-1 px-2 py-1 rounded text-warning-emphasis bg-warning-subtle" style="white-space: pre-line;"><i class="fas fa-sticky-note me-1"></i><strong>Evaluator:</strong> {{ $item->review_note }}</span>
@endif
