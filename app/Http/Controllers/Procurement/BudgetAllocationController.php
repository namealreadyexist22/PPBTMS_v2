<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\FundGroup;
use App\Exceptions\ProcurementException;
use App\Http\Controllers\Controller;
use App\Models\Procurement\BudgetAllocation;
use App\Models\Procurement\Office;
use App\Services\Procurement\BudgetAllocationService;
use App\Support\Money;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Budget officer's page: approved budget per department, year and fund (COB / SIDA), CO and MOOE together. */
class BudgetAllocationController extends Controller
{
    public function __construct(
        protected BudgetAllocationService $budget
    ) {}

    public function index(Request $request)
    {
        $fiscalYear = (int) ($request->input('fy') ?: now()->year + 1);
        $fund = FundGroup::tryFrom((string) $request->input('fund')) ?? FundGroup::Regular;

        $allocations = BudgetAllocation::with('history.user')->where('fiscal_year', $fiscalYear)->where('fund_group', $fund)->get()->keyBy('department_id');
        $personnel = \App\Models\Procurement\PersonnelService::with('history.user')->where('fiscal_year', $fiscalYear)->where('fund_group', $fund)->get()->keyBy('department_id');

        // One row per department of this fund (in office-number order), with what each of its offices uses
        $offices = Office::active()->get()->keyBy('id');
        $rows = Office::active()->where('type', 'department')
            ->where(fn ($q) => $fund === FundGroup::Regular ? $q->where('budget_fund', $fund)->orWhereNull('budget_fund') : $q->where('budget_fund', $fund))
            ->get()
            // In office-number order; a department without a number sorts by its first unit's
            ->sortBy(fn (Office $d) => $d->code ?? collect($d->departmentOfficeIds())->map(fn ($id) => $offices->get($id)?->code)->filter()->min() ?? 'zzzzz')->values()
            ->map(function (Office $department) use ($allocations, $offices, $personnel) {
                $allocation = $allocations->get($department->id)?->setRelation('department', $department);
                $usedBy = $allocation ? $this->budget->usedByOffice($allocation) : [];
                $amount = $allocation ? Money::toCents((string) $allocation->amount) : null;
                $used = array_sum($usedBy);

                return [
                    'department' => $department,
                    'allocation' => $allocation,
                    'personnel'  => $personnel->get($department->id),   // Personnel Services, its own setting
                    'amount'     => $amount,
                    'used'       => $used,
                    'remaining'  => $amount === null ? null : $amount - $used,
                ];
            });

        return view('procurement.budget.index', [
            'rows'       => $rows,
            'fiscalYear' => $fiscalYear,
            'fund'       => $fund,
            'years'      => range(now()->year - 1, now()->year + 2),
            'totals'     => [
                'amount' => $rows->sum('amount'),
                'used'   => $rows->whereNotNull('allocation')->sum('used'),
                'ps'     => $rows->sum(fn ($r) => $r['personnel'] ? Money::toCents((string) $r['personnel']->amount) : 0),
            ],
            'amendmentPeriods' => \App\Models\Procurement\PpmpAmendmentPeriod::where('fiscal_year', $fiscalYear)->orderBy('opens_on')->get(),
            'proposalPeriod'   => \App\Models\Procurement\BudgetProposalPeriod::forYear($fiscalYear),
        ]);
    }

