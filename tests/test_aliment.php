<?php

/**
 * Tests des modèles Aliment, Nutriment et CategorieAliment.
 *
 * Tout se passe dans une transaction annulée à la fin : la base « nutrition »
 * n'est pas modifiée. Les aliments créés ici sont FICTIFS (valeurs inventées
 * pour le test). Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_aliment.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Aliment;
use App\Models\CategorieAliment;
use App\Models\Nutriment;
use App\Models\Utilisateur;

$db = Database::getConnexion();
$db->beginTransaction();

try {
    $chef = Utilisateur::trouverParEmail('chef@nutrition.dz');
    $karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $sarah = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');

    section('Nutriments');
    $codes = array_map(fn (Nutriment $n) => $n->getCode(), Nutriment::trouverTous());
    verifierEgal('14 nutriments du cahier §4, dans l\'ordre', ['energie', 'proteines', 'glucides', 'sucres', 'lipides', 'ags',
        'fibres', 'sel', 'calcium', 'fer', 'magnesium', 'potassium', 'vit_c', 'vit_d'], $codes);
    verifierEgal('8 principaux', 8, count(Nutriment::trouverPrincipaux()));
    verifierEgal('6 secondaires', 6, count(Nutriment::trouverSecondaires()));

    section('Catégories');
    $categorie = new CategorieAliment();
    $categorie->setNom('Catégorie de test');
    $categorie->enregistrer();
    verifier('catégorie créée', $categorie->getId() !== null);
    verifierEgal('idParNomOuCreer retrouve la catégorie existante', $categorie->getId(), CategorieAliment::idParNomOuCreer('Catégorie de test'));
    verifier('catégorie vide', $categorie->estVide());

    section('Aliment personnalisé : NULL reste NULL, 0 reste 0');
    $aliment = new Aliment();
    $aliment->setNom('Frik de test, cru');
    $aliment->setCategorieId($categorie->getId());
    $aliment->setUnite('g');
    $aliment->setRemarque('Valeurs inventées pour un test automatique.');
    $aliment->setCreePar($karim->getId());
    $aliment->setValeur('energie', 350.0);
    $aliment->setValeur('proteines', 12.5);
    $aliment->setValeur('sucres', 0.0);        // connu et nul
    $aliment->setValeur('vit_d', null);        // inconnu
    $aliment->enregistrer();                   // les nutriments non fixés restent inconnus
    $relu = Aliment::trouverParId($aliment->getId());
    verifierEgal('énergie relue', 350.0, $relu->getValeur('energie'));
    verifierEgal('décimale relue', 12.5, $relu->getValeur('proteines'));
    verifier('0 reste 0 (et pas null)', $relu->getValeur('sucres') === 0.0);
    verifier('NULL reste NULL (et pas 0)', $relu->getValeur('vit_d') === null);
    verifier('nutriment jamais saisi → NULL', $relu->getValeur('calcium') === null);
    $lignes = (int) $db->query('SELECT COUNT(*) FROM aliment_nutriment WHERE aliment_id = ' . $aliment->getId())->fetchColumn();
    verifierEgal('une ligne par nutriment (14), inconnues comprises', 14, $lignes);
    $nulls = (int) $db->query('SELECT COUNT(*) FROM aliment_nutriment WHERE valeur_pour_100 IS NULL AND aliment_id = ' . $aliment->getId())->fetchColumn();
    verifierEgal('11 valeurs NULL en base', 11, $nulls);
    verifier('source personnalisée, créateur Karim', !$relu->estCiqual() && $relu->getCreePar() === $karim->getId());
    verifierEgal('nom du créateur', 'Karim Haddad', $relu->getCreateurNom());
    verifier('catégorie n\'est plus vide', !$categorie->estVide());
    verifierException('valeur négative refusée', InvalidArgumentException::class, fn () => $relu->setValeur('fer', -1.0));
    verifierException('unité inconnue refusée', InvalidArgumentException::class, fn () => $relu->setUnite('kg'));

    section('Modification : les valeurs sont remplacées');
    $relu->setValeur('energie', null);
    $relu->setValeur('calcium', 20.0);
    $relu->setNom('Frik de test, cru (modifié)');
    $relu->enregistrer();
    $relu2 = Aliment::trouverParId($aliment->getId());
    verifier('valeur passée de 350 à inconnue', $relu2->getValeur('energie') === null);
    verifierEgal('nouvelle valeur enregistrée', 20.0, $relu2->getValeur('calcium'));
    verifierEgal('nom modifié', 'Frik de test, cru (modifié)', $relu2->getNom());

    section('Droits de modification');
    verifier('le créateur (Karim) peut le modifier', $relu2->peutEtreModifiePar($karim));
    verifier('un autre nutritionniste (Sarah) ne peut pas', !$relu2->peutEtreModifiePar($sarah));
    verifier('le chef peut', $relu2->peutEtreModifiePar($chef));
    $db->exec("INSERT INTO aliment (nom, categorie_id, source, code_ciqual) VALUES ('Aliment Ciqual de test', {$categorie->getId()}, 'ciqual', 99999999)");
    $ciqual = Aliment::trouverParId((int) $db->lastInsertId());
    verifier('aliment Ciqual : modifiable par le chef', $ciqual->peutEtreModifiePar($chef));
    verifier('aliment Ciqual : pas par un nutritionniste', !$ciqual->peutEtreModifiePar($karim));

    section('Recherche');
    verifierEgal('recherche insensible à la casse et aux accents (« FRIK DE TÉST »)', 1, Aliment::compterRecherche('FRIK DE TÉST', null, null));
    verifierEgal('filtre par catégorie', 2, Aliment::compterRecherche('', $categorie->getId(), null));
    verifierEgal('filtre par source', 1, Aliment::compterRecherche('', $categorie->getId(), Aliment::SOURCE_CIQUAL));
    $page = Aliment::rechercher('de test', $categorie->getId(), null, 1);
    verifier('valeurs chargées dans la liste', count($page) === 2 && $page[1]->getValeur('calcium') === 20.0);
    verifierEgal('« _ » cherché littéralement', 0, Aliment::compterRecherche('_', $categorie->getId(), null));
    $rapide = Aliment::rechercheRapide('de test');
    verifier('recherche rapide : champs id, nom, unite, categorie, energie',
        $rapide !== [] && array_keys($rapide[0]) === ['id', 'nom', 'unite', 'categorie', 'energie']);
    $rapide = Aliment::rechercheRapide('frik de');
    verifierEgal('recherche rapide : le nom qui commence par le texte vient en premier', 'Frik de test, cru (modifié)', $rapide[0]['nom'] ?? null);
    verifier('recherche rapide : 15 résultats au plus', count(Aliment::rechercheRapide('a', 15)) <= 15);

    section('RG04 : suppression d\'un aliment utilisé dans une recette');
    $db->exec("INSERT INTO recette (nom, categorie_id, nb_portions, auteur_id) VALUES ('Chorba de test', 1, 4, {$karim->getId()})");
    $recetteId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO ingredient (recette_id, aliment_id, quantite) VALUES ($recetteId, {$aliment->getId()}, 100)");
    verifier('estUtilise() vrai', $relu2->estUtilise());
    try {
        $relu2->supprimer();
        verifier('suppression refusée', false, 'aucune exception');
    } catch (DomainException $e) {
        verifier('suppression refusée (DomainException)', true);
        verifier('le message cite la recette', str_contains($e->getMessage(), '« Chorba de test »'));
        echo '         message : ' . $e->getMessage() . "\n";
    }
    verifier('l\'aliment existe toujours', Aliment::trouverParId($aliment->getId()) !== null);
    $db->exec("DELETE FROM recette WHERE id = $recetteId");   // ses ingrédients partent en cascade
    verifier('plus utilisé après suppression de la recette', !$relu2->estUtilise());
    $relu2->supprimer();
    verifier('suppression acceptée', Aliment::trouverParId($aliment->getId()) === null);
    verifierEgal('ses valeurs sont supprimées en cascade', 0,
        (int) $db->query('SELECT COUNT(*) FROM aliment_nutriment WHERE aliment_id = ' . $aliment->getId())->fetchColumn());

    section('Catégorie : suppression seulement si vide');
    verifierException('catégorie non vide : suppression refusée', DomainException::class, fn () => $categorie->supprimer());
    $db->exec('DELETE FROM aliment WHERE id = ' . $ciqual->getId());
    $categorie->supprimer();
    verifier('catégorie vide supprimée', CategorieAliment::trouverParId($categorie->getId()) === null);

    section('Nouveau nutriment : valeur inconnue pour les aliments existants');
    $autre = new Aliment();
    $autre->setNom('Aliment témoin de test');
    $autre->setCategorieId(CategorieAliment::idParNomOuCreer('Catégorie de test 2'));
    $autre->setRemarque('Test.');
    $autre->setCreePar($chef->getId());
    $autre->setValeur('energie', 100.0);
    $autre->enregistrer();
    $zinc = new Nutriment();
    $zinc->setCode('zinc_test');
    $zinc->setNom('Zinc (test)');
    $zinc->setUnite('mg');
    $zinc->setOrdre(99);
    $zinc->enregistrer();
    $ligne = $db->query("SELECT COUNT(*) AS n, SUM(valeur_pour_100 IS NULL) AS inconnues FROM aliment_nutriment WHERE nutriment_id = {$zinc->getId()}")->fetch();
    verifier('une ligne NULL créée pour chaque aliment existant', (int) $ligne['n'] === (int) $ligne['inconnues'] && (int) $ligne['n'] >= 1);
    verifier('relu comme inconnu', Aliment::trouverParId($autre->getId())->getValeur('zinc_test') === null);
    verifier('le nouveau nutriment apparaît dans la liste', in_array('zinc_test', array_map(fn ($n) => $n->getCode(), Nutriment::trouverTous()), true));
    verifierException('le code d\'un nutriment ne peut plus être modifié', LogicException::class, fn () => $zinc->setCode('autre'));
} finally {
    $db->rollBack();
}

section('Nettoyage');
verifierEgal('transaction annulée : aucune donnée de test ne reste', 0,
    (int) $db->query("SELECT COUNT(*) FROM aliment WHERE nom LIKE '%de test%' OR nom LIKE '%témoin de test%'")->fetchColumn());

resume();
