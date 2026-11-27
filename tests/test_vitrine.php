<?php

/**
 * Tests de la page d'accueil interactive (phase 8F) :
 * - IllustrationPlat (choix du dessin d'un plat), Vitrine (données publiques, calcul du couscous,
 *   répartition des macronutriments, regroupement des ingrédients), CacheFichier ;
 * - point d'accès public GET accueil/plats-json (données exactes, aucune donnée personnelle, 405 en POST) ;
 * - page d'accueil (démonstration, « Du plat aux chiffres », bandeau des plats, questions, aucune ressource externe).
 *
 * Lecture seule sur la base de démonstration. Prérequis : installation complète, WAMP démarré.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_vitrine.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\CacheFichier;
use App\Core\Format;
use App\Models\IllustrationPlat;
use App\Models\Recette;
use App\Models\Vitrine;

const TOLERANCE = 0.000001;

// ------------------------------------------------------------------
section('IllustrationPlat : dessin d\'un plat');
// ------------------------------------------------------------------
verifierEgal('« Couscous aux légumes et à la viande » → couscous', 'couscous', IllustrationPlat::pour('Couscous aux légumes et à la viande', 'Plat principal'));
verifierEgal('« Chorba frik » → chorba', 'chorba', IllustrationPlat::pour('Chorba frik', 'Soupe'));
verifierEgal('« Rechta » → rechta', 'rechta', IllustrationPlat::pour('Rechta', 'Plat principal'));
verifierEgal('« Chakhchoukha » → chakhchoukha', 'chakhchoukha', IllustrationPlat::pour('Chakhchoukha', 'Plat principal'));
verifierEgal('« Msemen » → msemen', 'msemen', IllustrationPlat::pour('Msemen', 'Pain / galette'));
verifierEgal('« Sardines grillées » → poisson', 'poisson', IllustrationPlat::pour('Sardines grillées', 'Plat principal'));
verifierEgal('« Collation dattes, lben et amandes » → dattes-lben', 'dattes-lben', IllustrationPlat::pour('Collation dattes, lben et amandes', 'Collation'));
verifierEgal('« Café au lait et kesra » → kesra (et pas café)', 'kesra', IllustrationPlat::pour('Café au lait et kesra', 'Petit-déjeuner'));
verifierEgal('accents et majuscules ignorés (« CRUDITÉS ») → salade', 'salade', IllustrationPlat::pour('Salade de CRUDITÉS', ''));
verifierEgal('nom inconnu → d\'après la catégorie « Entrée / salade »', 'salade', IllustrationPlat::pour('Plat mystère', 'Entrée / salade'));
verifierEgal('nom et catégorie inconnus → tajine', 'tajine', IllustrationPlat::pour('Plat mystère', 'Inconnue'));
verifierEgal('fichier d\'un dessin', 'img/plats/chorba.svg', IllustrationPlat::fichier('chorba'));
verifierEgal('dessin inconnu → tajine (jamais de chemin construit avec un texte libre)', 'img/plats/tajine.svg', IllustrationPlat::fichier('../config'));
$manquants = array_filter(array_keys(IllustrationPlat::DESSINS), fn (string $d): bool => !is_file(RACINE . '/assets/' . IllustrationPlat::fichier($d)));
verifier('les 11 fichiers SVG existent', $manquants === [], implode(', ', $manquants));
$tropLourds = array_filter(glob(RACINE . '/assets/img/plats/*.svg'), fn (string $f): bool => filesize($f) > 3000);
verifier('chaque illustration pèse moins de 3 Ko', $tropLourds === [], implode(', ', array_map('basename', $tropLourds)));

// ------------------------------------------------------------------
section('Vitrine : répartition des macronutriments et regroupement');
// ------------------------------------------------------------------
$r = Vitrine::repartitionMacros(['proteines' => 10.0, 'glucides' => 20.0, 'lipides' => 10.0]);
// 10 × 4 = 40 kcal, 20 × 4 = 80 kcal, 10 × 9 = 90 kcal ; total 210 → 19,0 %, 38,1 %, 42,9 %
verifierEgal('P 10 g, G 20 g, L 10 g → 19,0 / 38,1 / 42,9 %', ['proteines' => 19.0, 'glucides' => 38.1, 'lipides' => 42.9], $r);
verifier('… la somme fait 100 % (à l\'arrondi près)', abs(array_sum($r) - 100) < 0.2);
verifierEgal('une valeur inconnue → null (pas de part inventée)', null, Vitrine::repartitionMacros(['proteines' => 10.0, 'glucides' => null, 'lipides' => 5.0]));
verifierEgal('tout à zéro → null', null, Vitrine::repartitionMacros(['proteines' => 0.0, 'glucides' => 0.0, 'lipides' => 0.0]));
$g = Vitrine::regrouperIngredients([
    ['nom' => 'A', 'contribution' => 10.0], ['nom' => 'B', 'contribution' => 50.0], ['nom' => 'C', 'contribution' => null],
    ['nom' => 'D', 'contribution' => 30.0], ['nom' => 'E', 'contribution' => 5.0],
], 2);
verifierEgal('les 2 plus énergétiques, dans l\'ordre (B, D)', ['B', 'D'], array_column($g['principaux'], 'nom'));
verifierEgal('… les 3 autres regroupés : 3 ingrédients, 15 kcal (inconnu compté 0)', ['nombre' => 3, 'contribution' => 15.0], $g['autres']);
verifierEgal('nom court d\'un aliment Ciqual', 'Graine de couscous', Vitrine::nomCourt('Graine de couscous (semoule de blé dur précuite), à cuire'));
verifierEgal('nom court : « Carotte, crue » → « Carotte »', 'Carotte', Vitrine::nomCourt('Carotte, crue'));

// ------------------------------------------------------------------
section('Vitrine::plats() : données publiques de la bibliothèque');
// ------------------------------------------------------------------
$plats = Vitrine::plats();
verifierEgal('autant de plats que de recettes', Recette::compterRecherche('', null, null, null), count($plats));
$clesAttendues = ['id', 'nom', 'categorie', 'origine', 'illustration', 'portions_recette', 'valeurs', 'repartition', 'incomplet', 'vedette'];
verifier('exactement les champs publics prévus (ni auteur, ni description)', array_keys($plats[0]) === $clesAttendues, implode(', ', array_keys($plats[0])));
$parNom = array_column($plats, null, 'nom');
$couscous = Recette::trouverParNom('Couscous aux légumes et à la viande');
$attendu = $couscous->calculerApportsParPortion();
$ok = true;
foreach (Vitrine::NUTRIMENTS as $code) {
    $ok = $ok && abs($parNom[$couscous->getNom()]['valeurs'][$code] - round($attendu->get($code), 2)) < TOLERANCE;
}
verifier('couscous : valeurs par portion = Recette::calculerApportsParPortion() (arrondi à 0,01)', $ok);
$vedettes = array_values(array_filter($plats, fn (array $p): bool => $p['vedette'] > 0));
usort($vedettes, fn (array $a, array $b): int => $a['vedette'] <=> $b['vedette']);
verifierEgal('5 plats vedettes, dans l\'ordre (couscous, chorba frik, rechta, chakhchoukha, msemen)',
    ['Couscous aux légumes et à la viande', 'Chorba frik', 'Rechta', 'Chakhchoukha', 'Msemen'],
    array_column($vedettes, 'nom'));
$sommesOk = array_filter($plats, fn ($p) => $p['repartition'] !== null && abs(array_sum($p['repartition']) - 100) > 0.2);
verifier('toutes les répartitions font 100 %', $sommesOk === []);

// ------------------------------------------------------------------
section('Vitrine::detailCalcul() : « Du plat aux chiffres »');
// ------------------------------------------------------------------
$detail = Vitrine::detailCalcul('Couscous');
verifierEgal('recette trouvée par le début de son nom', 'Couscous aux légumes et à la viande', $detail['nom']);
verifierEgal('autant d\'ingrédients que la recette', count($couscous->getIngredients()), count($detail['ingredients']));
$somme = array_sum(array_column($detail['ingredients'], 'contribution'));
verifier('somme des contributions = total de la recette', abs($somme - $detail['total']) < TOLERANCE, $somme . ' / ' . $detail['total']);
verifier('portion = total ÷ nombre de portions', abs($detail['par_portion'] - $detail['total'] / $detail['portions']) < TOLERANCE);
$premier = $detail['ingredients'][0];
verifier('contribution = valeur pour 100 × quantité ÷ 100 (1er ingrédient)', abs($premier['contribution'] - $premier['pour_100'] * $premier['quantite'] / 100) < TOLERANCE);
$total = $detail['regroupement']['autres']['contribution'] + array_sum(array_column($detail['regroupement']['principaux'], 'contribution'));
verifier('6 principaux + « autres » = total', count($detail['regroupement']['principaux']) === 6 && abs($total - $detail['total']) < TOLERANCE);
verifierEgal('recette inconnue → null', null, Vitrine::detailCalcul('Zzz plat inexistant'));

// ------------------------------------------------------------------
section('CacheFichier');
// ------------------------------------------------------------------
CacheFichier::oublier('test-vitrine');
$appels = 0;
$calcul = function () use (&$appels): array { $appels++; return ['valeur' => 42, 'texte' => 'Été']; };
$premiere = CacheFichier::obtenir('test-vitrine', 60, $calcul);
$seconde = CacheFichier::obtenir('test-vitrine', 60, $calcul);
verifier('1er appel : calcul ; 2e appel : lu dans le cache (1 seul calcul)', $appels === 1 && $premiere === $seconde && $seconde['texte'] === 'Été');
CacheFichier::obtenir('test-vitrine', 0, $calcul);
verifierEgal('durée 0 → recalcul', 2, $appels);
CacheFichier::oublier('test-vitrine');
verifier('oublier() supprime le fichier', !is_file(RACINE . '/cache/test-vitrine.json'));
verifier('le dossier cache/ est interdit au web (.htaccess)', str_contains((string) @file_get_contents(RACINE . '/cache/.htaccess'), 'Require all denied'));

// ------------------------------------------------------------------
section('Point d\'accès public accueil/plats-json');
// ------------------------------------------------------------------
$visiteur = new Navigateur($base);
$rep = $visiteur->get('accueil/plats-json');
$json = json_decode($rep['corps'], true);
verifier('GET sans être connecté → 200, JSON', $rep['code'] === 200 && str_contains($rep['entetes'], 'application/json') && is_array($json));
verifierEgal('… les ' . count($plats) . ' plats', count($plats), count($json['plats'] ?? []));
verifier('… mêmes valeurs que Vitrine::plats()', ($json['plats'] ?? []) == $plats);
verifier('… aucune donnée personnelle (ni « @ », ni « auteur », ni « patient »)', !preg_match('/@|auteur|patient/i', $rep['corps']));
verifierEgal('POST → 405', 405, $visiteur->requete('POST', 'accueil/plats-json', ['x' => '1'])['code']);
$patient = new Navigateur($base);
$patient->connecter('y.boudiaf@patient.dz', 'Demo@2026');
verifierEgal('utilisateur connecté → 200 aussi (données publiques)', 200, $patient->get('accueil/plats-json')['code']);

// ------------------------------------------------------------------
section('Page d\'accueil');
// ------------------------------------------------------------------
$html = $visiteur->get('accueil/index')['corps'];
verifier('démonstration : carte, 5 puces de plats et liste « Autre plat »', str_contains($html, 'Composez votre assiette')
    && substr_count($html, 'class="puce-plat') === 5 && substr_count($html, '<option value="') === count($plats) + 1);   // + « Autre plat de la bibliothèque… »
verifier('… valeurs de départ écrites par le serveur (couscous, 1 portion)',
    str_contains($html, 'data-demo-valeur="energie">' . Format::nombre($parNom['Couscous aux légumes et à la viande']['valeurs']['energie'], 0) . '<'));
verifier('« Du plat aux chiffres » : total et portion du couscous', str_contains($html, Format::valeur($detail['total'], 'kcal'))
    && str_contains($html, Format::valeur($detail['par_portion'], 'kcal')) && str_contains($html, '÷ 6 portions'));
verifier('bandeau : « ' . count($plats) . ' plats analysés », copie cachée aux lecteurs d\'écran',
    str_contains($html, count($plats) . ' plats analysés') && substr_count($html, '<ul class="defilant-piste list-unstyled" aria-hidden="true">') === 2);
verifierEgal('8 questions fréquentes', 8, substr_count($html, 'class="accordion-item"'));
verifier('aucun avis ni témoignage inventé', !preg_match('/témoignage|avis client|★|étoiles|\b\d[,.]\d\s*\/\s*5\b/iu', $html));
verifier('aucune ressource externe', !preg_match('/(src|href)="https?:\/\//', $html));
verifier('illustrations des plats en local', str_contains($html, 'assets/img/plats/couscous.svg'));
verifierEgal('un seul h1', 1, substr_count($html, '<h1'));

resume();
