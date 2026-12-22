<?php

namespace App\Http\Requests\Internal;

use App\Enums\CriterionType;
use Illuminate\Foundation\Http\FormRequest;

/** Notes d'un membre sur un dossier : tous les critères de la grille, en une fois. */
class SaveScoresRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Les droits sont vérifiés avant la validation.
        return $this->user()->can('evaluate', $this->route('application')->posting);
    }

    public function rules(): array
    {
        $rules = ['scores' => ['required', 'array']];

        foreach ($this->route('application')->posting->criteria as $criterion) {
            $key = "scores.{$criterion->id}";
            $rules["$key.comment"] = ['nullable', 'string', 'max:1000'];
            $rules += $criterion->type === CriterionType::Eliminatoire
                ? ["$key.passed" => ['required', 'boolean']]
                : ["$key.score" => ['required', 'numeric', 'min:0', 'max:'.$criterion->max_score]];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'scores.*.passed.required' => 'Répondez oui ou non à chaque critère éliminatoire.',
            'scores.*.score.required' => 'Notez chaque critère.',
            'scores.*.score.max' => 'La note dépasse le barème du critère.',
            'scores.*.score.min' => 'La note ne peut pas être négative.',
        ];
    }
}
