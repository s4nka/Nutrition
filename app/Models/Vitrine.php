<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Données publiques de la page d'accueil (phase 8F), non persistante.
 *
 * Ne contient QUE des informations de la bibliothèque de recettes, partagée par la clinique :
 * nom, catégorie, origine et apports par portion. Jamais l'auteur, ni un patient, ni un programme.
 * Tous les calculs passent par Recette / ApportsNutritionnels (règles du §5 du cahier) :
 * le JavaScript de la page d'accueil ne fait que multiplier par le nombre de portions choisi.
 */
final class Vitrine
{
    /** Nutriments montrés sur la page d'accueil. */
    public const NUTRIMENTS = ['energie', 'proteines', 'glucides', 'lipides'];

    /** Plats proposés en premier dans la démonstration (puce + illustration). */
    public const PLATS_VEDETTES = ['Couscous', 'Chorba frik', 'Rechta', 'Chakhchoukha', 'Msemen'];

    /**
     * Résumé public de toutes les recettes de la bibliothèque, triées par nom.
     *
     * @return array<int, array{id: int, nom: string, categorie: string, origine: string, illustration: string,
     *     portions_recette: int, valeurs: array<string, ?float>, incomplet: bool, vedette: int}>
     */
    public static function plats(): array
    {
        return array_map(
            fn (Recette $r): array => self::resume($r),
            Recette::rechercher('', null, null, null, 1, 1000)
        );
    }

    /**
     * Résumé d'une recette : nom, catégorie, illustration, apports par portion et répartition.
     * Sert à la page d'accueil (plats()) et à l'aperçu d'une recette dans l'application (phase 8F).
     *
     * @return array{id: int, nom: string, categorie: string, origine: string, illustration: string,
     *     portions_recette: int, valeurs: array<string, ?float>, repartition: ?array, incomplet: bool, vedette: int}
     */
    public static function resume(Recette $recette): array
    {
        $parPortion = $recette->calculerApportsParPortion();
        $valeurs = [];
        foreach (self::NUTRIMENTS as $code) {
            $v = $parPortion->get($code);
            $valeurs[$code] = $v === null ? null : round($v, 2);   // arrondi d'affichage fait en JS (Intl)
        }
        return [
            'id' => $recette->getId(),
            'nom' => $recette->getNom(),
            'categorie' => $recette->getCategorieNom(),
            'origine' => $recette->getOrigine(),
            'illustration' => IllustrationPlat::pour($recette->getNom(), $recette->getCategorieNom()),
            'portions_recette' => $recette->getNbPortions(),
            'valeurs' => $valeurs,
            'repartition' => self::repartitionMacros($valeurs),
            // « Estimation incomplète » seulement si l'un des 4 nutriments montrés manque pour un ingrédient.
            'incomplet' => count(array_filter(self::NUTRIMENTS, fn (string $c): bool => !$parPortion->estComplet($c))) > 0,
            'vedette' => self::rangVedette($recette->getNom()),
        ];
    }

    /**
     * Détail du calcul d'une recette pour la section « Du plat aux chiffres » :
     * pour chaque ingrédient, valeur énergétique pour 100 g, quantité et contribution,
     * puis total de la recette et valeur par portion. Null si la recette n'existe pas.
     *
     * @return array{nom: string, portions: int, illustration: string, ingredients: array, total: ?float, par_portion: ?float}|null
     */
    public static function detailCalcul(string $debutNom): ?array
    {
        $recette = null;
        foreach (Recette::rechercher($debutNom, null, null, null, 1, 5) as $candidate) {
            if (stripos($candidate->getNom(), $debutNom) === 0) {
                $recette = $candidate;
                break;
            }
        }
        if ($recette === null) {
            return null;
        }
        $ingredients = [];
        foreach ($recette->calculerContributions() as $ligne) {
            $aliment = $ligne['ingredient']->getAliment();
            $ingredients[] = [
                'nom' => self::nomCourt($aliment->getNom()),
                'nom_complet' => $aliment->getNom(),
                'unite' => $aliment->getUnite(),
                'quantite' => $ligne['ingredient']->getQuantite(),
                'pour_100' => $aliment->getValeur('energie'),
                'contribution' => $ligne['apports']->get('energie'),
            ];
        }
        $total = $recette->calculerApports();
        return [
            'nom' => $recette->getNom(),
            'portions' => $recette->getNbPortions(),
            'illustration' => IllustrationPlat::pour($recette->getNom(), $recette->getCategorieNom()),
            'ingredients' => $ingredients,
            'regroupement' => self::regrouperIngredients($ingredients),
            'total' => $total->get('energie'),
            'par_portion' => $recette->calculerApportsParPortion()->get('energie'),
        ];
    }

    /**
     * Part de l'énergie apportée par chaque macronutriment, en % (anneau de la démonstration).
     * Coefficients usuels d'Atwater : 4 kcal par gramme de protéines ou de glucides, 9 kcal par gramme
     * de lipides. Les trois parts sont calculées sur leur somme (elles font 100 %), indépendamment du
     * nombre de portions. Null si une valeur est inconnue ou si la somme est nulle.
     *
     * @param array<string, ?float> $valeurs
     * @return array{proteines: float, glucides: float, lipides: float}|null
     */
    public static function repartitionMacros(array $valeurs): ?array
    {
        if (($valeurs['proteines'] ?? null) === null || ($valeurs['glucides'] ?? null) === null || ($valeurs['lipides'] ?? null) === null) {
            return null;
        }
        $kcal = [
            'proteines' => $valeurs['proteines'] * 4,
            'glucides' => $valeurs['glucides'] * 4,
            'lipides' => $valeurs['lipides'] * 9,
        ];
        $somme = array_sum($kcal);
        if ($somme <= 0) {
            return null;
        }
        return array_map(fn (float $v): float => round(100 * $v / $somme, 1), $kcal);
    }

    /**
     * Les $nombre ingrédients qui apportent le plus d'énergie, puis le regroupement des autres
     * (nombre et énergie totale), pour le tableau de « Du plat aux chiffres ».
     *
     * @param array<int, array{contribution: ?float}> $ingredients
     * @return array{principaux: array, autres: array{nombre: int, contribution: float}}
     */
    public static function regrouperIngredients(array $ingredients, int $nombre = 6): array
    {
        usort($ingredients, fn (array $a, array $b): int => ($b['contribution'] ?? 0) <=> ($a['contribution'] ?? 0));
        $autres = array_slice($ingredients, $nombre);
        return [
            'principaux' => array_slice($ingredients, 0, $nombre),
            'autres' => [
                'nombre' => count($autres),
                'contribution' => array_sum(array_map(fn (array $i): float => (float) ($i['contribution'] ?? 0), $autres)),
            ],
        ];
    }

    /**
     * Nom court d'un aliment Ciqual pour l'affichage : partie avant la première virgule ou parenthèse
     * (« Graine de couscous (semoule…), à cuire » → « Graine de couscous »).
     */
    public static function nomCourt(string $nom): string
    {
        $court = trim(preg_split('/[,(]/u', $nom)[0]);
        return $court === '' ? $nom : $court;
    }

    /** Position dans PLATS_VEDETTES (0 = pas vedette, 1 = premier…), d'après le début du nom. */
    private static function rangVedette(string $nom): int
    {
        foreach (self::PLATS_VEDETTES as $i => $debut) {
            if (stripos($nom, $debut) === 0) {
                return $i + 1;
            }
        }
        return 0;
    }
}
