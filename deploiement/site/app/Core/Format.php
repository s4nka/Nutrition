<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Affichage « à la française » des nombres, unités et dates.
 *
 * Les calculs se font toujours en précision complète : on n'arrondit
 * qu'ici, au moment de l'affichage. On n'utilise pas les fonctions de
 * « locale » du serveur (non fiables sous Windows) mais nos propres
 * tableaux de jours et de mois.
 */
final class Format
{
    /** Affiché à la place d'une valeur inconnue. */
    public const INCONNU = '—';

    /** Espace insécable (pour « 12,5 g » ou « 1 250 kcal » sans retour à la ligne). */
    public const ESPACE = "\u{00A0}";

    /** Jours de la semaine, indexés comme date('N') : 1 = lundi … 7 = dimanche. */
    public const JOURS = [
        1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi',
        5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche',
    ];

    /** Mois de l'année, indexés comme date('n') : 1 = janvier … 12 = décembre. */
    public const MOIS = [
        1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril', 5 => 'mai', 6 => 'juin',
        7 => 'juillet', 8 => 'août', 9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
    ];

    /**
     * Nombre au format français : virgule décimale, espace pour les milliers.
     * Exemple : nombre(1250.5, 1) → « 1 250,5 ». Null → « — ».
     */
    public static function nombre(?float $valeur, int $decimales = 1): string
    {
        if ($valeur === null) {
            return self::INCONNU;
        }
        $texte = number_format($valeur, $decimales, ',', self::ESPACE);
        // Évite l'affichage « -0 » ou « -0,0 » pour un très petit nombre négatif arrondi.
        return preg_match('/^-[0,' . self::ESPACE . ']+$/u', $texte) ? substr($texte, 1) : $texte;
    }

    /**
     * Valeur nutritionnelle avec son unité, arrondie selon l'unité :
     * kcal à l'unité ; g, mg et µg à 0,1. Exemple : (12.54, 'g') → « 12,5 g ».
     * Null → « — » (valeur inconnue).
     */
    public static function valeur(?float $valeur, string $unite): string
    {
        if ($valeur === null) {
            return self::INCONNU;
        }
        $decimales = $unite === 'kcal' ? 0 : 1;
        return self::nombre($valeur, $decimales) . self::ESPACE . $unite;
    }

    /**
     * Quantité d'un ingrédient avec son unité : sans décimale si elle est entière,
     * sinon à 0,1 près. Exemples : (200, 'g') → « 200 g », (12.5, 'ml') → « 12,5 ml ».
     */
    public static function quantite(float $quantite, string $unite): string
    {
        $decimales = abs($quantite - round($quantite)) < 0.05 ? 0 : 1;
        return self::nombre($quantite, $decimales) . self::ESPACE . $unite;
    }

    /** Nombre de portions : « 1 portion », « 1,5 portion », « 2 portions ». */
    public static function portions(float $portions): string
    {
        $entier = abs($portions - round($portions)) < 0.001;
        return self::nombre($portions, $entier ? 0 : 1) . ' portion' . ($portions >= 2 ? 's' : '');
    }

    /** Taux entre 0 et 1 affiché en pourcentage entier : 0.7 → « 70 % ». */
    public static function pourcentage(float $taux): string
    {
        return self::nombre($taux * 100, 0) . self::ESPACE . '%';
    }

    /**
     * Version HTML de valeur() : une valeur inconnue affiche « — » avec
     * l'info-bulle « Donnée non disponible ». Le résultat est déjà échappé.
     */
    public static function valeurHtml(?float $valeur, string $unite): string
    {
        if ($valeur === null) {
            return '<span class="valeur-inconnue" title="Donnée non disponible">' . self::INCONNU . '</span>';
        }
        return e(self::valeur($valeur, $unite));
    }

    /** Date courte : « 07/12/2026 ». Accepte une date « AAAA-MM-JJ » ou un objet date. */
    public static function date(DateTimeInterface|string|null $date): string
    {
        $d = self::versDate($date);
        return $d === null ? self::INCONNU : $d->format('d/m/Y');
    }

    /** Date avec le jour : « Lundi 07/12/2026 ». */
    public static function dateAvecJour(DateTimeInterface|string|null $date): string
    {
        $d = self::versDate($date);
        if ($d === null) {
            return self::INCONNU;
        }
        return self::majuscule(self::JOURS[(int) $d->format('N')]) . ' ' . $d->format('d/m/Y');
    }

    /** Date en toutes lettres : « lundi 7 décembre 2026 ». */
    public static function dateLongue(DateTimeInterface|string|null $date): string
    {
        $d = self::versDate($date);
        if ($d === null) {
            return self::INCONNU;
        }
        return self::JOURS[(int) $d->format('N')] . ' ' . $d->format('j') . ' '
            . self::MOIS[(int) $d->format('n')] . ' ' . $d->format('Y');
    }

    /** Date et heure : « 20/11/2026 à 14h05 ». */
    public static function dateHeure(DateTimeInterface|string|null $date): string
    {
        $d = self::versDate($date);
        return $d === null ? self::INCONNU : $d->format('d/m/Y') . ' à ' . $d->format('H\hi');
    }

    /**
     * Âge en années révolues à une date de référence (aujourd'hui par défaut).
     * Exemple : né le 21/11/2000, âge au 20/11/2026 → 25.
     */
    public static function age(DateTimeInterface|string $dateNaissance, ?DateTimeInterface $reference = null): int
    {
        $naissance = self::versDate($dateNaissance);
        if ($naissance === null) {
            throw new \InvalidArgumentException('Date de naissance invalide.');
        }
        $reference = $reference ?? new DateTimeImmutable('today');
        return $naissance->diff($reference)->y;
    }

    /**
     * Salutation adaptée au moment de la journée (phase 8E) :
     * « Bonjour » de 5 h à 11 h 59, « Bon après-midi » de 12 h à 17 h 59, « Bonsoir » ensuite (et la nuit).
     * L'heure est celle du serveur (fuseau Africa/Algiers, config.php).
     */
    public static function salutation(?DateTimeInterface $moment = null): string
    {
        $heure = (int) ($moment ?? new DateTimeImmutable())->format('G');
        if ($heure >= 5 && $heure < 12) {
            return 'Bonjour';
        }
        return $heure >= 12 && $heure < 18 ? 'Bon après-midi' : 'Bonsoir';
    }

    /** Met la première lettre en majuscule (compatible avec les accents). */
    public static function majuscule(string $texte): string
    {
        return mb_strtoupper(mb_substr($texte, 0, 1)) . mb_substr($texte, 1);
    }

    /**
     * Convertit une date « AAAA-MM-JJ », « AAAA-MM-JJ HH:MM:SS » ou un objet
     * en DateTimeImmutable. Renvoie null pour une valeur vide ou invalide.
     */
    private static function versDate(DateTimeInterface|string|null $date): ?DateTimeImmutable
    {
        if ($date instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($date);
        }
        if ($date === null || trim($date) === '') {
            return null;
        }
        foreach (['!Y-m-d H:i:s', '!Y-m-d'] as $modele) {
            $d = DateTimeImmutable::createFromFormat($modele, trim($date));
            if ($d !== false && $d->format(substr($modele, 1)) === trim($date)) {
                return $d;
            }
        }
        return null;
    }
}
