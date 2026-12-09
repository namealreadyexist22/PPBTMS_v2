<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\BudgetProposalStatus;
use App\Exceptions\ProcurementException;
use App\Http\Controllers\Controller;
use App\Models\Procurement\BudgetLine;
use App\Models\Procurement\BudgetPap;
use App\Models\Procurement\BudgetProposal;
use App\Models\Procurement\ExpenseClass;
use App\Models\Procurement\FundSource;
use App\Models\Procurement\Location;
use App\Models\Procurement\Office;
use App\Models\User;
use App\Services\Procurement\BudgetProposalService;
use App\Services\Procurement\CobReportService;
use App\Services\Procurement\CobSignatoryService;
use App\Support\Money;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Budget Proposal of a department: its offices' PAP titles, budget lines (MOOE not procured) and
 * performance targets (Form A); submitted to the evaluator, who gives the PAP codes and evaluates it.
 * Its printout (Summary, Forms A, B, C) and who submits it are here too.
 */
class BudgetProposalController extends Controller
{
    public function __construct(
        protected BudgetProposalService $proposals
    ) {}

    /** The departments' proposals for a year: the user's own department, or every one for the evaluators and budget office. */
    public function index(Request $request)
    {
        $user = $request->user();
        $fiscalYear = (int) ($request->input('fy') ?: now()->year + 1);
        $seesAll = $this->proposals->canEvaluate($user) || $user->canAccessPermission('manage budget');
        $offices = Office::active()->get()->keyBy('id');

        $departments = Office::active()->where('type', 'department')->get()
            ->filter(fn (Office $d) => $seesAll || $user->hasRole('Super Admin') || in_array((int) $user->office_id, $d->departmentOfficeIds(), true))
            ->sortBy(fn (Office $d) => $d->code ?? collect($d->departmentOfficeIds())->map(fn ($id) => $offices->get($id)?->code)->filter()->min() ?? 'zzzzz')
            ->values();

        $proposals = BudgetProposal::where('fiscal_year', $fiscalYear)->whereIn('department_id', $departments->pluck('id'))
            ->withCount('paps')->get()->keyBy('department_id');
        $lineTotals = BudgetLine::whereHas('pap.proposal', fn ($q) => $q->where('fiscal_year', $fiscalYear))->with('pap:id,budget_proposal_id')->get()
            ->groupBy(fn ($l) => $l->pap->budget_proposal_id)->map(fn ($lines) => $lines->sum(fn ($l) => Money::toCents($l->amount)));

        return view('procurement.budget_proposals.index', [
            'fiscalYear' => $fiscalYear,
            'years'      => range(now()->year - 1, now()->year + 2),
            'rows'       => $departments->map(fn (Office $d) => [
                'department' => $d,
                'proposal'   => $proposals->get($d->id),
                'lines'      => ($p = $proposals->get($d->id)) ? ($lineTotals[$p->id] ?? 0) : 0,
                'canOpen'    => $proposals->has($d->id) || $user->hasRole('Super Admin') || in_array((int) $user->office_id, $d->departmentOfficeIds(), true),
            ]),
            'canEvaluate' => $this->proposals->canEvaluate($user),
            // The year's budget call; outside it no proposal can be started
            'period'      => $this->proposals->period($fiscalYear),
            'canStart'    => $this->proposals->closedMessage($fiscalYear) === null,
        ]);
    }

    /** Open the department's proposal for the year, starting it when missing (its own staff). */
    public function open(Request $request)
    {
        $data = $this->validateJson($request, ['department_id' => ['required', 'integer', 'exists:offices,id'], 'fiscal_year' => ['required', 'integer', 'between:2000,2100']]);
        $department = Office::findOrFail($data['department_id']);
        abort_unless($department->isDepartment(), 422);
        $user = $request->user();

        $existing = BudgetProposal::where('department_id', $department->id)->where('fiscal_year', $data['fiscal_year'])->first();
        if (! $existing && ! $user->hasRole('Super Admin') && ! in_array((int) $user->office_id, $department->departmentOfficeIds(), true)) {
            $this->deny($request, "Only {$department->shortName()} can start its Budget Proposal.");
        }
        // Started only within the year's budget call
        if (! $existing && ($message = $this->proposals->closedMessage((int) $data['fiscal_year']))) {
            return response()->json(['status' => 'error', 'message' => $message], 422);
        }

        $proposal = $existing ?? $this->proposals->forDepartment($department, (int) $data['fiscal_year'], $user);

        return response()->json(['status' => 'success', 'url' => route('procurement.budget-proposals.show', $proposal)]);
    }

