<?php

/**
 * Tests du calcul des apports nutritionnels (cahier des charges §5) — tests CRITIQUES.
 *
 * 1. Tests unitaires de ApportsNutritionnels avec des valeurs faites à la main.
 * 2. L'exemple du couscous de la fiche de proposition, avec 5 aliments FICTIFS aux
 *    valeurs simples (inventées pour le test, ce ne sont pas des données réelles) :
 *    les résultats attendus sont calculés À LA MAIN et écrits en dur ci-dessous.
 * 3. Règles RG02, RG03, RG05, duplication, droits.
 *
 * Tout se passe dans une transaction annulée à la fin : la base n'est pas modifiée.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_calcul.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Aliment;
use App\Models\ApportsNutritionnels;
use App\Models\CategorieAliment;
use App\Models\CategorieRecette;
use App\Models\Ingredient;
use App\Models\Recette;
use App\Models\Utilisateur;

const TOLERANCE = 0.001;

/** Vérifie une valeur décimale à 0,001 près (null attendu = valeur inconnue). */
function verifierValeur(string $description, ?float $attendu, ?float $obtenu): void
{
    if ($attendu === null) {
        verifier($description, $obtenu === null, 'obtenu ' . var_export($obtenu, true) . ' au lieu de null');
        return;
    }
    verifier($description, $obtenu !== null && abs($obtenu - $attendu) < TOLERANCE,
        'attendu ' . $attendu . ', obtenu ' . var_export($obtenu, true));
}

/** Aliment en mémoire (non enregistré) avec quelques valeurs pour 100 g. */
function alimentMemoire(string $nom, array $valeurs): Aliment
{
    $a = new Aliment();
    $a->setNom($nom);
    foreach ($valeurs as $code => $valeur) {
        $a->setValeur($code, $valeur);
    }
    return $a;
}

// ======================================================================
section('1. ApportsNutritionnels : calculs élémentaires');
// ======================================================================

$farine = alimentMemoire('Farine test', ['energie' => 350.0, 'proteines' => 10.0, 'fibres' => null]);
$a = ApportsNutritionnels::depuisAliment($farine, 50);
// 350 × 50 / 100 = 175 ; 10 × 50 / 100 = 5
verifierValeur('depuisAliment : 350 kcal/100 g × 50 g = 175 kcal', 175.0, $a->get('energie'));
verifierValeur('depuisAliment : 10 g/100 g × 50 g = 5 g', 5.0, $a->get('proteines'));
verifierValeur('valeur inconnue → reste inconnue (null, pas 0)', null, $a->get('fibres'));
verifier('… et l\'aliment est noté pour ce nutriment', $a->getIngredientsIncomplets('fibres') === ['Farine test']);
verifier('énergie complète, fibres incomplètes (suivi par nutriment)', $a->estComplet('energie') && !$a->estComplet('fibres'));
verifier('estComplet() global faux', !$a->estComplet());
verifierValeur('nutriment jamais rencontré → null', null, $a->get('calcium'));
verifierValeur('quantité 0 → 0 (connu)', 0.0, ApportsNutritionnels::depuisAliment($farine, 0)->get('energie'));
verifierException('quantité négative refusée', InvalidArgumentException::class, fn () => ApportsNutritionnels::depuisAliment($farine, -1));

$huile = alimentMemoire('Huile test', ['energie' => 900.0, 'proteines' => 0.0, 'fibres' => 0.0]);
$b = ApportsNutritionnels::depuisAliment($huile, 10);   // 900 × 10 / 100 = 90 ; 0 ; 0
$somme = $a->ajouter($b);
verifierValeur('ajouter : 175 + 90 = 265 kcal', 265.0, $somme->get('energie'));
verifierValeur('ajouter : 5 + 0 = 5 g', 5.0, $somme->get('proteines'));
verifierValeur('ajouter : inconnue + 0 = 0 (l\'inconnu compte pour 0)', 0.0, $somme->get('fibres'));
verifier('… mais le résultat reste marqué incomplet, avec le nom', $somme->getIngredientsIncomplets('fibres') === ['Farine test']);
$deuxInconnues = ApportsNutritionnels::depuisAliment($farine, 10)->ajouter(ApportsNutritionnels::depuisAliment(alimentMemoire('Sel test', ['fibres' => null]), 1));
verifierValeur('inconnue + inconnue = inconnue (null)', null, $deuxInconnues->get('fibres'));
verifier('… les deux noms sont listés, sans doublon', $deuxInconnues->ajouter($deuxInconnues)->getIngredientsIncomplets('fibres') === ['Farine test', 'Sel test']);
verifierValeur('vide() est l\'élément neutre de l\'addition', 265.0, ApportsNutritionnels::vide()->ajouter($somme)->get('energie'));

