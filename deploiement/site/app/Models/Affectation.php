<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Une ligne de l'historique « qui suit ce patient ? » (table affectation).
 *
 * Une affectation est écrite :
 * - à la création du patient (ancien nutritionniste = null) ;
 * - à CHAQUE réaffectation, qu'elle vienne d'une demande du patient ou d'une
 *   décision directe du chef, dans la même transaction que la modification de
 *   patient.nutritionniste_id (Patient::reaffecter()).
 *
 * RG18 : la note interne et le lien vers la demande ne sont montrés qu'au chef ;
 * le nutritionniste voit seulement la date, « ancien → nouveau » et l'auteur.
 */
class Affectation extends Model
{
    public const NOTE_LONGUEUR_MAX = 1000;

    /** Colonnes lues, avec les noms des nutritionnistes concernés. */
    private const SQL_SELECTION = "SELECT a.id, a.patient_id, a.ancien_nutritionniste_id, a.nouveau_nutritionniste_id,
            a.date_affectation, a.effectuee_par, a.demande_id, a.note,
            CONCAT(ua.prenom, ' ', ua.nom) AS ancien_nom,
            CONCAT(un.prenom, ' ', un.nom) AS nouveau_nom,
            CONCAT(ue.prenom, ' ', ue.nom) AS effectuee_par_nom
        FROM affectation a
        LEFT JOIN utilisateur ua ON ua.id = a.ancien_nutritionniste_id
        JOIN utilisateur un ON un.id = a.nouveau_nutritionniste_id
        JOIN utilisateur ue ON ue.id = a.effectuee_par";

    private int $id;
    private int $patientId;
    private ?int $ancienNutritionnisteId;
    private ?string $ancienNom;
    private int $nouveauNutritionnisteId;
    private string $nouveauNom;
    private string $dateAffectation;
    private int $effectueeParId;
    private string $effectueeParNom;
    private ?int $demandeId;
    private ?string $note;

    /** Construit l'objet à partir d'une ligne de SQL_SELECTION. */
    private function __construct(array $ligne)
    {
        $this->id = (int) $ligne['id'];
        $this->patientId = (int) $ligne['patient_id'];
        $this->ancienNutritionnisteId = $ligne['ancien_nutritionniste_id'] === null ? null : (int) $ligne['ancien_nutritionniste_id'];
        $this->ancienNom = $ligne['ancien_nom'];
        $this->nouveauNutritionnisteId = (int) $ligne['nouveau_nutritionniste_id'];
        $this->nouveauNom = $ligne['nouveau_nom'];
        $this->dateAffectation = $ligne['date_affectation'];
        $this->effectueeParId = (int) $ligne['effectuee_par'];
        $this->effectueeParNom = $ligne['effectuee_par_nom'];
        $this->demandeId = $ligne['demande_id'] === null ? null : (int) $ligne['demande_id'];
        $this->note = $ligne['note'];
    }

    /**
     * Enregistre une affectation. Appelée uniquement par Patient::creer() et
     * Patient::reaffecter(), à l'intérieur de leur transaction.
     *
     * @param int|null    $ancienId  nutritionniste précédent (null à la création du patient)
     * @param int         $auteurId  qui a fait le changement (le créateur du dossier, ou le chef)
     * @param int|null    $demandeId demande du patient à l'origine du changement (null = décision directe)
     * @param string|null $note      note interne du chef (vide = aucune)
     * @throws \DomainException si la note est trop longue
     */
    public static function enregistrer(int $patientId, ?int $ancienId, int $nouveauId, int $auteurId, ?int $demandeId = null, ?string $note = null): Affectation
    {
        $note = trim((string) $note);
        if (mb_strlen($note) > self::NOTE_LONGUEUR_MAX) {
            throw new \DomainException('La note interne ne doit pas dépasser ' . self::NOTE_LONGUEUR_MAX . ' caractères.');
        }
        self::executer(
            'INSERT INTO affectation (patient_id, ancien_nutritionniste_id, nouveau_nutritionniste_id, effectuee_par, demande_id, note)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$patientId, $ancienId, $nouveauId, $auteurId, $demandeId, $note === '' ? null : $note]
        );
        return self::trouverParId((int) self::db()->lastInsertId());
    }

    public static function trouverParId(int $id): ?Affectation
    {
        $ligne = self::lireUne(self::SQL_SELECTION . ' WHERE a.id = ?', [$id]);
        return $ligne === null ? null : new Affectation($ligne);
    }

    /**
     * Historique des nutritionnistes d'un patient, du plus ancien au plus récent.
     * @return Affectation[]
     */
    public static function pourPatient(int $patientId): array
    {
        $lignes = self::lireTout(self::SQL_SELECTION . ' WHERE a.patient_id = ? ORDER BY a.date_affectation, a.id', [$patientId]);
        return array_map(fn (array $l) => new Affectation($l), $lignes);
    }

    /** L'affectation enregistrée lors du traitement d'une demande (au plus une), ou null. */
    public static function pourDemande(int $demandeId): ?Affectation
    {
        $ligne = self::lireUne(self::SQL_SELECTION . ' WHERE a.demande_id = ?', [$demandeId]);
        return $ligne === null ? null : new Affectation($ligne);
    }

    /** Première affectation (création du dossier) : il n'y avait pas de nutritionniste avant. */
    public function estPremiereAffectation(): bool
    {
        return $this->ancienNutritionnisteId === null;
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getId(): int
    {
        return $this->id;
    }

    public function getPatientId(): int
    {
        return $this->patientId;
    }

    public function getAncienNutritionnisteId(): ?int
    {
        return $this->ancienNutritionnisteId;
    }

    public function getAncienNom(): ?string
    {
        return $this->ancienNom;
    }

    public function getNouveauNutritionnisteId(): int
    {
        return $this->nouveauNutritionnisteId;
    }

    public function getNouveauNom(): string
    {
        return $this->nouveauNom;
    }

    public function getDateAffectation(): string
    {
        return $this->dateAffectation;
    }

    public function getEffectueeParId(): int
    {
        return $this->effectueeParId;
    }

    public function getEffectueeParNom(): string
    {
        return $this->effectueeParNom;
    }

    /** Demande à l'origine du changement (à n'afficher qu'au chef, RG18). */
    public function getDemandeId(): ?int
    {
        return $this->demandeId;
    }

    /** Note interne du chef (à n'afficher qu'au chef, RG18). */
    public function getNote(): ?string
    {
        return $this->note;
    }
}
