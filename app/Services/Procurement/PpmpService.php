<?php

namespace App\Services\Procurement;

use App\Enums\AllotmentClass;
use App\Enums\PpmpStatus;
use App\Enums\PpmpType;
use App\Enums\Region;
use App\Exceptions\ProcurementException;
use App\Models\Procurement\ExpenseClass;
use App\Models\Procurement\Item;
use App\Models\Procurement\BudgetPap;
use App\Models\Procurement\Office;
use App\Models\Procurement\Ppmp;
use App\Models\Procurement\PpmpItem;
use App\Models\Procurement\PpmpPap;
use App\Models\User;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;

/**
 * Section PPMP lifecycle: a section prepares its PPMP (PAPs and their projects) ->
 * submits -> the head of its consolidating office returns it, or approves it as part
 * of the Division PPMP (DivisionPpmpService). An approved PPMP is changed only
 * through an amendment (new version), which goes into the next Division PPMP number.
 */
class PpmpService
{
    public function create(Office $office, int $fiscalYear, User $user, PpmpType $type = PpmpType::Final, ?string $remarks = null, ?Region $region = null): Ppmp
    {
        // The preparer's region (LM / VIS) decides which Division PPMP and APP this goes to
        $region ??= $user->region ?? Region::Lm;

        if (! $office->code) {
            throw new ProcurementException("{$office->shortName()} has no office number, so it cannot prepare a PPMP. Use its Office of the Manager or a division.");
        }

        if (! Office::assignableTo($user)->whereKey($office->id)->exists()) {
            throw new ProcurementException('You can only create a PPMP for your home office.');
        }

        if (Ppmp::where('office_id', $office->id)->where('fiscal_year', $fiscalYear)->where('region', $region)->exists()) {
            throw new ProcurementException("{$office->shortName()} already has a {$region->label()} PPMP for FY {$fiscalYear}. Amend it instead.");
        }

        return DB::transaction(function () use ($office, $fiscalYear, $user, $type, $remarks, $region) {
            $ppmp = Ppmp::create([
                'ppmp_no'     => $this->number($office, $fiscalYear, 1, $region),
                'fiscal_year' => $fiscalYear,
                'office_id'   => $office->id,
                'region'      => $region,
                'type'        => $type,
                'version'     => 1,
                'status'      => PpmpStatus::Draft,
                'remarks'     => $remarks,
                'created_by'  => $user->id,
                'updated_by'  => $user->id,
            ]);

            $ppmp->sign($user, 'prepared');

            return $ppmp;
        });
    }

    /** Next PAP code for this office and year in its Budget Proposal: YY-office number-NN, e.g. 26-05012-03. */
    public function suggestPapCode(Ppmp $ppmp): string
    {
        return app(BudgetProposalService::class)->nextCode($ppmp->office, $ppmp->fiscal_year);
    }

    /** PAPs of the office's Budget Proposal this PPMP does not use yet (to pick one for its projects). */
    public function availablePaps(Ppmp $ppmp): \Illuminate\Support\Collection
    {
        $proposal = $ppmp->budgetProposal();

        return $proposal
            ? $proposal->paps()->where('office_id', $ppmp->office_id)->whereNotIn('id', $ppmp->paps()->select('budget_pap_id'))->get()
            : collect();
    }

    /** Use a PAP of the office's Budget Proposal in this PPMP, to put projects under it. */
    public function usePap(Ppmp $ppmp, BudgetPap $budgetPap): PpmpPap
    {
        $this->assertEditable($ppmp);
        $proposal = $budgetPap->proposal;

        if ((int) $budgetPap->office_id !== (int) $ppmp->office_id || (int) $proposal->fiscal_year !== (int) $ppmp->fiscal_year) {
            throw new ProcurementException("{$budgetPap->label()} is not a FY {$ppmp->fiscal_year} PAP of {$ppmp->office->shortName()}.");
        }

        if ($ppmp->paps()->where('budget_pap_id', $budgetPap->id)->exists()) {
            throw new ProcurementException("{$budgetPap->label()} is already in this PPMP.");
        }

        return $ppmp->paps()->create(['budget_pap_id' => $budgetPap->id, 'sort_order' => (int) $ppmp->paps()->max('sort_order') + 1]);
    }

