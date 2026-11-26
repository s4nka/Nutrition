<?php

/**
 * Tests HTTP de la phase 7 (WAMP doit être démarré) : « Rechercher un repas » et tableaux de bord.
 *
 * - Recherche : page 200 sans erreur PHP pour un nutritionniste et le chef, résultats filtrés
 *   (valeurs par portion affichées, colonnes filtrées mises en évidence), tri, erreur de saisie
 *   réaffichée en français, état vide, XSS échappé, aucune ressource externe ; programmes proposés
 *   dans « Ajouter au programme… » = ceux de SES patients (RG15) ; programme d'une collègue passé
 *   dans l'URL ignoré ; ajout réel par le point d'accès JSON ; compte patient → 403 ; sans session → connexion.
 * - Fenêtre d'ajout de l'éditeur (programmes/recettes-json) : nouveaux critères, 422 si critère invalide.
 * - Tableaux de bord : indicateurs, sections, actions rapides ; chef : tableau par nutritionniste
 *   et graphique Chart.js local ; nutritionniste : pas de tableau par nutritionniste.
 *
 * Données de test (une recette, un patient et son brouillon) créées puis supprimées à la fin.
 * Prérequis : installation complète de démonstration.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_recherche.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Models\Aliment;
use App\Models\CategorieRecette;
use App\Models\Ingredient;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\Utilisateur;

$db = Database::getConnexion();

/** Supprime les données de test (seulement pour les tests). */
function nettoyer(PDO $db): void
{
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%@http-recherche.test') AS t";
    $db->exec("DELETE FROM programme WHERE patient_id IN ($ids)");
    // Historique et demandes des patients de test (phase 8A), avant les patients eux-mêmes.
    $db->exec("DELETE FROM retour_programme WHERE patient_id IN ($ids)");   // phase 8C
    $db->exec("DELETE FROM affectation WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM demande WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($ids)");
    $db->exec("DELETE FROM recette WHERE nom LIKE '%recherche http test%'");
}
nettoyer($db);

function jour(int $decalage): string
{
    return (new DateTimeImmutable('today'))->modify(($decalage >= 0 ? '+' : '') . $decalage . ' days')->format('Y-m-d');
}

/** Requête JSON (fetch) : en-tête Accept, jeton CSRF facultatif. @return array{code: int, json: ?array} */
function appelJson(Navigateur $n, string $methode, string $route, array $donnees = [], ?string $jeton = null): array
{
    $entetes = ['Accept: application/json'];
    if ($jeton !== null) {
        $entetes[] = 'X-CSRF-Token: ' . $jeton;
    }
    $r = $n->requete($methode, $route, $donnees, $entetes);
    return ['code' => $r['code'], 'json' => json_decode($r['corps'], true)];
}

/** Valeurs des options de la liste « Programme » de la fenêtre « Ajouter au programme… ». */
function programmesProposes(string $html): array
{
    if (!preg_match('/<select[^>]*id="ajoutProgramme".*?<\/select>/s', $html, $m)) {
        return [];
    }
    preg_match_all('/<option value="(\d+)"/', $m[0], $o);
    return array_map('intval', $o[1]);
}

