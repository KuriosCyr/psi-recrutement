<?php

namespace App\Http\Controllers\Publique;

use App\Enums\ContractType;
use App\Enums\PostingStatus;
use App\Enums\PostingType;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\JobPosting;
use App\Support\PostingPresenter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Portail carrières public : liste, détail, PDF, plan du site. */
class CareersController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:'.implode(',', PostingType::values())],
            'contrat' => ['nullable', 'in:'.implode(',', ContractType::values())],
            'lieu' => ['nullable', 'string', 'max:100'],
            'departement' => ['nullable', 'integer'],
        ]);

        $postings = JobPosting::query()->open()->with('department')
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$term}%")->orWhere('summary', 'like', "%{$term}%")->orWhere('reference', 'like', "%{$term}%")))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['contrat'] ?? null, fn ($q, $v) => $q->where('contract_type', $v))
            ->when($filters['lieu'] ?? null, fn ($q, $v) => $q->where('location', $v))
            ->when($filters['departement'] ?? null, fn ($q, $v) => $q->where('department_id', $v))
            ->orderBy('closes_at')
            ->paginate(10)->withQueryString()
            ->through(fn (JobPosting $p) => PostingPresenter::card($p));

        return Inertia::render('public/Avis', [
            'postings' => $postings,
            'filters' => (object) array_filter($filters),
            'options' => [
                'types' => PostingType::options(),
                'contracts' => ContractType::options(),
                'locations' => JobPosting::query()->open()->distinct()->orderBy('location')->pluck('location'),
                'departments' => Department::query()->whereIn('id', JobPosting::query()->open()->select('department_id'))->orderBy('name')->get(['id', 'name']),
                'allDepartments' => Department::query()->orderBy('name')->get(['id', 'name']),
            ],
        ])->withViewData(['meta' => [
            'title' => 'Avis de recrutement — '.config('app.name'),
            'description' => 'Offres d\'emploi, appels à consultants et stages ouverts chez PSI Bénin. Postulez en ligne depuis votre téléphone.',
            'url' => route('carrieres.index'),
        ]]);
    }

    public function show(string $slug): Response
    {
        $posting = $this->visible($slug);

        return Inertia::render('public/AvisDetail', [
            'posting' => PostingPresenter::detail($posting),
        ])->withViewData([
            'meta' => [
                'title' => "{$posting->title} — {$posting->type->label()} — ".config('app.name'),
                'description' => PostingPresenter::description($posting),
                'url' => route('carrieres.show', $posting->slug),
                'jsonLd' => $posting->isOpen() ? PostingPresenter::jsonLd($posting) : null,
            ],
            // Contenu lisible sans JavaScript (robots, téléphones très anciens)
            'noscript' => '<h1>'.e($posting->title).'</h1>'.PostingPresenter::html($posting->description).PostingPresenter::html($posting->profile),
        ]);
    }

    public function pdf(string $slug): HttpResponse
    {
        $posting = $this->visible($slug);

        return Pdf::loadView('pdf.avis', ['posting' => $posting, 'detail' => PostingPresenter::detail($posting)])
            ->download("avis-{$posting->reference}.pdf");
    }

    public function sitemap(): HttpResponse
    {
        $postings = JobPosting::query()->open()->orderByDesc('published_at')->get(['slug', 'updated_at']);

        return response()->view('sitemap', ['postings' => $postings])->header('Content-Type', 'application/xml');
    }

    /** Un avis reste consultable après clôture (lien partagé), jamais en brouillon ni annulé. */
    private function visible(string $slug): JobPosting
    {
        $posting = JobPosting::query()->with('department')->where('slug', $slug)->firstOrFail();
        abort_if(in_array($posting->status, [PostingStatus::Brouillon, PostingStatus::Annule], true), 404);
        abort_if($posting->opens_at !== null && $posting->opens_at->isFuture(), 404);

        return $posting;
    }
}