    /**
     * Setup shortcut (seeding, tests): the office's PAP with this code (or title) in its department's Budget
     * Proposal, written there when missing, then used in this PPMP. The page picks from the Budget Proposal.
     */
    public function addPap(Ppmp $ppmp, ?string $code, string $title): PpmpPap
    {
        $proposals = app(BudgetProposalService::class);
        $proposal = $proposals->forDepartment($ppmp->office->budgetOwner(), $ppmp->fiscal_year);
        $budgetPap = $proposal->paps()->where('office_id', $ppmp->office_id)
            ->where(fn ($q) => $q->where('title', trim($title))->when($code, fn ($q) => $q->orWhere('code', trim($code))))->first()
            ?? $proposals->addPap($proposal, $ppmp->office, $title, $code);

        return $this->usePap($ppmp, $budgetPap);
    }

    /** Stop using a PAP in this PPMP (only when none of its projects are under it). */
    public function removePap(PpmpPap $pap): void
    {
        $this->assertEditable($pap->ppmp);

        if ($pap->items()->exists()) {
            throw new ProcurementException("{$pap->label()} still has projects in this PPMP. Remove or move them first.");
        }

        $pap->delete();
    }

    public function addItem(Ppmp $ppmp, array $data): PpmpItem
    {
        $this->assertEditable($ppmp);
        $this->assertFundAllowed($ppmp, $data['fund_source_id'] ?? null);
        $data = $this->applyExpenseClass($this->applyUnitCost($this->applyStandardItem($data, $ppmp)));
        $this->assertItemData($data);
        $this->assertPapBelongs($ppmp, $data['ppmp_pap_id'] ?? null);
        $data = $this->applyIndicator($data, (int) $data['ppmp_pap_id']);

        return DB::transaction(function () use ($ppmp, $data) {
            $data['sort_order'] ??= (int) $ppmp->items()->max('sort_order') + 1;
            unset($data['line_uuid'], $data['committed_amount'], $data['committed_quantity'], $data['ppmp_id']);

            $item = $ppmp->items()->create($data);
            $ppmp->recalculateTotal();

            return $item;
        });
    }

    public function updateItem(PpmpItem $item, array $data): PpmpItem
    {
        $ppmp = $item->ppmp;
        $this->assertEditable($ppmp);
        unset($data['line_uuid'], $data['committed_amount'], $data['committed_quantity'], $data['ppmp_id']);
        if (array_key_exists('fund_source_id', $data) && (int) $data['fund_source_id'] !== (int) $item->fund_source_id) {
            $this->assertFundAllowed($ppmp, $data['fund_source_id']);   // a fund the project already has may stay
        }
        $data = $this->applyExpenseClass($this->applyUnitCost($this->applyStandardItem($data, $ppmp, $item), $item), $item);
        $this->assertItemData(array_merge($item->only(['proc_start', 'proc_end', 'estimated_budget']), $data));

        if (array_key_exists('ppmp_pap_id', $data)) {
            $this->assertPapBelongs($ppmp, $data['ppmp_pap_id']);
        }
        $papId = (int) ($data['ppmp_pap_id'] ?? $item->ppmp_pap_id);
        if (array_key_exists('budget_pap_indicator_id', $data)) {
            $data = $this->applyIndicator($data, $papId);
        } elseif ($item->budget_pap_indicator_id && $papId !== (int) $item->ppmp_pap_id) {
            // Moved to another PAP without picking an indicator: the old PAP's indicator no longer applies
            $data['budget_pap_indicator_id'] = null;
        }

        if (isset($data['estimated_budget'])
            && Money::toCents($data['estimated_budget']) < Money::toCents($item->committed_amount)) {
            throw new ProcurementException('Estimated budget cannot be lower than the amount already charged by PRs ('.Money::format($item->committed_amount).').');
        }

        // Against the approved line (what PRs hold now); a line new in this amendment has none
        $approved = PpmpItem::where('line_uuid', $item->line_uuid)->whereKeyNot($item->id)
            ->whereHas('ppmp', fn ($q) => $q->where('status', PpmpStatus::Approved))->with('unit')->first();

        if ($approved && array_key_exists('quantity', $data)) {
            $this->assertQuantityCoversRequests($approved, (clone $item)->fill(['quantity' => $data['quantity']]));
        }

        return DB::transaction(function () use ($item, $ppmp, $data) {
            $item->update($data);
            $ppmp->recalculateTotal();

            return $item;
        });
    }

