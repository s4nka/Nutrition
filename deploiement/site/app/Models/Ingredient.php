<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Ingrédient d'une recette : un aliment et sa quantité (classe d'association
 * Recette–Aliment). La quantité est en g ou en ml, l'unité de référence de
 * l'aliment (RG01), en poids cru de partie comestible.
 *
 * Les ingrédients sont lus et écrits par la classe Recette (avec la recette,
 * dans une même transaction) : cette classe ne contient donc pas de SQL.
 */
class Ingredient
{
    private ?int $id;
    private Aliment $aliment;
    private float $quantite;
    private int $ordre;

    public function __construct(Aliment $aliment, float $quantite, int $ordre = 0, ?int $id = null)
    {
        $this->aliment = $aliment;
        $this->quantite = $quantite;
        $this->ordre = $ordre;
        $this->id = $id;
    }

    /**
     * Apports de cet ingrédient : valeur pour 100 × quantité / 100, pour chaque nutriment
     * (les valeurs inconnues sont signalées).
     */
    public function calculerApports(): ApportsNutritionnels
    {
        return ApportsNutritionnels::depuisAliment($this->aliment, $this->quantite);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAliment(): Aliment
    {
        return $this->aliment;
    }

    public function getQuantite(): float
    {
        return $this->quantite;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }
}
