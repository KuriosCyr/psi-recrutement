<?php

namespace App\Http\Requests\Internal;

use App\Enums\ContractType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRecruitmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Le contrôleur applique la policy.
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'justification' => ['required', 'string', 'max:5000'],
            'budget_line' => ['required', 'string', 'max:200'],
            'contract_type' => ['required', Rule::enum(ContractType::class)],
            'positions_count' => ['required', 'integer', 'min:1', 'max:200'],
            'desired_start_date' => ['nullable', 'date', 'after_or_equal:today'],
            'location' => ['nullable', 'string', 'max:150'],
            'tor' => ['nullable', 'file', 'max:10240', 'mimes:pdf,doc,docx'],
        ];
    }
}
