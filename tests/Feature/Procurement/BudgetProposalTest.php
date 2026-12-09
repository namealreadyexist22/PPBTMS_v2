<?php

namespace Tests\Feature\Procurement;

use App\Enums\BudgetProposalStatus;
use App\Models\Procurement\BudgetProposal;
use App\Models\Procurement\FundSource;
use App\Models\Procurement\Office;
use App\Models\Procurement\ProcurementMode;
use App\Models\User;
use App\Services\Procurement\PpmpService;
use Database\Seeders\ProcurementLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Budget Proposal pages: the department's offices write their PAP titles; it is submitted; the evaluator
 * gives the codes and evaluates it (or returns it). The PPMPs pick their PAPs from it.
 */
class BudgetProposalTest extends TestCase
{
    use RefreshDatabase;

    protected Office $ppspd;
    protected Office $mis;
    protected Office $research;
    protected User $misStaff;
    protected User $researchStaff;
    protected User $evaluator;
    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ProcurementLookupSeeder::class);

        $this->ppspd = Office::create(['acronym' => 'PPSPD', 'name' => 'PLANNING, POLICY AND SPECIAL PROJECTS DEPARTMENT', 'type' => 'department', 'budget_fund' => 'regular', 'is_consolidating' => true,
            'head_user_id' => User::factory()->create()->id]);
        $pppd = Office::create(['code' => '05010', 'acronym' => 'PPPD', 'name' => 'PLANNING, POLICY AND PROGRAMMING DIVISION', 'type' => 'division', 'parent_id' => $this->ppspd->id]);
        $this->research = Office::create(['code' => '05011', 'acronym' => 'PPRS', 'name' => 'PLANNING AND POLICY RESEARCH SECTION', 'type' => 'section', 'parent_id' => $pppd->id]);
        $this->mis = Office::create(['code' => '05012', 'acronym' => 'MIS', 'name' => 'MIS SECTION', 'type' => 'section', 'parent_id' => $pppd->id]);
        $legal = Office::create(['code' => '04000', 'acronym' => 'LEGAL', 'name' => 'LEGAL DEPARTMENT', 'type' => 'department', 'budget_fund' => 'regular']);

        foreach (['manage budget proposals', 'evaluate budget proposals', 'manage ppmp'] as $perm) {
            Permission::findOrCreate($perm);
        }
        $this->misStaff = User::factory()->create(['is_activated' => 1, 'office_id' => $this->mis->id]);
        $this->researchStaff = User::factory()->create(['is_activated' => 1, 'office_id' => $this->research->id]);
        $this->outsider = User::factory()->create(['is_activated' => 1, 'office_id' => $legal->id]);
        foreach ([$this->misStaff, $this->researchStaff, $this->outsider] as $user) {
            $user->givePermissionTo(['manage budget proposals', 'manage ppmp']);
        }
        $this->evaluator = User::factory()->create(['is_activated' => 1]);
        $this->evaluator->givePermissionTo('evaluate budget proposals');
    }

    public function test_offices_write_their_paps_submit_and_the_evaluator_codes_and_evaluates(): void
    {
        // The list shows the user's own department; it is started from there
        $this->actingAs($this->misStaff)->get(route('procurement.budget-proposals.index', ['fy' => 2027]))->assertOk()
            ->assertSee('PLANNING, POLICY AND SPECIAL PROJECTS DEPARTMENT')->assertDontSee('LEGAL DEPARTMENT')->assertSee('Start');
        $url = $this->postJson(route('procurement.budget-proposals.open'), ['department_id' => $this->ppspd->id, 'fiscal_year' => 2027])->assertOk()->json('url');
        $proposal = BudgetProposal::sole();
        $this->assertSame(route('procurement.budget-proposals.show', $proposal), $url);
        $this->actingAs($this->outsider)->postJson(route('procurement.budget-proposals.open'), ['department_id' => $this->ppspd->id, 'fiscal_year' => 2028])->assertForbidden();
        $this->actingAs($this->outsider)->get(route('procurement.budget-proposals.show', $proposal))->assertForbidden();

        // Each office writes its own PAP titles
        $this->actingAs($this->misStaff)->get(route('procurement.budget-proposals.show', $proposal))->assertOk()->assertSee('MIS SECTION')->assertSee('Add PAP');
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->mis->id, 'title' => 'ICT Infrastructure Management'])->assertOk();
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->mis->id, 'title' => 'Systems Development and Maintenance'])->assertOk();
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->mis->id, 'title' => 'ICT Infrastructure Management'])->assertStatus(422);
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->research->id, 'title' => 'Not mine'])->assertStatus(422);
        $ict = $proposal->paps()->where('title', 'ICT Infrastructure Management')->sole();
        $systems = $proposal->paps()->where('title', 'Systems Development and Maintenance')->sole();
        $this->actingAs($this->researchStaff)->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->research->id, 'title' => 'Preparation & Review of SRA Plans'])->assertOk();
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['id' => $ict->id, 'title' => 'Renamed'])->assertForbidden();   // MIS's PAP
        $plans = $proposal->paps()->where('office_id', $this->research->id)->sole();

        // A budget line on MIS's PAP. Traveling: airfare and TEV are required, the amount is their sum
        $travel = [
            'budget_pap_id' => $systems->id, 'expense_class_id' => \App\Models\Procurement\ExpenseClass::where('code', 'TRV')->value('id'),
            'fund_source_id' => FundSource::where('code', 'COB')->value('id'), 'description' => 'Travel', 'amount' => '1',
        ];
        $this->actingAs($this->misStaff)->postJson(route('procurement.budget-proposals.lines.store', $proposal), $travel)
            ->assertStatus(422)->assertJsonFragment(['message' => 'Enter the airfare and the TEV of the traveling expenses (0 if none).']);
        $this->postJson(route('procurement.budget-proposals.lines.store', $proposal), $travel + ['airfare' => '50,000', 'tev' => '20,000'])->assertOk();
        // The description is optional: the line shows as its expense class
        $this->postJson(route('procurement.budget-proposals.lines.store', $proposal), [
            'budget_pap_id' => $systems->id, 'expense_class_id' => \App\Models\Procurement\ExpenseClass::where('code', 'TRN')->value('id'),
            'fund_source_id' => FundSource::where('code', 'COB')->value('id'), 'amount' => '15,000',
        ])->assertOk();
        // Added last, shown with the other traveling line: grouped by expense class, with its subtotal
        $this->postJson(route('procurement.budget-proposals.lines.store', $proposal), [
            'budget_pap_id' => $systems->id, 'expense_class_id' => \App\Models\Procurement\ExpenseClass::where('code', 'TRV')->value('id'),
            'fund_source_id' => FundSource::where('code', 'COB')->value('id'), 'description' => 'Second trip', 'amount' => '30,000',
            'airfare' => '0', 'tev' => '30,000',
        ])->assertOk();
        $this->get(route('procurement.budget-proposals.show', $proposal))->assertOk()
            ->assertSeeInOrder(['Traveling Expenses', '100,000.00', 'Travel', 'Airfare 50,000.00 · TEV 20,000.00', '70,000.00', 'Second trip', '30,000.00', 'Training Expenses', '15,000.00']);

        // The PPMP picks a PAP (before any code) and uses it; a PAP in a PPMP cannot be removed
        $ppmps = app(PpmpService::class);
        $ppmp = $ppmps->create($this->mis, 2027, $this->misStaff);
        $this->get(route('procurement.ppmp.paps.entry', $ppmp))->assertOk()->assertSee('ICT Infrastructure Management')->assertDontSee('Preparation &amp; Review', false);
        $this->postJson(route('procurement.ppmp.paps.store', $ppmp), ['budget_pap_id' => $ict->id])->assertOk();
        $this->postJson(route('procurement.budget-proposals.paps.destroy', $proposal), ['id' => $ict->id])->assertStatus(422);

        // Submitted by the department; locked
        $this->actingAs($this->evaluator)->postJson(route('procurement.budget-proposals.submit', $proposal))->assertForbidden();
        $this->actingAs($this->misStaff)->postJson(route('procurement.budget-proposals.submit', $proposal))->assertOk();
        $this->assertSame(BudgetProposalStatus::Submitted, $proposal->fresh()->status);
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->mis->id, 'title' => 'Late'])->assertStatus(422);
        $this->postJson(route('procurement.budget-proposals.codes', $proposal), ['codes' => [$ict->id => '27-05012-01']])->assertForbidden();

        // The evaluator: suggested codes (by office, in order), duplicates refused, evaluate once all have one
        $this->actingAs($this->evaluator)->get(route('procurement.budget-proposals.index', ['fy' => 2027]))->assertOk()->assertSee('LEGAL DEPARTMENT')->assertSee('Evaluate');
        // The review queue: submitted ones of any year; only for the evaluator
        $this->get(route('procurement.budget-proposals.review'))->assertOk()->assertSee('PLANNING, POLICY AND SPECIAL PROJECTS DEPARTMENT')->assertSee('115,000.00');
        $this->get(route('procurement.budget-proposals.review', ['status' => 'evaluated']))->assertOk()->assertSee('None.');
        $this->actingAs($this->misStaff)->get(route('procurement.budget-proposals.review'))->assertForbidden();
        // Notes on a PAP and a budget line: the evaluator's only, while submitted; empty removes it
        $travelLine = \App\Models\Procurement\BudgetLine::where('description', 'Travel')->sole();
        $this->postJson(route('procurement.budget-proposals.note', $proposal), ['type' => 'pap', 'id' => $ict->id, 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->evaluator)->postJson(route('procurement.budget-proposals.note', $proposal), ['type' => 'line', 'id' => $travelLine->id, 'note' => 'Airfare looks high: 2 trips only'])->assertOk();
        $this->postJson(route('procurement.budget-proposals.note', $proposal), ['type' => 'pap', 'id' => $plans->id, 'note' => 'Wrong title'])->assertOk();
        $this->postJson(route('procurement.budget-proposals.note', $proposal), ['type' => 'pap', 'id' => $plans->id, 'note' => ''])->assertOk();
        $this->assertNull($plans->fresh()->review_note);
        $this->get(route('procurement.budget-proposals.review'))->assertOk()->assertSeeInOrder(['115,000.00', '1', 'Evaluate']);
        $this->get(route('procurement.budget-proposals.show', $proposal))->assertOk()
            ->assertSee('value="27-05011-01"', false)->assertSee('value="27-05012-01"', false)->assertSee('value="27-05012-02"', false);
        $this->postJson(route('procurement.budget-proposals.codes', $proposal), ['codes' => [$ict->id => '27-05012-01', $systems->id => '27-05012-01']])->assertStatus(422);
        $this->postJson(route('procurement.budget-proposals.codes', $proposal), ['codes' => [$ict->id => '27-05012-02', $systems->id => '27-05012-01']])->assertOk();
        // A code another PAP already has, sent alone: refused with a message, not a database error
        $this->postJson(route('procurement.budget-proposals.codes', $proposal), ['codes' => [$plans->id => '27-05012-01']])->assertStatus(422)->assertJsonFragment(['message' => 'PAP code 27-05012-01 is given to more than one PAP.']);
        $this->postJson(route('procurement.budget-proposals.evaluate', $proposal))->assertStatus(422);   // PPRS's PAP has no code
        $this->postJson(route('procurement.budget-proposals.codes', $proposal), ['codes' => [$plans->id => '27-05011-01']])->assertOk();
        $this->postJson(route('procurement.budget-proposals.evaluate', $proposal))->assertOk();
        $this->assertSame(BudgetProposalStatus::Evaluated, $proposal->fresh()->status);

        // The code now shows on the PPMP
        $this->actingAs($this->misStaff)->get(route('procurement.ppmp.show', $ppmp))->assertOk()->assertSee('PAP CODE: 27-05012-02 - ICT Infrastructure Management');

        // Returned to reopen it
        $this->actingAs($this->evaluator)->postJson(route('procurement.budget-proposals.return', $proposal), ['remarks' => ''])->assertStatus(422);
        $this->postJson(route('procurement.budget-proposals.return', $proposal), ['remarks' => 'Add the training line'])->assertOk();
        $this->actingAs($this->misStaff)->get(route('procurement.budget-proposals.show', $proposal))->assertOk()->assertSee('Add the training line')
            ->assertSee('Airfare looks high: 2 trips only')->assertDontSee('aria-label="Review note"', false);
        // Kept when the department edits the line; no notes once out of review
        $this->postJson(route('procurement.budget-proposals.lines.store', $proposal), ['id' => $travelLine->id, 'budget_pap_id' => $systems->id, 'expense_class_id' => $travelLine->expense_class_id,
            'fund_source_id' => $travelLine->fund_source_id, 'description' => 'Travel', 'amount' => '50,000', 'airfare' => '30,000', 'tev' => '20,000'])->assertOk();
        $this->assertSame('Airfare looks high: 2 trips only', $travelLine->fresh()->review_note);
        $this->actingAs($this->evaluator)->postJson(route('procurement.budget-proposals.note', $proposal), ['type' => 'pap', 'id' => $ict->id, 'note' => 'x'])->assertStatus(422);
        $this->actingAs($this->misStaff);
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['id' => $systems->id, 'title' => 'Systems Development'])->assertOk();
        $this->assertSame('27-05012-01', $systems->fresh()->code);
    }

    public function test_a_proposal_of_an_ended_year_is_archived(): void
    {
        $year = now()->year - 1;
        $proposal = app(\App\Services\Procurement\BudgetProposalService::class)->forDepartment($this->ppspd, $year, $this->misStaff);
        $proposal->update(['status' => BudgetProposalStatus::Submitted, 'submitted_at' => now()->subYear()]);

        // Not started, written, evaluated or returned; viewed only
        $this->actingAs($this->misStaff)->postJson(route('procurement.budget-proposals.open'), ['department_id' => $this->ppspd->id, 'fiscal_year' => $year - 1])->assertStatus(422);
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->mis->id, 'title' => 'Late'])->assertStatus(422);
        $this->actingAs($this->evaluator)->get(route('procurement.budget-proposals.show', $proposal))->assertOk()->assertSee('Archived:')->assertDontSee('id="btn_evaluate"', false);
        $this->postJson(route('procurement.budget-proposals.return', $proposal), ['remarks' => 'x'])->assertStatus(422);
        $this->postJson(route('procurement.budget-proposals.evaluate', $proposal))->assertStatus(422);
        // The queue is per year
        $this->get(route('procurement.budget-proposals.review', ['fy' => $year]))->assertOk()->assertSee('has ended')->assertSee('PPSPD');
        $this->get(route('procurement.budget-proposals.review', ['fy' => $year + 1]))->assertOk()->assertSee('Nothing to evaluate.');
    }

    public function test_proposals_are_started_written_and_submitted_within_the_budget_call(): void
    {
        // Set by the budget office on the Budget Allocation page; the deadline cannot come before the opening
        $officer = User::factory()->create(['is_activated' => 1]);
        $officer->givePermissionTo(Permission::findOrCreate('manage budget'));
        $this->actingAs($officer)->postJson(route('procurement.budget.proposal-period.store'), ['fiscal_year' => 2027, 'opens_on' => '2027-01-05', 'closes_on' => '2027-01-04'])->assertStatus(422);
        $this->postJson(route('procurement.budget.proposal-period.store'), ['fiscal_year' => 2027, 'opens_on' => '2027-01-05', 'closes_on' => '2027-02-27'])->assertOk();
        $this->get(route('procurement.budget.index', ['fy' => 2027]))->assertOk()->assertSee('Jan 05 – Feb 27, 2027');
        $this->actingAs($this->misStaff)->postJson(route('procurement.budget.proposal-period.store'), ['fiscal_year' => 2027, 'opens_on' => '2027-01-01', 'closes_on' => '2027-12-31'])->assertForbidden();

        // Before it opens: not started
        $this->travelTo('2026-12-20');
        $this->get(route('procurement.budget-proposals.index', ['fy' => 2027]))->assertOk()->assertSee('Not open yet')->assertDontSee('py-0 btn-open"', false);
        $this->postJson(route('procurement.budget-proposals.open'), ['department_id' => $this->ppspd->id, 'fiscal_year' => 2027])
            ->assertStatus(422)->assertJsonFragment(['message' => 'FY 2027 Budget Proposals open on Jan 05, 2027.']);

        // Open: started, written, submitted; the days left are shown
        $this->travelTo('2027-02-20');
        $this->get(route('procurement.budget-proposals.index', ['fy' => 2027]))->assertOk()->assertSee('8 days left');
        $this->postJson(route('procurement.budget-proposals.open'), ['department_id' => $this->ppspd->id, 'fiscal_year' => 2027])->assertOk();
        $proposal = BudgetProposal::sole();
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->mis->id, 'title' => 'ICT Infrastructure Management'])->assertOk();

        // After the deadline: locked (writing, submitting, starting another department's)
        $this->travelTo('2027-02-28');
        $this->get(route('procurement.budget-proposals.show', $proposal))->assertOk()->assertSee('proposals are locked')->assertDontSee('id="btn_submit"', false);
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->mis->id, 'title' => 'Late PAP'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'The deadline for FY 2027 Budget Proposals was Feb 27, 2027. Ask the budget office to extend it.']);
        $this->postJson(route('procurement.budget-proposals.submit', $proposal))->assertStatus(422);
        $this->actingAs($this->outsider)->postJson(route('procurement.budget-proposals.open'), ['department_id' => Office::where('acronym', 'LEGAL')->value('id'), 'fiscal_year' => 2027])->assertStatus(422);

        // Extended: open again, submitted
        $this->actingAs($officer)->postJson(route('procurement.budget.proposal-period.store'), ['fiscal_year' => 2027, 'opens_on' => '2027-01-05', 'closes_on' => '2027-03-06'])->assertOk();
        $this->assertSame(1, \App\Models\Procurement\BudgetProposalPeriod::count());
        $this->actingAs($this->misStaff)->postJson(route('procurement.budget-proposals.submit', $proposal))->assertOk();

        // Returned after the deadline: still corrected and resubmitted, marked late
        $this->travelTo('2027-03-10');
        $this->actingAs($this->evaluator)->postJson(route('procurement.budget-proposals.return', $proposal), ['remarks' => 'Add the travel line'])->assertOk();
        $this->actingAs($this->misStaff)->get(route('procurement.budget-proposals.show', $proposal))->assertOk()->assertSee('can still be corrected and resubmitted');
        $this->postJson(route('procurement.budget-proposals.paps.store', $proposal), ['office_id' => $this->mis->id, 'title' => 'Systems Development'])->assertOk();
        $this->postJson(route('procurement.budget-proposals.submit', $proposal))->assertOk();
        $this->get(route('procurement.budget-proposals.index', ['fy' => 2027]))->assertOk()->assertSee('late</span>', false);

        // No period for a year: open any time
        $this->actingAs($officer)->deleteJson(route('procurement.budget.proposal-period.destroy'), ['fiscal_year' => 2027])->assertOk();
        $this->actingAs($this->outsider)->postJson(route('procurement.budget-proposals.open'), ['department_id' => Office::where('acronym', 'LEGAL')->value('id'), 'fiscal_year' => 2027])->assertOk();
    }

    public function test_the_dashboard_reminds_of_the_budget_deadline(): void
    {
        $this->withoutVite();
        \App\Models\Procurement\BudgetProposalPeriod::create(['fiscal_year' => 2027, 'opens_on' => '2026-11-02', 'closes_on' => '2026-12-11']);
        $this->travelTo('2026-12-03');
        $officer = User::factory()->create(['is_activated' => 1]);
        $officer->givePermissionTo(Permission::findOrCreate('manage budget'));

        // The department, until it submits (Dec 3 to 11, both days included)
        $this->actingAs($this->misStaff)->get(route('app.main.home'))->assertOk()
            ->assertSee('Submit the FY 2027 Budget Proposal of PPSPD · 9 days left')->assertSee('FY 2027 Budget Proposal deadline');
        $this->actingAs($officer)->get(route('app.main.home'))->assertOk()
            ->assertSee('Departments yet to submit FY 2027 Budget Proposals · 9 days left');

        // Submitted: gone for the department; the evaluator sees it waiting (the dashboard shows FY 2026)
        $proposal = app(\App\Services\Procurement\BudgetProposalService::class)->forDepartment($this->ppspd, 2027);
        app(\App\Services\Procurement\BudgetProposalService::class)->addPap($proposal, $this->mis, 'ICT Infrastructure Management');
        app(\App\Services\Procurement\BudgetProposalService::class)->submit($proposal->fresh(), $this->misStaff);
        $this->actingAs($this->misStaff)->get(route('app.main.home'))->assertOk()->assertDontSee('Submit the FY 2027 Budget Proposal');
        $this->actingAs($this->evaluator)->get(route('app.main.home'))->assertOk()
            ->assertSeeInOrder(['Budget proposals to evaluate', '1'])->assertSee('Departments yet to submit FY 2027 Budget Proposals');

        // After the deadline: no reminder
        $this->travelTo('2026-12-12');
        $this->actingAs($officer)->get(route('app.main.home'))->assertOk()->assertDontSee('Departments yet to submit');
    }
}
