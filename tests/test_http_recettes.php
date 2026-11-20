<?php

/**
 * Tests HTTP du module Recettes (WAMP doit être démarré).
 *
 * Des aliments FICTIFS (valeurs inventées) et des recettes de test sont créés
 * puis supprimés à la fin. Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_recettes.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Models\Aliment;
use App\Models\CategorieAliment;
use App\Models\CategorieRecette;
use App\Models\Recette;
use App\Models\Utilisateur;

$db = Database::getConnexion();

/** Supprime les données de ce test (y compris celles d'un test interrompu). */
function nettoyer(PDO $db): void
{
    $db->exec("DELETE FROM repas_programme WHERE programme_id IN (SELECT id FROM programme WHERE titre = 'Programme test HTTP recettes')");
    $db->exec("DELETE FROM programme WHERE titre = 'Programme test HTTP recettes'");
    $db->exec("DELETE p FROM patient p JOIN utilisateur u ON u.id = p.utilisateur_id WHERE u.email = 'patient.recettes@exemple.dz'");
    $db->exec("DELETE FROM utilisateur WHERE email = 'patient.recettes@exemple.dz'");
    $db->exec("DELETE FROM recette WHERE nom LIKE '%test HTTP%'");
    $db->exec("DELETE FROM aliment WHERE nom LIKE '%test HTTP recette%'");
    $db->exec("DELETE FROM categorie_aliment WHERE nom = 'Catégorie test HTTP recettes'");
}
nettoyer($db);

$karimId = Utilisateur::trouverParEmail('k.haddad@nutrition.dz')->getId();
$categorieAliment = CategorieAliment::idParNomOuCreer('Catégorie test HTTP recettes');
$platPrincipal = CategorieRecette::trouverParNom('Plat principal')->getId();

/** Aliment fictif : énergie et protéines pour 100 g (vitamine D inconnue). */
function alimentFictif(string $nom, int $categorie, int $auteur, float $energie, float $proteines, string $unite = 'g'): int
{
    $a = new Aliment();
    $a->setNom($nom);
    $a->setCategorieId($categorie);
    $a->setUnite($unite);
    $a->setRemarque('Aliment fictif pour un test automatique.');
    $a->setCreePar($auteur);
    $a->setValeur('energie', $energie);
    $a->setValeur('proteines', $proteines);
    $a->enregistrer();
    return $a->getId();
}
$semoule = alimentFictif('Semoule test HTTP recette', $categorieAliment, $karimId, 360, 12);
$viande = alimentFictif('Viande test HTTP recette', $categorieAliment, $karimId, 250, 18);
$lait = alimentFictif('Lait test HTTP recette', $categorieAliment, $karimId, 50, 3, 'ml');

