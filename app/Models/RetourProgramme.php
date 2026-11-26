<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Réponse du patient à une proposition de programme (phase 8C, table retour_programme).
 *
 * Chaque proposition est un « tour » (programme.numero_tour). Le patient y répond une fois :
 * - « accepté » : le programme devient actif (Programme::accepter()) ;
 * - « modifications demandées » : le programme passe « à revoir » (Programme::demanderModifications()),
 *   avec un commentaire général et/ou des plats signalés (AvisRepas).
 *
 * Le retour appartient au patient (patient_id) : il est conservé même si le programme,
 * jamais accepté, est supprimé ensuite (programme_id passe alors à NULL).
 */
class RetourProgramme extends Model
{
    public const DECISION_ACCEPTE = 'accepte';
    public const DECISION_MODIFICATIONS = 'modifications_demandees';

    public const DECISIONS = [
        self::DECISION_ACCEPTE => 'Programme accepté',
        self::DECISION_MODIFICATIONS => 'Modifications demandées',
    ];

    private int $id;
    private int $patientId;
    private ?int $programmeId;
    private int $numeroTour;
    private string $decision;
    private ?string $commentaire;
    private string $dateRetour;
    /** @var AvisRepas[] */
    private array $avis = [];

    private function __construct()
    {
    }

    /**
     * Enregistre la réponse du patient et ses plats signalés. Appelée uniquement par
     * Programme::accepter() et Programme::demanderModifications(), dans LEUR transaction :
     * le changement de statut et la réponse sont écrits ensemble, ou pas du tout.
     *
     * @param AvisRepas[] $avis
     */
    public static function enregistrer(Programme $programme, string $decision, ?string $commentaire, array $avis): RetourProgramme
    {
        if (!isset(self::DECISIONS[$decision])) {
            throw new \DomainException('Réponse inconnue.');
        }
        self::executer(
            'INSERT INTO retour_programme (patient_id, programme_id, numero_tour, decision, commentaire) VALUES (?, ?, ?, ?, ?)',
            [$programme->getPatientId(), $programme->getId(), $programme->getNumeroTour(), $decision, $commentaire]
        );
        $id = (int) self::db()->lastInsertId();
        foreach ($avis as $unAvis) {
            $unAvis->enregistrer($id);
        }
        return self::pourProgramme($programme->getId())[$programme->getNumeroTour()];
    }

    /**
     * Réponses du patient à un programme, du premier au dernier tour, avec leurs avis (2 requêtes).
     * @return array<int, RetourProgramme> numéro du tour => réponse
     */
    public static function pourProgramme(int $programmeId): array
    {
        $lignes = self::lireTout(
            'SELECT id, patient_id, programme_id, numero_tour, decision, commentaire, date_retour
             FROM retour_programme WHERE programme_id = ? ORDER BY numero_tour',
            [$programmeId]
        );
        $avis = AvisRepas::pourRetours(array_map(fn (array $l) => (int) $l['id'], $lignes));
        $retours = [];
        foreach ($lignes as $l) {
            $r = new RetourProgramme();
            $r->id = (int) $l['id'];
            $r->patientId = (int) $l['patient_id'];
            $r->programmeId = $l['programme_id'] === null ? null : (int) $l['programme_id'];
            $r->numeroTour = (int) $l['numero_tour'];
            $r->decision = $l['decision'];
            $r->commentaire = $l['commentaire'];
            $r->dateRetour = $l['date_retour'];
            $r->avis = $avis[$r->id] ?? [];
            $retours[$r->numeroTour] = $r;
        }
        return $retours;
    }

    /**
     * Avis de cette réponse rangés par repas encore présent dans la grille
     * (mise en évidence des plats signalés dans l'éditeur, statut « à revoir »).
     * @return array<int, AvisRepas> identifiant du repas planifié => avis
     */
    public function getAvisParRepas(): array
    {
        $resultat = [];
        foreach ($this->avis as $a) {
            if ($a->getRepasProgrammeId() !== null) {
                $resultat[$a->getRepasProgrammeId()] = $a;
            }
        }
        return $resultat;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getPatientId(): int
    {
        return $this->patientId;
    }

    public function getProgrammeId(): ?int
    {
        return $this->programmeId;
    }

    public function getNumeroTour(): int
    {
        return $this->numeroTour;
    }

    public function getDecision(): string
    {
        return $this->decision;
    }

    public function getLibelleDecision(): string
    {
        return self::DECISIONS[$this->decision];
    }

    public function estAcceptation(): bool
    {
        return $this->decision === self::DECISION_ACCEPTE;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function getDateRetour(): string
    {
        return $this->dateRetour;
    }

    /** @return AvisRepas[] */
    public function getAvis(): array
    {
        return $this->avis;
    }
}
