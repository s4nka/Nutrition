<?php

/**
 * Tests HTTP du module Aliments et des paramètres du chef (WAMP doit être démarré).
 *
 * Des aliments FICTIFS sont créés en base pour le test (valeurs inventées)
 * puis supprimés à la fin. Si la table Ciqual a été importée, les temps de
 * réponse de la liste et de la recherche sont aussi mesurés.
 * Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_aliments.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Models\Aliment;
use App\Models\CategorieAliment;
use App\Models\Utilisateur;

$db = Database::getConnexion();

/** Supprime les données fictives de ce test (y compris celles d'un test interrompu). */
function nettoyer(PDO $db): void
{
    $db->exec("DELETE FROM recette WHERE nom = 'Recette test HTTP'");
    $db->exec("DELETE FROM aliment WHERE nom LIKE '%test HTTP%'");
    $db->exec("DELETE FROM categorie_aliment WHERE nom LIKE 'Catégorie test HTTP%'");
}
nettoyer($db);

$karimId = Utilisateur::trouverParEmail('k.haddad@nutrition.dz')->getId();
$sarahId = Utilisateur::trouverParEmail('s.meziane@nutrition.dz')->getId();
$categorieId = CategorieAliment::idParNomOuCreer('Catégorie test HTTP');

/** Crée un aliment fictif directement en base et renvoie son identifiant. */
function alimentFictif(string $nom, int $categorieId, ?int $creePar, ?int $codeCiqual = null): int
{
    $a = new Aliment();
    $a->setNom($nom);
    $a->setCategorieId($categorieId);
    $a->setRemarque('Aliment fictif pour un test automatique.');
    if ($creePar !== null) {
        $a->setCreePar($creePar);
    }
    $a->setValeur('energie', 350.0);
    $a->setValeur('proteines', 12.0);
    $a->enregistrer();
    if ($codeCiqual !== null) {   // transformé en aliment « Ciqual » fictif
        Database::getConnexion()->exec("UPDATE aliment SET source = 'ciqual', code_ciqual = $codeCiqual, cree_par = NULL WHERE id = {$a->getId()}");
    }
    return $a->getId();
}

$semouleKarim = alimentFictif('Semoule de blé test HTTP', $categorieId, $karimId);
$alimentSarah = alimentFictif('Aliment de Sarah test HTTP', $categorieId, $sarahId);
$alimentCiqual = alimentFictif('Aliment Ciqual test HTTP', $categorieId, null, 99999998);

