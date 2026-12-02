<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * « Ce plat ne me convient pas » : un repas planifié signalé par le patient pendant
 * l'examen d'un programme proposé (phase 8C, table avis_repas).
 *
 * Un avis appartient à une réponse du patient (RetourProgramme). Il garde un INSTANTANÉ
 * du repas (recette, nom du plat, date, type de repas) : le nutritionniste peut ensuite
 * retirer ou remplacer le repas (repas_programme_id passe à NULL) sans que l'on perde
 * ce que le patient a dit.
 *
 * Tant que le patient n'a pas répondu, ses signalements sont gardés dans sa session
 * (comme un panier) : ils ne sont écrits en base qu'avec sa réponse.
 */
class AvisRepas extends Model
{
    public const MOTIF_N_AIME_PAS = 'n_aime_pas';
    public const MOTIF_ALLERGIE = 'allergie_intolerance';
    public const MOTIF_DIFFICILE = 'difficile_a_preparer';
    public const MOTIF_TROP_COPIEUX = 'trop_copieux';
    public const MOTIF_AUTRE = 'autre';

    public const MOTIFS = [
        self::MOTIF_N_AIME_PAS => 'Je n\'aime pas ce plat',
        self::MOTIF_ALLERGIE => 'Allergie ou intolérance',
        self::MOTIF_DIFFICILE => 'Difficile à préparer',
        self::MOTIF_TROP_COPIEUX => 'Trop copieux',
        self::MOTIF_AUTRE => 'Autre raison',
    ];

    /** Libellés courts (badges, info-bulles de la grille). */
    public const MOTIFS_COURTS = [
        self::MOTIF_N_AIME_PAS => 'n\'aime pas',
        self::MOTIF_ALLERGIE => 'allergie ou intolérance',
        self::MOTIF_DIFFICILE => 'difficile à préparer',
        self::MOTIF_TROP_COPIEUX => 'trop copieux',
        self::MOTIF_AUTRE => 'autre raison',
    ];

    public const PRECISION_MAX = 255;

    private const SQL_SELECTION = 'SELECT av.id, av.retour_id, av.repas_programme_id, av.recette_id, av.recette_nom,
            av.date_repas, av.type_repas, av.motif, av.precision_motif
        FROM avis_repas av';

    private ?int $id = null;
    private ?int $retourId = null;
    private ?int $repasProgrammeId;
    private ?int $recetteId;
    private string $recetteNom;
    private string $dateRepas;
    private string $typeRepas;
    private string $motif;
    private ?string $precision;

    private function __construct()
    {
    }

    /**
     * Crée un avis (non enregistré) sur un repas planifié, avec l'instantané du repas.
     * Le motif est vérifié ; la précision est obligatoire pour « Autre raison ».
     *
     * @throws \DomainException si le motif ou la précision est invalide
     */
    public static function depuisRepas(RepasProgramme $repas, string $motif, ?string $precision): AvisRepas
    {
        $precision = trim((string) $precision);
        $erreur = self::erreurMotif($motif, $precision);
        if ($erreur !== null) {
            throw new \DomainException($erreur);
        }
        $avis = new AvisRepas();
        $avis->repasProgrammeId = $repas->getId();
        $avis->recetteId = $repas->getRecette()->getId();
        $avis->recetteNom = $repas->getRecette()->getNom();
        $avis->dateRepas = $repas->getDateRepas();
        $avis->typeRepas = $repas->getTypeRepas();
        $avis->motif = $motif;
        $avis->precision = $precision === '' ? null : $precision;
        return $avis;
    }

    /**
     * Message d'erreur en français pour un motif et une précision (null = correct).
     * Séparé pour que le contrôleur puisse valider le signalement avant de le garder en session.
     */
    public static function erreurMotif(string $motif, string $precision): ?string
    {
        if (!isset(self::MOTIFS[$motif])) {
            return 'Choisissez une raison dans la liste.';
        }
        if ($motif === self::MOTIF_AUTRE && trim($precision) === '') {
            return 'Précisez la raison (champ obligatoire pour « Autre raison »).';
        }
        if (mb_strlen(trim($precision)) > self::PRECISION_MAX) {
            return 'La précision ne doit pas dépasser ' . self::PRECISION_MAX . ' caractères.';
        }
        return null;
    }

    /** Enregistre l'avis dans une réponse (appelée par RetourProgramme::enregistrer(), dans sa transaction). */
    public function enregistrer(int $retourId): void
    {
        self::executer(
            'INSERT INTO avis_repas (retour_id, repas_programme_id, recette_id, recette_nom, date_repas, type_repas, motif, precision_motif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$retourId, $this->repasProgrammeId, $this->recetteId, $this->recetteNom, $this->dateRepas, $this->typeRepas, $this->motif, $this->precision]
        );
        $this->id = (int) self::db()->lastInsertId();
        $this->retourId = $retourId;
    }

