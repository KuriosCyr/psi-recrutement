<?php

namespace App\Support;

use App\Models\EmailTemplate;

/**
 * Gabarits d'e-mails par défaut. L'administrateur peut les modifier en base ;
 * si un gabarit n'est pas encore en base, la version par défaut est utilisée.
 */
class EmailTemplates
{
    /** Données fictives pour l'aperçu et l'envoi d'essai. */
    public const SAMPLE = [
        'prenom' => 'Afi', 'nom' => 'Zinsou', 'poste' => 'Comptable principal(e)', 'reference' => 'PSI-BJ-2026-000', 'dossier' => 'C-26-EXEMPLE',
        'epreuve' => 'Entretien avec le comité', 'date' => 'lundi 4 janvier 2027 à 09h00', 'lieu' => 'Siège PSI Bénin, Cotonou', 'consignes' => 'Munissez-vous d\'une pièce d\'identité.',
        'lien' => 'https://exemple.org/lien', 'lien_desabonnement' => 'https://exemple.org/desabonnement', 'motif' => 'Poste non prévu au budget.', 'restant' => '3', 'nombre' => '3', 'contrat' => 'CDI',
        'type' => 'Offre d\'emploi', 'categorie' => 'Offres d\'emploi', 'date_limite' => '15 janvier 2027', 'demandeur' => 'Koffi Exemple', 'auteur' => 'Koffi Exemple', 'departement' => 'Finances',
    ];

