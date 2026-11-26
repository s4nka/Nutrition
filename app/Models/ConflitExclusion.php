<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Conflit entre une recette et une exclusion d'un patient (phase 8D, non persistant) :
 * « la recette R contient l'aliment A, exclu par le patient P (allergie aux arachides) ».
 * Produit par PatientExclusion::conflitsPourRecettes() ; sert aux avertissements (RG27).
 */
class ConflitExclusion
{
    public function __construct(
        private int $patientId,
        private string $patientPrenom,
        private int $recetteId,
        private int $alimentId,
        private string $alimentNom,
        private string $exclusionNom,
        private bool $parFamille,
        private string $niveau,
        private ?string $precision
    ) {
    }

    /**
     * Texte pour l'équipe : « Contient : Beurre de cacahuète (Arachides) — allergie de Lina ».
     * Pour un aliment exclu seul, le nom n'est pas répété.
     */
    public function getTexte(): string
    {
        $element = $this->parFamille ? $this->alimentNom . ' (' . $this->exclusionNom . ')' : $this->alimentNom;
        return 'Contient : ' . $element . ' — ' . mb_strtolower($this->getLibelleNiveau()) . ' de ' . $this->patientPrenom
            . ($this->precision !== null ? ' (' . $this->precision . ')' : '');
    }

    /** Texte pour le patient : « Ce plat contient « Lait » : parlez-en à votre nutritionniste. » */
    public function getTextePatient(): string
    {
        return 'Ce plat contient « ' . $this->exclusionNom . ' »'
            . ($this->parFamille ? ' (' . $this->alimentNom . ')' : '')
            . ' : parlez-en à votre nutritionniste.';
    }

    /** Données pour les réponses JSON (le JavaScript affiche ces textes avec textContent). */
    public function versTableau(): array
    {
        return [
            'aliment' => $this->alimentNom,
            'exclusion' => $this->exclusionNom,
            'niveau' => $this->niveau,
            'texte' => $this->getTexte(),
        ];
    }

    /**
     * Niveau le plus grave d'une liste de conflits (allergie > intolérance > aversion), ou null.
     * @param ConflitExclusion[] $conflits
     */
    public static function niveauLePlusGrave(array $conflits): ?string
    {
        foreach (array_keys(PatientExclusion::NIVEAUX) as $niveau) {
            foreach ($conflits as $conflit) {
                if ($conflit->niveau === $niveau) {
                    return $niveau;
                }
            }
        }
        return null;
    }

    /** @param ConflitExclusion[] $conflits */
    public static function contientAllergie(array $conflits): bool
    {
        return self::niveauLePlusGrave($conflits) === PatientExclusion::NIVEAU_ALLERGIE;
    }

    /** @param ConflitExclusion[] $conflits @return array[] */
    public static function listeVersTableau(array $conflits): array
    {
        return array_map(fn (ConflitExclusion $c) => $c->versTableau(), $conflits);
    }

    public function estAllergie(): bool
    {
        return $this->niveau === PatientExclusion::NIVEAU_ALLERGIE;
    }

    public function getLibelleNiveau(): string
    {
        return PatientExclusion::NIVEAUX[$this->niveau] ?? $this->niveau;
    }

    public function getPatientId(): int
    {
        return $this->patientId;
    }

    public function getRecetteId(): int
    {
        return $this->recetteId;
    }

    public function getAlimentId(): int
    {
        return $this->alimentId;
    }

    public function getAlimentNom(): string
    {
        return $this->alimentNom;
    }

    public function getExclusionNom(): string
    {
        return $this->exclusionNom;
    }

    public function estParFamille(): bool
    {
        return $this->parFamille;
    }

    public function getNiveau(): string
    {
        return $this->niveau;
    }

    public function getPrecision(): ?string
    {
        return $this->precision;
    }
}
