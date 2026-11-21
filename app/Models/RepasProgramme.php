<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Repas planifié dans un programme : une recette, à une date et pour un type
 * de repas (une « case » de la grille), avec un nombre de portions pour le patient.
 *
 *   apports du repas = apports d'une portion de la recette × portions prévues
 *
 * Règles : RG08 (date comprise dans le programme, contrôlée par Programme),
 * RG14 (portions entre 0,5 et 5, par pas de 0,5), RG16 (une recette au plus
 * une fois par case, garantie par Programme::ajouterRepas() et par une clé unique).
 */
class RepasProgramme extends Model
{
    /** Types de repas, dans l'ordre d'affichage de la grille. */
    public const TYPES = [
        'petit_dejeuner' => 'Petit-déjeuner',
        'dejeuner' => 'Déjeuner',
        'collation' => 'Collation',
        'diner' => 'Dîner',
    ];

    /** RG14 : bornes et pas du nombre de portions d'un repas planifié. */
    public const PORTIONS_MIN = 0.5;
    public const PORTIONS_MAX = 5.0;
    public const PORTIONS_PAS = 0.5;

    public const REMARQUE_LONGUEUR_MAX = 255;

    private ?int $id = null;
    private int $programmeId;
    private string $dateRepas;
    private string $typeRepas;
    private Recette $recette;
    private float $nbPortions;
    private ?string $remarque;

    /**
     * @param string $dateRepas date au format AAAA-MM-JJ
     */
    public function __construct(int $programmeId, string $dateRepas, string $typeRepas, Recette $recette, float $nbPortions, ?string $remarque = null, ?int $id = null)
    {
        if (!isset(self::TYPES[$typeRepas])) {
            throw new \InvalidArgumentException("Type de repas inconnu : $typeRepas");
        }
        $this->programmeId = $programmeId;
        $this->dateRepas = $dateRepas;
        $this->typeRepas = $typeRepas;
        $this->recette = $recette;
        $this->nbPortions = $nbPortions;
        $this->remarque = $remarque;
        $this->id = $id;
    }

    // ------------------------------------------------------------------
    // Recherche
    // ------------------------------------------------------------------

    /** Un repas planifié, avec sa recette et ses ingrédients. */
    public static function trouverParId(int $id): ?RepasProgramme
    {
        $ligne = self::lireUne(
            'SELECT id, programme_id, date_repas, type_repas, recette_id, nb_portions, remarque FROM repas_programme WHERE id = ?',
            [$id]
        );
        if ($ligne === null) {
            return null;
        }
        $recettes = Recette::trouverParIds([(int) $ligne['recette_id']]);
        return self::depuisLigne($ligne, $recettes);
    }

    /**
     * Repas d'un programme entre deux dates incluses : UNE requête pour les repas,
     * puis toutes leurs recettes d'un coup (Recette::trouverParIds()).
     * Triés par date, type de repas (ordre de TYPES) puis identifiant (ordre d'ajout).
     *
     * @return RepasProgramme[]
     */
    public static function trouverParProgramme(int $programmeId, string $debut, string $fin): array
    {
        $lignes = self::lireTout(
            "SELECT id, programme_id, date_repas, type_repas, recette_id, nb_portions, remarque
             FROM repas_programme
             WHERE programme_id = ? AND date_repas BETWEEN ? AND ?
             ORDER BY date_repas, FIELD(type_repas, 'petit_dejeuner', 'dejeuner', 'collation', 'diner'), id",
            [$programmeId, $debut, $fin]
        );
        $recettes = Recette::trouverParIds(array_column($lignes, 'recette_id'));
        return array_map(fn (array $l) => self::depuisLigne($l, $recettes), $lignes);
    }

    /** @param array<int, Recette> $recettes */
    private static function depuisLigne(array $l, array $recettes): RepasProgramme
    {
        return new RepasProgramme(
            (int) $l['programme_id'],
            $l['date_repas'],
            $l['type_repas'],
            $recettes[(int) $l['recette_id']],
            (float) $l['nb_portions'],
            $l['remarque'],
            (int) $l['id']
        );
    }

