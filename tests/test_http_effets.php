<?php

/**
 * Tests HTTP de la phase 8F, étape 2 (WAMP démarré, base de démonstration) :
 * - aperçu d'une recette (GET recettes/apercu-json) : équipe seulement, mêmes valeurs que Vitrine::resume() ;
 * - palette de commandes (GET recherche/palette-json) : RG15 (un nutritionniste ne trouve que SES patients),
 *   recettes et aliments, aucune donnée personnelle superflue ;
 * - visite guidée du patient : montrée tant que tour_vu_le est vide, POST compte/tour-vu-json (CSRF) ;
 * - gabarits : bouton et données de la palette, illustrations sur les cartes.
 *
 * La date de visite guidée de Yasmine est remise à sa valeur d'origine à la fin.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_effets.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Models\Recette;
use App\Models\Vitrine;

$db = Database::getConnexion();

$karim = new Navigateur($base);
$karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
$chef = new Navigateur($base);
$chef->connecter('chef@nutrition.dz', 'Demo@2026');
$yasmine = new Navigateur($base);
$yasmine->connecter('y.boudiaf@patient.dz', 'Demo@2026');
$visiteur = new Navigateur($base);

/** Requête JSON (en-tête Accept) : code et corps décodé. */
function json(Navigateur $n, string $methode, string $route, array $entetes = []): array
{
    $r = $n->requete($methode, $route, [], array_merge(['Accept: application/json'], $entetes));
    return ['code' => $r['code'], 'json' => json_decode($r['corps'], true), 'corps' => $r['corps']];
}

// ------------------------------------------------------------------
section('Aperçu d\'une recette (recettes/apercu-json)');
// ------------------------------------------------------------------
$couscous = Recette::trouverParNom('Couscous aux légumes et à la viande');
$r = json($karim, 'GET', 'recettes/apercu-json&id=' . $couscous->getId());
verifier('nutritionniste : 200 et mêmes valeurs que Vitrine::resume()', $r['code'] === 200 && ($r['json']['recette'] ?? null) == Vitrine::resume($couscous));
verifierEgal('… illustration « couscous »', 'couscous', $r['json']['recette']['illustration'] ?? null);
verifierEgal('chef : 200', 200, json($chef, 'GET', 'recettes/apercu-json&id=' . $couscous->getId())['code']);
verifierEgal('recette inexistante → 404', 404, json($karim, 'GET', 'recettes/apercu-json&id=999999999')['code']);
verifierEgal('identifiant invalide → 404', 404, json($karim, 'GET', 'recettes/apercu-json&id=abc')['code']);
verifierEgal('patient → 403', 403, json($yasmine, 'GET', 'recettes/apercu-json&id=' . $couscous->getId())['code']);
verifier('visiteur → pas de données (redirection vers la connexion)', json($visiteur, 'GET', 'recettes/apercu-json&id=' . $couscous->getId())['code'] !== 200);

// ------------------------------------------------------------------
section('Palette de commandes (recherche/palette-json)');
// ------------------------------------------------------------------
$r = json($karim, 'GET', 'recherche/palette-json&q=' . rawurlencode('Boudiaf'));
verifier('Karim cherche sa patiente « Boudiaf » → trouvée', $r['code'] === 200 && in_array('Yasmine Boudiaf', array_column($r['json']['patients'] ?? [], 'libelle'), true));
verifier('… lien vers son dossier', str_contains($r['json']['patients'][0]['url'] ?? '', 'route=patients/voir'));
$r = json($karim, 'GET', 'recherche/palette-json&q=' . rawurlencode('Hamidi'));
verifierEgal('RG15 : Karim cherche « Hamidi » (patiente de Sarah) → aucun patient', [], $r['json']['patients'] ?? null);
$r = json($chef, 'GET', 'recherche/palette-json&q=' . rawurlencode('Hamidi'));
verifier('… le chef, lui, la trouve', in_array('Lina Hamidi', array_column($r['json']['patients'] ?? [], 'libelle'), true));
$r = json($karim, 'GET', 'recherche/palette-json&q=couscous');
verifier('recettes : « couscous » → la recette du couscous', in_array('Couscous aux légumes et à la viande', array_column($r['json']['recettes'] ?? [], 'libelle'), true));
$r = json($karim, 'GET', 'recherche/palette-json&q=carotte');
verifier('aliments : « carotte » → au moins un aliment, 5 au plus', count($r['json']['aliments'] ?? []) >= 1 && count($r['json']['aliments']) <= 5);
verifier('… aucune adresse e-mail dans la réponse', !str_contains($r['corps'], '@'));
$r = json($karim, 'GET', 'recherche/palette-json&q=a');
verifierEgal('1 seule lettre → listes vides', ['patients' => [], 'recettes' => [], 'aliments' => []], $r['json']);
verifierEgal('patient → 403', 403, json($yasmine, 'GET', 'recherche/palette-json&q=couscous')['code']);
$html = $karim->get('tableau-de-bord/index')['corps'];
verifier('gabarit : bouton « Rechercher » et données de la palette', str_contains($html, 'data-ouvrir-palette') && str_contains($html, 'id="configEquipe"'));
verifier('… pages de Karim : « Tableau de bord » oui, « Nutritionnistes » (chef) non',
    str_contains($html, 'Tableau de bord') && preg_match('/data-pages="[^"]*Recettes/', $html) && !preg_match('/data-pages="[^"]*Nutritionnistes/', $html));
