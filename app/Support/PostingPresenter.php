<?php

namespace App\Support;

use App\Models\JobPosting;
use Illuminate\Support\Str;

/** Mise en forme d'un avis pour le portail public (texte sûr, balises SEO, données structurées). */
class PostingPresenter
{
    /** Convertit le texte saisi (Markdown simple) en HTML sûr : toute balise HTML saisie est retirée. */
    public static function html(?string $text): string
    {
        return $text ? Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false]) : '';
    }

    public static function card(JobPosting $p): array
    {
        return [
            'slug' => $p->slug,
            'reference' => $p->reference,
            'title' => $p->title,
            'type' => $p->type->label(),
            'contract' => $p->contract_type->label(),
            'location' => $p->location,
            'department' => $p->department?->name,
            'summary' => $p->summary,
            'closes_at' => $p->closes_at?->translatedFormat('j F Y'),
            // Date limite en deux morceaux, pour la liste des avis : « 04 » et « janv. 2027 »
            'closes_day' => $p->closes_at?->format('d'),
            'closes_month' => $p->closes_at?->translatedFormat('M Y'),
            'days_left' => $p->closes_at ? max(0, (int) now()->startOfDay()->diffInDays($p->closes_at->startOfDay())) : null,
        ];
    }

    public static function detail(JobPosting $p): array
    {
        return [
            ...self::card($p),
            'positions_count' => $p->positions_count,
            'description_html' => self::html($p->description),
            'profile_html' => self::html($p->profile),
            'is_open' => $p->isOpen(),
            'url' => route('carrieres.show', $p->slug),
        ];
    }

    public static function description(JobPosting $p): string
    {
        return Str::limit($p->summary ?: trim(preg_replace('/\s+/', ' ', strip_tags(self::html($p->description)))), 160);
    }

    /** Données structurées schema.org/JobPosting (Google Jobs). */
    public static function jsonLd(JobPosting $p): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $p->title,
            'description' => self::html($p->description).self::html($p->profile),
            'identifier' => ['@type' => 'PropertyValue', 'name' => 'PSI Bénin', 'value' => $p->reference],
            'datePosted' => ($p->published_at ?? $p->created_at)->toDateString(),
            'validThrough' => $p->closes_at?->toIso8601String(),
            'employmentType' => match ($p->contract_type->value) {
                'cdi' => 'FULL_TIME', 'cdd' => 'TEMPORARY', 'consultance' => 'CONTRACTOR', 'stage' => 'INTERN',
            },
            'hiringOrganization' => ['@type' => 'Organization', 'name' => 'PSI Bénin', 'sameAs' => url('/'), 'logo' => asset('images/logo-fond-blanc.png')],
            'jobLocation' => ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $p->location, 'addressCountry' => 'BJ']],
            'directApply' => true,
        ];
    }
}