    /** @return array<string, array{name: string, subject: string, body: string, variables: array<int, string>}> */
    public static function defaults(): array
    {
        return [
            'candidature_recue' => [
                'name' => 'Accusé de réception d\'une candidature',
                'subject' => 'Nous avons bien reçu votre candidature — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nNous avons bien reçu votre candidature au poste **{{ poste }}** (référence {{ reference }}).\n\nVotre numéro de dossier est **{{ dossier }}**. Vous pouvez suivre votre dossier ici : {{ lien }}\n\nSeuls les candidats présélectionnés seront contactés pour la suite.\n\nCordialement,\nLes Ressources humaines",
                'variables' => ['prenom', 'nom', 'poste', 'reference', 'dossier', 'lien'],
            ],
            'candidature_existante' => [
                'name' => 'Candidature déjà enregistrée avec cette adresse',
                'subject' => 'Une candidature existe déjà avec votre adresse — {{ poste }}',
                'body' => "Bonjour,\n\nUne nouvelle candidature au poste **{{ poste }}** (référence {{ reference }}) vient d'être tentée avec votre adresse e-mail. Le dossier **{{ dossier }}** y est déjà rattaché : une seule candidature est acceptée par adresse.\n\nVoir ou retirer ce dossier : {{ lien }}\n\nSi vous n'êtes pas à l'origine de ce dossier, ou si vous voulez le remplacer, retirez-le depuis ce lien (« Me désister »), puis postulez de nouveau avant la date limite.\n\nCordialement,\nLes Ressources humaines",
                'variables' => ['prenom', 'nom', 'poste', 'reference', 'dossier', 'lien'],
            ],
            'convocation' => [
                'name' => 'Convocation à une épreuve',
                'subject' => 'Convocation — {{ epreuve }} — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nVotre candidature au poste **{{ poste }}** a été présélectionnée. Vous êtes convoqué(e) à l'épreuve suivante :\n\n- **Épreuve :** {{ epreuve }}\n- **Date et heure :** {{ date }}\n- **Lieu :** {{ lieu }}\n\n{{ consignes }}\n\nMerci de vous munir d'une pièce d'identité. En cas d'empêchement, prévenez-nous ou désistez-vous depuis votre espace : {{ lien }}\n\nCordialement,\nLes Ressources humaines",
                'variables' => ['prenom', 'nom', 'poste', 'epreuve', 'date', 'lieu', 'consignes', 'lien'],
            ],
            'rappel_convocation' => [
                'name' => 'Rappel la veille d\'une épreuve',
                'subject' => 'Rappel : {{ epreuve }} demain — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nNous vous rappelons votre convocation de demain :\n\n- **Épreuve :** {{ epreuve }}\n- **Date et heure :** {{ date }}\n- **Lieu :** {{ lieu }}\n\nCordialement,\nLes Ressources humaines",
                'variables' => ['prenom', 'nom', 'poste', 'epreuve', 'date', 'lieu', 'lien'],
            ],
            'decision_retenu' => [
                'name' => 'Réponse : candidat retenu',
                'subject' => 'Votre candidature est retenue — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nNous avons le plaisir de vous informer que votre candidature au poste **{{ poste }}** a été retenue à l'issue du processus de sélection.\n\nLe service des Ressources humaines vous contactera très prochainement pour la suite.\n\nFélicitations et à bientôt,\nLes Ressources humaines",
                'variables' => ['prenom', 'nom', 'poste', 'reference'],
            ],
            'decision_reserve' => [
                'name' => 'Réponse : liste de réserve',
                'subject' => 'Suite à votre candidature — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nÀ l'issue du processus de sélection pour le poste **{{ poste }}**, votre candidature n'a pas été retenue en premier rang, mais vous êtes inscrit(e) sur la **liste de réserve**.\n\nNous pourrons revenir vers vous si le poste redevenait disponible.\n\nMerci pour l'intérêt porté à notre organisation.\n\nCordialement,\nLes Ressources humaines",
                'variables' => ['prenom', 'nom', 'poste', 'reference'],
            ],
            'decision_regret' => [
                'name' => 'Réponse : regret',
                'subject' => 'Suite à votre candidature — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nNous vous remercions pour votre candidature au poste **{{ poste }}**.\n\nAprès examen attentif, nous sommes au regret de vous informer qu'elle n'a pas été retenue.\n\nNous vous souhaitons pleine réussite dans vos recherches et vous invitons à consulter nos prochains avis.\n\nCordialement,\nLes Ressources humaines",
                'variables' => ['prenom', 'nom', 'poste', 'reference'],
            ],
            'avis_annule' => [
                'name' => 'Réponse : recrutement annulé',
                'subject' => 'Recrutement annulé — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nVous avez postulé au poste **{{ poste }}** ({{ reference }}).\n\nCe recrutement est annulé. Votre candidature est donc close, et toute convocation à une épreuve à venir est sans objet.\n\nCette annulation ne porte pas sur la qualité de votre dossier. Vous pouvez postuler à nos prochains avis.\n\nNous vous remercions de votre intérêt.\n\nCordialement,\nLes Ressources humaines",
                'variables' => ['prenom', 'nom', 'poste', 'reference'],
            ],
            'relance_evaluateur' => [
                'name' => 'Relance d\'un membre de comité en retard',
                'subject' => 'Évaluations en attente — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nIl vous reste **{{ restant }} dossier(s)** à évaluer pour l'avis **{{ poste }}** ({{ reference }}).\n\nAccéder à mes évaluations : {{ lien }}\n\nMerci,\nLes Ressources humaines",
                'variables' => ['prenom', 'poste', 'reference', 'restant', 'lien'],
            ],
            'nouvel_avis' => [
                'name' => 'Alerte : nouvel avis publié',
                'subject' => 'Nouvel avis : {{ poste }}',
                'body' => "Bonjour,\n\nUn nouvel avis correspondant à votre alerte vient d'être publié :\n\n**{{ poste }}** — {{ type }} — {{ lieu }}\n\nDate limite de candidature : {{ date_limite }}\n\nVoir l'avis : {{ lien }}\n\nPour ne plus recevoir ces alertes : {{ lien_desabonnement }}",
                'variables' => ['poste', 'type', 'lieu', 'date_limite', 'lien', 'lien_desabonnement'],
            ],
            'alerte_confirmation' => [
                'name' => 'Confirmation d\'une alerte e-mail',
                'subject' => 'Confirmez votre alerte emploi',
                'body' => "Bonjour,\n\nVous avez demandé à recevoir nos nouveaux avis ({{ categorie }}).\n\nConfirmez votre inscription en ouvrant ce lien : {{ lien }}\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message.",
                'variables' => ['categorie', 'lien'],
            ],
            'demande_soumise' => [
                'name' => 'Demande de recrutement à valider (DRH)',
                'subject' => 'Demande de recrutement à valider — {{ poste }}',
                'body' => "Bonjour,\n\n{{ demandeur }} a soumis une demande de recrutement pour le poste **{{ poste }}** ({{ nombre }} poste(s), {{ contrat }}).\n\nExaminer la demande : {{ lien }}",
                'variables' => ['demandeur', 'poste', 'nombre', 'contrat', 'lien'],
            ],
            'demande_validee' => [
                'name' => 'Demande de recrutement validée',
                'subject' => 'Votre demande de recrutement est validée — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nVotre demande de recrutement pour le poste **{{ poste }}** a été validée par la DRH. L'avis de recrutement va être préparé.\n\nVoir la demande : {{ lien }}",
                'variables' => ['prenom', 'poste', 'lien'],
            ],
            'demande_rejetee' => [
                'name' => 'Demande de recrutement rejetée',
                'subject' => 'Votre demande de recrutement n\'a pas été validée — {{ poste }}',
                'body' => "Bonjour {{ prenom }},\n\nVotre demande de recrutement pour le poste **{{ poste }}** n'a pas été validée.\n\n**Motif :** {{ motif }}\n\nVoir la demande : {{ lien }}",
                'variables' => ['prenom', 'poste', 'motif', 'lien'],
            ],
        ];
    }

    public static function find(string $key): EmailTemplate
    {
        $template = EmailTemplate::query()->where('key', $key)->first();
        if ($template) {
            return $template;
        }
        $default = self::defaults()[$key] ?? throw new \InvalidArgumentException("Gabarit d'e-mail inconnu : {$key}");

        return new EmailTemplate(['key' => $key] + $default);
    }

    /** Enregistre en base les gabarits par défaut manquants (sans écraser les modifications). */
    public static function sync(): void
    {
        foreach (self::defaults() as $key => $default) {
            EmailTemplate::query()->firstOrCreate(['key' => $key], $default);
        }
    }
}
