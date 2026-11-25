<?php

/**
 * Tests de la recherche de repas par critères nutritionnels (phase 7, cahier §3.4).
 *
 * 1. Cohérence : pour TOUTES les recettes de la base (dont les 34 recettes algériennes),
 *    les apports par portion calculés par la requête SQL de Recette::rechercherParCriteres()
 *    sont égaux (à 0,01 près) à ceux de Recette::calculerApportsParPortion() (calcul PHP
 *    par ApportsNutritionnels), pour les 7 nutriments ; « inconnu » et « incomplet » aussi.
 * 2. Chaque critère sur des recettes fictives aux valeurs simples (bornes incluses,
 *    valeur inconnue), combinaisons, tris, pagination, liste blanche du tri.
 * 3. Lecture des critères saisis (virgule, nombres invalides, énergie min > max).
 *
 * Tout se passe dans une transaction annulée à la fin : la base n'est pas modifiée.
 * Prérequis : installation complète (installer.php --demo, import Ciqual, seed des recettes).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_recherche.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Aliment;
use App\Models\CategorieAliment;
use App\Models\CategorieRecette;
use App\Models\Ingredient;
use App\Models\Recette;
use App\Models\Utilisateur;

const TOLERANCE_SQL = 0.01;

$db = Database::getConnexion();
$db->beginTransaction();

/** Noms des recettes trouvées, dans l'ordre. */
function noms(array $resultats): array
{
    return array_map(fn (array $r) => $r['nom'], $resultats);
}

/** Recherche limitée aux recettes fictives de ce test (nom contenant « critères test »). */
function chercher(array $criteres, string $tri = 'nom', int $page = 1, int $parPage = 20): array
{
    return Recette::rechercherParCriteres(['texte' => 'critères test'] + $criteres, $tri, $page, $parPage);
}

function nbRequetes(PDO $db): int
{
    return (int) $db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];
}