    /**
     * Last year's projects of this office (its latest approved PPMP, same region) that can be rebudgeted into
     * this PPMP: not awarded, and not yet rebudgeted into this year. Only once last year has ended.
     */
    public function rebudgetCandidates(Ppmp $ppmp): \Illuminate\Support\Collection
    {
        $lastYear = $ppmp->fiscal_year - 1;
        if (now()->year <= $lastYear) {
            return collect();
        }

        $previous = Ppmp::where('office_id', $ppmp->office_id)->where('fiscal_year', $lastYear)->where('region', $ppmp->region)
            ->where('status', PpmpStatus::Approved)->latest('version')->first();
        if (! $previous) {
            return collect();
        }

        $taken = PpmpItem::whereNotNull('rebudgeted_from')->whereHas('ppmp', fn ($q) => $q->where('office_id', $ppmp->office_id)->where('fiscal_year', $ppmp->fiscal_year))
            ->pluck('rebudgeted_from');

        return $previous->items()->with(['pap.budgetPap', 'unit'])->whereNotIn('line_uuid', $taken)->whereNotIn('line_uuid', $this->awardedLines($previous->items()->pluck('line_uuid')))
            ->orderBy('sort_order')->get();
    }

    /**
     * Of these PPMP lines, those awarded: a submitted PR line of theirs won in an awarded AOQ, or in a bidding
     * (not cancelled) that reached the Notice of Award.
     */
    public function awardedLines(\Illuminate\Support\Collection $lineUuids): \Illuminate\Support\Collection
    {
        $prItems = fn () => DB::table('purchase_request_items')
            ->join('purchase_requests', 'purchase_requests.id', '=', 'purchase_request_items.purchase_request_id')
            ->where('purchase_requests.status', \App\Enums\RequestStatus::Submitted->value)
            ->whereIn('purchase_request_items.line_uuid', $lineUuids);

        $byAoq = $prItems()->join('rfq_items', 'rfq_items.purchase_request_item_id', '=', 'purchase_request_items.id')
            ->join('aoq_quotes', 'aoq_quotes.rfq_item_id', '=', 'rfq_items.id')
            ->join('aoqs', 'aoqs.rfq_id', '=', 'rfq_items.rfq_id')
            ->where('aoq_quotes.is_awarded', true)->where('aoqs.status', 'awarded')
            ->pluck('purchase_request_items.line_uuid');

        $awardSteps = collect(\App\Enums\BiddingStep::cases())->skipUntil(\App\Enums\BiddingStep::Noa)->map->value->all();
        $byBidding = $prItems()->join('bidding_lot_items', 'bidding_lot_items.purchase_request_item_id', '=', 'purchase_request_items.id')
            ->join('bidding_lots', 'bidding_lots.id', '=', 'bidding_lot_items.bidding_lot_id')
            ->join('biddings', 'biddings.id', '=', 'bidding_lots.bidding_id')
            ->where('biddings.status', '!=', \App\Enums\BiddingStatus::Cancelled->value)
            ->whereExists(fn ($q) => $q->from('bidding_events')->whereColumn('bidding_events.bidding_id', 'biddings.id')->whereIn('bidding_events.step', $awardSteps))
            ->pluck('purchase_request_items.line_uuid');

        return $byAoq->merge($byBidding)->unique()->values();
    }

    /**
     * Rebudget one of last year's projects into this PPMP, under one of its PAPs: a new project charged to this
     * year's budget, at last year's price (editable after), procurement dates moved a year on. Marked with where it came from.
     */
    public function rebudget(Ppmp $ppmp, PpmpItem $old, int $ppmpPapId): PpmpItem
    {
        if (! $this->rebudgetCandidates($ppmp)->contains('id', $old->id)) {
            throw new ProcurementException("\"{$old->description}\" cannot be rebudgeted here: it is awarded, already rebudgeted, or not from last year's approved PPMP of {$ppmp->office->shortName()}.");
        }

        $data = array_merge($old->only($old->getFillable()), [
            'ppmp_pap_id'             => $ppmpPapId,
            'budget_pap_indicator_id' => null,   // last year's targets
            'is_epa'                  => false,
            'proc_start'              => $old->proc_start?->copy()->addYear()->toDateString(),
            'proc_end'                => $old->proc_end?->copy()->addYear()->toDateString(),
            'rebudgeted_from'         => $old->line_uuid,
            'rebudgeted_from_year'    => $old->ppmp->fiscal_year,
        ]);
        unset($data['sort_order']);

        return DB::transaction(function () use ($ppmp, $old, $data) {
            $item = $this->addItem($ppmp, $data);
            app(PpmpAttachmentService::class)->copy($old, $item);

            return $item;
        });
    }

