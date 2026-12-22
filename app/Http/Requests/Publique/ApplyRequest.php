<?php

namespace App\Http\Requests\Publique;

use App\Enums\DocumentType;
use App\Enums\Gender;
use App\Enums\QuestionType;
use App\Models\JobPosting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplyRequest extends FormRequest
{
    private ?JobPosting $posting = null;

    public function authorize(): bool
    {
        return true;
    }

    public function posting(): JobPosting
    {
        return $this->posting ??= JobPosting::query()->with('questions')->where('slug', $this->route('slug'))->firstOrFail();
    }

    public function rules(): array
    {
        $rules = [
            'motivation' => ['nullable', 'string', 'max:5000'],
            'documents' => ['nullable', 'array', 'max:8'],
            'documents.*.token' => ['required', 'string', 'exists:temp_uploads,token'],
            'documents.*.type' => ['required', Rule::enum(DocumentType::class)],
            'document_ids' => ['nullable', 'array', 'max:8'],
            'document_ids.*' => ['integer'],
            'answers' => ['nullable', 'array'],
            'consent' => ['accepted'],
        ];

        // Sans compte : l'identité est saisie dans le formulaire.
        if (! $this->user('candidate')) {
            $rules += [
                'first_name' => ['required', 'string', 'max:100'],
                'last_name' => ['required', 'string', 'max:100'],
                'email' => ['required', 'email', 'max:255'],
                'phone' => ['required', 'string', 'regex:/^[0-9+ ().-]{8,30}$/'],
                'gender' => ['nullable', Rule::enum(Gender::class)],
                'birth_date' => ['nullable', 'date', 'before:-15 years'],
                'city' => ['required', 'string', 'max:100'],
                'nationality' => ['nullable', 'string', 'max:100'],
            ];
        }

        foreach ($this->posting()->questions as $question) {
            $rules["answers.{$question->id}"] = [
                $question->required ? 'required' : 'nullable',
                ...match ($question->type) {
                    QuestionType::Texte => ['string', 'max:2000'],
                    QuestionType::Choix => [Rule::in($question->options ?? [])],
                    QuestionType::OuiNon => ['in:oui,non'],
                    QuestionType::Fichier => ['string', 'exists:temp_uploads,token'],
                },
            ];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return $this->posting()->questions->mapWithKeys(fn ($q) => ["answers.{$q->id}" => "« {$q->label} »"])->all();
    }

    public function messages(): array
    {
        return [
            'documents.*.token.exists' => 'Un fichier joint a expiré. Merci de le renvoyer.',
            'consent.accepted' => 'Vous devez accepter le traitement de vos données pour postuler.',
            'birth_date.before' => 'La date de naissance est invalide.',
        ];
    }
}