$fois = $somme->multiplier(1.5);
verifierValeur('multiplier : 265 × 1,5 = 397,5', 397.5, $fois->get('energie'));
verifier('multiplier : l\'information « incomplet » est conservée', !$fois->estComplet('fibres'));
$divise = $somme->diviser(4);
verifierValeur('diviser : 265 ÷ 4 = 66,25', 66.25, $divise->get('energie'));
verifierValeur('diviser : inconnue ÷ 4 reste inconnue', null, $deuxInconnues->diviser(4)->get('fibres'));
verifierException('division par 0 refusée', InvalidArgumentException::class, fn () => $somme->diviser(0));
verifierException('division par un nombre négatif refusée', InvalidArgumentException::class, fn () => $somme->diviser(-2));
verifierException('multiplication par un nombre négatif refusée', InvalidArgumentException::class, fn () => $somme->multiplier(-1));
verifierValeur('objet immuable : diviser() n\'a pas modifié l\'original', 265.0, $somme->get('energie'));
verifierValeur('objet immuable : ajouter() n\'a pas modifié l\'original', 175.0, $a->get('energie'));

// ======================================================================
section('2. Exemple du couscous (fiche de proposition) — valeurs calculées à la main');
// ======================================================================

$db = Database::getConnexion();
$db->beginTransaction();