    /** Save a project's Market Scoping Checklist on its own (draft / returned PPMPs). */
    public function saveMarketScoping(PpmpItem $item, array $marketScoping): PpmpItem
    {
        $this->assertEditable($item->ppmp);
        $item->update(['market_scoping' => $marketScoping]);

        return $item;
    }

    public function removeItem(PpmpItem $item): void
    {
        $ppmp = $item->ppmp;
        $this->assertEditable($ppmp);

        if (Money::toCents($item->committed_amount) > 0) {
            throw new ProcurementException('This line already has PR charges and cannot be removed.');
        }

        $paths = app(PpmpAttachmentService::class)->pathsOf([$item]);

        DB::transaction(function () use ($item, $ppmp) {
            $item->delete();   // attachment rows cascade
            $ppmp->recalculateTotal();
        });

        app(PpmpAttachmentService::class)->removeFilesIfUnused($paths);
    }

    public function submit(Ppmp $ppmp, User $user, ?string $remarks = null): Ppmp
    {
        $this->assertEditable($ppmp);

        if (! $ppmp->items()->exists()) {
            throw new ProcurementException('Add at least one procurement project before submitting.');
        }

        // Within the budget allocations from this office up (COB / SIDA, MOOE / CO)
        app(BudgetAllocationService::class)->assertWithinBudget($ppmp->fresh());

        return DB::transaction(function () use ($ppmp, $user, $remarks) {
            $ppmp->update([
                'status'       => PpmpStatus::Submitted,
                'submitted_at' => now(),
                'updated_by'   => $user->id,
            ]);
            $ppmp->sign($user, 'submitted', $remarks);
            app(ProcurementNotifier::class)->ppmpSubmitted($ppmp, $user);

            return $ppmp;
        });
    }

    public function returnToOffice(Ppmp $ppmp, User $approver, string $remarks): Ppmp
    {
        $this->assertStatus($ppmp, PpmpStatus::Submitted);
        $this->assertIsApprover($ppmp, $approver);

        return DB::transaction(function () use ($ppmp, $approver, $remarks) {
            $ppmp->update(['status' => PpmpStatus::Returned, 'updated_by' => $approver->id]);
            $ppmp->sign($approver, 'returned', $remarks);
            app(ProcurementNotifier::class)->ppmpReturned($ppmp, $approver, $remarks);

            return $ppmp;
        });
    }

    public function approve(Ppmp $ppmp, User $approver, ?string $remarks = null): Ppmp
    {
        $this->assertStatus($ppmp, PpmpStatus::Submitted);
        $this->assertIsApprover($ppmp, $approver);

        return DB::transaction(function () use ($ppmp, $approver, $remarks) {
            if ($ppmp->amended_from_id) {
                $this->carryOverCharges($ppmp);
            }

            $ppmp->update([
                'status'      => PpmpStatus::Approved,
                'approved_at' => now(),
                'updated_by'  => $approver->id,
            ]);
            $ppmp->sign($approver, 'approved', $remarks);

            return $ppmp;
        });
    }

    /**
     * Delete a PPMP that was never submitted (a draft or an unsubmitted amendment).
     * Removed for good so its number and version can be used again.
     */
    public function deleteDraft(Ppmp $ppmp): void
    {
        if ($ppmp->status !== PpmpStatus::Draft) {
            throw new ProcurementException("Only a draft PPMP can be deleted. {$ppmp->ppmp_no} is {$ppmp->status->value}.");
        }

        $paths = app(PpmpAttachmentService::class)->pathsOf($ppmp->items);

        DB::transaction(function () use ($ppmp) {
            $ppmp->signatories()->delete();
            $ppmp->forceDelete();   // items and their attachment rows cascade
        });

        app(PpmpAttachmentService::class)->removeFilesIfUnused($paths);
    }

