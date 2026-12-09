{{-- Rebudget: last year's projects not awarded, each put under one of this PPMP's PAPs --}}
<div class="modal fade" id="PPMP_REBUDGET_MODAL" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="fas fa-redo text-muted me-2"></i>Rebudget from FY {{ $ppmp->fiscal_year - 1 }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0 small">
                <div class="px-4 py-3 text-muted border-bottom">
                    Projects of {{ $ppmp->office->shortName() }}'s FY {{ $ppmp->fiscal_year - 1 }} PPMP that were not awarded. A rebudgeted project is charged to the
                    FY {{ $ppmp->fiscal_year }} budget, starts at last year's price (edit it after) and its procurement dates move a year on.
                </div>
                @if ($candidates->isEmpty())
                    <div class="text-center text-muted py-5"><i class="fas fa-check-circle me-1"></i> Nothing to rebudget{{ now()->year < $ppmp->fiscal_year ? ' yet: FY ' . ($ppmp->fiscal_year - 1) . ' has not ended' : '' }}.</div>
                @elseif ($ppmp->paps->isEmpty())
                    <div class="text-center text-muted py-5"><i class="fas fa-info-circle me-1"></i> Add a FY {{ $ppmp->fiscal_year }} PAP to this PPMP first, to put the projects under.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr><th class="ps-4">Project (FY {{ $ppmp->fiscal_year - 1 }} PAP)</th><th class="text-end">Qty</th><th class="text-end">Budget</th><th style="width: 260px;">Put under</th><th class="pe-4"></th></tr>
                            </thead>
                            <tbody>
                                @foreach ($candidates as $item)
                                    <tr>
                                        <td class="ps-4">{{ $item->description }}<div class="text-muted">{{ $item->pap?->label() }}</div></td>
                                        <td class="text-end text-nowrap">{{ (float) $item->quantity ? rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') . ' ' . $item->unit?->name : 'Lot' }}</td>
                                        <td class="text-end text-nowrap">{{ number_format((float) $item->estimated_budget, 2) }}</td>
                                        <td>
                                            <select class="form-select form-select-sm js-rebudget-pap" aria-label="PAP for {{ $item->description }}">
                                                @foreach ($ppmp->paps as $pap)<option value="{{ $pap->id }}">{{ $pap->label() }}</option>@endforeach
                                            </select>
                                        </td>
                                        <td class="pe-4 text-end"><button type="button" class="btn btn-sm btn-outline-primary btn-rebudget-item" data-id="{{ $item->id }}"><i class="fas fa-plus me-1"></i> Rebudget</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            <div class="modal-footer bg-light py-2"><button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Close</button></div>
        </div>
    </div>
</div>