    public function show(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeView($request, $proposal);
        $proposal->load(['department', 'paps.office', 'paps.budgetLines.expenseClass', 'paps.budgetLines.location', 'paps.budgetLines.fundSource', 'submitter', 'evaluator']);
        $proposal->paps->loadCount(['indicators', 'ppmpPaps']);
        $department = $proposal->department;
        $archived = $this->proposals->isArchived($proposal);
        $canEvaluate = ! $archived && $this->proposals->canEvaluate($user) && $proposal->status === BudgetProposalStatus::Submitted;

        // Offices of the department that can have PAPs, top down, each with its PAPs
        $units = collect(Office::groupedByDepartment())->firstWhere('department.id', $department->id)['units'] ?? [];
        $papsByOffice = $proposal->paps->groupBy('office_id');
        // What the PPMPs (latest versions, drafts too) put under each PAP: [budget_pap_id => [co, mooe]]
        $planned = app(CobReportService::class)->itemsByPap($department->departmentOfficeIds(), $proposal->fiscal_year, true)
            ->map(fn ($items) => [
                'co'   => $items->filter(fn ($i) => $i->allotment_class === \App\Enums\AllotmentClass::Co)->sum(fn ($i) => Money::toCents($i->estimated_budget)),
                'mooe' => $items->reject(fn ($i) => $i->allotment_class === \App\Enums\AllotmentClass::Co)->sum(fn ($i) => Money::toCents($i->estimated_budget)),
            ]);

        return view('procurement.budget_proposals.show', [
            'proposal'     => $proposal,
            'department'   => $department,
            'offices'      => collect($units)->filter(fn ($u) => $u['office']->code || $papsByOffice->has($u['office']->id))->values(),
            'papsByOffice' => $papsByOffice,
            'planned'      => $planned,
            'myOffices'    => $this->proposals->isWritable($proposal) ? $this->proposals->officesFor($proposal, $user) : collect(),
            'editable'     => $this->proposals->isWritable($proposal),
            // The year's budget call: shown with the days left, or why it is locked
            'period'       => $this->proposals->period($proposal->fiscal_year),
            'canEditPap'   => fn (BudgetPap $pap) => $this->proposals->canEditPap($pap->setRelation('proposal', $proposal), $user),
            'canSubmit'    => $this->proposals->canSubmit($proposal, $user),
            'canEvaluate'  => $canEvaluate,
            'archived'     => $archived,
            'canReturn'    => ! $archived && $this->proposals->canEvaluate($user) && in_array($proposal->status, [BudgetProposalStatus::Submitted, BudgetProposalStatus::Evaluated], true),
            'suggested'    => $canEvaluate ? $this->proposals->suggestCodes($proposal) : [],
            // Who submits the printed proposal (none set: the department head)
            'canSetSubmitters' => $this->proposals->isOfDepartment($proposal, $user) || $user->canAccessPermission('manage budget'),
            'submitterIds' => app(CobSignatoryService::class)->submitterIds($department),
            'submitters'   => app(CobSignatoryService::class)->submitters($department),
            'users'        => User::where('is_activated', true)->orderBy('fname')->orderBy('lname')->get(['id', 'fullname', 'designation']),
            'lineTotal'    => $proposal->paps->flatMap->budgetLines->sum(fn ($l) => Money::toCents($l->amount)),
            'budgetRows'   => $this->budgetRows($proposal),
        ]);
    }

    /** The printout: Summary, Performance Contract (Form A), Details of MOOE (Form B) and of CO (Form C). */
    public function print(Request $request, BudgetProposal $proposal)
    {
        $this->authorizeView($request, $proposal);
        $drafts = $request->boolean('drafts');
        $department = $proposal->department;

        return view('procurement.budget.cob_proposal', app(CobReportService::class)->proposal($department, $proposal->fiscal_year, $drafts) + [
            'fiscalYear'  => $proposal->fiscal_year,
            'drafts'      => $drafts,
            'years'       => [],
            'departments' => collect(),
            'signatories' => app(CobSignatoryService::class)->all(),
            'submitters'  => app(CobSignatoryService::class)->submitters($department),
            'proposalUrl' => fn (Office $d, array $query) => route('procurement.budget-proposals.print', [$proposal] + $query),
            'backUrl'     => route('procurement.budget-proposals.show', $proposal),
        ]);
    }