    /** Start an amendment: copy the approved PPMP into a new draft version. */
    public function amend(Ppmp $ppmp, User $user, ?PpmpType $type = null, ?string $remarks = null): Ppmp
    {
        $this->assertStatus($ppmp, PpmpStatus::Approved);

        $openVersion = Ppmp::where('office_id', $ppmp->office_id)
            ->where('fiscal_year', $ppmp->fiscal_year)
            ->where('region', $ppmp->region)
            ->whereIn('status', [PpmpStatus::Draft, PpmpStatus::Submitted, PpmpStatus::Returned])
            ->exists();

        if ($openVersion) {
            throw new ProcurementException('An amendment for this PPMP is already in progress.');
        }

        return DB::transaction(function () use ($ppmp, $user, $type, $remarks) {
            $version = (int) Ppmp::withTrashed()
                ->where('office_id', $ppmp->office_id)
                ->where('fiscal_year', $ppmp->fiscal_year)
                ->where('region', $ppmp->region)
                ->max('version') + 1;

            $copy = Ppmp::create([
                'ppmp_no'         => $this->number($ppmp->office, $ppmp->fiscal_year, $version, $ppmp->region),
                'fiscal_year'     => $ppmp->fiscal_year,
                'office_id'       => $ppmp->office_id,
                'region'          => $ppmp->region,
                'type'            => $type ?? $ppmp->type,
                'version'         => $version,
                'amended_from_id' => $ppmp->id,
                'status'          => PpmpStatus::Draft,
                'total_budget'    => $ppmp->total_budget,
                'remarks'         => $remarks,
                'created_by'      => $user->id,
                // Signatories set on the PPMP carry over to the amendment
                ...$ppmp->only(Ppmp::SIGNATORY_FIELDS),
                'updated_by'      => $user->id,
            ]);

            // The same Budget Proposal PAPs, so PR charges stay on them across versions
            $papIds = [];
            foreach ($ppmp->paps as $pap) {
                $papIds[$pap->id] = $copy->paps()->create($pap->only(['budget_pap_id', 'sort_order']))->id;
            }

            foreach ($ppmp->items as $item) {
                // Same line_uuid keeps PR charges attached to the line across versions.
                $new = $copy->items()->create(array_merge($item->only($item->getFillable()), [
                    'ppmp_pap_id' => $papIds[$item->ppmp_pap_id] ?? null,
                ]));
                app(PpmpAttachmentService::class)->copy($item, $new);   // same files, own rows
            }

            $copy->sign($user, 'prepared', $remarks);

            return $copy;
        });
    }

    /**
     * On approving an amendment, take over the PR charges of the version it replaces
     * (charges may have been made while the amendment was being prepared), then
     * supersede that version. Runs inside the approve() transaction.
     */
    protected function carryOverCharges(Ppmp $amendment): void
    {
        $previous = Ppmp::whereKey($amendment->amended_from_id)->lockForUpdate()->firstOrFail();

        if ($previous->status !== PpmpStatus::Approved) {
            throw new ProcurementException('The PPMP being amended is no longer the approved version.');
        }

        $oldLines = PpmpItem::where('ppmp_id', $previous->id)->lockForUpdate()->get()->keyBy('line_uuid');
        $newLines = $amendment->items()->get()->keyBy('line_uuid');

        foreach ($oldLines as $uuid => $old) {
            $committed = Money::toCents($old->committed_amount);
            $new = $newLines->get($uuid);

            if (! $new) {
                if ($committed > 0) {
                    throw new ProcurementException("Removed line \"{$old->description}\" already has PR charges of ".Money::format($old->committed_amount).'.');
                }

                continue;
            }

            if (Money::toCents($new->estimated_budget) < $committed) {
                throw new ProcurementException("Line \"{$new->description}\" budget is below its PR charges of ".Money::format($old->committed_amount).'.');
            }

            $this->assertQuantityCoversRequests($old, $new);

            $new->update(['committed_amount' => $old->committed_amount, 'committed_quantity' => $old->committed_quantity]);
        }

        $previous->update(['status' => PpmpStatus::Superseded]);
    }

