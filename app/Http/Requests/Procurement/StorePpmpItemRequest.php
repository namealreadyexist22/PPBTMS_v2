<?php

namespace App\Http\Requests\Procurement;

use App\Enums\ProjectType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * One procurement project row of the PPMP (GPPB revised format).
 */
class StorePpmpItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'status' => 'error',
            'errors' => $validator->errors()
        ], 422));
    }

    /** <input type="month"> sends "2027-01"; store the first day of that month. */
    protected function prepareForValidation(): void
    {
        foreach (['proc_start', 'proc_end'] as $field) {
            if (preg_match('/^\d{4}-\d{2}$/', (string) $this->input($field))) {
                $this->merge([$field => $this->input($field) . '-01']);
            }
        }

        $unitCost = str_replace(',', '', (string) $this->input('unit_cost'));
        $budget = str_replace(',', '', (string) $this->input('estimated_budget'));

        // Quantity x unit price fills the budget (the service recomputes it too)
        $cents = \App\Models\Procurement\PpmpItem::computedBudgetCents($this->input('quantity'), $unitCost === '' ? null : $unitCost);
        if ($cents !== null && is_numeric($unitCost)) {
            $budget = \App\Support\Money::fromCents($cents);
        }

        $this->merge([
            'pre_proc_conference' => $this->boolean('pre_proc_conference'),
            'is_epa'              => $this->boolean('is_epa'),
            'print_brief_specs'   => $this->boolean('print_brief_specs', true),   // not sent: printed, as before
            'unit_cost'           => $unitCost === '' ? null : $unitCost,
            'estimated_budget'    => $budget,
        ]);
    }

    public function rules(): array
    {
        return [
            'id'                   => ['nullable', 'integer'],
            'ppmp_pap_id'          => ['required', 'integer'],
            // Form A: the PAP's performance indicator this project counts toward (checked against the PAP)
            'budget_pap_indicator_id' => ['nullable', 'integer'],
            'item_id'              => ['nullable', 'integer', 'exists:items,id'],
            'description'          => ['required', 'string', 'max:2000'],
            'project_type'         => ['required', Rule::enum(ProjectType::class)],
            'quantity'             => ['nullable', 'numeric', 'min:0'],
            'unit_id'              => ['nullable', 'integer', 'exists:units,id'],
            'unit_cost'            => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'quantity_size'        => ['nullable', 'string', 'max:5000'],   // size / brief specs
            'print_brief_specs'    => ['boolean'],
            'procurement_mode_id'  => ['required', 'integer', 'exists:procurement_modes,id'],
            'pre_proc_conference'  => ['boolean'],
            'is_epa'               => ['boolean'],
            'proc_start'           => ['required', 'date'],
            'proc_end'             => ['required', 'date', 'after_or_equal:proc_start'],
            'delivery_period'      => ['nullable', 'string', 'max:255'],
            'fund_source_id'       => ['required', 'integer', 'exists:fund_sources,id'],
            'allotment_class'      => ['required', Rule::enum(\App\Enums\AllotmentClass::class)],
            // For the COB: Form B column (MOOE / semi-expendable), location, and Form C's deployment / justification (CO)
            'expense_class_id'     => ['nullable', 'integer', 'exists:expense_classes,id'],
            'location_id'          => ['nullable', 'integer', 'exists:locations,id'],
            'deployment'           => ['nullable', 'string', 'max:500'],
            'justification'        => ['nullable', 'string', 'max:3000'],
            'estimated_budget'     => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'supporting_documents' => ['nullable', 'string', 'max:1000'],
            'remarks'              => ['nullable', 'string', 'max:1000'],

            // GPPB Market Scoping Checklist
            ...self::marketScopingRules(),

            // New files (market survey, specifications, ...), each with its kind
            'attachments'      => ['nullable', 'array', 'max:10'],
            'attachments.*'    => ['file', 'max:' . config('market_scoping.max_file_kb'), 'mimes:' . implode(',', config('market_scoping.allowed_types'))],
            'attachment_kinds'   => ['nullable', 'array'],
            'attachment_kinds.*' => [Rule::in(array_keys(config('market_scoping.attachment_kinds')))],
        ];
    }

    /** GPPB Market Scoping Checklist; also saved on its own from the project's menu. */
    public static function marketScopingRules(): array
    {
        return [
            'market_scoping'                              => ['nullable', 'array'],
            'market_scoping.period_from'                  => ['nullable', 'date_format:Y-m'],
            'market_scoping.period_to'                    => ['nullable', 'date_format:Y-m', 'after_or_equal:market_scoping.period_from'],
            'market_scoping.activities'                   => ['nullable', 'array'],
            'market_scoping.activities.*'                 => [Rule::in(array_keys(config('market_scoping.activities')))],
            'market_scoping.activity_other'               => ['nullable', 'string', 'max:500'],
            // What was gathered for each activity, printed in the Documentation column (e.g. "Price quotations, Screen Shot")
            'market_scoping.documentation'                => ['nullable', 'array'],
            'market_scoping.documentation.*'              => ['nullable', 'string', 'max:500'],
            'market_scoping.signed_on'                    => ['nullable', 'date'],
            'market_scoping.parameters'                   => ['nullable', 'array'],
            'market_scoping.parameters.*.answer'          => ['nullable', Rule::in(array_keys(config('market_scoping.answers')))],
            'market_scoping.parameters.*.recommendation'  => ['nullable', 'string', 'max:3000'],
        ];
    }

    public function messages(): array
    {
        return ['attachments.*.mimes' => 'Attach PDF files only (scan or save Word / Excel / images as PDF first).'];
    }

    public function attributes(): array
    {
        return [
            'ppmp_pap_id'         => 'PAP',
            'budget_pap_indicator_id' => 'performance indicator',
            'unit_cost'           => 'unit price',
            'quantity_size'       => 'specifications',
            'procurement_mode_id' => 'mode of procurement',
            'fund_source_id'      => 'source of funds',
            'expense_class_id'    => 'expense class',
            'location_id'         => 'location',
            'proc_start'          => 'start of procurement activity',
            'proc_end'            => 'end of procurement activity',
            'market_scoping.period_from' => 'market scoping period (from)',
            'market_scoping.period_to'   => 'market scoping period (to)',
            'attachments.*'       => 'attachment',
        ];
    }
}
