<?php

namespace App\Http\Controllers\Candidate;

use App\Enums\DocumentType;
use App\Enums\Gender;
use App\Enums\LanguageLevel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Candidate\ProfileRequest;
use App\Models\Document;
use App\Services\DocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profil réutilisable du candidat : identité, parcours, langues, pièces. */
class ProfileController extends Controller
{
    private const SECTIONS = ['diplomes' => 'educations', 'experiences' => 'experiences', 'langues' => 'languages'];

    public function show(Request $request): Response
    {
        $candidate = $request->user('candidate')->load(['educations', 'experiences', 'languages']);

        return Inertia::render('candidat/Profil', [
            'candidate' => [
                ...$candidate->only(['first_name', 'last_name', 'email', 'phone', 'nationality', 'city', 'address']),
                'gender' => $candidate->gender?->value,
                'birth_date' => $candidate->birth_date?->format('Y-m-d'),
            ],
            'educations' => $candidate->educations->map->only(['id', 'degree', 'field', 'institution', 'year']),
            'experiences' => $candidate->experiences->map(fn ($e) => [...$e->only(['id', 'title', 'employer', 'description']), 'start_date' => $e->start_date->format('m/Y'), 'end_date' => $e->end_date?->format('m/Y')]),
            'languages' => $candidate->languages->map(fn ($l) => ['id' => $l->id, 'language' => $l->language, 'level' => $l->level->label()]),
            'documents' => $candidate->documents()->latest()->get()->map(fn (Document $d) => [
                'id' => $d->id, 'name' => $d->original_name, 'type_label' => $d->type->label(), 'size' => $d->size, 'added_at' => $d->created_at->format('d/m/Y'),
            ]),
            'options' => ['genders' => Gender::options(), 'levels' => LanguageLevel::options(), 'documentTypes' => DocumentType::options()],
            'upload' => ['maxMb' => DocumentService::maxKilobytes() / 1024, 'extensions' => DocumentService::EXTENSIONS],
        ]);
    }

    public function update(ProfileRequest $request): RedirectResponse
    {
        $request->user('candidate')->update($request->validated());

        return back()->with('success', 'Profil enregistré.');
    }

    /** Ajout d'une ligne de parcours : diplôme, expérience ou langue. */
    public function storeItem(Request $request, string $section): RedirectResponse
    {
        $data = $request->validate(match ($section) {
            'diplomes' => [
                'degree' => ['required', 'string', 'max:150'], 'field' => ['nullable', 'string', 'max:150'],
                'institution' => ['required', 'string', 'max:150'], 'year' => ['nullable', 'integer', 'min:1960', 'max:'.(now()->year + 1)],
            ],
            'experiences' => [
                'title' => ['required', 'string', 'max:150'], 'employer' => ['required', 'string', 'max:150'],
                'start_date' => ['required', 'date', 'before_or_equal:today'], 'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
                'description' => ['nullable', 'string', 'max:2000'],
            ],
            'langues' => ['language' => ['required', 'string', 'max:60'], 'level' => ['required', Rule::enum(LanguageLevel::class)]],
        });
        $request->user('candidate')->{self::SECTIONS[$section]}()->create($data);

        return back()->with('success', 'Ajouté à votre profil.');
    }

    public function destroyItem(Request $request, string $section, int $id): RedirectResponse
    {
        // La relation limite la suppression aux lignes du candidat connecté.
        $request->user('candidate')->{self::SECTIONS[$section]}()->whereKey($id)->firstOrFail()->delete();

        return back()->with('success', 'Supprimé de votre profil.');
    }

    public function storeDocument(Request $request, DocumentService $documents): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'exists:temp_uploads,token'],
            'type' => ['required', Rule::enum(DocumentType::class)],
        ]);
        $documents->fromTemporary($data['token'], DocumentType::from($data['type']), $request->user('candidate'));

        return back()->with('success', 'Document ajouté à votre profil.');
    }

    public function destroyDocument(Request $request, int $id, DocumentService $documents): RedirectResponse
    {
        $documents->removeFromProfile($request->user('candidate')->documents()->whereKey($id)->firstOrFail());

        return back()->with('success', 'Document retiré de votre profil.');
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $document = $request->user('candidate')->documents()->whereKey($id)->firstOrFail();

        return Storage::disk('local')->download($document->path, $document->original_name);
    }
}
