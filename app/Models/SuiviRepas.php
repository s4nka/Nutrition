<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Suivi d'un repas planifié, indiqué par le patient (cahier des charges §3.7) :
 * Réalisé, Partiellement ou Non réalisé, avec un commentaire facultatif.
 *
 * Règles :
 * - un seul suivi par repas (clé unique repas_programme_id) : le patient peut le modifier ;
 * - RG12 : seulement pour un repas du jour ou passé, d'un programme actif
 *   (RepasProgramme::estSaisissable(), vérifiée par enregistrer()) ;
 * - RG17 : un repas qui a un suivi est verrouillé dans l'éditeur du nutritionniste
 *   (il ne peut plus être retiré ni modifié, voir RepasProgramme::estVerrouille()).
 */
class SuiviRepas extends Model
{
    public const STATUT_REALISE = 'realise';
    public const STATUT_PARTIEL = 'partiel';
    public const STATUT_NON_REALISE = 'non_realise';

    /** Libellés affichés (dans l'ordre des boutons de l'espace patient). */
    public const STATUTS = [
        self::STATUT_REALISE => 'Réalisé',
        self::STATUT_PARTIEL => 'Partiellement',
        self::STATUT_NON_REALISE => 'Non réalisé',
    ];

    /** Couleur Bootstrap associée à chaque statut (badges, boutons, calendrier). */
    public const COULEURS = [
        self::STATUT_REALISE => 'success',
        self::STATUT_PARTIEL => 'warning',
        self::STATUT_NON_REALISE => 'danger',
    ];

    /** Icône Bootstrap Icons associée à chaque statut. */
    public const ICONES = [
        self::STATUT_REALISE => 'check-circle-fill',
        self::STATUT_PARTIEL => 'circle-half',
        self::STATUT_NON_REALISE => 'x-circle-fill',
    ];

    public const COMMENTAIRE_LONGUEUR_MAX = 500;

    private ?int $id;
    private int $repasProgrammeId;
    private string $statut;
    private ?string $commentaire;
    private ?string $dateSaisie;

    public function __construct(int $repasProgrammeId, string $statut, ?string $commentaire = null, ?string $dateSaisie = null, ?int $id = null)
    {
        if (!isset(self::STATUTS[$statut])) {
            throw new \DomainException('Statut de suivi inconnu.');
        }
        $this->repasProgrammeId = $repasProgrammeId;
        $this->statut = $statut;
        $this->commentaire = $commentaire;
        $this->dateSaisie = $dateSaisie;
        $this->id = $id;
    }

    /**
     * Suivi construit à partir des colonnes « suivi_… » d'une requête qui fait
     * LEFT JOIN suivi_repas (RepasProgramme les charge ainsi en une seule requête).
     * Renvoie null si le repas n'a pas de suivi.
     */
    public static function depuisJointure(array $ligne): ?SuiviRepas
    {
        if (($ligne['suivi_id'] ?? null) === null) {
            return null;
        }
        return new SuiviRepas((int) $ligne['id'], $ligne['suivi_statut'], $ligne['suivi_commentaire'], $ligne['suivi_date_saisie'], (int) $ligne['suivi_id']);
    }

    /** Colonnes du suivi à ajouter à une requête « … FROM repas_programme rp LEFT JOIN suivi_repas s … ». */
    public const SQL_COLONNES = 's.id AS suivi_id, s.statut AS suivi_statut, s.commentaire AS suivi_commentaire, s.date_saisie AS suivi_date_saisie';

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRepasProgrammeId(): int
    {
        return $this->repasProgrammeId;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getLibelleStatut(): string
    {
        return self::STATUTS[$this->statut];
    }

    public function getCouleur(): string
    {
        return self::COULEURS[$this->statut];
    }

    public function getIcone(): string
    {
        return self::ICONES[$this->statut];
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function getDateSaisie(): ?string
    {
        return $this->dateSaisie;
    }
}
