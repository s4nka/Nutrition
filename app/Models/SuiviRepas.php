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
 * - RG13 : le taux d'adhésion est calculé à partir de ces suivis (Programme::calculerTauxAdhesion()) ;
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

    /** Colonnes du suivi à ajouter à une requête « … FROM repas_programme rp LEFT JOIN suivi_repas s … ». */
    public const SQL_COLONNES = 's.id AS suivi_id, s.statut AS suivi_statut, s.commentaire AS suivi_commentaire, s.date_saisie AS suivi_date_saisie';

    private ?int $id;
    private int $repasProgrammeId;
    private string $statut;
    private ?string $commentaire;
    private ?string $dateSaisie;

    /**
     * @throws \DomainException si le statut est inconnu
     */
    public function __construct(int $repasProgrammeId, string $statut, ?string $commentaire = null, ?string $dateSaisie = null, ?int $id = null)
    {
        $this->repasProgrammeId = $repasProgrammeId;
        $this->setStatut($statut);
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

    /** Suivi existant du repas, ou un nouveau suivi (non enregistré) avec le statut donné. */
    public static function pour(RepasProgramme $repas, string $statut): SuiviRepas
    {
        return $repas->getSuivi() ?? new SuiviRepas((int) $repas->getId(), $statut);
    }

    /**
     * Date du dernier suivi saisi par chacun des patients (colonne « Dernier suivi »
     * de la liste des patients), en une seule requête.
     *
     * @param int[] $patientIds
     * @return array<int, string> identifiant du patient => date et heure du dernier suivi
     */
    public static function derniersParPatient(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }
        $marqueurs = implode(', ', array_fill(0, count($patientIds), '?'));
        $lignes = self::lireTout(
            "SELECT pr.patient_id, MAX(s.date_saisie) AS dernier
             FROM suivi_repas s
             JOIN repas_programme rp ON rp.id = s.repas_programme_id
             JOIN programme pr ON pr.id = rp.programme_id
             WHERE pr.patient_id IN ($marqueurs)
             GROUP BY pr.patient_id",
            array_map('intval', $patientIds)
        );
        return array_column($lignes, 'dernier', 'patient_id');
    }

    // ------------------------------------------------------------------
    // Écriture
    // ------------------------------------------------------------------

    /**
     * Enregistre le suivi du repas : insertion la première fois, mise à jour ensuite
     * (une seule ligne par repas grâce à la clé unique repas_programme_id).
     *
     * RG12 : refusé pour un repas futur ou pour un programme qui n'est pas actif.
     *
     * @throws \DomainException avec un message en français si le repas n'est pas saisissable
     */
    public function enregistrer(RepasProgramme $repas, Programme $programme): void
    {
        $raison = $repas->raisonNonSaisissable($programme);
        if ($raison !== null) {
            throw new \DomainException($raison);
        }
        if ($repas->getId() !== $this->repasProgrammeId) {
            throw new \LogicException('Ce suivi ne correspond pas à ce repas.');
        }
        // Le statut et le commentaire sont donnés deux fois : pour l'insertion, puis pour la mise à jour
        // en cas de doublon. Cette écriture fonctionne avec MySQL et avec MariaDB (hébergement).
        self::executer(
            'INSERT INTO suivi_repas (repas_programme_id, statut, commentaire) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE statut = ?, commentaire = ?, date_saisie = CURRENT_TIMESTAMP',
            [$this->repasProgrammeId, $this->statut, $this->commentaire, $this->statut, $this->commentaire]
        );
        $ligne = self::lireUne('SELECT id, date_saisie FROM suivi_repas WHERE repas_programme_id = ?', [$this->repasProgrammeId]);
        $this->id = (int) $ligne['id'];
        $this->dateSaisie = $ligne['date_saisie'];
    }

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

    /** @throws \DomainException si le statut n'est pas realise, partiel ou non_realise */
    public function setStatut(string $statut): void
    {
        if (!isset(self::STATUTS[$statut])) {
            throw new \DomainException('Choisissez « Réalisé », « Partiellement » ou « Non réalisé ».');
        }
        $this->statut = $statut;
    }

    /**
     * Repas mangé, en tout ou en partie (« Réalisé » ou « Partiellement ») : c'est ce qui compte
     * pour une journée complète (phase 8E). « Non réalisé » est renseigné, mais pas « fait ».
     */
    public function estFait(): bool
    {
        return $this->statut === self::STATUT_REALISE || $this->statut === self::STATUT_PARTIEL;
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

    /**
     * Commentaire facultatif du patient (« portion trop grande »…) ; vide = aucun.
     * @throws \DomainException si le commentaire est trop long
     */
    public function setCommentaire(?string $commentaire): void
    {
        $commentaire = trim((string) $commentaire);
        if (mb_strlen($commentaire) > self::COMMENTAIRE_LONGUEUR_MAX) {
            throw new \DomainException('Le commentaire ne doit pas dépasser ' . self::COMMENTAIRE_LONGUEUR_MAX . ' caractères.');
        }
        $this->commentaire = $commentaire === '' ? null : $commentaire;
    }

    public function getDateSaisie(): ?string
    {
        return $this->dateSaisie;
    }
}
