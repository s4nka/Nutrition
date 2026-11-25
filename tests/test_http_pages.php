<?php

/**
 * Tour de TOUTES les pages principales (phase 7, finitions) — WAMP doit être démarré.
 *
 * Pour chaque rôle (chef, nutritionniste, patient) et chaque page :
 * - HTTP 200, aucune erreur PHP dans le HTML ;
 * - titre au format « Page — Nutrition » ;
 * - exactement une entrée de menu active (équipe : menu latéral ; patient : navigation du bas) ;
 * - fil d'Ariane présent sur les pages de l'équipe (sauf le tableau de bord, page d'accueil) ;
 * - aucune ressource externe (CDN) ;
 * - aucun mot anglais courant dans le texte visible ni dans les attributs lus par les
 *   lecteurs d'écran (aria-label, title, placeholder, alt).
 *
 * Les identifiants viennent des données de démonstration (lecture seule : rien n'est modifié).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_pages.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;

$db = Database::getConnexion();
$premier = fn (string $sql) => (int) $db->query($sql)->fetchColumn();

/** Mots anglais d'interface à ne jamais afficher (mots entiers, insensible à la casse). */
const MOTS_ANGLAIS = ['Save', 'Cancel', 'Delete', 'Edit', 'Search', 'Loading', 'Submit', 'Back', 'Next', 'Previous',
    'Close', 'Home', 'Settings', 'Logout', 'Login', 'Dashboard', 'Welcome', 'Yes', 'Add', 'Remove', 'Update',
    'Create', 'View', 'Print', 'Error', 'Success', 'Warning', 'Password', 'Username', 'Required', 'Toggle navigation',
    'Show', 'Hide', 'Filter', 'Clear', 'Reset', 'Week', 'Today', 'Breakfast', 'Lunch', 'Dinner', 'Snack', 'None', 'Untitled'];