    /**
     * A project's planned quantity may not be lowered below what submitted PRs / JRs already
     * hold on it ($before holds the PR quantity; keeping or raising the quantity is always fine).
     */
    protected function assertQuantityCoversRequests(PpmpItem $before, PpmpItem $after): void
    {
        $held = $before->committedHundredths();
        $planned = $after->plannedHundredths();
        $was = $before->plannedHundredths();

        if ($held > 0 && $planned !== null && $planned < $held && ($was === null || $planned < $was)) {
            throw new ProcurementException(sprintf(
                'Line "%s" quantity cannot go below the %s already requested by PRs.',
                $after->description, Quantity::text($held, $before->unit?->name),
            ));
        }
    }

    /**
     * Section PPMP reference, e.g. 05012-2026-V1, or 05012-2026-VIS-V1 for Visayas
     * (V2, V3 for amendments). The official "PPMP NO." belongs to the Division PPMP;
     * YY-office number-NN codes are PAP codes.
     */
    protected function number(Office $office, int $fiscalYear, int $version, Region $region = Region::Lm): string
    {
        return $region === Region::Vis
            ? sprintf('%s-%d-VIS-V%d', $office->code, $fiscalYear, $version)
            : sprintf('%s-%d-V%d', $office->code, $fiscalYear, $version);
    }

    /** A fund source kept for one office (e.g. Corporate(BRDE) for BRDE) only for that office and the units under it. */
    protected function assertFundAllowed(Ppmp $ppmp, $fundSourceId): void
    {
        $fund = $fundSourceId ? \App\Models\Procurement\FundSource::find($fundSourceId) : null;

        if ($fund && ! $fund->allows($ppmp->office)) {
            throw new ProcurementException("{$fund->name} is for " . ($fund->restrictedOffice?->shortName() ?? 'another office') . " only. Choose another source of funds.");
        }
    }

    protected function assertPapBelongs(Ppmp $ppmp, $papId): void
    {
        if (! $papId || ! $ppmp->paps()->whereKey($papId)->exists()) {
            throw new ProcurementException('Choose the PAP this project belongs to.');
        }
    }

    /**
     * The performance indicator a project counts toward (Form A targets): one of its PAP's, or none.
     */
    protected function applyIndicator(array $data, int $ppmpPapId): array
    {
        $indicatorId = ($data['budget_pap_indicator_id'] ?? null) ?: null;

        if ($indicatorId) {
            $budgetPapId = PpmpPap::whereKey($ppmpPapId)->value('budget_pap_id');
            if (! \App\Models\Procurement\BudgetPapIndicator::whereKey($indicatorId)->where('budget_pap_id', $budgetPapId)->exists()) {
                throw new ProcurementException('Choose a performance indicator of the project\'s PAP.');
            }
        }

        return ['budget_pap_indicator_id' => $indicatorId] + $data;
    }

    /** With both quantity and unit cost, the estimated budget is quantity x unit cost. */
    /**
     * A project on a standard item takes the catalog's unit, unit cost, brief and full specifications and type
     * as they are (set by the TWG); only the quantity is the office's. An inactive item can no
     * longer be picked, but a project that already uses it keeps it.
     */
    protected function applyStandardItem(array $data, Ppmp $ppmp, ?PpmpItem $item = null): array
    {
        $itemId = array_key_exists('item_id', $data) ? $data['item_id'] : $item?->item_id;

        if (! $itemId) {
            // No longer on a standard item: nothing of the TWG's left with it
            return array_key_exists('item_id', $data) ? $data + ['specifications' => null] : $data;
        }

        $standard = Item::find($itemId);

        if (! $standard || (! $standard->is_active && (int) $itemId !== (int) $item?->item_id)) {
            throw new ProcurementException('That standard item is no longer available. Pick another or leave it blank.');
        }

        // A restricted category (e.g. ICT Equipment: MIS only, for COB) is open only to its unit
        $category = $standard->category;
        $fundSourceId = array_key_exists('fund_source_id', $data) ? $data['fund_source_id'] : $item?->fund_source_id;
        $fund = $fundSourceId ? \App\Models\Procurement\FundSource::find($fundSourceId)?->fund_group : null;

        if ($category && ! $category->allows($ppmp->office, $fund)) {
            throw new ProcurementException("{$standard->name} is in {$category->name}, which is {$category->restrictionLabel()}. It cannot be in {$ppmp->office->shortName()}'s PPMP.");
        }

        if (! $standard->isStandard()) {
            // A catalog entry without a fixed price: the office prices it; the TWG's specs still come with it
            return array_merge($data, ['specifications' => $standard->specifications]);
        }

        $quantity = array_key_exists('quantity', $data) ? $data['quantity'] : $item?->quantity;
        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            throw new ProcurementException("Enter the quantity of {$standard->name}; its unit price is the standard cost of ₱" . Money::format($standard->standard_unit_cost) . '.');
        }

