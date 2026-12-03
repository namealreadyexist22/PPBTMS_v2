<?php

namespace App\Models\Procurement;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Performance indicator of a PAP with its quarterly physical targets (COB Form A, Performance Contract).
 * description = the brief description of the activity it measures; blank = the same as the indicator above.
 *
 * Targets are typed by the office, or come from the PPMP projects linked to it (each project's quantity
 * in the quarter its procurement activity ends). The total is the sum of the quarters (cumulative), or
 * the level kept each quarter (maintained: 8 systems in Q1-Q4 is 8).
 */
class BudgetPapIndicator extends Model
{
    public const CUMULATIVE = 'cumulative';

    public const MAINTAINED = 'maintained';

    protected $fillable = ['budget_pap_id', 'description', 'indicator', 'target_type', 'q1', 'q2', 'q3', 'q4', 'total', 'sort_order'];

    public function pap(): BelongsTo
    {
        return $this->belongsTo(BudgetPap::class, 'budget_pap_id');
    }

    /** PPMP projects counted toward it (every version; pick the PPMPs that count before using them) */
    public function projects(): HasMany
    {
        return $this->hasMany(PpmpItem::class, 'budget_pap_indicator_id');
    }

    public function isMaintained(): bool
    {
        return $this->target_type === self::MAINTAINED;
    }

    /**
     * Targets from its projects: ['q1' .. 'q4', 'total'] as printed (blank quarters null). A project
     * without a quantity (a lot) counts as 1.
     *
     * @param  Collection<int, PpmpItem>  $projects
     */
    public function targetsFrom(Collection $projects, int $fiscalYear): array
    {
        $quarters = [0.0, 0.0, 0.0, 0.0];
        foreach ($projects as $project) {
            $quarters[$project->quarterIn($fiscalYear)] += (float) $project->quantity > 0 ? (float) $project->quantity : 1;
        }

        $total = $this->isMaintained() ? max($quarters) : array_sum($quarters);
        $show = fn (float $n) => $n == 0 ? null : rtrim(rtrim(number_format($n, 2, '.', ','), '0'), '.');

        return ['q1' => $show($quarters[0]), 'q2' => $show($quarters[1]), 'q3' => $show($quarters[2]), 'q4' => $show($quarters[3]), 'total' => $show($total)];
    }
}