    /**
     * Avis de plusieurs réponses, rangés par réponse (une seule requête).
     * @param int[] $retourIds
     * @return array<int, AvisRepas[]> identifiant de la réponse => avis (par date puis type de repas)
     */
    public static function pourRetours(array $retourIds): array
    {
        if ($retourIds === []) {
            return [];
        }
        $marqueurs = implode(', ', array_fill(0, count($retourIds), '?'));
        $lignes = self::lireTout(
            self::SQL_SELECTION . " WHERE av.retour_id IN ($marqueurs)
             ORDER BY av.date_repas, FIELD(av.type_repas, 'petit_dejeuner', 'dejeuner', 'collation', 'diner'), av.id",
            array_map('intval', $retourIds)
        );
        $resultat = [];
        foreach ($lignes as $l) {
            $resultat[(int) $l['retour_id']][] = self::depuisLigne($l);
        }
        return $resultat;
    }

    /**
     * « Plats refusés par le patient » (dossier) : tous ses avis, du plus récent au plus ancien,
     * avec la date de sa réponse. Les avis survivent à la suppression d'un brouillon (RG11).
     *
     * @return array<int, array{avis: AvisRepas, date_retour: string, programme_titre: ?string, decision: string}>
     */
    public static function pourPatient(int $patientId): array
    {
        $lignes = self::lireTout(
            'SELECT av.id, av.retour_id, av.repas_programme_id, av.recette_id, av.recette_nom, av.date_repas, av.type_repas,
                    av.motif, av.precision_motif, r.date_retour, r.decision, pr.titre AS programme_titre
             FROM avis_repas av
             JOIN retour_programme r ON r.id = av.retour_id
             LEFT JOIN programme pr ON pr.id = r.programme_id
             WHERE r.patient_id = ?
             ORDER BY r.date_retour DESC, av.date_repas, av.id',
            [$patientId]
        );
        return array_map(fn (array $l) => [
            'avis' => self::depuisLigne($l),
            'date_retour' => $l['date_retour'],
            'programme_titre' => $l['programme_titre'],
            'decision' => $l['decision'],
        ], $lignes);
    }

    /**
     * Recettes que le patient a déjà signalées, pour le badge « Déjà refusé par le patient : … »
     * de l'éditeur et de « Ajouter au programme… ».
     *
     * @param int[] $patientIds
     * @return array<int, array<int, string>> patient => (recette => « trop copieux, n'aime pas »)
     */
    public static function recettesRefuseesPar(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }
        $marqueurs = implode(', ', array_fill(0, count($patientIds), '?'));
        $lignes = self::lireTout(
            "SELECT DISTINCT r.patient_id, av.recette_id, av.motif
             FROM avis_repas av JOIN retour_programme r ON r.id = av.retour_id
             WHERE r.patient_id IN ($marqueurs) AND av.recette_id IS NOT NULL
             ORDER BY r.patient_id, av.recette_id, av.motif",
            array_map('intval', $patientIds)
        );
        $motifs = [];
        foreach ($lignes as $l) {
            $motifs[(int) $l['patient_id']][(int) $l['recette_id']][] = self::MOTIFS_COURTS[$l['motif']];
        }
        $resultat = [];
        foreach ($motifs as $patientId => $recettes) {
            foreach ($recettes as $recetteId => $liste) {
                $resultat[$patientId][$recetteId] = implode(', ', $liste);
            }
        }
        return $resultat;
    }

    private static function depuisLigne(array $l): AvisRepas
    {
        $a = new AvisRepas();
        $a->id = (int) $l['id'];
        $a->retourId = (int) $l['retour_id'];
        $a->repasProgrammeId = $l['repas_programme_id'] === null ? null : (int) $l['repas_programme_id'];
        $a->recetteId = $l['recette_id'] === null ? null : (int) $l['recette_id'];
        $a->recetteNom = $l['recette_nom'];
        $a->dateRepas = $l['date_repas'];
        $a->typeRepas = $l['type_repas'];
        $a->motif = $l['motif'];
        $a->precision = $l['precision_motif'];
        return $a;
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRetourId(): ?int
    {
        return $this->retourId;
    }

    /** Repas signalé ; null si le nutritionniste l'a retiré depuis. */
    public function getRepasProgrammeId(): ?int
    {
        return $this->repasProgrammeId;
    }

    public function estRepasRetire(): bool
    {
        return $this->repasProgrammeId === null;
    }

    public function getRecetteId(): ?int
    {
        return $this->recetteId;
    }

    public function getRecetteNom(): string
    {
        return $this->recetteNom;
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
        return RepasProgramme::TYPES[$this->typeRepas];
    }

    public function getMotif(): string
    {
        return $this->motif;
    }

    public function getLibelleMotif(): string
    {
        return self::MOTIFS[$this->motif];
    }

    public function getPrecision(): ?string
    {
        return $this->precision;
    }

    /** « Trop copieux » ou « Autre raison : je jeûne le lundi » (info-bulles, listes). */
    public function getTexteMotif(): string
    {
        return $this->getLibelleMotif() . ($this->precision !== null ? ' : ' . $this->precision : '');
    }
}
