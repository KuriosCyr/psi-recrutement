<?php

namespace Database\Seeders\Support;

/** Données fictives réalistes pour le Bénin (noms, villes, téléphones). Aucune personne réelle. */
class Benin
{
    public const PRENOMS_F = ['Afi', 'Aïcha', 'Bignon', 'Carine', 'Déborah', 'Espérance', 'Fifamè', 'Ghislaine', 'Houéfa', 'Inès', 'Joëlle', 'Kafui', 'Lucrèce', 'Mahougnon', 'Nadège', 'Odile', 'Pélagie', 'Rachidatou', 'Sèdami', 'Tatiana', 'Ulrichine', 'Victoire', 'Yasmine', 'Zénabou', 'Mêdessè', 'Sènami', 'Prisca', 'Rosine', 'Edwige', 'Clarisse'];

    public const PRENOMS_M = ['Arnaud', 'Brice', 'Coffi', 'Dieudonné', 'Eudes', 'Fiacre', 'Gildas', 'Hermann', 'Ismaël', 'Jaurès', 'Koffi', 'Léonce', 'Mahutin', 'Narcisse', 'Olivier', 'Parfait', 'Rodrigue', 'Sènan', 'Théophile', 'Ulrich', 'Venance', 'Wilfried', 'Yves', 'Zacharie', 'Sourou', 'Romaric', 'Gbèdonou', 'Kossi', 'Moubarak', 'Florent'];

    public const NOMS = ['Adjovi', 'Agossou', 'Ahouansou', 'Akpovi', 'Assogba', 'Azonhiho', 'Bio Tchané', 'Chabi', 'Dossou', 'Fagbohoun', 'Gbaguidi', 'Hounkpatin', 'Houngbédji', 'Idrissou', 'Kiki', 'Kpadonou', 'Lafia', 'Mensah', 'Orou', 'Sagbo', 'Sabi', 'Tossou', 'Yessoufou', 'Zinsou', 'Zannou', 'Dansou', 'Hounsou', 'Tchibozo', 'Quenum', 'Amoussou', 'Gandonou', 'Sossa', 'Vodounou', 'Avocè', 'Montcho'];

    public const VILLES = ['Cotonou', 'Abomey-Calavi', 'Porto-Novo', 'Parakou', 'Bohicon', 'Ouidah', 'Natitingou', 'Djougou', 'Lokossa', 'Kandi', 'Abomey', 'Sèmè-Kpodji', 'Allada', 'Dassa-Zoumè', 'Savalou'];

    public const DEPARTEMENTS = ['Programmes santé', 'Marketing social et communication', 'Suivi-évaluation et recherche', 'Finances et administration', 'Ressources humaines', 'Logistique et approvisionnement', 'Systèmes d\'information'];

    public const ECOLES = ['Université d\'Abomey-Calavi', 'Université de Parakou', 'ENEAM Cotonou', 'Institut Régional de Santé Publique de Ouidah', 'HECM Cotonou', 'ESGIS Bénin', 'Université Catholique de l\'Afrique de l\'Ouest', 'PIGIER Bénin'];

    public const DIPLOMES = [['Licence', 'Gestion des ressources humaines'], ['Master', 'Santé publique'], ['Master', 'Suivi-évaluation de projets'], ['Licence', 'Comptabilité et finance'], ['Master', 'Marketing et communication'], ['Licence', 'Sociologie'], ['Master', 'Gestion de projets'], ['BTS', 'Logistique et transport'], ['Licence', 'Informatique de gestion'], ['Doctorat', 'Médecine']];

    public const EMPLOYEURS = ['ABMS', 'Plan International Bénin', 'Care Bénin-Togo', 'Croix-Rouge béninoise', 'CHD Borgou', 'Ministère de la Santé', 'Zone sanitaire de Cotonou', 'ONG Racines', 'Médecins du Monde', 'Cabinet Afrique Conseil', 'Clinique Mahouna', 'SOBEBRA'];

    public const POSTES = ['Assistant de programme', 'Chargé de suivi-évaluation', 'Superviseur de terrain', 'Comptable', 'Animateur communautaire', 'Chargé de communication', 'Gestionnaire de stock', 'Agent de saisie', 'Coordonnateur de zone', 'Assistant administratif'];

    public static function pick(array $list): mixed
    {
        return $list[array_rand($list)];
    }

    /** Numéro au format national à dix chiffres : +229 01 XX XX XX XX. */
    public static function phone(): string
    {
        $prefix = self::pick(['97', '96', '95', '94', '90', '91', '66', '67', '61', '62', '69', '52', '53', '40', '42']);

        return sprintf('+229 01 %s %02d %02d %02d', $prefix, random_int(0, 99), random_int(0, 99), random_int(0, 99));
    }

    /** @return array{0: string, 1: string, 2: string} prénom, nom, genre */
    public static function person(?string $gender = null): array
    {
        $gender ??= random_int(1, 100) <= 45 ? 'F' : 'M';

        return [self::pick($gender === 'F' ? self::PRENOMS_F : self::PRENOMS_M), self::pick(self::NOMS), $gender];
    }

    public static function email(string $first, string $last, int $n = 0): string
    {
        $slug = fn (string $s) => preg_replace('/[^a-z]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $s)));

        return $slug($first).'.'.$slug($last).($n ?: '').'@'.self::pick(['gmail.com', 'yahoo.fr', 'outlook.fr', 'gmail.com']);
    }
}
