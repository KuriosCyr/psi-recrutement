<?php

namespace App\Http\Requests\Internal;

use App\Enums\CriterionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Grille de présélection : critères éliminatoires (oui/non) et critères notés (barème + poids). */
class SaveGridRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Les droits sont vérifiés avant la validation.
        return $this->user()->can('manage', $this->route('posting'));
    }

    public function rules(): array
    {
        return [
            'criteria' => ['required', 'array', 'min:1', 'max:30'],
            'criteria.*.id' => ['nullable', 'integer'],
            'criteria.*.label' => ['required', 'string', 'max:255'],
            'criteria.*.guidance' => ['nullable', 'string', 'max:2000'],
            'criteria.*.type' => ['required', Rule::enum(CriterionType::class)],
            'criteria.*.max_score' => ['nullable', 'required_if:criteria.*.type,note', 'numeric', 'gt:0', 'max:1000'],
            'criteria.*.weight' => ['nullable', 'required_if:criteria.*.type,note', 'numeric', 'gt:0', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['criteria.*.label' => 'libellé du critère', 'criteria.*.max_score' => 'barème', 'criteria.*.weight' => 'poids'];
    }
}
