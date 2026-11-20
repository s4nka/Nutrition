<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Format;

/**
 * Patient suivi par un nutritionniste.
 *
 * Hérite de Utilisateur (il se connecte à son espace) et ajoute ses
 * informations de santé (table « patient »). En phase 1, seule la
 * lecture est nécessaire (connexion du patient) ; la création et la
 * gestion des dossiers arrivent en phase 4.
 */
class Patient extends Utilisateur
{
    /** Valeurs possibles et libellés affichés. */
    public const SEXES = [
        'homme' => 'Homme',
        'femme' => 'Femme',
    ];

    public const NIVEAUX_ACTIVITE = [
        'sedentaire' => 'Sédentaire',
        'leger' => 'Légèrement actif',
        'modere' => 'Modérément actif',
        'tres_actif' => 'Très actif',
        'extreme' => 'Extrêmement actif',
    ];

    public const OBJECTIFS = [
        'perte_poids' => 'Perte de poids',
        'prise_masse' => 'Prise de masse',
        'maintien' => 'Maintien',
        'reequilibrage' => 'Rééquilibrage alimentaire',
        'autre' => 'Autre',
    ];

    protected ?int $nutritionnisteId = null;
    protected string $sexe = '';
    protected ?string $dateNaissance = null;
    protected ?string $telephone = null;
    protected ?float $tailleCm = null;
    protected ?float $poidsKg = null;
    protected ?string $niveauActivite = null;
    protected ?string $objectif = null;
    protected ?string $allergies = null;
    protected ?string $notes = null;

    public function getRole(): string
    {
        return self::ROLE_PATIENT;
    }

    public function getLibelleRole(): string
    {
        return 'Patient';
    }

    /** Ajoute les colonnes propres au patient. */
    protected function remplir(array $ligne): void
    {
        parent::remplir($ligne);
        $this->nutritionnisteId = isset($ligne['nutritionniste_id']) ? (int) $ligne['nutritionniste_id'] : null;
        $this->sexe = $ligne['sexe'] ?? '';
        $this->dateNaissance = $ligne['date_naissance'] ?? null;
        $this->telephone = $ligne['patient_telephone'] ?? null;
        $this->tailleCm = isset($ligne['taille_cm']) ? (float) $ligne['taille_cm'] : null;
        $this->poidsKg = isset($ligne['poids_kg']) ? (float) $ligne['poids_kg'] : null;
        $this->niveauActivite = $ligne['niveau_activite'] ?? null;
        $this->objectif = $ligne['objectif'] ?? null;
        $this->allergies = $ligne['allergies'] ?? null;
        $this->notes = $ligne['notes'] ?? null;
    }

    /** Âge en années révolues, calculé à partir de la date de naissance. */
    public function getAge(): ?int
    {
        return $this->dateNaissance === null ? null : Format::age($this->dateNaissance);
    }

    /** Nutritionniste qui suit ce patient. */
    public function getNutritionniste(): ?Nutritionniste
    {
        $nutritionniste = $this->nutritionnisteId === null ? null : Utilisateur::trouverParId($this->nutritionnisteId);
        return $nutritionniste instanceof Nutritionniste ? $nutritionniste : null;
    }

    public function getNutritionnisteId(): ?int
    {
        return $this->nutritionnisteId;
    }

    public function getSexe(): string
    {
        return $this->sexe;
    }

    public function getDateNaissance(): ?string
    {
        return $this->dateNaissance;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function getTailleCm(): ?float
    {
        return $this->tailleCm;
    }

    public function getPoidsKg(): ?float
    {
        return $this->poidsKg;
    }

    public function getNiveauActivite(): ?string
    {
        return $this->niveauActivite;
    }

    public function getObjectif(): ?string
    {
        return $this->objectif;
    }

    public function getAllergies(): ?string
    {
        return $this->allergies;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }
}