    /** The year's budget call: when departments write and submit their Budget Proposals. Set again to extend it. */
    public function storeProposalPeriod(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'fiscal_year' => ['required', 'integer', 'between:2000,2100'],
            'opens_on'    => ['required', 'date'],
            'closes_on'   => ['required', 'date', 'after_or_equal:opens_on'],
        ], [], ['opens_on' => 'opening date', 'closes_on' => 'deadline']);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $period = \App\Models\Procurement\BudgetProposalPeriod::updateOrCreate(
            ['fiscal_year' => $data['fiscal_year']],
            ['opens_on' => $data['opens_on'], 'closes_on' => $data['closes_on'], 'created_by' => $request->user()->id],
        );
        activity()->causedBy($request->user())->log("set the FY {$period->fiscal_year} Budget Proposal period ({$period->range()})");

        return response()->json(['status' => 'success', 'message' => "FY {$period->fiscal_year} Budget Proposals: {$period->range()}."]);
    }

    public function destroyProposalPeriod(Request $request)
    {
        $period = \App\Models\Procurement\BudgetProposalPeriod::where('fiscal_year', $request->integer('fiscal_year'))->firstOrFail();
        $period->delete();
        activity()->causedBy($request->user())->log("removed the FY {$period->fiscal_year} Budget Proposal period ({$period->range()})");

        return response()->json(['status' => 'success', 'message' => "FY {$period->fiscal_year} Budget Proposals are open with no deadline."]);
    }

    /** Open a PPMP amendment period for a fiscal year (e.g. "1st amendment", Mar 23 – Apr 23). */
    public function storeAmendmentPeriod(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'fiscal_year' => ['required', 'integer', 'between:2000,2100'],
            'name'        => ['required', 'string', 'max:100'],
            'opens_on'    => ['required', 'date'],
            'closes_on'   => ['required', 'date', 'after_or_equal:opens_on'],
        ], [], ['opens_on' => 'opening date', 'closes_on' => 'closing date']);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $period = \App\Models\Procurement\PpmpAmendmentPeriod::create($validator->validated() + ['created_by' => $request->user()->id]);
        activity()->causedBy($request->user())->log("opened the FY {$period->fiscal_year} PPMP {$period->name} ({$period->range()})");

        return response()->json(['status' => 'success', 'message' => "{$period->name} set: {$period->range()}."]);
    }

    public function destroyAmendmentPeriod(Request $request)
    {
        $period = \App\Models\Procurement\PpmpAmendmentPeriod::findOrFail($request->integer('id'));
        $period->delete();
        activity()->causedBy($request->user())->log("removed the FY {$period->fiscal_year} PPMP {$period->name} ({$period->range()})");

        return response()->json(['status' => 'success', 'message' => "{$period->name} removed."]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, 'budget');

        try {
            $allocation = $this->budget->save(
                Office::findOrFail($data['department_id']), (int) $data['fiscal_year'], FundGroup::from($data['fund_group']),
                $data['amount'], $request->user(), $data['reason'] ?? null,
            );

            activity()->causedBy($request->user())->performedOn($allocation)
                ->log("set {$allocation->fund_group->label()} budget of {$allocation->department->shortName()} for FY {$allocation->fiscal_year}");

            return response()->json(['status' => 'success', 'message' => "Budget of {$allocation->department->shortName()} saved."]);
        } catch (ProcurementException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }
    }

    /** Personnel Services (salaries) of a department: its own setting, printed on the COB breakdown. */
    public function storePersonnelServices(Request $request)
    {
        $data = $this->validated($request, 'Personnel Services');

        try {
            $ps = $this->budget->savePersonnelServices(
                Office::findOrFail($data['department_id']), (int) $data['fiscal_year'], FundGroup::from($data['fund_group']),
                $data['amount'], $request->user(), $data['reason'] ?? null,
            );

            activity()->causedBy($request->user())->performedOn($ps)
                ->log("set the Personnel Services of {$ps->department->shortName()} for FY {$ps->fiscal_year}");

            return response()->json(['status' => 'success', 'message' => "Personnel Services of {$ps->department->shortName()} saved."]);
        } catch (ProcurementException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }
    }

    /** Department, year, fund, amount (commas allowed) and reason; 422 JSON on failure. */
    protected function validated(Request $request, string $amountLabel): array
    {
        $request->merge(['amount' => str_replace(',', '', (string) $request->input('amount'))]);

        $validator = Validator::make($request->all(), [
            'department_id' => ['required', 'integer', 'exists:offices,id'],
            'fiscal_year'   => ['required', 'integer', 'between:2000,2100'],
            'fund_group'    => ['required', Rule::enum(FundGroup::class)],
            'amount'        => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'reason'        => ['nullable', 'string', 'max:1000'],
        ], [], ['amount' => $amountLabel, 'department_id' => 'department']);

        if ($validator->fails()) {
            throw new HttpResponseException(response()->json(['status' => 'error', 'errors' => $validator->errors()], 422));
        }

        return $validator->validated();
    }
}
