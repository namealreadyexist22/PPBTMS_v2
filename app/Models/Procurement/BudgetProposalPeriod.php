<?php

namespace App\Models\Procurement;

use Illuminate\Database\Eloquent\Model;

/**
 * The budget call of a fiscal year: when departments write and submit their Budget Proposals
 * (both dates included), set by the budget officer. A year without one is open.
 */
class BudgetProposalPeriod extends Model
{
    protected $fillable = ['fiscal_year', 'opens_on', 'closes_on', 'created_by'];

    protected function casts(): array
    {
        return ['fiscal_year' => 'integer', 'opens_on' => 'date', 'closes_on' => 'date'];
    }

    public static function forYear(int $fiscalYear): ?self
    {
        return static::where('fiscal_year', $fiscalYear)->first();
    }

    /** 'upcoming', 'open' or 'closed' today */
    public function state(): string
    {
        return match (true) {
            today()->lt($this->opens_on)  => 'upcoming',
            today()->gt($this->closes_on) => 'closed',
            default                       => 'open',
        };
    }

    public function isOpen(): bool
    {
        return $this->state() === 'open';
    }

    /** Days left to the deadline, today included (1 = today is the last day) */
    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->closes_on) + 1;
    }

    /** "Jan 05 – Feb 27, 2027" */
    public function range(): string
    {
        return $this->opens_on->format('M d') . ' – ' . $this->closes_on->format('M d, Y');
    }

    /** Why a proposal of the year cannot be written now, or null when it can */
    public function closedMessage(): ?string
    {
        return match ($this->state()) {
            'upcoming' => "FY {$this->fiscal_year} Budget Proposals open on {$this->opens_on->format('M d, Y')}.",
            'closed'   => "The deadline for FY {$this->fiscal_year} Budget Proposals was {$this->closes_on->format('M d, Y')}.",
            default    => null,
        };
    }
}
