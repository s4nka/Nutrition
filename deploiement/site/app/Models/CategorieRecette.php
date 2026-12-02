<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Catégorie de recette (Soupe, Plat principal, Pain / galette…).
 * Purement descriptive : elle ne limite pas le type de repas dans lequel
 * la recette peut être planifiée (cahier des charges §3.3).
 */
class CategorieRecette extends Model
{
    private int $id;
    private string $nom;

    /**
     * Toutes les catégories, dans l'ordre de création (ordre logique d'un repas).
     * @return CategorieRecette[]
     */
    public static function trouverToutes(): array
    {
        return array_map(fn (array $l) => self::depuisLigne($l), self::lireTout('SELECT id, nom FROM categorie_recette ORDER BY id'));
    }

    public static function trouverParId(int $id): ?CategorieRecette
    {
        $ligne = self::lireUne('SELECT id, nom FROM categorie_recette WHERE id = ?', [$id]);
        return $ligne === null ? null : self::depuisLigne($ligne);
    }

    /** Catégorie par son nom exact (utilisé par le script des recettes algériennes). */
    public static function trouverParNom(string $nom): ?CategorieRecette
    {
        $ligne = self::lireUne('SELECT id, nom FROM categorie_recette WHERE nom = ?', [$nom]);
        return $ligne === null ? null : self::depuisLigne($ligne);
    }

    private static function depuisLigne(array $ligne): CategorieRecette
    {
        $c = new CategorieRecette();
        $c->id = (int) $ligne['id'];
        $c->nom = $ligne['nom'];
        return $c;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }
}
