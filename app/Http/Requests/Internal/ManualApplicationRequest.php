<?php

namespace App\Http\Requests\Internal;

use App\Enums\DocumentType;
use App\Enums\Gender;
use App\Services\DocumentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Saisie par le RH d'un dossier reçu par e-mail ou sur papier. */
class ManualApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Les droits sont vérifiés avant la validation.
        return $this->user()->can('manage', $this->route('posting'));
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'regex:/^[0-9+ ().-]{8,30}$/'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'city' => ['nullable', 'string', 'max:100'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'motivation' => ['nullable', 'string', 'max:5000'],
            'source' => ['required', 'in:email,papier'],
            'source_note' => ['nullable', 'string', 'max:255'],
            'files' => ['nullable', 'array', 'max:8'],
            'files.*.file' => DocumentService::fileRules(),
            'files.*.type' => ['required', Rule::enum(DocumentType::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required_without' => 'Indiquez au moins une adresse e-mail ou un téléphone.',
            'phone.required_without' => 'Indiquez au moins une adresse e-mail ou un téléphone.',
        ];
    }
}