verifier('… pages du chef : « Nutritionnistes »', (bool) preg_match('/data-pages="[^"]*Nutritionnistes/', $chef->get('tableau-de-bord/index')['corps']));

// ------------------------------------------------------------------
section('Illustrations sur les cartes');
// ------------------------------------------------------------------
verifier('liste des recettes : une illustration par carte', substr_count($karim->get('recettes/liste')['corps'], 'class="illustration-carte"') >= 20);

// ------------------------------------------------------------------
section('Visite guidée du patient');
// ------------------------------------------------------------------
$idYasmine = (int) $db->query("SELECT id FROM utilisateur WHERE email = 'y.boudiaf@patient.dz'")->fetchColumn();
$origine = $db->query('SELECT tour_vu_le FROM utilisateur WHERE id = ' . $idYasmine)->fetchColumn();
try {
    $db->exec('UPDATE utilisateur SET tour_vu_le = NULL WHERE id = ' . $idYasmine);
    $html = $yasmine->get('patient/aujourdhui')['corps'];
    verifier('tour_vu_le vide → visite présente sur « Aujourd\'hui » (4 étapes, script)', str_contains($html, 'id="visiteGuidee"')
        && substr_count($html, 'data-etape-visite') === 4 && str_contains($html, 'js/visite-guidee.js'));
    verifier('… illustrations sur les cartes de repas', str_contains($html, 'class="illustration-repas"'));
    verifier('… pas de visite sur « Mon programme »', !str_contains($yasmine->get('patient/programme')['corps'], 'id="visiteGuidee"'));
    $jeton = $yasmine->jeton('patient/aujourdhui');
    verifierEgal('POST sans jeton → 403', 403, json($yasmine, 'POST', 'compte/tour-vu-json')['code']);
    verifier('… rien d\'enregistré', $db->query('SELECT tour_vu_le FROM utilisateur WHERE id = ' . $idYasmine)->fetchColumn() === null);
    verifierEgal('GET → 405', 405, json($yasmine, 'GET', 'compte/tour-vu-json')['code']);
    verifierEgal('nutritionniste → 403', 403, json($karim, 'POST', 'compte/tour-vu-json', ['X-CSRF-Token: ' . $karim->jeton('tableau-de-bord/index')])['code']);
    $r = json($yasmine, 'POST', 'compte/tour-vu-json', ['X-CSRF-Token: ' . $jeton]);
    verifier('POST avec jeton → 200, date enregistrée', $r['code'] === 200 && ($r['json']['ok'] ?? false) === true
        && $db->query('SELECT tour_vu_le FROM utilisateur WHERE id = ' . $idYasmine)->fetchColumn() !== null);
    $premiere = $db->query('SELECT tour_vu_le FROM utilisateur WHERE id = ' . $idYasmine)->fetchColumn();
    sleep(1);
    json($yasmine, 'POST', 'compte/tour-vu-json', ['X-CSRF-Token: ' . $jeton]);
    verifierEgal('2e envoi : la première date est gardée', $premiere, $db->query('SELECT tour_vu_le FROM utilisateur WHERE id = ' . $idYasmine)->fetchColumn());
    verifier('ensuite, plus de visite', !str_contains($yasmine->get('patient/aujourdhui')['corps'], 'id="visiteGuidee"'));
} finally {
    $remettre = $db->prepare('UPDATE utilisateur SET tour_vu_le = ? WHERE id = ?');
    $remettre->execute([$origine === false ? null : $origine, $idYasmine]);
}

resume();
