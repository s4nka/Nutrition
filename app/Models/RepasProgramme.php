<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Format;
use App\Core\Model;

/**
 * Repas planifié dans un programme : une recette, à une date et pour un type
 * de repas (une « case » de la grille), avec un nombre de portions pour le patient.
 *
 *   apports du repas = apports d'une portion de la recette × portions prévues
 *
 * Règles : RG08 (date comprise dans le programme, contrôlée par Programme),
 * RG14 (portions entre 0,5 et 5, par pas de 0,5), RG16 (une recette au plus
 * une fois par case, garantie par Programme::ajouterRepas() et par une clé unique),
 * RG17 (un repas qui a déjà un suivi est verrouillé : ni retiré, ni modifié).
 *
 * Le suivi éventuel (SuiviRepas) est chargé avec le repas, dans la même requête (LEFT JOIN).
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

    /** Icône (Bootstrap Icons) de chaque type de repas, pour l'espace patient. */
    public const ICONES = [
        'petit_dejeuner' => 'cup-hot',
        'dejeuner' => 'sun',
        'collation' => 'apple',
        'diner' => 'moon-stars',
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
    /** Suivi indiqué par le patient (null = pas encore de suivi). */
    private ?SuiviRepas $suivi = null;

    /** Début commun des requêtes de lecture : le repas et son suivi éventuel. */
    private const SQL_SELECTION = 'SELECT rp.id, rp.programme_id, rp.date_repas, rp.type_repas, rp.recette_id, rp.nb_portions, rp.remarque, '
        . SuiviRepas::SQL_COLONNES . '
        FROM repas_programme rp
        LEFT JOIN suivi_repas s ON s.repas_programme_id = rp.id';

    /** Tri des types de repas dans l'ordre de la journée (ordre de TYPES). */
    public const SQL_ORDRE_TYPES = "FIELD(rp.type_repas, 'petit_dejeuner', 'dejeuner', 'collation', 'diner')";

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

    /** Un repas planifié, avec sa recette, ses ingrédients et son suivi. */
    public static function trouverParId(int $id): ?RepasProgramme
    {
        $ligne = self::lireUne(self::SQL_SELECTION . ' WHERE rp.id = ?', [$id]);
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
        return self::listeDepuisRequete(
            self::SQL_SELECTION . " WHERE rp.programme_id = ? AND rp.date_repas BETWEEN ? AND ?
             ORDER BY rp.date_repas, " . self::SQL_ORDRE_TYPES . ', rp.id',
            [$programmeId, $debut, $fin]
        );
    }

    /**
     * Exécute une requête qui commence par SQL_SELECTION (éventuellement avec d'autres
     * conditions) et construit les repas, avec toutes leurs recettes chargées d'un coup.
     * Utilisée aussi par Programme (repas non réalisés, commentaires).
     *
     * @return RepasProgramme[]
     */
    public static function listeDepuisRequete(string $sql, array $parametres): array
    {
        $lignes = self::lireTout($sql, $parametres);
        $recettes = Recette::trouverParIds(array_column($lignes, 'recette_id'));
        return array_map(fn (array $l) => self::depuisLigne($l, $recettes), $lignes);
    }

    /** Début de requête de lecture des repas avec leur suivi (pour Programme). */
    public static function sqlSelection(): string
    {
        return self::SQL_SELECTION;
    }

    /** @param array<int, Recette> $recettes */
    private static function depuisLigne(array $l, array $recettes): RepasProgramme
    {
        $repas = new RepasProgramme(
            (int) $l['programme_id'],
            $l['date_repas'],
            $l['type_repas'],
            $recettes[(int) $l['recette_id']],
            (float) $l['nb_portions'],
            $l['remarque'],
            (int) $l['id']
        );
        $repas->suivi = SuiviRepas::depuisJointure($l);
        return $repas;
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

    /**
     * Ingrédients avec les quantités que le PATIENT doit manger :
     *   quantité de la recette × (portions prévues ÷ portions de la recette).
     * Exemple : recette pour 4 portions avec 200 g de semoule, patient 1,5 portion
     * → 200 × 1,5 / 4 = 75 g. Les quantités ne sont arrondies qu'à l'affichage.
     *
     * @return Ingredient[]
     */
    public function getIngredientsAjustes(): array
    {
        $facteur = $this->nbPortions / $this->recette->getNbPortions();
        return array_map(
            fn (Ingredient $i) => new Ingredient($i->getAliment(), $i->getQuantite() * $facteur, $i->getOrdre()),
            $this->recette->getIngredients()
        );
    }

    /**
     * RG12 : le patient peut-il indiquer (ou modifier) le suivi de ce repas ?
     * Oui si le programme est actif et si la date du repas est entre le premier jour suivi
     * (RG24 : max(début, acceptation)) et aujourd'hui inclus.
     */
    public function estSaisissable(Programme $programme): bool
    {
        return $this->raisonNonSaisissable($programme) === null;
    }

    /**
     * Pourquoi le suivi est refusé (RG12), en français ; null s'il est autorisé.
     * Sert à la fois au contrôle (SuiviRepas::enregistrer()) et au message affiché.
     */
    public function raisonNonSaisissable(Programme $programme): ?string
    {
        if ($programme->getId() !== $this->programmeId) {
            throw new \LogicException('Ce repas n\'appartient pas à ce programme.');
        }
        if ($programme->getStatut() === Programme::STATUT_TERMINE) {
            return 'Ce programme est terminé : son suivi est conservé tel quel et ne peut plus être modifié.';
        }
        if ($programme->getStatut() !== Programme::STATUT_ACTIF) {
            // Brouillon, proposé ou à revoir : le programme n'a pas encore été accepté par le patient.
            return 'Ce programme n\'a pas encore été accepté : son suivi n\'est pas encore possible.';
        }
        // RG24 : les repas antérieurs à l'acceptation ne se suivent pas.
        if ($this->dateRepas < (string) $programme->getDebutSuivi()) {
            return 'Ce repas est antérieur à l\'acceptation du programme (le ' . Format::date($programme->getDateAcceptation())
                . ') : il n\'est pas suivi.';
        }
        $aujourdhui = (new \DateTimeImmutable('today'))->format('Y-m-d');
        if ($this->dateRepas > $aujourdhui) {   // dates AAAA-MM-JJ : comparaison de textes correcte
            return 'Ce repas est prévu le ' . Format::dateLongue($this->dateRepas)
                . ' : vous pourrez indiquer s\'il a été réalisé à partir de ce jour-là.';
        }
        return null;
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
     * RG17 : un repas que le patient a déjà suivi (Réalisé, Partiellement, Non réalisé)
     * est verrouillé. Le retirer ou changer ses portions effacerait ou fausserait
     * ce suivi (et le taux d'adhésion, RG13) : on l'interdit.
     */
    public function estVerrouille(): bool
    {
        return $this->suivi !== null;
    }

    /** @throws \DomainException RG17 : le repas a déjà un suivi */
    public function verifierNonVerrouille(): void
    {
        if ($this->estVerrouille()) {
            throw new \DomainException(self::messageVerrouille($this->recette->getNom()));
        }
    }

    /** Message affiché quand on tente de modifier un repas verrouillé (RG17). */
    public static function messageVerrouille(string $nomRecette): string
    {
        return '« ' . $nomRecette . ' » a déjà été suivi par le patient : ce repas est verrouillé '
            . 'et ne peut plus être retiré ni modifié.';
    }

    /**
     * Change le nombre de portions (RG14).
     * @throws \DomainException si la valeur n'est pas entre 0,5 et 5 par pas de 0,5, ou si le repas est verrouillé (RG17)
     */
    public function modifierPortions(float $nbPortions): void
    {
        $this->verifierNonVerrouille();
        if (!self::portionsValides($nbPortions)) {
            throw new \DomainException(self::messagePortions());
        }
        self::executer('UPDATE repas_programme SET nb_portions = ? WHERE id = ?', [(string) $nbPortions, $this->id]);
        $this->nbPortions = $nbPortions;
    }

    /**
     * Remarque pour le patient (« sans sel ajouté »…) ; vide = aucune remarque.
     * @throws \DomainException si la remarque est trop longue ou si le repas est verrouillé (RG17)
     */
    public function modifierRemarque(?string $remarque): void
    {
        $this->verifierNonVerrouille();
        $remarque = trim((string) $remarque);
        if (mb_strlen($remarque) > self::REMARQUE_LONGUEUR_MAX) {
            throw new \DomainException('La remarque ne doit pas dépasser ' . self::REMARQUE_LONGUEUR_MAX . ' caractères.');
        }
        $this->remarque = $remarque === '' ? null : $remarque;
        self::executer('UPDATE repas_programme SET remarque = ? WHERE id = ?', [$this->remarque, $this->id]);
    }

    /**
     * Retire le repas de la grille.
     * @throws \DomainException RG17 : un repas déjà suivi ne peut pas être retiré
     */
    public function retirer(): void
    {
        $this->verifierNonVerrouille();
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

    /** Suivi indiqué par le patient, ou null s'il n'y en a pas encore. */
    public function getSuivi(): ?SuiviRepas
    {
        return $this->suivi;
    }
}