    // ----- PAPs -----

    /** Add a PAP (title) for one of the user's offices, or rename one. */
    public function papStore(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeView($request, $proposal);
        $data = $this->validateJson($request, [
            'id'        => ['nullable', 'integer'],
            'office_id' => ['nullable', 'integer'],
            'title'     => ['required', 'string', 'max:255'],
        ], [], ['title' => 'PAP title']);

        return $this->attempt(function () use ($request, $proposal, $user, $data) {
            if ($request->filled('id')) {
                $pap = $this->papOf($proposal, $request->integer('id'));
                $this->assertCanEditPap($request, $pap, $user);
                $this->proposals->renamePap($pap, $data['title']);

                return 'PAP renamed.';
            }

            $office = $this->proposals->officesFor($proposal, $user)->firstWhere('id', (int) ($data['office_id'] ?? 0));
            if (! $office) {
                throw new ProcurementException('You can add PAPs for your own office only.');
            }
            $this->proposals->addPap($proposal, $office, $data['title']);

            return "PAP added for {$office->shortName()}.";
        });
    }

    public function papDestroy(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeView($request, $proposal);
        $pap = $this->papOf($proposal, $request->integer('id'));
        $this->assertCanEditPap($request, $pap, $user);

        return $this->attempt(function () use ($pap) {
            $this->proposals->removePap($pap);

            return 'PAP removed.';
        });
    }

    /** A PAP's Performance Contract entry (Form A), as its own page. */
    public function performance(Request $request, BudgetProposal $proposal, int $pap)
    {
        $user = $this->authorizeView($request, $proposal);
        $pap = $this->papOf($proposal, $pap)->load(['indicators', 'office']);

        // Targets from the PPMP projects linked to each indicator (the office's latest PPMP, whatever its status)
        $projects = app(\App\Services\Procurement\CobReportService::class)
            ->itemsByPap([$pap->office_id], $proposal->fiscal_year, drafts: true)->get($pap->id, collect());
        $linked = $pap->indicators->mapWithKeys(function ($indicator) use ($projects, $proposal) {
            $mine = $projects->where('budget_pap_indicator_id', $indicator->id)->values();

            return $mine->isEmpty() ? [] : [$indicator->id => ['targets' => $indicator->targetsFrom($mine, $proposal->fiscal_year), 'projects' => $mine]];
        });

        return view('procurement.budget_proposals.performance', [
            'proposal' => $proposal->load('department'),
            'pap'      => $pap,
            'linked'   => $linked,
            // To go to another PAP of the same office, with how many indicators each has
            'paps'     => $proposal->paps()->where('office_id', $pap->office_id)->withCount('indicators')->get(),
            'canEdit'  => $this->proposals->canEditPap($pap, $user),
        ]);
    }

    public function performanceStore(Request $request, BudgetProposal $proposal, int $pap)
    {
        $user = $this->authorizeView($request, $proposal);
        $pap = $this->papOf($proposal, $pap);
        $this->assertCanEditPap($request, $pap, $user);
        $data = $this->validateJson($request, [
            'indicators'               => ['nullable', 'array', 'max:100'],
            'indicators.*.id'          => ['nullable', 'integer'],
            'indicators.*.target_type' => ['nullable', 'in:' . \App\Models\Procurement\BudgetPapIndicator::CUMULATIVE . ',' . \App\Models\Procurement\BudgetPapIndicator::MAINTAINED],
            'indicators.*.description' => ['nullable', 'string', 'max:3000'],
            'indicators.*.indicator'   => ['nullable', 'string', 'max:500'],
            'indicators.*.q1'          => ['nullable', 'string', 'max:30'],
            'indicators.*.q2'          => ['nullable', 'string', 'max:30'],
            'indicators.*.q3'          => ['nullable', 'string', 'max:30'],
            'indicators.*.q4'          => ['nullable', 'string', 'max:30'],
            'indicators.*.total'       => ['nullable', 'string', 'max:30'],
        ], [], ['indicators.*.indicator' => 'performance indicator']);

        return $this->attempt(function () use ($pap, $data) {
            $this->proposals->savePerformance($pap, $data['indicators'] ?? []);

            return "Performance targets of \"{$pap->title}\" saved.";
        });
    }

    // ----- Budget lines -----