try {
    // ==================================================================
    section('Cohérence SQL / PHP sur toutes les recettes de la base');
    // ==================================================================
    $nbRecettes = (int) $db->query('SELECT COUNT(*) FROM recette')->fetchColumn();
    verifier("au moins 34 recettes en base (seed des recettes algériennes) : $nbRecettes", $nbRecettes >= 34);

    $parSql = [];
    foreach (Recette::rechercherParCriteres([], 'nom', 1, 1000) as $ligne) {
        $parSql[$ligne['id']] = $ligne;
    }
    verifierEgal('la requête renvoie toutes les recettes (aucun critère)', $nbRecettes, count($parSql));
    verifierEgal('compterParCriteres() sans critère = nombre de recettes', $nbRecettes, Recette::compterParCriteres([]));

    $ecarts = [];
    $incoherencesIncompletes = [];
    $nbComparaisons = 0;
    foreach (Recette::trouverParIds(array_keys($parSql)) as $id => $recette) {
        $portion = $recette->calculerApportsParPortion();
        foreach (Recette::NUTRIMENTS_CRITERES as $code) {
            $php = $portion->get($code);
            $sql = $parSql[$id]['valeurs'][$code];
            $nbComparaisons++;
            $egal = ($php === null && $sql === null) || ($php !== null && $sql !== null && abs($php - $sql) < TOLERANCE_SQL);
            if (!$egal) {
                $ecarts[] = $recette->getNom() . " / $code : PHP " . var_export($php, true) . ', SQL ' . var_export($sql, true);
            }
            if ($portion->estComplet($code) === in_array($code, $parSql[$id]['incomplets'], true)) {
                $incoherencesIncompletes[] = $recette->getNom() . " / $code";
            }
        }
    }
    verifier("$nbComparaisons valeurs comparées (recettes × 7 nutriments) : SQL = PHP à 0,01 près", $ecarts === [], implode(' ; ', array_slice($ecarts, 0, 5)));
    verifier('« estimation incomplète » identique en SQL et en PHP', $incoherencesIncompletes === [], implode(' ; ', array_slice($incoherencesIncompletes, 0, 5)));

    $couscous = Recette::trouverParNom('Couscous aux légumes et à la viande');
    if ($couscous !== null) {
        $ligne = $parSql[$couscous->getId()];
        verifier('exemple : couscous, énergie par portion SQL = PHP (' . round($ligne['valeurs']['energie'], 2) . ' kcal)',
            abs($ligne['valeurs']['energie'] - $couscous->calculerApportsParPortion()->get('energie')) < TOLERANCE_SQL);
    }

    $avant = nbRequetes($db);
    Recette::rechercherParCriteres(['energie_max' => 600.0, 'proteines_min' => 20.0], 'proteines', 1);
    $requetes = nbRequetes($db) - $avant - 1;
    verifierEgal('recherche avec critères, tri et pagination : 1 seule requête', 1, $requetes);

    // ------------------------------------------------------------------
    // Données fictives (valeurs pour 100 g, inventées pour le test) :
    //   Aliment X critères : 150 kcal, 10 g prot., 20 g gluc., 5 g sucres, 4 g lip., 3 g fibres, 0,5 g sel
    //   Aliment Y critères : 100 kcal, 20 g prot.,  0 g gluc., 0 g sucres, 2 g lip., fibres INCONNUES, 1 g sel
    // Recettes (valeurs PAR PORTION calculées à la main) :
    //   « A critères test » = 200 g de X, 2 portions → 150 kcal, 10 prot., 20 gluc., 5 sucres, 4 lip., 3 fibres, 0,5 sel
    //   « B critères test » = 300 g de Y, 1 portion  → 300 kcal, 60 prot., 0 gluc., 0 sucres, 6 lip., fibres inconnues, 3 sel
    //   « C critères test » = 100 g de X + 100 g de Y, 1 portion
    //                       → 250 kcal, 30 prot., 20 gluc., 5 sucres, 6 lip., 3 fibres (incomplet), 1,5 sel
    // ------------------------------------------------------------------
    $karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $categorie = CategorieAliment::idParNomOuCreer('Catégorie test recherche');
    $valeurs = [
        'Aliment X critères' => ['energie' => 150, 'proteines' => 10, 'glucides' => 20, 'sucres' => 5, 'lipides' => 4, 'fibres' => 3, 'sel' => 0.5],
        'Aliment Y critères' => ['energie' => 100, 'proteines' => 20, 'glucides' => 0, 'sucres' => 0, 'lipides' => 2, 'fibres' => null, 'sel' => 1],
    ];
    $aliments = [];
    foreach ($valeurs as $nom => $parNutriment) {
        $a = new Aliment();
        $a->setNom($nom);
        $a->setCategorieId($categorie);
        $a->setRemarque('Aliment fictif pour test automatique.');
        $a->setCreePar($karim->getId());
        foreach ($parNutriment as $code => $valeur) {
            $a->setValeur($code, $valeur === null ? null : (float) $valeur);
        }
        $a->enregistrer();
        $aliments[$nom] = $a;
    }
    $soupe = CategorieRecette::trouverParNom('Soupe')->getId();
    $plat = CategorieRecette::trouverParNom('Plat principal')->getId();
    $definitions = [
        'A critères test' => [[['Aliment X critères', 200]], 2, $plat, Recette::ORIGINE_TRADITIONNELLE],
        'B critères test' => [[['Aliment Y critères', 300]], 1, $plat, Recette::ORIGINE_TRADITIONNELLE],
        'C critères test' => [[['Aliment X critères', 100], ['Aliment Y critères', 100]], 1, $soupe, Recette::ORIGINE_MODERNE],
    ];
    foreach ($definitions as $nom => [$lignes, $portions, $categorieId, $origine]) {
        $r = new Recette();
        $r->setNom($nom);
        $r->setCategorieId($categorieId);
        $r->setOrigine($origine);
        $r->setNbPortions($portions);
        $r->setAuteurId($karim->getId());
        $r->setIngredients(array_map(fn (array $l) => new Ingredient($aliments[$l[0]], (float) $l[1]), $lignes));
        $r->enregistrer();
    }

    // ==================================================================
    section('Valeurs par portion des recettes fictives (calculées à la main)');
    // ==================================================================
    $tous = [];
    foreach (chercher([]) as $r) {
        $tous[$r['nom']] = $r;
    }
    verifierEgal('3 recettes trouvées par le nom, triées par nom', ['A critères test', 'B critères test', 'C critères test'], array_keys($tous));
    $attendus = [
        'A critères test' => ['energie' => 150, 'proteines' => 10, 'glucides' => 20, 'sucres' => 5, 'lipides' => 4, 'fibres' => 3, 'sel' => 0.5],
        'B critères test' => ['energie' => 300, 'proteines' => 60, 'glucides' => 0, 'sucres' => 0, 'lipides' => 6, 'fibres' => null, 'sel' => 3],
        'C critères test' => ['energie' => 250, 'proteines' => 30, 'glucides' => 20, 'sucres' => 5, 'lipides' => 6, 'fibres' => 3, 'sel' => 1.5],
    ];
    foreach ($attendus as $nom => $parNutriment) {
        $ok = true;
        foreach ($parNutriment as $code => $attendu) {
            $obtenu = $tous[$nom]['valeurs'][$code];
            $ok = $ok && ($attendu === null ? $obtenu === null : $obtenu !== null && abs($obtenu - $attendu) < 0.0001);
        }
        verifier("$nom : 7 valeurs par portion exactes", $ok, json_encode($tous[$nom]['valeurs']));
    }
    verifierEgal('A : aucune valeur inconnue', [], $tous['A critères test']['incomplets']);
    verifierEgal('B : fibres inconnues (toutes) → valeur inconnue (null), pas 0', ['fibres'], $tous['B critères test']['incomplets']);
    verifierEgal('C : fibres connues pour X seulement → 3 g, estimation incomplète', ['fibres'], $tous['C critères test']['incomplets']);

    // ==================================================================
    section('Chaque critère (bornes incluses)');
    // ==================================================================
    verifierEgal('énergie max. 250 kcal → A, C (250 inclus)', ['A critères test', 'C critères test'], noms(chercher(['energie_max' => 250.0])));
    verifierEgal('énergie max. 249,9 kcal → A', ['A critères test'], noms(chercher(['energie_max' => 249.9])));
    verifierEgal('énergie min. 250 kcal → B, C', ['B critères test', 'C critères test'], noms(chercher(['energie_min' => 250.0])));
    verifierEgal('énergie entre 200 et 260 kcal → C', ['C critères test'], noms(chercher(['energie_min' => 200.0, 'energie_max' => 260.0])));
    verifierEgal('protéines min. 30 g → B, C (30 inclus)', ['B critères test', 'C critères test'], noms(chercher(['proteines_min' => 30.0])));
    verifierEgal('lipides max. 4 g → A', ['A critères test'], noms(chercher(['lipides_max' => 4.0])));
    verifierEgal('glucides max. 0 g → B', ['B critères test'], noms(chercher(['glucides_max' => 0.0])));
    verifierEgal('sucres max. 4,9 g → B', ['B critères test'], noms(chercher(['sucres_max' => 4.9])));
    verifierEgal('sel max. 1,5 g → A, C', ['A critères test', 'C critères test'], noms(chercher(['sel_max' => 1.5])));
    verifierEgal('fibres min. 3 g → A, C (C est incomplète mais vaut 3 g)', ['A critères test', 'C critères test'], noms(chercher(['fibres_min' => 3.0])));
    verifierEgal('fibres min. 0 g → A, C : une valeur inconnue (B) ne satisfait aucun critère', ['A critères test', 'C critères test'], noms(chercher(['fibres_min' => 0.0])));
    verifierEgal('critères combinés : protéines min. 20 g et sel max. 2 g → C', ['C critères test'], noms(chercher(['proteines_min' => 20.0, 'sel_max' => 2.0])));
    verifierEgal('critères impossibles → aucune recette', [], chercher(['energie_max' => 100.0]));
    verifierEgal('combiné avec la catégorie (Soupe) → C', ['C critères test'], noms(chercher(['categorie_id' => $soupe])));
    verifierEgal('combiné avec l\'origine (traditionnelle) et l\'énergie max. 200 → A',
        ['A critères test'], noms(chercher(['origine' => Recette::ORIGINE_TRADITIONNELLE, 'energie_max' => 200.0])));
    verifierEgal('compterParCriteres() avec critères = nombre de résultats', 2, Recette::compterParCriteres(['texte' => 'critères test', 'sel_max' => 1.5]));

    // ==================================================================
    section('Tri, pagination, liste blanche');
    // ==================================================================
    verifierEgal('tri par énergie croissante → A (150), C (250), B (300)', ['A critères test', 'C critères test', 'B critères test'], noms(chercher([], 'energie')));
    verifierEgal('tri par énergie décroissante → B, C, A', ['B critères test', 'C critères test', 'A critères test'], noms(chercher([], 'energie_desc')));
    verifierEgal('tri par protéines décroissantes → B (60), C (30), A (10)', ['B critères test', 'C critères test', 'A critères test'], noms(chercher([], 'proteines')));
    verifierEgal('tri inconnu (tentative d\'injection) → tri par nom, sans erreur SQL',
        ['A critères test', 'B critères test', 'C critères test'], noms(chercher([], 'r.nom; DROP TABLE recette')));
    verifierEgal('pagination : 2 par page, page 1', ['A critères test', 'B critères test'], noms(chercher([], 'nom', 1, 2)));
    verifierEgal('pagination : page 2', ['C critères test'], noms(chercher([], 'nom', 2, 2)));
    verifierEgal('nom avec caractère spécial LIKE (« % ») pris au pied de la lettre → aucune recette', [],
        Recette::rechercherParCriteres(['texte' => '%critères'], 'nom', 1));

    // ==================================================================
    section('Lecture des critères saisis (normaliserCriteres)');
    // ==================================================================
    $l = Recette::normaliserCriteres(['q' => '  chorba ', 'energie_max' => '12,5', 'sel_max' => '2.5', 'fibres_min' => '', 'categorie' => 'abc', 'origine' => 'martienne']);
    verifierEgal('virgule et point acceptés, champ vide ignoré, catégorie et origine invalides ignorées',
        ['texte' => 'chorba', 'energie_max' => 12.5, 'sel_max' => 2.5], $l['criteres']);
    verifierEgal('… aucune erreur', [], $l['erreurs']);
    $l = Recette::normaliserCriteres(['proteines_min' => 'abc', 'lipides_max' => '-3']);
    verifierEgal('texte et nombre négatif → erreurs sur les deux champs', ['proteines_min', 'lipides_max'], array_keys($l['erreurs']));
    verifier('… et ces critères ne sont pas appliqués', !isset($l['criteres']['proteines_min']) && !isset($l['criteres']['lipides_max']));
    $l = Recette::normaliserCriteres(['energie_min' => '600', 'energie_max' => '300']);
    verifier('énergie min. > énergie max. → erreur sur l\'énergie max.', isset($l['erreurs']['energie_max']));
    $l = Recette::normaliserCriteres(['categorie' => (string) $soupe, 'origine' => 'moderne']);
    verifierEgal('catégorie et origine valides retenues', ['texte' => '', 'categorie_id' => $soupe, 'origine' => 'moderne'], $l['criteres']);
} finally {
    $db->rollBack();
}

resume();
