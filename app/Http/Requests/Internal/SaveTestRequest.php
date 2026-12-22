<?php

namespace App\Http\Requests\Internal;

use App\Enums\TestType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('posting') ?? $this->route('test')->posting);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(TestType::class)],
            'title' => ['required', 'string', 'max:200'],
            'scheduled_at' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'visio_link' => ['nullable', 'url', 'max:255'],
            'max_score' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'weight' => ['required', 'numeric', 'gt:0', 'max:100'],
            'eliminatory_threshold' => ['nullable', 'numeric', 'min:0', 'lte:max_score'],
            'duration_minutes' => ['nullable', 'required_if:type,qcm', 'integer', 'min:1', 'max:300'],
            'instructions' => ['nullable', 'string', 'max:3000'],
            'rules_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['eliminatory_threshold' => 'seuil éliminatoire', 'duration_minutes' => 'durée', 'visio_link' => 'lien visio', 'instructions' => 'consignes'];
    }
}