/** Texte visible + attributs lus par les lecteurs d'écran, sans les balises, scripts et styles. */
function texteVisible(string $html): string
{
    $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#si', ' ', $html);
    preg_match_all('/\s(?:aria-label|title|placeholder|alt)="([^"]*)"/', $html, $attributs);
    $texte = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return $texte . ' ' . html_entity_decode(implode(' ', $attributs[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function motsAnglais(string $html): array
{
    $texte = texteVisible($html);
    return array_values(array_filter(MOTS_ANGLAIS, fn (string $mot) => preg_match('/(?<![\p{L}-])' . preg_quote($mot, '/') . '(?![\p{L}-])/u', $texte)));
}

/** Vérifie une page selon les règles communes. */
function verifierPage(Navigateur $n, string $route, string $espace, bool $filAriane = true): void
{
    $p = $n->get($route);
    $html = $p['corps'];
    $ok200 = $p['code'] === 200 && sansErreurPhp($html);
    preg_match('/<title>(.*?)<\/title>/s', $html, $t);
    $titre = html_entity_decode($t[1] ?? '', ENT_QUOTES, 'UTF-8');
    $titreOk = (bool) preg_match('/^\S.* — Nutrition$/u', $titre);
    if ($espace === 'equipe') {
        // Seulement le menu latéral (les onglets d'un programme sont aussi des « nav-link »).
        preg_match('/<nav class="menu-principal".*?<\/nav>/s', $html, $m);
        $actifs = substr_count($m[0] ?? '', 'class="nav-link active"');
    } else {
        preg_match('/<nav class="navigation-patient".*?<\/nav>/s', $html, $m);
        $actifs = substr_count($m[0] ?? '', 'class="active"');
    }
    $arianeOk = !$filAriane || str_contains($html, 'class="breadcrumb"');
    $externe = (bool) preg_match('/(src|href)="https?:\/\//', $html);
    $anglais = motsAnglais($html);
    verifier("$route : 200, titre « $titre », menu actif ($actifs)" . ($filAriane ? ', fil d\'Ariane' : '') . ', sans anglais',
        $ok200 && $titreOk && $actifs === 1 && $arianeOk && !$externe && $anglais === [],
        "code {$p['code']}" . ($ok200 ? '' : ' / erreur PHP') . ($titreOk ? '' : ' / titre') . ($arianeOk ? '' : ' / fil d\'Ariane')
        . ($externe ? ' / ressource externe' : '') . ($anglais === [] ? '' : ' / anglais : ' . implode(', ', $anglais)));
}

$programmeActif = $premier("SELECT pr.id FROM programme pr JOIN patient pa ON pa.utilisateur_id = pr.patient_id
    JOIN utilisateur u ON u.id = pa.nutritionniste_id WHERE u.email = 'k.haddad@nutrition.dz' AND pr.statut = 'actif' ORDER BY pr.id LIMIT 1");
$patientKarim = $premier("SELECT pa.utilisateur_id FROM patient pa JOIN utilisateur u ON u.id = pa.nutritionniste_id WHERE u.email = 'k.haddad@nutrition.dz' ORDER BY 1 LIMIT 1");
$recette = $premier("SELECT id FROM recette WHERE nom = 'Couscous aux légumes et à la viande'");
$aliment = $premier('SELECT aliment_id FROM ingredient WHERE recette_id = ' . $recette . ' ORDER BY id LIMIT 1');
$nutritionniste = $premier("SELECT id FROM utilisateur WHERE email = 'k.haddad@nutrition.dz'");
$nutriment = $premier('SELECT MIN(id) FROM nutriment');
$repasYasmine = $premier("SELECT rp.id FROM repas_programme rp JOIN programme pr ON pr.id = rp.programme_id
    JOIN utilisateur u ON u.id = pr.patient_id WHERE u.email = 'y.boudiaf@patient.dz' AND pr.statut = 'actif' ORDER BY rp.date_repas, rp.id LIMIT 1");

// ==================================================================
section('Nutritionniste (Karim Haddad)');
// ==================================================================
$karim = new Navigateur($base);
$karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
verifierPage($karim, 'tableau-de-bord/index', 'equipe', false);
foreach (['patients/liste', 'patients/voir&id=' . $patientKarim, 'patients/modifier&id=' . $patientKarim, 'patients/creer',
          'programmes/liste', 'programmes/voir&id=' . $programmeActif, 'programmes/suivi&id=' . $programmeActif,
          'programmes/modifier&id=' . $programmeActif, 'programmes/creer&patient=' . $patientKarim,
          'recherche/repas', 'recherche/repas&energie_max=500&tri=energie',
          'recettes/liste', 'recettes/liste&q=zzzz', 'recettes/voir&id=' . $recette, 'recettes/creer',
          'aliments/liste', 'aliments/liste&q=semoule', 'aliments/voir&id=' . $aliment, 'aliments/creer',
          'compte/index'] as $route) {
    verifierPage($karim, $route, 'equipe');
}

// ==================================================================
section('Chef (Dr Amina Benali)');
// ==================================================================
$chef = new Navigateur($base);
$chef->connecter('chef@nutrition.dz', 'Demo@2026');
verifierPage($chef, 'tableau-de-bord/index', 'equipe', false);
foreach (['nutritionnistes/liste', 'nutritionnistes/voir&id=' . $nutritionniste, 'nutritionnistes/modifier&id=' . $nutritionniste,
          'nutritionnistes/creer', 'nutriments/liste', 'nutriments/modifier&id=' . $nutriment, 'nutriments/creer',
          'categories-aliments/liste', 'patients/liste', 'programmes/liste', 'recherche/repas', 'recettes/modifier&id=' . $recette,
          'demandes/liste', 'demandes/voir&id=' . $premier('SELECT MIN(id) FROM demande')] as $route) {
    verifierPage($chef, $route, 'equipe');
}

// ==================================================================
section('Patiente (Yasmine Boudiaf)');
// ==================================================================
$yasmine = new Navigateur($base);
$yasmine->connecter('y.boudiaf@patient.dz', 'Demo@2026');
foreach (['patient/aujourdhui', 'patient/programme', 'patient/repas&id=' . $repasYasmine, 'patient/historique',
          'patient/demandes', 'patient/nouvelle-demande', 'compte/index'] as $route) {
    verifierPage($yasmine, $route, 'patient', false);
}

// ==================================================================
section('Pages publiques et pages d\'erreur');
// ==================================================================
$visiteur = new Navigateur($base);
$p = $visiteur->get('auth/connexion');
verifier('connexion : 200, titre « Connexion — Nutrition », sans anglais',
    $p['code'] === 200 && str_contains($p['corps'], '<title>Connexion — Nutrition</title>') && motsAnglais($p['corps']) === [],
    implode(', ', motsAnglais($p['corps'])));
$p = $karim->get('page/inconnue');
verifier('page inconnue : 404 en français, sans anglais', $p['code'] === 404 && str_contains($p['corps'], 'introuvable') && motsAnglais($p['corps']) === [],
    implode(', ', motsAnglais($p['corps'])));
$p = $karim->get('nutritionnistes/liste');
verifier('page interdite : 403 en français, sans anglais', $p['code'] === 403 && motsAnglais($p['corps']) === [], implode(', ', motsAnglais($p['corps'])));

resume();