    public function lineEntry(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeView($request, $proposal);
        $line = $request->filled('id') ? $this->lineOf($proposal, $request->integer('id')) : null;
        $pap = $line?->pap ?? $this->papOf($proposal, $request->integer('pap_id'));
        $this->assertCanEditPap($request, $pap, $user);

        $activeOr = fn (string $model, ?int $current) => $model::where(fn ($q) => $q->where('is_active', true)->when($current, fn ($q) => $q->orWhereKey($current)));
        $budgetFund = $proposal->department->budget_fund;
        $fundSources = $activeOr(FundSource::class, $line?->fund_source_id)->get()
            ->filter(fn ($fund) => $fund->id === $line?->fund_source_id || ($fund->allows($pap->office) && (! $budgetFund || $fund->fund_group === $budgetFund)))
            ->sortBy(fn ($fund) => [$fund->code === 'COB' ? 0 : 1, $fund->name])->values();

        return view('procurement.budget_proposals.extras.line_entry', [
            'proposal'       => $proposal,
            'line'           => $line,
            'pap'            => $pap,
            // The same office's PAPs, to move a line to another
            'paps'           => $proposal->paps()->where('office_id', $pap->office_id)->get(),
            'expenseClasses' => $activeOr(ExpenseClass::class, $line?->expense_class_id)->ordered()->get(),
            'locations'      => $activeOr(Location::class, $line?->location_id)->orderBy('name')->get(),
            'fundSources'    => $fundSources,
            'defaultFundId'  => $line?->fund_source_id ?? $fundSources->first()?->id,
            // Left before this line (an edited line's own amount added back); null: no allocation set
            'budgetLeft'     => ($row = $this->budgetRows($proposal)->first()) ? $row['remaining'] + ($line ? Money::toCents($line->amount) : 0) : null,
        ]);
    }

    public function lineStore(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeView($request, $proposal);
        $request->merge(collect(['amount', 'airfare', 'tev'])->mapWithKeys(fn ($f) => [$f => str_replace(',', '', (string) $request->input($f))])->all());
        $data = $this->validateJson($request, [
            'id'               => ['nullable', 'integer'],
            'budget_pap_id'    => ['required', 'integer'],
            'expense_class_id' => ['required', 'integer', 'exists:expense_classes,id'],
            'location_id'      => ['nullable', 'integer', 'exists:locations,id'],
            'fund_source_id'   => ['required', 'integer', 'exists:fund_sources,id'],
            'description'      => ['nullable', 'string', 'max:1000'],   // a label only; the printouts total by expense class
            'amount'           => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'airfare'          => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],   // Traveling Expenses only
            'tev'              => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'remarks'          => ['nullable', 'string', 'max:1000'],
        ], [], ['tev' => 'TEV', 'budget_pap_id' => 'PAP', 'expense_class_id' => 'expense class', 'location_id' => 'location', 'fund_source_id' => 'source of funds']);

        $pap = $this->papOf($proposal, (int) $data['budget_pap_id']);
        $line = $request->filled('id') ? $this->lineOf($proposal, $request->integer('id')) : null;
        $this->assertCanEditPap($request, $line?->pap ?? $pap, $user);
        $this->assertCanEditPap($request, $pap, $user);