try {
    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');

    section('Liste et formulaire');
    $r = $karim->get('recettes/liste');
    verifier('liste : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('entrée « Recettes » dans le menu', str_contains($r['corps'], 'route=recettes/liste'));
    $r = $karim->get('recettes/creer');
    verifier('formulaire : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('rappel « poids cru (partie comestible) »', str_contains($r['corps'], 'poids cru (partie comestible)'));
    verifier('script recette-form.js chargé', str_contains($r['corps'], 'js/recette-form.js'));

    section('Création : erreurs de validation');
    $jeton = $karim->jeton('recettes/creer');
    $base1 = ['csrf_jeton' => $jeton, 'nom' => 'Couscous test HTTP', 'categorie_id' => $platPrincipal, 'origine' => 'traditionnelle',
        'nb_portions' => '2', 'temps_preparation' => '', 'description' => '', 'instructions' => ''];
    $r = $karim->requete('POST', 'recettes/enregistrer', $base1);
    verifier('RG02 : aucun ingrédient → message', $r['code'] === 200 && str_contains($r['corps'], 'au moins un ingrédient'));
    $r = $karim->requete('POST', 'recettes/enregistrer', $base1 + ['ingredients' => [
        ['aliment_id' => $semoule, 'quantite' => '100'],
        ['aliment_id' => $semoule, 'quantite' => '50'],
        ['aliment_id' => $viande, 'quantite' => '0'],
        ['aliment_id' => '', 'quantite' => '30'],
        ['aliment_id' => $viande, 'quantite' => 'beaucoup'],
    ]]);
    verifier('RG03 : même aliment deux fois → message nommant l\'aliment',
        str_contains($r['corps'], '« Semoule test HTTP recette » figure déjà dans la recette'));
    verifier('RG02 : quantité 0 refusée', str_contains($r['corps'], 'La quantité doit être strictement positive.'));
    verifier('ligne sans aliment signalée', str_contains($r['corps'], 'Choisissez un aliment dans la liste proposée.'));
    verifier('quantité non numérique signalée', str_contains($r['corps'], 'Saisissez une quantité'));
    verifier('lignes réaffichées (nom de l\'aliment conservé)', substr_count($r['corps'], 'value="Semoule test HTTP recette"') === 2);
    $r = $karim->requete('POST', 'recettes/enregistrer', array_merge($base1, ['nb_portions' => '0', 'ingredients' => [['aliment_id' => $semoule, 'quantite' => '10']]]));
    verifier('0 portion refusée', str_contains($r['corps'], 'Le nombre de portions doit être un entier entre 1 et 50.'));
    verifierEgal('rien n\'a été enregistré', 0, (int) $db->query("SELECT COUNT(*) FROM recette WHERE nom = 'Couscous test HTTP'")->fetchColumn());

    section('Création réussie (virgule acceptée)');
    $r = $karim->requete('POST', 'recettes/enregistrer', array_merge($base1, [
        'temps_preparation' => '90', 'instructions' => "Cuire la semoule.\nFaire revenir la viande.",
        'ingredients' => [['aliment_id' => $semoule, 'quantite' => '200'], ['aliment_id' => $viande, 'quantite' => '150,5'],
            ['aliment_id' => '', 'quantite' => '']],   // ligne vide ignorée
    ]));
    $id = (int) $db->query("SELECT id FROM recette WHERE nom = 'Couscous test HTTP'")->fetchColumn();
    verifier('redirection vers la fiche', redirigeVers($r, 'recettes/voir&id=' . $id));
    $recette = Recette::trouverParId($id);
    verifier('2 ingrédients enregistrés, 150,5 → 150.5', count($recette->getIngredients()) === 2 && $recette->getIngredients()[1]->getQuantite() === 150.5);
    verifier('auteur = Karim', $recette->getAuteurId() === $karimId);

    section('Fiche recette');
    $r = $karim->get('recettes/voir&id=' . $id);
    verifier('fiche : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    // Énergie : 360 × 200 / 100 + 250 × 150,5 / 100 = 720 + 376,25 = 1096,25 → « 1 096 kcal » ; ÷ 2 = 548,125 → « 548 kcal »
    verifier('total affiché « 1 096 kcal »', str_contains($r['corps'], "1\u{00A0}096\u{00A0}kcal"));
    verifier('par portion affiché « 548 kcal »', str_contains($r['corps'], "548\u{00A0}kcal"));
    // Protéines par portion : (24 + 27,09) ÷ 2 = 25,545 → « 25,5 g »
    verifier('protéines par portion « 25,5 g »', str_contains($r['corps'], "25,5\u{00A0}g"));
    verifier('quantité affichée « 150,5 g »', str_contains($r['corps'], "150,5\u{00A0}g"));
    verifier('avertissement « Estimation incomplète » (valeurs inconnues)', str_contains($r['corps'], 'Estimation incomplète'));
    verifier('étapes numérotées', str_contains($r['corps'], '<ol class="etapes') && str_contains($r['corps'], 'Faire revenir la viande.'));
    verifier('boutons Modifier et Supprimer pour l\'auteur', str_contains($r['corps'], 'route=recettes/modifier') && str_contains($r['corps'], 'route=recettes/supprimer'));
    $r = $karim->get('aliments/voir&id=' . $semoule);
    verifier('la fiche de l\'aliment liste la recette (avec un lien)', str_contains($r['corps'], 'route=recettes/voir&amp;id=' . $id));

    section('Totaux en direct (recettes/calcul-json)');
    $donnees = ['nb_portions' => '2', 'ingredients' => [['aliment_id' => $semoule, 'quantite' => '200'], ['aliment_id' => $lait, 'quantite' => '100'],
        ['aliment_id' => '', 'quantite' => '50']]];
    $r = $karim->requete('POST', 'recettes/calcul-json', $donnees, ['X-CSRF-Token: ' . $jeton, 'Accept: application/json']);
    $json = json_decode($r['corps'], true);
    verifier('réponse JSON 200', $r['code'] === 200 && is_array($json));
    verifierEgal('2 ingrédients pris en compte (ligne sans aliment ignorée)', 2, $json['nb_ingredients'] ?? null);
    // 720 + 50 × 100 / 100 = 770 kcal ; ÷ 2 = 385 kcal
    verifierEgal('énergie : total « 770 kcal », portion « 385 kcal »', ["770\u{00A0}kcal", "385\u{00A0}kcal"],
        [$json['nutriments'][0]['total'] ?? '', $json['nutriments'][0]['portion'] ?? '']);
    verifier('liste des incomplets fournie', isset($json['incomplets']) && is_array($json['incomplets']));
    $r = $karim->requete('POST', 'recettes/calcul-json', $donnees, ['Accept: application/json']);
    verifier('sans en-tête X-CSRF-Token → 403 en JSON', $r['code'] === 403 && isset(json_decode($r['corps'], true)['erreur']));
    $anonyme = new Navigateur($base);
    verifierEgal('sans session → 401', 401, $anonyme->requete('POST', 'recettes/calcul-json', $donnees, ['Accept: application/json'])['code']);

    section('Droits : une collègue');
    $sarah = new Navigateur($base);
    $sarah->connecter('s.meziane@nutrition.dz', 'Demo@2026');
    $r = $sarah->get('recettes/voir&id=' . $id);
    verifier('elle consulte la recette (bibliothèque partagée)', $r['code'] === 200);
    verifier('… sans bouton Modifier / Supprimer', !str_contains($r['corps'], 'route=recettes/modifier') && !str_contains($r['corps'], 'route=recettes/supprimer'));
    verifierEgal('modifier la recette d\'un collègue → 403', 403, $sarah->get('recettes/modifier&id=' . $id)['code']);
    $jetonSarah = $sarah->jeton('recettes/liste');
    verifierEgal('POST de modification → 403', 403, $sarah->requete('POST', 'recettes/mettre-a-jour&id=' . $id, $base1 + ['csrf_jeton' => $jetonSarah])['code']);
    verifierEgal('POST de suppression → 403', 403, $sarah->requete('POST', 'recettes/supprimer&id=' . $id, ['csrf_jeton' => $jetonSarah])['code']);
    $r = $sarah->requete('POST', 'recettes/dupliquer&id=' . $id, ['csrf_jeton' => $jetonSarah]);
    $copieId = (int) $db->query("SELECT id FROM recette WHERE nom = 'Couscous test HTTP (copie)'")->fetchColumn();
    verifier('elle peut DUPLIQUER → redirection vers la modification de sa copie', $copieId > 0 && redirigeVers($r, 'recettes/modifier&id=' . $copieId));
    verifierEgal('elle peut modifier sa copie', 200, $sarah->get('recettes/modifier&id=' . $copieId)['code']);
    $r = $sarah->get('recettes/liste&auteur=moi&q=' . rawurlencode('test HTTP'));
    verifier('filtre « Mes recettes » : sa copie seulement', str_contains($r['corps'], 'Couscous test HTTP (copie)') && substr_count($r['corps'], 'class="carte carte-recette') === 1);

    section('Modification par l\'auteur');
    $jeton = $karim->jeton('recettes/modifier&id=' . $id);
    $r = $karim->requete('POST', 'recettes/mettre-a-jour&id=' . $id, array_merge($base1, ['csrf_jeton' => $jeton, 'nb_portions' => '4',
        'ingredients' => [['aliment_id' => $semoule, 'quantite' => '400']]]));
    verifier('modification → fiche', redirigeVers($r, 'recettes/voir&id=' . $id));
    $recette = Recette::trouverParId($id);
    verifier('ingrédients remplacés (1 ligne), 4 portions', count($recette->getIngredients()) === 1 && $recette->getNbPortions() === 4);

    section('RG05 : suppression d\'une recette planifiée');
    $db->exec("INSERT INTO utilisateur (nom, prenom, email, mot_de_passe, role) VALUES ('Patient', 'Recettes', 'patient.recettes@exemple.dz', 'x', 'patient')");
    $patientId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO patient (utilisateur_id, nutritionniste_id, sexe, date_naissance) VALUES ($patientId, $karimId, 'homme', '1980-01-01')");
    $db->exec("INSERT INTO programme (patient_id, nutritionniste_id, titre, date_debut, date_fin) VALUES ($patientId, $karimId, 'Programme test HTTP recettes', '2026-12-01', '2026-12-07')");
    $db->exec('INSERT INTO repas_programme (programme_id, date_repas, type_repas, recette_id) VALUES (' . $db->lastInsertId() . ", '2026-12-02', 'diner', $id)");
    $r = $karim->requete('POST', 'recettes/supprimer&id=' . $id, ['csrf_jeton' => $jeton]);
    verifier('suppression refusée → retour à la fiche', redirigeVers($r, 'recettes/voir&id=' . $id));
    verifier('message RG05 affiché', str_contains($karim->get('recettes/voir&id=' . $id)['corps'], 'Impossible de supprimer'));
    verifier('la recette existe toujours', Recette::trouverParId($id) !== null);
    $r = $sarah->requete('POST', 'recettes/supprimer&id=' . $copieId, ['csrf_jeton' => $jetonSarah]);
    verifier('recette non planifiée supprimée par son auteur', redirigeVers($r, 'recettes/liste') && Recette::trouverParId($copieId) === null);
    verifierEgal('fiche inexistante → 404', 404, $karim->get('recettes/voir&id=999999')['code']);
} finally {
    nettoyer($db);
}

section('Nettoyage');
verifierEgal('données de test supprimées', 0, (int) $db->query("SELECT COUNT(*) FROM recette WHERE nom LIKE '%test HTTP%'")->fetchColumn());

resume();
