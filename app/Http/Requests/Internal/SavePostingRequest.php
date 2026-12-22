<?php

namespace App\Http\Requests\Internal;

use App\Enums\ContractType;
use App\Enums\PostingType;
use App\Enums\QuestionType;
use App\Models\JobPosting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePostingRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Les droits sont vérifiés avant la validation.
        return $this->route('posting')
            ? $this->user()->can('manage', $this->route('posting'))
            : $this->user()->can('create', JobPosting::class);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::enum(PostingType::class)],
            'contract_type' => ['required', Rule::enum(ContractType::class)],
            'department_id' => ['nullable', 'exists:departments,id'],
            'location' => ['required', 'string', 'max:150'],
            'positions_count' => ['required', 'integer', 'min:1', 'max:200'],
            'summary' => ['nullable', 'string', 'max:300'],
            'description' => ['required', 'string', 'max:20000'],
            'profile' => ['nullable', 'string', 'max:20000'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after:opens_at'],
            'settings' => ['nullable', 'array'],
            'settings.poids_preselection' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.poids_epreuves' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.seuil_preselection' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.seuil_ecart' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'rules_reason' => ['nullable', 'string', 'max:500'],
            'questions' => ['nullable', 'array', 'max:20'],
            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.label' => ['required', 'string', 'max:255'],
            'questions.*.type' => ['required', Rule::enum(QuestionType::class)],
            'questions.*.options' => ['nullable', 'array', 'max:20'],
            'questions.*.options.*' => ['string', 'max:150'],
            'questions.*.required' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $s = array_filter($this->input('settings') ?? [], fn ($v) => $v !== null && $v !== '');
            if (isset($s['poids_preselection'], $s['poids_epreuves']) && abs($s['poids_preselection'] + $s['poids_epreuves'] - 100) > 0.001) {
                $validator->errors()->add('settings.poids_epreuves', 'Les deux poids doivent faire 100 % au total.');
            }
            foreach ($this->input('questions') ?? [] as $i => $q) {
                if (($q['type'] ?? null) === 'choix' && count(array_filter($q['options'] ?? [])) < 2) {
                    $validator->errors()->add("questions.$i.options", 'Indiquez au moins deux choix.');
                }
            }
        }];
    }

    /** Champs de l'avis, sans les questions. */
    public function postingData(): array
    {
        $data = $this->safe()->except(['questions', 'settings', 'rules_reason']);
        $settings = array_filter($this->validated('settings') ?? [], fn ($v) => $v !== null && $v !== '');
        // Un seul poids saisi : l'autre est son complément, pour que le total fasse toujours 100 %.
        foreach (['poids_preselection' => 'poids_epreuves', 'poids_epreuves' => 'poids_preselection'] as $given => $other) {
            if (isset($settings[$given]) && ! isset($settings[$other])) {
                $settings[$other] = 100 - $settings[$given];
            }
        }
        $data['settings'] = $settings ? array_map('floatval', $settings) : null;

        return $data;
    }
}