    // ------------------------------------------------------------------
    // Règles et calculs
    // ------------------------------------------------------------------

    /**
     * RG14 : entre 0,5 et 5, par pas de 0,5.
     * On compare « portions × 2 » à un entier : 1,5 × 2 = 3 est entier, 1,3 × 2 = 2,6 ne l'est pas.
     */
    public static function portionsValides(float $nbPortions): bool
    {
        $double = $nbPortions * 2;
        return $nbPortions >= self::PORTIONS_MIN && $nbPortions <= self::PORTIONS_MAX
            && abs($double - round($double)) < 0.000001;
    }

    /** Valeurs proposées dans les listes de choix : 0,5 ; 1 ; 1,5 … 5. @return float[] */
    public static function choixPortions(): array
    {
        $choix = [];
        for ($p = self::PORTIONS_MIN; $p <= self::PORTIONS_MAX; $p += self::PORTIONS_PAS) {
            $choix[] = $p;
        }
        return $choix;
    }

    /** Apports du repas : apports d'une portion de la recette × portions prévues (cahier §5). */
    public function calculerApports(): ApportsNutritionnels
    {
        return $this->recette->calculerApportsParPortion()->multiplier($this->nbPortions);
    }

    // ------------------------------------------------------------------
    // Écritures (le contrôle « programme modifiable » est fait par Programme)
    // ------------------------------------------------------------------

    /** Insère le repas (appelé par Programme::ajouterRepas() et par les copies). */
    public function inserer(): void
    {
        if (!self::portionsValides($this->nbPortions)) {
            throw new \DomainException(self::messagePortions());
        }
        self::executer(
            'INSERT INTO repas_programme (programme_id, date_repas, type_repas, recette_id, nb_portions, remarque) VALUES (?, ?, ?, ?, ?, ?)',
            [$this->programmeId, $this->dateRepas, $this->typeRepas, $this->recette->getId(), (string) $this->nbPortions, $this->remarque]
        );
        $this->id = (int) self::db()->lastInsertId();
    }

    /**
     * Change le nombre de portions (RG14).
     * @throws \DomainException si la valeur n'est pas entre 0,5 et 5 par pas de 0,5
     */
    public function modifierPortions(float $nbPortions): void
    {
        if (!self::portionsValides($nbPortions)) {
            throw new \DomainException(self::messagePortions());
        }
        self::executer('UPDATE repas_programme SET nb_portions = ? WHERE id = ?', [(string) $nbPortions, $this->id]);
        $this->nbPortions = $nbPortions;
    }

    /** Remarque pour le patient (« sans sel ajouté »…) ; vide = aucune remarque. */
    public function modifierRemarque(?string $remarque): void
    {
        $remarque = trim((string) $remarque);
        if (mb_strlen($remarque) > self::REMARQUE_LONGUEUR_MAX) {
            throw new \DomainException('La remarque ne doit pas dépasser ' . self::REMARQUE_LONGUEUR_MAX . ' caractères.');
        }
        $this->remarque = $remarque === '' ? null : $remarque;
        self::executer('UPDATE repas_programme SET remarque = ? WHERE id = ?', [$this->remarque, $this->id]);
    }

    /** Retire le repas de la grille. */
    public function retirer(): void
    {
        self::executer('DELETE FROM repas_programme WHERE id = ?', [$this->id]);
    }

    public static function messagePortions(): string
    {
        return 'Le nombre de portions doit être compris entre 0,5 et 5, par pas de 0,5.';
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProgrammeId(): int
    {
        return $this->programmeId;
    }

    public function getDateRepas(): string
    {
        return $this->dateRepas;
    }

    public function getTypeRepas(): string
    {
        return $this->typeRepas;
    }

    public function getLibelleType(): string
    {
        return self::TYPES[$this->typeRepas];
    }

    public function getRecette(): Recette
    {
        return $this->recette;
    }

    public function getNbPortions(): float
    {
        return $this->nbPortions;
    }

    public function getRemarque(): ?string
    {
        return $this->remarque;
    }
}