try {
    $karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $sarah = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');
    $chef = Utilisateur::trouverParEmail('chef@nutrition.dz');
    $categorie = CategorieAliment::idParNomOuCreer('Catégorie test calcul');

    /*
     * 5 aliments FICTIFS (valeurs pour 100 g, choisies pour un calcul simple) :
     *                  énergie  protéines  glucides  lipides  sucres  fibres    vit. D
     *   Semoule test     360       12         72       1,5      2       4       inconnue
     *   Carotte test      40        1          7,5     0,25     5       2,5     inconnue
     *   Courgette test    20        1,5        2       0,5      1,8     1       inconnue
     *   Pois chiche test 330       20         45       5        3      15       inconnue
     *   Viande test      250       18          0      20        0      inconnue  0,5
     * Le calcium n'est connu pour aucun.
     */
    $definitions = [
        'Semoule test' => [360, 12, 72, 1.5, 2, 4, null],
        'Carotte test' => [40, 1, 7.5, 0.25, 5, 2.5, null],
        'Courgette test' => [20, 1.5, 2, 0.5, 1.8, 1, null],
        'Pois chiche test' => [330, 20, 45, 5, 3, 15, null],
        'Viande test' => [250, 18, 0, 20, 0, null, 0.5],
    ];
    $aliments = [];
    foreach ($definitions as $nom => [$energie, $proteines, $glucides, $lipides, $sucres, $fibres, $vitD]) {
        $aliment = new Aliment();
        $aliment->setNom($nom);
        $aliment->setCategorieId($categorie);
        $aliment->setRemarque('Aliment fictif pour test automatique.');
        $aliment->setCreePar($karim->getId());
        $aliment->setValeur('energie', (float) $energie);
        $aliment->setValeur('proteines', (float) $proteines);
        $aliment->setValeur('glucides', (float) $glucides);
        $aliment->setValeur('lipides', (float) $lipides);
        $aliment->setValeur('sucres', (float) $sucres);
        $aliment->setValeur('fibres', $fibres === null ? null : (float) $fibres);
        $aliment->setValeur('vit_d', $vitD === null ? null : (float) $vitD);
        $aliment->enregistrer();
        $aliments[$nom] = $aliment;
    }

    $couscous = new Recette();
    $couscous->setNom('Couscous test calcul');
    $couscous->setCategorieId(CategorieRecette::trouverParNom('Plat principal')->getId());
    $couscous->setOrigine(Recette::ORIGINE_TRADITIONNELLE);
    $couscous->setNbPortions(2);
    $couscous->setAuteurId($karim->getId());
    $couscous->setInstructions("1. Cuire la semoule à la vapeur.\n\n2) Préparer le bouillon\n   Servir chaud.  ");
    $couscous->setIngredients([
        new Ingredient($aliments['Semoule test'], 200),
        new Ingredient($aliments['Carotte test'], 100),
        new Ingredient($aliments['Courgette test'], 100),
        new Ingredient($aliments['Pois chiche test'], 50),
        new Ingredient($aliments['Viande test'], 150),
    ]);
    $couscous->enregistrer();

    // Relecture depuis la base : on teste le calcul sur des données réellement enregistrées.
    $nbRequetesAvant = (int) $db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];
    $recette = Recette::trouverParId($couscous->getId());
    $nbRequetes = (int) $db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'] - $nbRequetesAvant - 1;
    verifier("chargement de la recette et de ses 5 ingrédients avec toutes leurs valeurs : $nbRequetes requêtes (≤ 5, jamais une par ingrédient)", $nbRequetes <= 5);
    verifierEgal('5 ingrédients relus, dans l\'ordre', ['Semoule test', 'Carotte test', 'Courgette test', 'Pois chiche test', 'Viande test'],
        array_map(fn (Ingredient $i) => $i->getAliment()->getNom(), $recette->getIngredients()));

    $total = $recette->calculerApports();
    $portion = $recette->calculerApportsParPortion();

    // Énergie : 360×200/100 + 40×100/100 + 20×100/100 + 330×50/100 + 250×150/100
    //         = 720 + 40 + 20 + 165 + 375 = 1320 kcal ; par portion : 1320 ÷ 2 = 660 kcal
    verifierValeur('énergie totale = 1320 kcal', 1320.0, $total->get('energie'));
    verifierValeur('énergie par portion = 660 kcal', 660.0, $portion->get('energie'));

    // Protéines : 12×2 + 1×1 + 1,5×1 + 20×0,5 + 18×1,5 = 24 + 1 + 1,5 + 10 + 27 = 63,5 g ; ÷ 2 = 31,75 g
    verifierValeur('protéines totales = 63,5 g', 63.5, $total->get('proteines'));
    verifierValeur('protéines par portion = 31,75 g', 31.75, $portion->get('proteines'));

    // Glucides : 72×2 + 7,5×1 + 2×1 + 45×0,5 + 0×1,5 = 144 + 7,5 + 2 + 22,5 + 0 = 176 g ; ÷ 2 = 88 g
    verifierValeur('glucides totaux = 176 g', 176.0, $total->get('glucides'));
    verifierValeur('glucides par portion = 88 g', 88.0, $portion->get('glucides'));

    // Lipides : 1,5×2 + 0,25×1 + 0,5×1 + 5×0,5 + 20×1,5 = 3 + 0,25 + 0,5 + 2,5 + 30 = 36,25 g ; ÷ 2 = 18,125 g
    verifierValeur('lipides totaux = 36,25 g', 36.25, $total->get('lipides'));
    verifierValeur('lipides par portion = 18,125 g', 18.125, $portion->get('lipides'));

    // Sucres : 2×2 + 5×1 + 1,8×1 + 3×0,5 + 0×1,5 = 4 + 5 + 1,8 + 1,5 + 0 = 12,3 g ; ÷ 2 = 6,15 g
    verifierValeur('sucres totaux = 12,3 g', 12.3, $total->get('sucres'));
    verifierValeur('sucres par portion = 6,15 g', 6.15, $portion->get('sucres'));

    // Fibres : 4×2 + 2,5×1 + 1×1 + 15×0,5 + (inconnue → 0) = 8 + 2,5 + 1 + 7,5 = 19 g ; ÷ 2 = 9,5 g — INCOMPLÈTE
    verifierValeur('fibres totales = 19 g (viande inconnue comptée 0)', 19.0, $total->get('fibres'));
    verifierValeur('fibres par portion = 9,5 g', 9.5, $portion->get('fibres'));
    verifierEgal('fibres : estimation incomplète à cause de « Viande test »', ['Viande test'], $portion->getIngredientsIncomplets('fibres'));

    // Vitamine D : seule la viande est connue : 0,5 × 150 / 100 = 0,75 µg ; ÷ 2 = 0,375 µg — INCOMPLÈTE (4 aliments)
    verifierValeur('vitamine D totale = 0,75 µg', 0.75, $total->get('vit_d'));
    verifierValeur('vitamine D par portion = 0,375 µg', 0.375, $portion->get('vit_d'));
    verifierEgal('vitamine D : les 4 aliments inconnus sont listés',
        ['Semoule test', 'Carotte test', 'Courgette test', 'Pois chiche test'], $total->getIngredientsIncomplets('vit_d'));

    // Calcium : inconnu pour TOUS les aliments → résultat inconnu (« — »), pas 0
    verifierValeur('calcium inconnu partout → total inconnu', null, $total->get('calcium'));
    verifier('énergie, protéines, glucides, lipides, sucres : estimations complètes',
        $total->estComplet('energie') && $total->estComplet('proteines') && $total->estComplet('glucides')
        && $total->estComplet('lipides') && $total->estComplet('sucres'));
    // AG saturés et sel ne sont renseignés pour aucun aliment fictif : ils sont donc incomplets aussi.
    verifierEgal('nutriments principaux incomplets : AG saturés, fibres, sel', ['ags', 'fibres', 'sel'],
        array_keys($total->getIncompletsParNutriment(['energie', 'proteines', 'glucides', 'sucres', 'lipides', 'ags', 'fibres', 'sel'])));

    // Contributions : semoule 720 kcal, viande 375 kcal ; leur somme redonne le total.
    $contributions = $recette->calculerContributions();
    verifierValeur('contribution de la semoule : 720 kcal', 720.0, $contributions[0]['apports']->get('energie'));
    verifierValeur('contribution de la viande : 27 g de protéines', 27.0, $contributions[4]['apports']->get('proteines'));
    $sommeContributions = array_sum(array_map(fn ($c) => $c['apports']->get('energie'), $contributions));
    verifierValeur('somme des contributions = total (1320 kcal)', 1320.0, $sommeContributions);

    // Repas planifié (phase 5) : une portion × 1,5 portion prévue = 660 × 1,5 = 990 kcal
    verifierValeur('portion × 1,5 (repas planifié) = 990 kcal', 990.0, $portion->multiplier(1.5)->get('energie'));

    verifierEgal('étapes : numérotation saisie retirée, lignes vides ignorées',
        ['Cuire la semoule à la vapeur.', 'Préparer le bouillon', 'Servir chaud.'], $recette->getEtapes());

    // ==================================================================
    section('3. Règles RG02 et RG03');
    // ==================================================================

    $vide = new Recette();
    $vide->setNom('Recette vide test');
    $vide->setCategorieId(1);
    $vide->setAuteurId($karim->getId());
    verifier('RG02 : sans ingrédient → erreur', isset($vide->valider()['ingredients']));
    verifierException('RG02 : enregistrement refusé sans ingrédient', DomainException::class, fn () => $vide->enregistrer());
    $vide->setIngredients([new Ingredient($aliments['Semoule test'], 0)]);
    verifier('RG02 : quantité nulle → erreur', isset($vide->valider()['ingredients.0.quantite']));
    $vide->setIngredients([new Ingredient($aliments['Semoule test'], 100)]);
    $vide->setNbPortions(0);
    verifier('RG02 : 0 portion → erreur', isset($vide->valider()['nb_portions']));
    $vide->setNbPortions(51);
    verifier('51 portions → erreur (1 à 50)', isset($vide->valider()['nb_portions']));
    $vide->setNbPortions(4);
    verifierEgal('recette correcte : aucune erreur', [], $vide->valider());
    $vide->setIngredients([new Ingredient($aliments['Semoule test'], 100), new Ingredient($aliments['Carotte test'], 50),
        new Ingredient($aliments['Semoule test'], 30)]);
    $erreurs = $vide->valider();
    verifier('RG03 : même aliment deux fois → erreur sur la 3e ligne', isset($erreurs['ingredients.2.aliment']));
    verifier('RG03 : le message nomme l\'aliment', str_contains($erreurs['ingredients.2.aliment'] ?? '', '« Semoule test »'));
    $nb = (int) $db->query("SELECT COUNT(*) FROM recette WHERE nom = 'Recette vide test'")->fetchColumn();
    verifierEgal('rien n\'a été enregistré', 0, $nb);

    // ==================================================================
    section('4. Modification, duplication, droits');
    // ==================================================================

    $recette->setNbPortions(4);
    $recette->setIngredients([new Ingredient($aliments['Semoule test'], 200), new Ingredient($aliments['Viande test'], 150)]);
    $recette->enregistrer();
    $relue = Recette::trouverParId($recette->getId());
    verifierEgal('modification : la liste des ingrédients est remplacée (2 lignes)', 2, count($relue->getIngredients()));
    // (720 + 375) ÷ 4 = 273,75 kcal
    verifierValeur('nouvelle énergie par portion = (720 + 375) ÷ 4 = 273,75 kcal', 273.75, $relue->calculerApportsParPortion()->get('energie'));

    $copie = $relue->dupliquer($sarah);
    verifierEgal('duplication : nom suivi de « (copie) »', 'Couscous test calcul (copie)', $copie->getNom());
    verifier('duplication : nouvelle recette, auteur = Sarah', $copie->getId() !== $relue->getId() && $copie->getAuteurId() === $sarah->getId());
    $copieRelue = Recette::trouverParId($copie->getId());
    verifierValeur('duplication : mêmes apports par portion', 273.75, $copieRelue->calculerApportsParPortion()->get('energie'));
    verifier('l\'auteur (Karim) peut modifier sa recette', $relue->peutEtreModifieePar($karim));
    verifier('une collègue (Sarah) ne peut pas', !$relue->peutEtreModifieePar($sarah));
    verifier('… mais elle peut modifier sa copie', $copieRelue->peutEtreModifieePar($sarah));
    verifier('le chef peut tout modifier', $relue->peutEtreModifieePar($chef));

    // ==================================================================
    section('5. RG05 : recette planifiée dans un programme');
    // ==================================================================

    $db->exec("INSERT INTO utilisateur (nom, prenom, email, mot_de_passe, role) VALUES ('Patient', 'Calcul', 'patient.calcul@exemple.dz', 'x', 'patient')");
    $patientId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO patient (utilisateur_id, nutritionniste_id, sexe, date_naissance) VALUES ($patientId, {$karim->getId()}, 'femme', '1990-01-01')");
    $db->exec("INSERT INTO programme (patient_id, nutritionniste_id, titre, date_debut, date_fin) VALUES ($patientId, {$karim->getId()}, 'Programme test', '2026-12-01', '2026-12-07')");
    $programmeId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO repas_programme (programme_id, date_repas, type_repas, recette_id) VALUES ($programmeId, '2026-12-02', 'dejeuner', {$relue->getId()})");
    verifier('estUtilisee() vrai', $relue->estUtilisee());
    try {
        $relue->supprimer();
        verifier('RG05 : suppression refusée', false, 'aucune exception');
    } catch (DomainException $e) {
        verifier('RG05 : suppression refusée (DomainException)', true);
        verifier('message explicite (1 repas, 1 programme)', str_contains($e->getMessage(), 'planifiée dans 1 repas de 1 programme'));
        echo '         message : ' . $e->getMessage() . "\n";
    }
    verifier('la recette existe toujours', Recette::trouverParId($relue->getId()) !== null);
    $copieRelue->supprimer();
    verifier('une recette non planifiée est supprimée', Recette::trouverParId($copieRelue->getId()) === null);
    verifierEgal('ses ingrédients sont supprimés en cascade', 0,
        (int) $db->query('SELECT COUNT(*) FROM ingredient WHERE recette_id = ' . $copieRelue->getId())->fetchColumn());
} finally {
    $db->rollBack();
}

section('Nettoyage');
verifierEgal('transaction annulée : aucune donnée de test ne reste', 0,
    (int) $db->query("SELECT COUNT(*) FROM aliment WHERE nom LIKE '% test' AND remarque = 'Aliment fictif pour test automatique.'")->fetchColumn()
    + (int) $db->query("SELECT COUNT(*) FROM recette WHERE nom LIKE 'Couscous test calcul%'")->fetchColumn());

resume();