try {
    section('Nutritionniste : consultation');
    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
    $r = $karim->get('aliments/liste');
    verifier('liste : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('entrée « Aliments » dans le menu', str_contains($r['corps'], 'route=aliments/liste'));
    verifier('pas d\'entrées « Administration » pour un nutritionniste', !str_contains($r['corps'], 'route=nutriments/liste'));
    $r = $karim->get('aliments/liste&q=semoule');
    verifier('recherche « semoule » : l\'aliment est trouvé', str_contains($r['corps'], 'Semoule de blé test HTTP'));
    $r = $karim->get('aliments/liste&q=' . rawurlencode('SÉMOULE DE BLE'));
    verifier('recherche insensible aux accents et à la casse (« SÉMOULE DE BLE »)', str_contains($r['corps'], 'Semoule de blé test HTTP'));
    $r = $karim->get('aliments/liste&q=semoule&source=ciqual&categorie=' . $categorieId);
    verifier('filtre source Ciqual : l\'aliment personnalisé disparaît', !str_contains($r['corps'], 'Semoule de blé test HTTP'));
    $r = $karim->get('aliments/liste&q=zzzzaucunaliment');
    verifier('aucun résultat : état vide avec « Effacer les filtres »', str_contains($r['corps'], 'Aucun aliment ne correspond'));
    $r = $karim->get('aliments/voir&id=' . $semouleKarim);
    verifier('fiche : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('fiche : énergie affichée « 350 kcal »', str_contains($r['corps'], "350\u{00A0}kcal"));
    verifier('fiche : valeur inconnue affichée « — » avec info-bulle', str_contains($r['corps'], 'title="Donnée non disponible"'));
    verifier('fiche : boutons Modifier / Supprimer pour son propre aliment', str_contains($r['corps'], 'route=aliments/modifier'));
    $r = $karim->get('aliments/voir&id=' . $alimentCiqual);
    verifier('fiche Ciqual : pas de bouton Modifier pour un nutritionniste', $r['code'] === 200 && !str_contains($r['corps'], 'route=aliments/modifier'));
    verifierEgal('fiche inexistante → 404', 404, $karim->get('aliments/voir&id=99999999')['code']);

    section('Nutritionniste : droits de modification');
    verifierEgal('modifier son propre aliment : 200', 200, $karim->get('aliments/modifier&id=' . $semouleKarim)['code']);
    verifierEgal('modifier un aliment Ciqual → 403', 403, $karim->get('aliments/modifier&id=' . $alimentCiqual)['code']);
    verifierEgal('modifier l\'aliment d\'une collègue → 403', 403, $karim->get('aliments/modifier&id=' . $alimentSarah)['code']);
    $jeton = $karim->jeton('aliments/liste');
    $r = $karim->requete('POST', 'aliments/mettre-a-jour&id=' . $alimentCiqual,
        ['csrf_jeton' => $jeton, 'nom' => 'Piraté', 'categorie_id' => $categorieId, 'unite' => 'g', 'remarque' => 'x']);
    verifierEgal('POST de modification d\'un aliment Ciqual → 403', 403, $r['code']);
    verifierEgal('… nom inchangé', 'Aliment Ciqual test HTTP', Aliment::trouverParId($alimentCiqual)->getNom());
    $r = $karim->requete('POST', 'aliments/supprimer&id=' . $alimentSarah, ['csrf_jeton' => $jeton]);
    verifierEgal('supprimer l\'aliment d\'une collègue → 403', 403, $r['code']);
    verifierEgal('supprimer sans jeton CSRF → 403', 403, $karim->requete('POST', 'aliments/supprimer&id=' . $semouleKarim)['code']);

    section('Nutritionniste : ajout d\'un aliment');
    $jeton = $karim->jeton('aliments/creer');
    $r = $karim->requete('POST', 'aliments/enregistrer', ['csrf_jeton' => $jeton, 'nom' => '', 'categorie_id' => '',
        'unite' => 'g', 'remarque' => '', 'valeur_energie' => '-5', 'valeur_proteines' => 'douze']);
    verifier('formulaire invalide réaffiché (200)', $r['code'] === 200);
    verifier('nom obligatoire', str_contains($r['corps'], 'Le nom est obligatoire.'));
    verifier('origine des valeurs obligatoire', str_contains($r['corps'], 'L&#039;origine des valeurs est obligatoire.'));
    verifier('valeur négative refusée', str_contains($r['corps'], 'La valeur doit être comprise entre 0 et 100'));
    verifier('valeur non numérique refusée', str_contains($r['corps'], 'Saisissez un nombre'));
    verifier('valeur saisie réaffichée', str_contains($r['corps'], 'value="douze"'));
    $r = $karim->requete('POST', 'aliments/enregistrer', ['csrf_jeton' => $jeton, 'nom' => 'Frik test HTTP',
        'categorie_id' => $categorieId, 'unite' => 'g', 'remarque' => 'Valeurs reprises d\'un aliment proche (test).',
        'valeur_energie' => '350', 'valeur_proteines' => '12,5', 'valeur_sucres' => '0', 'valeur_vit_d' => '']);
    verifier('aliment valide → redirection vers sa fiche', redirigeVers($r, 'aliments/voir&id=' . ($db->query("SELECT id FROM aliment WHERE nom = 'Frik test HTTP'")->fetchColumn() ?: 0)));
    $frik = Aliment::trouverParId((int) $db->query("SELECT id FROM aliment WHERE nom = 'Frik test HTTP'")->fetchColumn());
    verifier('virgule acceptée : 12,5 → 12.5', $frik !== null && $frik->getValeur('proteines') === 12.5);
    verifier('0 enregistré comme 0, vide comme inconnu', $frik !== null && $frik->getValeur('sucres') === 0.0 && $frik->getValeur('vit_d') === null);
    verifier('créateur = Karim, source personnalisée', $frik !== null && $frik->getCreePar() === $karimId && !$frik->estCiqual());

    section('RG04 : suppression d\'un aliment utilisé');
    $db->exec("INSERT INTO recette (nom, categorie_id, nb_portions, auteur_id) VALUES ('Recette test HTTP', 1, 2, $karimId)");
    $recetteId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO ingredient (recette_id, aliment_id, quantite) VALUES ($recetteId, {$frik->getId()}, 100)");
    $jeton = $karim->jeton('aliments/voir&id=' . $frik->getId());
    $r = $karim->requete('POST', 'aliments/supprimer&id=' . $frik->getId(), ['csrf_jeton' => $jeton]);
    verifier('suppression refusée → retour à la fiche', redirigeVers($r, 'aliments/voir&id=' . $frik->getId()));
    $r = $karim->get('aliments/voir&id=' . $frik->getId());
    verifier('message d\'erreur citant la recette', str_contains($r['corps'], 'Impossible de supprimer') && str_contains($r['corps'], 'Recette test HTTP'));
    verifier('la fiche liste la recette', str_contains($r['corps'], 'Recette test HTTP'));
    verifier('l\'aliment existe toujours', Aliment::trouverParId($frik->getId()) !== null);
    $r = $karim->requete('POST', 'aliments/mettre-a-jour&id=' . $frik->getId(), ['csrf_jeton' => $jeton, 'nom' => 'Frik test HTTP',
        'categorie_id' => $categorieId, 'unite' => 'ml', 'remarque' => 'Test.']);
    verifier('unité d\'un aliment utilisé : changement refusé', str_contains($r['corps'], 'L&#039;unité ne peut plus être changée'));
    $db->exec("DELETE FROM recette WHERE id = $recetteId");
    $r = $karim->requete('POST', 'aliments/supprimer&id=' . $frik->getId(), ['csrf_jeton' => $jeton]);
    verifier('aliment plus utilisé : suppression acceptée', redirigeVers($r, 'aliments/liste') && Aliment::trouverParId($frik->getId()) === null);

    section('Recherche JSON (auto-complétion)');
    $r = $karim->get('aliments/recherche-json&q=' . rawurlencode('semoule de blé test'));
    $json = json_decode($r['corps'], true);
    verifier('réponse JSON (200, application/json)', $r['code'] === 200 && stripos($r['entetes'], 'Content-Type: application/json') !== false);
    $premier = $json['resultats'][0] ?? [];
    verifierEgal('champs du résultat', ['id', 'nom', 'unite', 'categorie', 'energie', 'energie_texte'], array_keys($premier));
    // json_encode(350.0) écrit « 350 » : on compare donc des nombres, pas des types.
    verifier('valeurs du résultat', ($premier['id'] ?? 0) === $semouleKarim && (float) ($premier['energie'] ?? -1) === 350.0
        && ($premier['unite'] ?? '') === 'g');
    verifierEgal('moins de 2 caractères → liste vide', ['resultats' => []], json_decode($karim->get('aliments/recherche-json&q=s')['corps'], true));
    verifier('15 résultats au plus', count(json_decode($karim->get('aliments/recherche-json&q=' . rawurlencode('e '))['corps'], true)['resultats']) <= 15);
    $anonyme = new Navigateur($base);
    $r = $anonyme->get('aliments/recherche-json&q=semoule');
    verifier('sans session → 401 en JSON (pas de redirection)', $r['code'] === 401 && isset(json_decode($r['corps'], true)['erreur']));

    section('Chef : aliments Ciqual et paramètres');
    $chef = new Navigateur($base);
    $chef->connecter('chef@nutrition.dz', 'Demo@2026');
    $r = $chef->get('aliments/modifier&id=' . $alimentCiqual);
    verifier('le chef modifie un aliment Ciqual : 200, unité verrouillée à 100 g', $r['code'] === 200 && str_contains($r['corps'], 'Ciqual : toujours 100 g'));
    foreach (['nutriments/liste', 'nutriments/creer', 'categories-aliments/liste', 'aliments/creer'] as $route) {
        $r = $chef->get($route);
        verifier("$route : 200 sans erreur PHP", $r['code'] === 200 && sansErreurPhp($r['corps']), 'HTTP ' . $r['code']);
    }
    $energieId = (int) $db->query("SELECT id FROM nutriment WHERE code = 'energie'")->fetchColumn();
    $r = $chef->get('nutriments/modifier&id=' . $energieId);
    verifier('modifier un nutriment : le code est affiché mais non modifiable', $r['code'] === 200 && str_contains($r['corps'], 'value="energie" disabled'));
    $jeton = $chef->jeton('nutriments/liste');
    $r = $chef->requete('POST', 'nutriments/enregistrer', ['csrf_jeton' => $jeton, 'code' => 'Énergie!', 'nom' => '', 'unite' => 'tonne', 'ordre' => 'x']);
    verifier('nouveau nutriment invalide : erreurs affichées', $r['code'] === 200 && str_contains($r['corps'], 'Le code doit commencer par une lettre'));
    $r = $chef->requete('POST', 'nutriments/enregistrer', ['csrf_jeton' => $jeton, 'code' => 'energie', 'nom' => 'Doublon', 'unite' => 'kcal', 'ordre' => '1']);
    verifier('code déjà utilisé refusé', str_contains($r['corps'], 'Ce code est déjà utilisé'));
    $r = $chef->requete('POST', 'categories-aliments/supprimer&id=' . $categorieId, ['csrf_jeton' => $jeton]);
    verifier('catégorie non vide : suppression refusée avec message',
        redirigeVers($r, 'categories-aliments/liste') && str_contains($chef->get('categories-aliments/liste')['corps'], 'contient encore des aliments'));
    $r = $chef->requete('POST', 'categories-aliments/enregistrer', ['csrf_jeton' => $jeton, 'nom' => 'Catégorie test HTTP vide']);
    $videId = (int) $db->query("SELECT id FROM categorie_aliment WHERE nom = 'Catégorie test HTTP vide'")->fetchColumn();
    verifier('catégorie ajoutée', redirigeVers($r, 'categories-aliments/liste') && $videId > 0);
    $r = $chef->requete('POST', 'categories-aliments/renommer&id=' . $videId, ['csrf_jeton' => $jeton, 'nom' => 'Catégorie test HTTP renommée']);
    verifier('catégorie renommée', CategorieAliment::trouverParId($videId)?->getNom() === 'Catégorie test HTTP renommée');
    $r = $chef->requete('POST', 'categories-aliments/renommer&id=' . $videId, ['csrf_jeton' => $jeton, 'nom' => 'Catégorie test HTTP']);
    verifier('renommage vers un nom existant refusé', CategorieAliment::trouverParId($videId)?->getNom() === 'Catégorie test HTTP renommée');
    $r = $chef->requete('POST', 'categories-aliments/supprimer&id=' . $videId, ['csrf_jeton' => $jeton]);
    verifier('catégorie vide supprimée', CategorieAliment::trouverParId($videId) === null);
    verifierEgal('un nutritionniste sur les paramètres → 403', 403, $karim->get('nutriments/liste')['code']);
    verifierEgal('… et sur les catégories → 403', 403, $karim->get('categories-aliments/liste')['code']);

    section('Performance (table Ciqual importée)');
    $nbAliments = (int) $db->query('SELECT COUNT(*) FROM aliment')->fetchColumn();
    if ($nbAliments < 1000) {
        echo "  IGNORÉ : seulement $nbAliments aliment(s) en base — la table Ciqual n'est pas encore importée.\n";
    } else {
        $mesurer = function (string $route) use ($karim): float {
            $debut = microtime(true);
            $karim->get($route);
            return (microtime(true) - $debut) * 1000;
        };
        foreach (['aliments/liste', 'aliments/liste&q=pomme', 'aliments/liste&page=100', 'aliments/recherche-json&q=semoule',
            'aliments/recherche-json&q=' . rawurlencode('pois chiche')] as $route) {
            $duree = min($mesurer($route), $mesurer($route));   // meilleur de deux mesures
            verifier(sprintf('%s : %d ms (< 500 ms) avec %d aliments', $route, $duree, $nbAliments), $duree < 500);
        }
    }
} finally {
    nettoyer($db);
}

section('Nettoyage');
verifierEgal('aliments fictifs supprimés', 0, (int) $db->query("SELECT COUNT(*) FROM aliment WHERE nom LIKE '%test HTTP%'")->fetchColumn());

resume();