        // The brief specs are the project's "Size / brief specs" (printed on the PPMP if the office chooses);
        // the TWG's full specifications are kept with the project for its PR, RFQ and AOQ
        return array_merge($data, [
            'unit_id'        => $standard->unit_id,
            'unit_cost'      => (string) $standard->standard_unit_cost,
            'quantity_size'  => $standard->brief_specs,
            'specifications' => $standard->specifications,
            'project_type'   => $standard->project_type?->value ?? $data['project_type'] ?? null,
        ]);
    }

    /**
     * Expense class (Form B column) goes with MOOE and semi-expendable projects only. Not picked:
     * semi-expendable takes Semi-Expendable Expenses; MOOE on a standard item takes its category's.
     */
    protected function applyExpenseClass(array $data, ?PpmpItem $item = null): array
    {
        $class = $data['allotment_class'] ?? $item?->allotment_class;
        $class = $class instanceof AllotmentClass ? $class : AllotmentClass::tryFrom((string) $class);

        if ($class === AllotmentClass::Co) {
            return ['expense_class_id' => null] + $data;
        }

        $expenseClassId = array_key_exists('expense_class_id', $data) ? $data['expense_class_id'] : $item?->expense_class_id;

        if (! $expenseClassId && $class === AllotmentClass::Semi) {
            $expenseClassId = ExpenseClass::where('code', ExpenseClass::SEMI_EXPENDABLE)->value('id');
        }

        if (! $expenseClassId && ($itemId = array_key_exists('item_id', $data) ? $data['item_id'] : $item?->item_id)) {
            $expenseClassId = Item::find($itemId)?->category?->expense_class_id;
        }

        return ['expense_class_id' => $expenseClassId ?: null] + $data;
    }

    protected function applyUnitCost(array $data, ?PpmpItem $item = null): array
    {
        $quantity = array_key_exists('quantity', $data) ? $data['quantity'] : $item?->quantity;
        $unitCost = array_key_exists('unit_cost', $data) ? $data['unit_cost'] : $item?->unit_cost;
        $cents = PpmpItem::computedBudgetCents($quantity, $unitCost);

        if ($cents !== null) {
            $data['estimated_budget'] = Money::fromCents($cents);
        }

        return $data;
    }

    protected function assertItemData(array $data): void
    {
        if (isset($data['estimated_budget']) && Money::toCents($data['estimated_budget']) <= 0) {
            throw new ProcurementException('Estimated budget must be greater than zero.');
        }

        if (! empty($data['proc_start']) && ! empty($data['proc_end'])
            && strtotime((string) $data['proc_end']) < strtotime((string) $data['proc_start'])) {
            throw new ProcurementException('End of procurement activity cannot be before its start.');
        }
    }

    protected function assertEditable(Ppmp $ppmp): void
    {
        if (! $ppmp->status->isEditable()) {
            throw new ProcurementException("PPMP {$ppmp->ppmp_no} is {$ppmp->status->value} and can no longer be edited.");
        }
    }

    protected function assertStatus(Ppmp $ppmp, PpmpStatus $expected): void
    {
        if ($ppmp->status !== $expected) {
            throw new ProcurementException("PPMP {$ppmp->ppmp_no} must be {$expected->value} (currently {$ppmp->status->value}).");
        }
    }

    protected function assertIsApprover(Ppmp $ppmp, User $user): void
    {
        $office = $ppmp->office;
        $approverId = $office->approverId();

        if (! $approverId) {
            throw new ProcurementException('No approving head is set above '.$office->name.'. Set the head in Offices.');
        }

        if ($approverId !== (int) $user->id) {
            $approver = User::find($approverId);

            throw new ProcurementException('Only '.($approver?->fullname ?? 'the approving head').' can approve or return this PPMP.');
        }
    }
}
