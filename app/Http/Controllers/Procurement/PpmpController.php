<?php

namespace App\Http\Controllers\Procurement;

use App\DataTables\Procurement\PpmpDataTable;
use App\Enums\PpmpStatus;
use App\Enums\PpmpType;
use App\Enums\ProjectType;
use App\Exceptions\ProcurementException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\StorePpmpItemRequest;
use App\Http\Requests\Procurement\StorePpmpRequest;
use App\Models\Procurement\ExpenseClass;
use App\Models\Procurement\FundSource;
use App\Models\Procurement\Item;
use App\Models\Procurement\Location;
use App\Models\Procurement\Office;
use App\Models\Procurement\Ppmp;
use App\Models\Procurement\ProcurementMode;
use App\Models\Procurement\Unit;
use App\Models\Procurement\PpmpItem;
use App\Models\Procurement\PpmpItemAttachment;
use App\Models\Procurement\PpmpItemDistribution;
use App\Services\Procurement\BudgetAllocationService;
use App\Services\Procurement\PpmpAttachmentService;
use Illuminate\Support\Facades\Storage;
use App\Services\Procurement\PpmpService;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PpmpController extends Controller
{
    public function __construct(
        protected PpmpService $ppmpService
    ) {}

    public function index(PpmpDataTable $dataTable)
    {
        return $dataTable->render('procurement.ppmp.index');
    }

    public function entry(Request $request)
    {
        return view('procurement.ppmp.extras.ppmp_entry', [
            'modalName' => 'PPMP_ENTRY_MODAL',
            'offices'   => Office::assignableTo($request->user())->get(),
            'types'     => PpmpType::cases(),
            'years'     => range(now()->year, now()->year + 2),
        ]);
    }

    public function store(StorePpmpRequest $request)
    {
        try {
            $ppmp = $this->ppmpService->create(
                Office::findOrFail($request->office_id),
                (int) $request->fiscal_year,
                $request->user(),
                PpmpType::tryFrom((string) $request->type) ?? PpmpType::Final,
                $request->remarks,
            );

            return response()->json([
                'status'  => 'success',
                'message' => "PPMP {$ppmp->ppmp_no} created.",
                'uuid'    => $ppmp->uuid,
                'url'     => route('procurement.ppmp.show', $ppmp),
            ]);
        } catch (ProcurementException $e) {
            // Business rule (e.g. office already has a PPMP for that year)
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }
    }

    /** PPMP details: header, procurement projects and workflow buttons. */
    public function show(Request $request, Ppmp $ppmp)
    {
        $this->authorizeView($request, $ppmp);

        $user = $request->user();
        $ppmp->load(['office.parent', 'paps.items.procurementMode', 'paps.items.fundSource', 'paps.items.unit', 'paps.items.attachments', 'paps.items.distributions', 'paps.items.item.unit',
            'paps.items.expenseClass', 'paps.items.location', 'items', 'signatories', 'divisionPpmps']);

        $hasOpenAmendment = Ppmp::where('amended_from_id', $ppmp->id)
            ->whereIn('status', [PpmpStatus::Draft, PpmpStatus::Submitted, PpmpStatus::Returned])
            ->exists();

        return view('procurement.ppmp.show', [
            'ppmp'       => $ppmp,
            'canEdit'    => $ppmp->status->isEditable() && $ppmp->isEditableBy($user),
            // Approval happens on the Division PPMP page; the head can return a section's PPMP here
            'canReturn'  => $ppmp->isApprovableBy($user),
            'canAmend'   => $ppmp->status === PpmpStatus::Approved && $ppmp->isEditableBy($user) && ! $hasOpenAmendment,
            // Amend only while the budget officer has an amendment period open
            'amendmentPeriod' => \App\Models\Procurement\PpmpAmendmentPeriod::openFor($ppmp->fiscal_year),
            'canDelete'  => $ppmp->status === PpmpStatus::Draft && $ppmp->isEditableBy($user)
                            && $user->canAccessPermission('menu.ppmp-destroy'),
            'versions'   => Ppmp::where('office_id', $ppmp->office_id)
                            ->where('fiscal_year', $ppmp->fiscal_year)
                            ->orderBy('version')
                            ->get(['uuid', 'ppmp_no', 'version', 'status']),
            'approver'   => ($id = $ppmp->office->approverId()) ? \App\Models\User::find($id) : null,
            'printSignatories' => $ppmp->printSignatories(),
            // Signatory suggestions: people of this office and the offices above it
            'signatoryPeople'  => $ppmp->office->signatoryPeople(),
            'canSetSignatories' => $ppmp->isEditableBy($user),
            'division'   => $ppmp->office->consolidatingOffice(),
            // Budget allocations from this office up, and what is left to plan per fund
            'budgetRows'   => $budgetRows = app(BudgetAllocationService::class)->checkPpmp($ppmp),
            'budgetLimits' => app(BudgetAllocationService::class)->limits($ppmp, $budgetRows),
        ]);
    }

    /** Printable PPMP in the GPPB revised format (browser Print / Save as PDF). */
    public function print(Request $request, Ppmp $ppmp)
    {
        $this->authorizeView($request, $ppmp);

        $ppmp->load(['office', 'paps.items.procurementMode', 'paps.items.fundSource', 'paps.items.unit', 'paps.items.attachments', 'signatories']);
        $signatories = $ppmp->printSignatories();

        return view('procurement.ppmp.print', [
            'title'      => "PPMP {$ppmp->ppmp_no} (Section copy)",
            'number'     => null,
            'type'       => $ppmp->type,
            'fiscalYear' => $ppmp->fiscal_year,
            'endUser'    => $ppmp->office->name,
            'paps'       => $ppmp->paps,
            'total'      => $ppmp->total_budget,
            'watermark'  => $ppmp->status === PpmpStatus::Approved ? 'SECTION COPY' : ($ppmp->status === PpmpStatus::Superseded ? 'SUPERSEDED' : 'DRAFT'),
            'prepared'   => $signatories['prepared'],
            'submitted'  => $signatories['submitted'],
            'footer'     => "Section PPMP {$ppmp->ppmp_no} · {$ppmp->status->label()}",
        ]);
    }

    /** Add / edit procurement project modal. */
    public function itemEntry(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);
        $item = $request->filled('id') ? $ppmp->items()->findOrFail($request->id) : null;

        // Active lookups, plus the ones already on the project even if deactivated since
        $activeOr = fn (string $model, ?int $current) => $model::where('is_active', true)
            ->when($current, fn ($q) => $q->orWhereKey($current))->orderBy('name')->get();

        // Standard items: active ones, plus the one already on the project even if deactivated since
        $budgetFund = $ppmp->office->department?->budget_fund;
        $catalog = Item::with(['unit', 'category.restrictedOffice'])
            ->where(fn ($q) => $q->where('is_active', true)->when($item?->item_id, fn ($q) => $q->orWhereKey($item->item_id)))
            ->orderBy('name')->get()
            // Restricted categories (e.g. ICT Equipment: MIS only, for COB) only for the office allowed
            ->filter(fn (Item $c) => ! $c->category || $c->category->allows($ppmp->office, $budgetFund) || $c->id === $item?->item_id)
            ->values();

        // Source of funds: the Corporate Operating Budget first and picked for a new project
        $fundSources = $this->orderedFunds($activeOr(FundSource::class, $item?->fund_source_id)
            ->filter(fn ($fund) => $fund->id === $item?->fund_source_id || ($fund->allows($ppmp->office)
                && (! ($budgetFund = $ppmp->office->department?->budget_fund) || $fund->fund_group === $budgetFund))));
        $defaultFundId = $item?->fund_source_id ?? $fundSources->first()?->id;

        return view('procurement.ppmp.extras.ppmp_item_entry', [
            'modalName'    => 'PPMP_ITEM_MODAL',
            'ppmp'         => $ppmp,
            'item'         => $item,
            // With their Budget Proposal performance indicators, for the project to count toward (Form A)
            'paps'         => $ppmp->paps->load('budgetPap.indicators'),
            'selectedPap'  => $request->integer('pap_id') ?: null,
            'projectTypes' => ProjectType::cases(),
            'allotments'   => \App\Enums\AllotmentClass::cases(),
            'modes'        => $activeOr(ProcurementMode::class, $item?->procurement_mode_id),
            // Only the fund the office's department is budgeted under (COB, or SIDA for SIDA departments)
            'fundSources'  => $fundSources,
            'defaultFundId' => $defaultFundId,
            'units'        => $activeOr(Unit::class, $item?->unit_id),
            // For the COB: Form B column of MOOE / semi-expendable projects, and where the budget is spent
            'expenseClasses' => ExpenseClass::where(fn ($q) => $q->where('is_active', true)->when($item?->expense_class_id, fn ($q) => $q->orWhereKey($item->expense_class_id)))->ordered()->get(),
            'locations'    => $activeOr(Location::class, $item?->location_id),
            'catalog'      => $catalog,
            // For the form script: what a standard item fills in (and locks)
            'standardItems' => $catalog->mapWithKeys(fn (Item $c) => [$c->id => [
                'name'    => $c->name,
                'unit_id' => $c->unit_id,
                'unit'    => $c->unit?->name,
                'cost'    => $c->standard_unit_cost !== null ? (float) $c->standard_unit_cost : null,
                'specs'   => $c->brief_specs,   // the project's "Size / brief specs"; the full TWG specs are kept with it
                'type'    => $c->project_type?->value,
                'expense' => $c->category?->expense_class_id,   // expense class a MOOE project on it starts with
                'twg'     => trim(($c->twg_reference ?? '') . ($c->twg_approved_at ? ' (' . $c->twg_approved_at->format('M d, Y') . ')' : '')),
            ]]),
            'budgetBase'   => $this->budgetBase($ppmp, $item),
        ]);
    }

    public function itemStore(StorePpmpItemRequest $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);
        $data = $request->safe()->except(['id', 'attachments', 'attachment_kinds']);

        return $this->attempt(function () use ($request, $ppmp, $data) {
            $item = $request->filled('id')
                ? $this->ppmpService->updateItem($ppmp->items()->findOrFail($request->id), $data)
                : $this->ppmpService->addItem($ppmp, $data);

            if ($request->hasFile('attachments')) {
                app(PpmpAttachmentService::class)->store($item, $request->file('attachments'), $request->input('attachment_kinds', []), $request->user());
            }

            return $request->filled('id') ? 'Procurement project updated.' : 'Procurement project added.';
        });
    }

    /** Download / view a project's attachment (anyone who can view the PPMP). */
    public function attachmentDownload(Request $request, Ppmp $ppmp, PpmpItemAttachment $attachment)
    {
        $this->authorizeView($request, $ppmp);
        abort_unless($attachment->item->ppmp_id === $ppmp->id, 404);

        $disk = Storage::disk(PpmpAttachmentService::DISK);
        abort_unless($disk->exists($attachment->path), 404, 'The file is missing.');

        // PDFs and images open in the browser; other files download
        return $disk->response($attachment->path, $attachment->original_name, [], str_starts_with((string) $attachment->mime_type, 'image/') || $attachment->mime_type === 'application/pdf' ? 'inline' : 'attachment');
    }

    public function attachmentDestroy(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);
        $this->validateJson($request, ['id' => ['required', 'integer']]);

        return $this->attempt(function () use ($request, $ppmp) {
            $attachment = PpmpItemAttachment::whereKey($request->id)->whereHas('item', fn ($q) => $q->where('ppmp_id', $ppmp->id))->firstOrFail();
            app(PpmpAttachmentService::class)->delete($attachment);

            return "Removed \"{$attachment->original_name}\".";
        });
    }

    /**
     * Who gets this project's items (e.g. MIS: which offices receive the laptops). Not part of the
     * PPMP / APP, so its unit can keep it current at any status; later used for ICS / PAR.
     */
    public function distributionEntry(Request $request, Ppmp $ppmp, PpmpItem $item)
    {
        $this->authorizeView($request, $ppmp);
        abort_unless($item->ppmp_id === $ppmp->id, 404);

        return view('procurement.ppmp.extras.ppmp_distribution', [
            'ppmp'    => $ppmp,
            'item'    => $item->load(['distributions.office', 'unit']),
            // Units of the PPMP's region (LM or VIS), grouped by department
            'groups'  => Office::groupedByDepartment($ppmp->region),
            'canEdit' => $ppmp->isEditableBy($request->user()),
        ]);
    }

    public function distributionStore(Request $request, Ppmp $ppmp, PpmpItem $item)
    {
        abort_unless($item->ppmp_id === $ppmp->id, 404);
        if (! $ppmp->isEditableBy($request->user())) {
            $this->deny($request, 'Only the office that owns this PPMP can change its distribution.');
        }

        $data = $this->validateJson($request, [
            'rows'             => ['nullable', 'array', 'max:200'],
            'rows.*.office_id' => ['required', 'integer', 'exists:offices,id'],
            'rows.*.quantity'  => ['required', 'numeric', 'gt:0'],
            'rows.*.recipient' => ['nullable', 'string', 'max:255'],
            'rows.*.remarks'   => ['nullable', 'string', 'max:500'],
        ], [], ['rows.*.office_id' => 'office', 'rows.*.quantity' => 'quantity']);

        $rows = collect($data['rows'] ?? []);

        // Only units of the PPMP's region (offices already on the list may stay)
        $allowed = collect(Office::groupedByDepartment($ppmp->region))->flatMap(fn ($g) => collect($g['units'])->pluck('office.id'))
            ->merge(PpmpItemDistribution::where('line_uuid', $item->line_uuid)->pluck('office_id'));
        if ($rows->pluck('office_id')->map(fn ($id) => (int) $id)->diff($allowed)->isNotEmpty()) {
            return response()->json(['status' => 'error', 'message' => "Only {$ppmp->region->short()} offices can receive items of this PPMP."], 422);
        }

        $total = $rows->sum(fn ($r) => (float) $r['quantity']);

        if ($item->quantity !== null && $total > (float) $item->quantity + 0.0001) {
            return response()->json(['status' => 'error', 'message' => 'The distribution (' . rtrim(rtrim(number_format($total, 2), '0'), '.') . ') is more than the project quantity (' . rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') . ').'], 422);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($item, $rows, $request) {
            // End-users are assigned at delivery (ICS / PAR); keep any already recorded for the office
            $recipients = PpmpItemDistribution::where('line_uuid', $item->line_uuid)->whereNotNull('recipient')->pluck('recipient', 'office_id');
            PpmpItemDistribution::where('line_uuid', $item->line_uuid)->delete();
            foreach ($rows as $row) {
                $row['recipient'] = $row['recipient'] ?? $recipients[$row['office_id']] ?? null;
                PpmpItemDistribution::create($row + ['line_uuid' => $item->line_uuid, 'created_by' => $request->user()->id]);
            }
        });

        activity()->causedBy($request->user())->performedOn($item)->log("updated the distribution of \"{$item->description}\" ({$rows->count()} offices)");

        return response()->json(['status' => 'success', 'message' => 'Distribution saved.']);
    }

    /** Market Scoping Checklist dialog of one project, opened from its menu. */
    public function marketScopingEntry(Request $request, Ppmp $ppmp, PpmpItem $item)
    {
        $this->authorizeView($request, $ppmp);
        abort_unless($item->ppmp_id === $ppmp->id, 404);

        return view('procurement.ppmp.extras.ppmp_market_scoping_entry', [
            'ppmp'    => $ppmp,
            'item'    => $item,
            'canEdit' => $ppmp->status->isEditable() && $ppmp->isEditableBy($request->user()),
        ]);
    }

    public function marketScopingStore(Request $request, Ppmp $ppmp, PpmpItem $item)
    {
        $this->authorizeEdit($request, $ppmp);
        abort_unless($item->ppmp_id === $ppmp->id, 404);
        $data = $this->validateJson($request, StorePpmpItemRequest::marketScopingRules(), [], [
            'market_scoping.period_from' => 'market scoping period (from)',
            'market_scoping.period_to'   => 'market scoping period (to)',
        ]);

        return $this->attempt(function () use ($item, $data) {
            $this->ppmpService->saveMarketScoping($item, $data['market_scoping'] ?? []);

            return 'Market Scoping Checklist saved.';
        });
    }

    /** GPPB Market Scoping Checklist of one procurement project, printable. */
    public function marketScopingPrint(Request $request, Ppmp $ppmp, PpmpItem $item)
    {
        $this->authorizeView($request, $ppmp);
        abort_unless($item->ppmp_id === $ppmp->id, 404);

        return $this->marketScopingView($ppmp, collect([$item->load('attachments')]));
    }

    /** Every project's Market Scoping Checklist, one per page, in PAP order. */
    public function marketScopingPrintAll(Request $request, Ppmp $ppmp)
    {
        $this->authorizeView($request, $ppmp);
        $ppmp->load('paps.items.attachments');

        return $this->marketScopingView($ppmp, $ppmp->paps->flatMap->items);
    }

    protected function marketScopingView(Ppmp $ppmp, \Illuminate\Support\Collection $items)
    {
        $signatories = $ppmp->load('office')->printSignatories();

        // End-user as the office writes it: department-unit, e.g. "PPSPD-MIS" (just the acronym for a department)
        $office = $ppmp->office;
        $department = $office->department;
        $endUser = collect([$department?->acronym, $department?->id !== $office->id ? $office->acronym : null])->filter()->implode('-')
            ?: $office->name;

        return view('procurement.ppmp.market_scoping_print', [
            'ppmp'     => $ppmp,
            'items'    => $items,
            'prepared' => $signatories['prepared'],
            'head'     => $signatories['submitted'],
            'endUser'  => $endUser,
        ]);
    }

    /** Prepared by / Submitted by printed on the PPMP; the home office may set them any time. */
    public function signatories(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);
        $data = $this->validateJson($request, array_fill_keys(Ppmp::SIGNATORY_FIELDS, ['nullable', 'string', 'max:255']));

        $ppmp->update($data + ['updated_by' => $request->user()->id]);
        activity()->causedBy($request->user())->performedOn($ppmp)->log("set the signatories of {$ppmp->ppmp_no}");

        return response()->json(['status' => 'success', 'message' => 'Signatories saved.']);
    }

    /** Add PAP modal: pick one of the office's PAPs in its department's Budget Proposal. */
    public function papEntry(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);

        return view('procurement.ppmp.extras.ppmp_pap_entry', [
            'modalName' => 'PPMP_PAP_MODAL',
            'ppmp'      => $ppmp,
            'proposal'  => $ppmp->budgetProposal(),
            'available' => $this->ppmpService->availablePaps($ppmp),
        ]);
    }

    public function papStore(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);
        $data = $this->validateJson($request, ['budget_pap_id' => ['required', 'integer', 'exists:budget_paps,id']], [], ['budget_pap_id' => 'PAP']);

        return $this->attempt(function () use ($ppmp, $data) {
            $pap = $this->ppmpService->usePap($ppmp, \App\Models\Procurement\BudgetPap::findOrFail($data['budget_pap_id']));

            return "{$pap->label()} added to the PPMP.";
        });
    }

    /** Last year's projects not awarded, to rebudget into this PPMP. */
    public function rebudgetEntry(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);

        return view('procurement.ppmp.extras.ppmp_rebudget_entry', [
            'ppmp'       => $ppmp->load('paps.budgetPap'),
            'candidates' => $this->ppmpService->rebudgetCandidates($ppmp),
        ]);
    }

    public function rebudgetStore(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);
        $data = $this->validateJson($request, ['item_id' => ['required', 'integer'], 'ppmp_pap_id' => ['required', 'integer']], [], ['ppmp_pap_id' => 'PAP']);

        return $this->attempt(function () use ($ppmp, $data) {
            $old = \App\Models\Procurement\PpmpItem::findOrFail($data['item_id']);
            $this->ppmpService->rebudget($ppmp, $old, (int) $data['ppmp_pap_id']);

            return "\"{$old->description}\" rebudgeted from FY {$old->ppmp->fiscal_year}. Check its price and dates.";
        });
    }

    public function papDestroy(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);
        $this->validateJson($request, ['id' => ['required', 'integer']]);

        return $this->attempt(function () use ($request, $ppmp) {
            $this->ppmpService->removePap($ppmp->paps()->findOrFail($request->id));

            return 'PAP removed.';
        });
    }

    public function itemDestroy(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);
        $this->validateJson($request, ['id' => ['required', 'integer']]);

        return $this->attempt(function () use ($request, $ppmp) {
            $this->ppmpService->removeItem($ppmp->items()->findOrFail($request->id));

            return 'Procurement project removed.';
        });
    }

    public function submit(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);

        return $this->attempt(function () use ($request, $ppmp) {
            if ($ppmp->amended_from_id) {
                $this->assertAmendmentOpen($ppmp);
            }
            $this->ppmpService->submit($ppmp, $request->user(), $request->input('remarks'));

            return "PPMP {$ppmp->ppmp_no} submitted for approval.";
        });
    }

    /** Amendments are started and submitted only while the budget officer has an amendment period open. */
    protected function assertAmendmentOpen(Ppmp $ppmp): void
    {
        if (! \App\Models\Procurement\PpmpAmendmentPeriod::openFor($ppmp->fiscal_year)) {
            throw new ProcurementException("FY {$ppmp->fiscal_year} PPMPs cannot be amended now: no amendment period is open. The budget officer sets it.");
        }
    }

    public function returnToOffice(Request $request, Ppmp $ppmp)
    {
        $this->authorizeView($request, $ppmp);
        $this->validateJson($request, ['remarks' => ['required', 'string', 'max:1000']], [
            'remarks.required' => 'Please state the reason for returning the PPMP.',
        ]);

        return $this->attempt(function () use ($request, $ppmp) {
            $this->ppmpService->returnToOffice($ppmp, $request->user(), $request->input('remarks'));

            return "PPMP {$ppmp->ppmp_no} returned to the office.";
        });
    }

    public function amend(Request $request, Ppmp $ppmp)
    {
        $this->authorizeEdit($request, $ppmp);

        try {
            $this->assertAmendmentOpen($ppmp);
            // An approved Indicative PPMP is amended into the Final one once the GAA is approved
            $copy = $this->ppmpService->amend($ppmp, $request->user(), PpmpType::tryFrom((string) $request->input('type')), $request->input('remarks'));

            return response()->json([
                'status'  => 'success',
                'message' => "Amendment {$copy->ppmp_no} created as a draft.",
                'url'     => route('procurement.ppmp.show', $copy),
            ]);
        } catch (ProcurementException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }
    }

    public function destroy(Request $request)
    {
        $this->validateJson($request, ['id' => ['required', 'string']]);
        $ppmp = Ppmp::where('uuid', $request->id)->firstOrFail();
        $this->authorizeEdit($request, $ppmp);

        return $this->attempt(function () use ($ppmp) {
            $this->ppmpService->deleteDraft($ppmp);

            return "PPMP {$ppmp->ppmp_no} deleted.";
        });
    }

    /** Run a service call; business-rule errors become a 422 message for the user. */
    /**
     * Per fund (COB / SIDA): centavos left for this PPMP before the project being edited,
     * i.e. the tightest allocation minus the rest of the PPMP. No key = no allocation.
     */
    protected function budgetBase(Ppmp $ppmp, ?\App\Models\Procurement\PpmpItem $item): array
    {
        $itemFund = $item?->fundSource?->fund_group?->value;

        return collect(app(BudgetAllocationService::class)->limits($ppmp))
            ->map(fn ($limit, $fund) => [
                'left'   => $limit['available'] - $limit['mine'] + ($fund === $itemFund ? \App\Support\Money::toCents($item->estimated_budget) : 0),
                'office' => $limit['department']->shortName(),
            ])->all();
    }

    /** Fund sources with the Corporate Operating Budget (code COB) first, the rest by name. */
    protected function orderedFunds(\Illuminate\Support\Collection $funds): \Illuminate\Support\Collection
    {
        return $funds->sortBy(fn ($fund) => [$fund->code === 'COB' ? 0 : 1, $fund->name])->values();
    }

    protected function attempt(Closure $action): JsonResponse
    {
        try {
            return response()->json(['status' => 'success', 'message' => $action()]);
        } catch (ProcurementException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }
    }

    protected function authorizeView(Request $request, Ppmp $ppmp): void
    {
        if (! Ppmp::visibleTo($request->user())->whereKey($ppmp->id)->exists()) {
            $this->deny($request, 'You do not have access to this PPMP.');
        }
    }

    /** Only the home office may change a PPMP (other offices only view it, e.g. for PRs). */
    protected function authorizeEdit(Request $request, Ppmp $ppmp): void
    {
        if (! $ppmp->isEditableBy($request->user())) {
            $this->deny($request, 'Only the home office can change this PPMP.');
        }
    }

    /** 403 as JSON for AJAX calls (the app only renders JSON errors for api/*), a normal error page otherwise. */
    protected function deny(Request $request, string $message): never
    {
        abort($request->expectsJson()
            ? response()->json(['status' => 'error', 'message' => $message], 403)
            : 403, $message);
    }

    /** Validate and answer with the same JSON shape as the FormRequests on failure. */
    protected function validateJson(Request $request, array $rules, array $messages = [], array $attributes = []): array
    {
        $validator = Validator::make($request->all(), $rules, $messages, $attributes);

        if ($validator->fails()) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422));
        }

        return $validator->validated();
    }
}
