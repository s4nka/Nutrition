<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Illustration d'un plat (phase 8F) : choisit l'un des dessins SVG originaux de
 * assets/img/plats/ d'après le nom de la recette, sinon d'après sa catégorie.
 *
 * Purement décoratif (aucune règle métier) : sert à la page d'accueil et aux cartes de l'application.
 */
final class IllustrationPlat
{
    /** Dessins disponibles : fichier => texte alternatif. */
    public const DESSINS = [
        'couscous' => 'Assiette de couscous',
        'chorba' => 'Bol de chorba',
        'rechta' => 'Assiette de rechta',
        'chakhchoukha' => 'Assiette de chakhchoukha',
        'msemen' => 'Msemen',
        'kesra' => 'Kesra',
        'tajine' => 'Tajine',
        'dattes-lben' => 'Lben et dattes',
        'salade' => 'Bol de salade',
        'poisson' => 'Poisson grillé',
        'fruits' => 'Fruits',
    ];

    /**
     * Mots du nom de la recette (en minuscules, sans accents) → dessin. Le premier qui correspond gagne :
     * l'ordre compte (« couscous » avant « poulet », « dattes » avant « lben »…).
     */
    private const MOTS = [
        'couscous' => 'couscous', 'berkoukes' => 'couscous', 'tlitli' => 'rechta', 'mesfouf' => 'couscous',
        'chorba' => 'chorba', 'harira' => 'chorba', 'lentilles' => 'chorba', 'loubia' => 'chorba', 'dobara' => 'chorba',
        'rechta' => 'rechta', 'chakhchoukha' => 'chakhchoukha',
        'msemen' => 'msemen', 'mhadjeb' => 'msemen', 'baghrir' => 'kesra', 'kesra' => 'kesra', 'garantita' => 'kesra',
        'dattes' => 'dattes-lben', 'lben' => 'dattes-lben', 'cafe' => 'kesra',
        'sardine' => 'poisson', 'thon' => 'poisson', 'poisson' => 'poisson',
        'salade' => 'salade', 'hmiss' => 'salade', 'crudites' => 'salade',
        'fruits' => 'fruits',
        'tajine' => 'tajine', 'chtitha' => 'tajine', 'mtewem' => 'tajine', 'dolma' => 'tajine',
    ];

    /** Catégorie de recette → dessin, quand aucun mot du nom ne correspond. */
    private const CATEGORIES = [
        'soupe' => 'chorba',
        'plat principal' => 'tajine',
        'entree / salade' => 'salade',
        'pain / galette' => 'kesra',
        'petit-dejeuner' => 'msemen',
        'collation' => 'fruits',
        'dessert' => 'fruits',
        'boisson' => 'dattes-lben',
    ];

    /** Nom du dessin (clé de DESSINS) pour une recette. */
    public static function pour(string $nomRecette, string $categorie = ''): string
    {
        $nom = self::simplifier($nomRecette);
        foreach (self::MOTS as $mot => $dessin) {
            if (str_contains($nom, $mot)) {
                return $dessin;
            }
        }
        return self::CATEGORIES[self::simplifier($categorie)] ?? 'tajine';
    }

    /** Chemin du fichier dans assets/ (à passer à asset()). */
    public static function fichier(string $dessin): string
    {
        return 'img/plats/' . (isset(self::DESSINS[$dessin]) ? $dessin : 'tajine') . '.svg';
    }

    /** Minuscules sans accents (comparaisons de mots). Table explicite : iconv n'est pas fiable sous Windows. */
    private static function simplifier(string $texte): string
    {
        return strtr(mb_strtolower(trim($texte)), [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);
    }
}
