<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Apports nutritionnels (objet-valeur) : une quantité de chaque nutriment
 * (code => valeur) et, pour chaque nutriment, la liste des ingrédients dont
 * la valeur était inconnue.
 *
 * Il sert à TOUS les calculs : un ingrédient, une recette, une portion, un
 * repas planifié, une journée (cahier des charges §5). Aucun calcul
 * nutritionnel n'est écrit ailleurs.
 *
 * Règle des valeurs inconnues (§5) : une valeur inconnue (null) compte pour 0
 * dans une somme, et le résultat est marqué « estimation incomplète » avec le
 * nom de l'ingrédient concerné. Le suivi est fait nutriment par nutriment :
 * une vitamine D inconnue ne rend pas l'énergie incomplète.
 * Si AUCUNE valeur n'est connue pour un nutriment, le résultat reste null
 * (affiché « — ») plutôt qu'un 0 trompeur.
 *
 * Objet IMMUABLE : ajouter(), multiplier() et diviser() ne modifient jamais
 * l'objet, ils en renvoient un nouveau. Ainsi, calculer les apports d'une
 * portion à partir du total ne peut pas abîmer le total par erreur (le même
 * objet peut être réutilisé sans risque, comme un nombre).
 */
final class ApportsNutritionnels
{
    /** @var array<string, float|null> code du nutriment => valeur (null = inconnue) */
    private array $valeurs;

    /** @var array<string, string[]> code du nutriment => noms des ingrédients dont la valeur est inconnue */
    private array $incomplets;

    /**
     * @param array<string, float|null> $valeurs
     * @param array<string, string[]>   $incomplets
     */
    private function __construct(array $valeurs, array $incomplets)
    {
        $this->valeurs = $valeurs;
        $this->incomplets = $incomplets;
    }

    /** Apports vides : point de départ d'une somme. */
    public static function vide(): self
    {
        return new self([], []);
    }

    /**
     * Apports d'une quantité d'aliment : valeur pour 100 × quantité / 100.
     * La quantité est exprimée dans l'unité de référence de l'aliment (g ou ml, RG01).
     * Une valeur inconnue reste inconnue et le nom de l'aliment est noté.
     */
    public static function depuisAliment(Aliment $aliment, float $quantite): self
    {
        if ($quantite < 0) {
            throw new \InvalidArgumentException('Une quantité ne peut pas être négative.');
        }
        $valeurs = [];
        $incomplets = [];
        foreach ($aliment->getValeurs() as $code => $valeurPour100) {
            if ($valeurPour100 === null) {
                $valeurs[$code] = null;
                $incomplets[$code] = [$aliment->getNom()];
            } else {
                $valeurs[$code] = $valeurPour100 * $quantite / 100;
            }
        }
        return new self($valeurs, $incomplets);
    }

    /**
     * Somme de deux apports, nutriment par nutriment.
     * null + x = x (l'inconnu compte pour 0), null + null = null ;
     * les listes d'ingrédients incomplets sont réunies (sans doublon).
     */
    public function ajouter(ApportsNutritionnels $autre): self
    {
        $valeurs = $this->valeurs;
        foreach ($autre->valeurs as $code => $valeur) {
            $actuelle = $valeurs[$code] ?? null;
            if ($actuelle === null && $valeur === null) {
                $valeurs[$code] = null;
            } else {
                $valeurs[$code] = ($actuelle ?? 0.0) + ($valeur ?? 0.0);
            }
        }
        $incomplets = $this->incomplets;
        foreach ($autre->incomplets as $code => $noms) {
            $incomplets[$code] = array_values(array_unique(array_merge($incomplets[$code] ?? [], $noms)));
        }
        return new self($valeurs, $incomplets);
    }

    /** Multiplie toutes les valeurs (ex. apports d'une portion × portions prévues pour le patient). */
    public function multiplier(float $facteur): self
    {
        if ($facteur < 0) {
            throw new \InvalidArgumentException('Le facteur de multiplication ne peut pas être négatif.');
        }
        $valeurs = array_map(fn (?float $v) => $v === null ? null : $v * $facteur, $this->valeurs);
        return new self($valeurs, $this->incomplets);
    }

    /**
     * Divise toutes les valeurs (ex. total de la recette ÷ nombre de portions).
     * @throws \InvalidArgumentException si le diviseur est nul ou négatif
     */
    public function diviser(float $diviseur): self
    {
        if ($diviseur <= 0) {
            throw new \InvalidArgumentException('Division impossible : le diviseur doit être strictement positif.');
        }
        $valeurs = array_map(fn (?float $v) => $v === null ? null : $v / $diviseur, $this->valeurs);
        return new self($valeurs, $this->incomplets);
    }

    /** Valeur d'un nutriment (null si inconnue, ou si le nutriment n'a jamais été rencontré). */
    public function get(string $code): ?float
    {
        return $this->valeurs[$code] ?? null;
    }

    /**
     * L'estimation est-elle complète ?
     * @param string|null $code un nutriment précis, ou null pour « tous les nutriments »
     */
    public function estComplet(?string $code = null): bool
    {
        return $this->getIngredientsIncomplets($code) === [];
    }

    /**
     * Noms des ingrédients dont la valeur est inconnue.
     * @param string|null $code un nutriment précis, ou null pour tous les nutriments réunis
     * @return string[]
     */
    public function getIngredientsIncomplets(?string $code = null): array
    {
        if ($code !== null) {
            return $this->incomplets[$code] ?? [];
        }
        $tous = [];
        foreach ($this->incomplets as $noms) {
            $tous = array_merge($tous, $noms);
        }
        return array_values(array_unique($tous));
    }

    /**
     * Nutriments incomplets et ingrédients concernés, pour l'affichage.
     * @param string[]|null $codes limiter à ces nutriments, dans cet ordre (ex. les principaux, dans l'ordre d'affichage)
     * @return array<string, string[]> code => noms des ingrédients
     */
    public function getIncompletsParNutriment(?array $codes = null): array
    {
        $resultat = [];
        foreach ($codes ?? array_keys($this->incomplets) as $code) {
            if (($this->incomplets[$code] ?? []) !== []) {
                $resultat[$code] = $this->incomplets[$code];
            }
        }
        return $resultat;
    }

    /** @return array<string, float|null> */
    public function getValeurs(): array
    {
        return $this->valeurs;
    }
}