try {
    $karimModele = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $sarahModele = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');

    // Recette au nom piégé (XSS) : 100 g de semoule Ciqual, 1 portion.
    $semoule = Aliment::rechercher('semoule', null, null, 1)[0] ?? null;
    $piege = new Recette();
    $piege->setNom('<script>alert(1)</script> recherche http test');
    $piege->setCategorieId(CategorieRecette::trouverParNom('Plat principal')->getId());
    $piege->setNbPortions(1);
    $piege->setAuteurId($karimModele->getId());
    $piege->setIngredients([new Ingredient($semoule, 100.0)]);
    $piege->enregistrer();

    // Patient de test de Karim, avec un brouillon (pour l'ajout depuis la recherche).
    $patient = $karimModele->creerPatient([
        'nom' => 'Recherche', 'prenom' => 'Patient', 'email' => 'patient@http-recherche.test', 'sexe' => 'homme',
        'date_naissance' => jour(-40 * 365), 'telephone' => '', 'taille_cm' => 175.0, 'poids_kg' => 70.0,
        'niveau_activite' => 'modere', 'objectif' => 'maintien', 'allergies' => '', 'notes' => '',
    ], 'Provisoire1');
    $brouillon = $karimModele->creerProgramme($patient, ['titre' => 'Brouillon recherche', 'date_debut' => jour(1), 'date_fin' => jour(14), 'objectifs' => []]);
    $programmeSarah = $sarahModele->getProgrammes('', 'actif', null, 1)[0] ?? null;

    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
    $chef = new Navigateur($base);
    $chef->connecter('chef@nutrition.dz', 'Demo@2026');

    // ==================================================================
    section('Rechercher un repas : page et résultats');
    // ==================================================================
    $page = $karim->get('recherche/repas');
    verifier('nutritionniste : page 200 sans erreur PHP', $page['code'] === 200 && sansErreurPhp($page['corps']));
    verifier('titre « Rechercher un repas — Nutrition »', str_contains($page['corps'], '<title>Rechercher un repas — Nutrition</title>'));
    verifier('entrée de menu active', (bool) preg_match('/class="nav-link active"[^>]*href="[^"]*recherche\/repas"/', $page['corps']));
    verifier('les 8 critères du §3.4 sont proposés', count(array_filter(array_keys(Recette::CRITERES), fn ($c) => str_contains($page['corps'], 'name="' . $c . '"'))) === 8);
    verifier('aucune ressource externe (http:// ou https:// dans src / href)', !preg_match('/(src|href)="https?:\/\//', $page['corps']));

    $page = $karim->get('recherche/repas&energie_max=600&proteines_min=20&tri=proteines');
    verifier('énergie max. 600 et protéines min. 20 → 200 sans erreur', $page['code'] === 200 && sansErreurPhp($page['corps']));
    $attendus = Recette::rechercherParCriteres(['energie_max' => 600.0, 'proteines_min' => 20.0], 'proteines', 1);
    verifier('« ' . count($attendus) . ' recettes trouvées »', str_contains($page['corps'], count($attendus) . ' recettes trouvées'));
    verifier('première ligne = recette la plus riche en protéines (' . ($attendus[0]['nom'] ?? '?') . ')',
        $attendus !== [] && strpos($page['corps'], e($attendus[0]['nom'])) < strpos($page['corps'], e($attendus[count($attendus) - 1]['nom'])));
    verifier('colonnes filtrées mises en évidence (énergie et protéines)', substr_count($page['corps'], 'critere-actif') >= 2 * (count($attendus) + 1));
    verifier('rappel du critère dans l\'en-tête (« ≤ 600 kcal »)', str_contains($page['corps'], e('≤ ' . \App\Core\Format::valeur(600.0, 'kcal'))));
    verifier('une recette au-delà de 600 kcal n\'apparaît pas (Rechta, 727 kcal)', !str_contains($page['corps'], '>Rechta<'));

    $page = $karim->get('recherche/repas&sel_max=abc&lipides_max=-2');
    verifier('saisie invalide → message en français sous le champ (is-invalid)', str_contains($page['corps'], 'Saisissez un nombre positif')
        && substr_count($page['corps'], 'is-invalid') >= 2 && str_contains($page['corps'], 'value="abc"'));

    $page = $karim->get('recherche/repas&energie_max=1');
    verifier('aucun résultat → état vide avec action « Effacer les critères »', str_contains($page['corps'], 'Aucune recette ne respecte tous ces critères')
        && str_contains($page['corps'], 'Effacer les critères'));

    $page = $karim->get('recherche/repas&q=' . rawurlencode('recherche http test'));
    verifier('nom de recette piégé échappé (XSS)', str_contains($page['corps'], '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($page['corps'], '<script>alert(1)'));

    $page = $karim->get('recherche/repas&tri=' . rawurlencode('r.nom; DROP TABLE recette'));
    verifier('tri inconnu → page normale (liste blanche)', $page['code'] === 200 && sansErreurPhp($page['corps']));

    // ==================================================================
    section('« Ajouter au programme… » : programmes proposés (RG15) et ajout');
    // ==================================================================
    $proposes = programmesProposes($karim->get('recherche/repas')['corps']);
    $attendusKarim = array_map(fn (Programme $p) => $p->getId(), $karimModele->getProgrammesModifiables());
    verifier('Karim : programmes brouillons et actifs de SES patients (' . count($proposes) . ')', $proposes !== [] && $proposes === $attendusKarim);
    verifier('… dont le brouillon du patient de test', in_array($brouillon->getId(), $proposes, true));
    verifier('… aucun programme terminé', array_reduce($proposes, fn (bool $ok, int $id) => $ok && Programme::trouverParId($id)->getStatut() !== Programme::STATUT_TERMINE, true));
    if ($programmeSarah !== null) {
        verifier('… aucun programme des patients de Sarah', !in_array($programmeSarah->getId(), $proposes, true));
        $page = $karim->get('recherche/repas&programme=' . $programmeSarah->getId());
        verifier('programme d\'une collègue passé dans l\'URL → ignoré (non présélectionné)', !str_contains($page['corps'], 'name="programme" value="' . $programmeSarah->getId() . '"')
            && !preg_match('/value="' . $programmeSarah->getId() . '"[^>]*selected/', $page['corps']));
        verifier('chef : les programmes de toute la clinique sont proposés', in_array($programmeSarah->getId(), programmesProposes($chef->get('recherche/repas')['corps']), true));
    }
    $page = $karim->get('recherche/repas&programme=' . $brouillon->getId());
    verifier('son propre programme passé dans l\'URL → présélectionné', (bool) preg_match('/value="' . $brouillon->getId() . '"[^>]*\s+selected/s', $page['corps']));

    preg_match('/data-jeton="([a-f0-9]+)"/', $page['corps'], $m);
    $jeton = $m[1] ?? '';
    $r = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $brouillon->getId(),
        ['recette_id' => $piege->getId(), 'date' => jour(2), 'type' => 'diner', 'nb_portions' => '1,5'], $jeton);
    verifier('ajout depuis la recherche (même point d\'accès que l\'éditeur) → 200', $r['code'] === 200 && str_contains($r['json']['message'] ?? '', 'ajouté'));
    verifierEgal('… le repas est en base', 1, count(Programme::trouverParId($brouillon->getId())->getRepasDuJour(jour(2))));
    $r = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $brouillon->getId(),
        ['recette_id' => $piege->getId(), 'date' => jour(30), 'type' => 'diner', 'nb_portions' => '1'], $jeton);
    verifier('date hors du programme → 422 avec message (RG08)', $r['code'] === 422 && str_contains($r['json']['erreur'] ?? '', 'en dehors du programme'));
    if ($programmeSarah !== null) {
        $r = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $programmeSarah->getId(),
            ['recette_id' => $piege->getId(), 'date' => jour(0), 'type' => 'diner', 'nb_portions' => '1'], $jeton);
        verifierEgal('ajout dans le programme d\'un patient de Sarah → 403 (RG15)', 403, $r['code']);
    }

    // ==================================================================
    section('Fenêtre d\'ajout de l\'éditeur : mêmes critères (programmes/recettes-json)');
    // ==================================================================
    $r = appelJson($karim, 'GET', 'programmes/recettes-json&id=' . $brouillon->getId() . '&sel_max=1,5&fibres_min=3');
    $attendus = Recette::rechercherParCriteres(['sel_max' => 1.5, 'fibres_min' => 3.0], 'nom', 1, 31);
    verifier('nouveaux critères (sel max., fibres min.) → mêmes recettes que la recherche', $r['code'] === 200
        && array_column($r['json']['recettes'] ?? [], 'id') === array_slice(array_column($attendus, 'id'), 0, 30));
    $r = appelJson($karim, 'GET', 'programmes/recettes-json&id=' . $brouillon->getId() . '&sucres_max=beaucoup');
    verifier('critère invalide → 422 avec message en français', $r['code'] === 422 && str_contains($r['json']['erreur'] ?? '', 'nombres positifs'));

    // ==================================================================
    section('Contrôle d\'accès');
    // ==================================================================
    $patientNav = new Navigateur($base);
    $patientNav->connecter('y.boudiaf@patient.dz', 'Demo@2026');
    verifierEgal('compte patient sur la recherche → 403', 403, $patientNav->get('recherche/repas')['code']);
    verifierEgal('compte patient sur le tableau de bord de l\'équipe → 403', 403, $patientNav->get('tableau-de-bord/index')['code']);
    verifier('sans session → redirection vers la connexion', redirigeVers((new Navigateur($base))->get('recherche/repas'), 'auth/connexion'));

    // ==================================================================
    section('Tableaux de bord');
    // ==================================================================
    $page = $karim->get('tableau-de-bord/index');
    $html = $page['corps'];
    verifier('nutritionniste : 200 sans erreur PHP', $page['code'] === 200 && sansErreurPhp($html));
    foreach (['Patients actifs', 'Programmes actifs', 'Adhérence moyenne des programmes actifs', 'derniers jours',
              'Programmes se terminant dans les 7 jours', 'Derniers commentaires des patients', 'Patients sans programme actif',
              'Nouveau patient', 'Nouvelle recette', 'Rechercher un repas'] as $texte) {
        verifier("… contient « $texte »", str_contains($html, $texte));
    }
    $tb = $karimModele->getTableauDeBord();
    verifier('… nombre de patients affiché = base (' . $tb->compterPatientsActifs() . ')',
        (bool) preg_match('/indicateur-valeur">' . $tb->compterPatientsActifs() . '<\/span>\s*<span class="indicateur-libelle">Patients? actifs?/', $html));
    verifier('… le patient de test (sans programme actif) propose « Reprendre le brouillon »', str_contains($html, 'Patient Recherche') && str_contains($html, 'Reprendre le brouillon'));
    verifier('… pas de tableau par nutritionniste ni de graphique', !str_contains($html, 'Activité par nutritionniste') && !str_contains($html, 'chart.umd'));
    verifier('… aucun patient de Sarah (Lina Hamidi)', !str_contains($html, 'Lina Hamidi'));

    $page = $chef->get('tableau-de-bord/index');
    $html = $page['corps'];
    verifier('chef : 200 sans erreur PHP', $page['code'] === 200 && sansErreurPhp($html));
    verifier('… « La clinique en chiffres » et « Activité par nutritionniste »', str_contains($html, 'La clinique en chiffres') && str_contains($html, 'Activité par nutritionniste'));
    verifier('… une ligne par nutritionniste (Karim Haddad, Sarah Meziane, Amina Benali)',
        str_contains($html, 'Karim Haddad') && str_contains($html, 'Sarah Meziane') && str_contains($html, 'Amina Benali'));
    verifier('… graphique Chart.js chargé en local', str_contains($html, 'vendor/chartjs/chart.umd.min.js') && str_contains($html, 'id="graphiqueAdhesion"'));
    preg_match('/id="donneesTableauDeBord">(.*?)<\/script>/s', $html, $m);
    $donnees = json_decode($m[1] ?? 'null', true);
    verifier('… données du graphique = tableau par nutritionniste', is_array($donnees)
        && $donnees['noms'] === array_column(Utilisateur::trouverParEmail('chef@nutrition.dz')->getTableauDeBord()->getStatistiquesParNutritionniste(), 'nom'));
    verifier('… aucune ressource externe', !preg_match('/(src|href)="https?:\/\//', $html));
} finally {
    nettoyer($db);
}

resume();