        return $this->attempt(function () use ($pap, $data, $line) {
            $this->proposals->saveBudgetLine($pap, $data, $line);

            return $line ? 'Budget line updated.' : 'Budget line added.';
        });
    }

    public function lineDestroy(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeView($request, $proposal);
        $line = $this->lineOf($proposal, $request->integer('id'));
        $this->assertCanEditPap($request, $line->pap, $user);

        return $this->attempt(function () use ($line) {
            $this->proposals->removeBudgetLine($line);

            return 'Budget line removed.';
        });
    }

    // ----- Workflow -----

    public function submit(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeView($request, $proposal);
        if (! $this->proposals->isOfDepartment($proposal, $user)) {
            $this->deny($request, "Only {$proposal->department->shortName()} can submit its Budget Proposal.");
        }

        return $this->attempt(function () use ($proposal, $user) {
            $this->proposals->submit($proposal, $user);
            activity()->causedBy($user)->performedOn($proposal)->log("submitted the FY {$proposal->fiscal_year} Budget Proposal of {$proposal->department->shortName()}");

            return 'Budget Proposal submitted for evaluation.';
        });
    }

    /** The evaluator saves the PAP codes. */
    public function codes(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeEvaluator($request);
        $data = $this->validateJson($request, ['codes' => ['nullable', 'array'], 'codes.*' => ['nullable', 'string', 'max:50']]);

        return $this->attempt(function () use ($proposal, $user, $data) {
            $this->proposals->setCodes($proposal, $data['codes'] ?? [], $user);

            return 'PAP codes saved.';
        });
    }

    /** The evaluator's note on one PAP or budget line: what the department should fix. */
    public function note(Request $request, BudgetProposal $proposal)
    {
        $this->authorizeEvaluator($request);
        $data = $this->validateJson($request, ['type' => ['required', 'in:pap,line'], 'id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:1000']]);
        $item = $data['type'] === 'pap' ? $this->papOf($proposal, $data['id']) : $this->lineOf($proposal, $data['id']);

        return $this->attempt(function () use ($proposal, $item, $data) {
            $this->proposals->setReviewNote($proposal, $item, $data['note'] ?? null);

            return 'Note saved.';
        });
    }

    /** The evaluators' queue for a fiscal year (default: the earliest open year with proposals to evaluate), by status. */
    public function review(Request $request)
    {
        $this->authorizeEvaluator($request);
        $status = BudgetProposalStatus::tryFrom((string) $request->input('status')) ?? BudgetProposalStatus::Submitted;
        $fiscalYear = (int) ($request->input('fy') ?: BudgetProposal::where('status', BudgetProposalStatus::Submitted)->where('fiscal_year', '>=', now()->year)->min('fiscal_year') ?: now()->year + 1);

        $proposals = BudgetProposal::where('fiscal_year', $fiscalYear)->where('status', $status)->with('department')->withCount('paps')
            ->orderBy($status === BudgetProposalStatus::Evaluated ? 'evaluated_at' : 'submitted_at', $status === BudgetProposalStatus::Submitted ? 'asc' : 'desc')
            ->get();
        $lineTotals = BudgetLine::whereHas('pap', fn ($q) => $q->whereIn('budget_proposal_id', $proposals->pluck('id')))->with('pap:id,budget_proposal_id')->get()
            ->groupBy(fn ($l) => $l->pap->budget_proposal_id)->map(fn ($lines) => $lines->sum(fn ($l) => Money::toCents($l->amount)));
        $notes = BudgetPap::whereIn('budget_proposal_id', $proposals->pluck('id'))->whereNotNull('review_note')->selectRaw('budget_proposal_id, count(*) as n')->groupBy('budget_proposal_id')->pluck('n', 'budget_proposal_id');
        $lineNotes = BudgetLine::whereNotNull('review_note')->whereHas('pap', fn ($q) => $q->whereIn('budget_proposal_id', $proposals->pluck('id')))->with('pap:id,budget_proposal_id')->get()
            ->countBy(fn ($l) => $l->pap->budget_proposal_id);

        return view('procurement.budget_proposals.review', [
            'status'     => $status,
            'fiscalYear' => $fiscalYear,
            'years'      => range(now()->year - 1, now()->year + 2),
            'archived'   => $fiscalYear < now()->year,
            'statuses'   => [BudgetProposalStatus::Submitted, BudgetProposalStatus::Returned, BudgetProposalStatus::Evaluated],
            'counts'     => BudgetProposal::toBase()->where('fiscal_year', $fiscalYear)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'rows'     => $proposals->map(fn (BudgetProposal $p) => [
                'proposal' => $p,
                'lines'    => $lineTotals[$p->id] ?? 0,
                'notes'    => ($notes[$p->id] ?? 0) + ($lineNotes[$p->id] ?? 0),
                'budget'   => ($rows = $this->budgetRows($p))->isEmpty() ? null : ['left' => $rows->sum('remaining'), 'amount' => $rows->sum('amount')],
            ]),
        ]);
    }

    public function evaluate(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeEvaluator($request);

        return $this->attempt(function () use ($proposal, $user) {
            $this->proposals->evaluate($proposal, $user);
            activity()->causedBy($user)->performedOn($proposal)->log("evaluated the FY {$proposal->fiscal_year} Budget Proposal of {$proposal->department->shortName()}");

            return 'Budget Proposal evaluated.';
        });
    }

    public function returnToDepartment(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeEvaluator($request);
        $data = $this->validateJson($request, ['remarks' => ['required', 'string', 'max:1000']], ['remarks.required' => 'Please state why it is returned.']);

        return $this->attempt(function () use ($proposal, $user, $data) {
            $this->proposals->returnToDepartment($proposal, $user, $data['remarks']);

            return "Budget Proposal returned to {$proposal->department->shortName()}.";
        });
    }

    /** Who submits the printed proposal (up to two; none = the department head). */
    public function submitters(Request $request, BudgetProposal $proposal)
    {
        $user = $this->authorizeView($request, $proposal);
        if (! $this->proposals->isOfDepartment($proposal, $user) && ! $user->canAccessPermission('manage budget')) {
            $this->deny($request, 'You cannot set who submits this Budget Proposal.');
        }
        $data = $this->validateJson($request, ['users' => ['nullable', 'array', 'max:2'], 'users.*' => ['integer', 'exists:users,id']], ['users.max' => 'Pick at most two people.']);

        app(CobSignatoryService::class)->setSubmitters($proposal->department, $data['users'] ?? []);
        activity()->causedBy($user)->log("set who submits the budget proposal of {$proposal->department->shortName()}");

        return response()->json(['status' => 'success', 'message' => 'Submitted by saved.']);
    }

    // ----- Helpers -----

    /** The department's allocations for the year: [['fund', 'amount', 'used', 'remaining'], ...] in centavos (PPMPs and budget lines). */
    protected function budgetRows(BudgetProposal $proposal): \Illuminate\Support\Collection
    {
        $budget = app(\App\Services\Procurement\BudgetAllocationService::class);

        return \App\Models\Procurement\BudgetAllocation::where('department_id', $proposal->department_id)->where('fiscal_year', $proposal->fiscal_year)->get()
            ->map(function ($allocation) use ($budget, $proposal) {
                $amount = Money::toCents((string) $allocation->setRelation('department', $proposal->department)->amount);
                $used = $budget->usedCents($allocation);

                return ['fund' => $allocation->fund_group, 'amount' => $amount, 'used' => $used, 'remaining' => $amount - $used];
            });
    }

    protected function papOf(BudgetProposal $proposal, int $id): BudgetPap
    {
        return $proposal->paps()->with('office')->findOrFail($id)->setRelation('proposal', $proposal);
    }

    protected function lineOf(BudgetProposal $proposal, int $id): BudgetLine
    {
        $line = BudgetLine::with('pap.office')->findOrFail($id);
        abort_unless((int) $line->pap->budget_proposal_id === (int) $proposal->id, 404);
        $line->pap->setRelation('proposal', $proposal);

        return $line;
    }

    protected function authorizeView(Request $request, BudgetProposal $proposal): User
    {
        $user = $request->user();
        if (! $this->proposals->canView($proposal, $user)) {
            $this->deny($request, 'You do not have access to this Budget Proposal.');
        }

        return $user;
    }

    protected function authorizeEvaluator(Request $request): User
    {
        $user = $request->user();
        if (! $this->proposals->canEvaluate($user)) {
            $this->deny($request, 'Only the evaluator (Budget and Treasury) can do this.');
        }

        return $user;
    }

    protected function assertCanEditPap(Request $request, BudgetPap $pap, User $user): void
    {
        if (! $this->proposals->canEditPap($pap, $user)) {
            $this->deny($request, match (true) {
                ! $pap->proposal->status->isEditable() => "The Budget Proposal is {$pap->proposal->status->value}; it can no longer be changed.",
                ! $this->proposals->isWritable($pap->proposal) => $this->proposals->closedMessage($pap->proposal->fiscal_year) . ' Ask the budget office to extend it.',
                default => "Only {$pap->office->shortName()} can change its PAP.",
            });
        }
    }

    protected function attempt(Closure $action): JsonResponse
    {
        try {
            return response()->json(['status' => 'success', 'message' => $action()]);
        } catch (ProcurementException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }
    }

    protected function deny(Request $request, string $message): never
    {
        abort($request->expectsJson() ? response()->json(['status' => 'error', 'message' => $message], 403) : 403, $message);
    }

    protected function validateJson(Request $request, array $rules, array $messages = [], array $attributes = []): array
    {
        $validator = Validator::make($request->all(), $rules, $messages, $attributes);
        if ($validator->fails()) {
            throw new HttpResponseException(response()->json(['status' => 'error', 'errors' => $validator->errors()], 422));
        }

        return $validator->validated();
    }
}
