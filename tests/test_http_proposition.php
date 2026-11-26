<?php

/**
 * Tests HTTP de la phase 8C : proposition et acceptation des programmes (WAMP doit être démarré).
 *
 * Scénario complet par les pages et les points d'accès, comme dans le navigateur :
 * Karim propose → la patiente signale des plats et demande des modifications → Karim voit les
 * retours, remplace un plat et propose de nouveau → la patiente accepte → programme actif.
 *
 * Contrôles : POST seulement (405), jeton CSRF (403), cloisonnement (autre patient, autre
 * nutritionniste, rôles : 403), lecture seule pendant la proposition (422), ancienne route
 * « programmes/activer » supprimée (404), tour périmé refusé, XSS échappé dans le commentaire
 * et la précision, badge « Déjà refusé par le patient », tableaux de bord et dossier.
 *
 * Deux patientes de test sont créées pour Karim puis supprimées à la fin.
 * Prérequis : installation complète (démonstration + recettes algériennes).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_proposition.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\Utilisateur;

$db = Database::getConnexion();

/** Supprime les patientes de test et tout ce qui les concerne (seulement pour les tests). */
function nettoyer(PDO $db): void
{
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%@http-proposition.test') AS t";
    $db->exec("DELETE FROM programme WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM retour_programme WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM affectation WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM demande WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($ids)");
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

function statut(PDO $db, int $id): ?string
{
    $q = $db->prepare('SELECT statut FROM programme WHERE id = ?');
    $q->execute([$id]);
    $s = $q->fetchColumn();
    return $s === false ? null : $s;
}

function tour(PDO $db, int $id): string
{
    $q = $db->prepare('SELECT numero_tour FROM programme WHERE id = ?');
    $q->execute([$id]);
    return (string) $q->fetchColumn();
}

try {
    $karimModele = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $rechta = Recette::trouverParNom('Rechta');
    $couscous = Recette::trouverParNom('Couscous aux légumes et à la viande');
    $chorba = Recette::trouverParNom('Chorba frik');
    if ($rechta === null || $couscous === null || $chorba === null) {
        echo "IGNORÉ : recettes algériennes absentes — lancez seed_recettes_algeriennes.php.\n";
        exit(1);
    }
    $alphaModele = $karimModele->creerPatient(['nom' => 'Proposition', 'prenom' => 'Alpha', 'email' => 'alpha@http-proposition.test',
        'sexe' => 'femme', 'date_naissance' => '1990-01-01'], 'Patient@2026');
    $betaModele = $karimModele->creerPatient(['nom' => 'Proposition', 'prenom' => 'Beta', 'email' => 'beta@http-proposition.test',
        'sexe' => 'homme', 'date_naissance' => '1988-05-05'], 'Patient@2026');

    // Programme d'Alpha : jours 0 à 13 ; rechta au déjeuner du jour 1, couscous au déjeuner du jour 2, chorba au dîner du jour 2.
    $programme = $karimModele->creerProgramme($alphaModele, ['titre' => 'Programme proposé HTTP', 'date_debut' => jour(0), 'date_fin' => jour(13), 'objectifs' => []]);
    $id = $programme->getId();
    $repasRechta = $programme->ajouterRepas(jour(1), 'dejeuner', $rechta, 1.0)['repas']->getId();
    $repasCouscous = $programme->ajouterRepas(jour(2), 'dejeuner', $couscous, 1.0)['repas']->getId();
    $repasChorba = $programme->ajouterRepas(jour(2), 'diner', $chorba, 1.0)['repas']->getId();
    // Brouillon de Beta (jamais proposé).
    $brouillonBeta = $karimModele->creerProgramme($betaModele, ['titre' => 'Brouillon Beta HTTP', 'date_debut' => jour(0), 'date_fin' => jour(6), 'objectifs' => []]);
    $repasBeta = $brouillonBeta->ajouterRepas(jour(1), 'diner', $chorba, 1.0)['repas']->getId();

    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
    $sarah = new Navigateur($base);
    $sarah->connecter('s.meziane@nutrition.dz', 'Demo@2026');
    $alpha = new Navigateur($base);
    $alpha->connecter('alpha@http-proposition.test', 'Patient@2026');
    $beta = new Navigateur($base);
    $beta->connecter('beta@http-proposition.test', 'Patient@2026');
    $jetonKarim = $karim->jeton('programmes/voir&id=' . $id);
    $jetonSarah = $sarah->jeton('tableau-de-bord/index');

    // ------------------------------------------------------------------
    section('Brouillon : invisible pour la patiente, « Proposer au patient »');
    // ------------------------------------------------------------------
    verifierEgal('la patiente ne voit pas le brouillon (403)', 403, $alpha->get('patient/programme-propose&id=' . $id)['code']);
    verifier('« Aujourd\'hui » sans bandeau de proposition', !str_contains($alpha->get('patient/aujourdhui')['corps'], 'vous propose un programme'));
    verifierEgal('l\'ancienne route « programmes/activer » → 404', 404, $karim->requete('POST', 'programmes/activer&id=' . $id, ['csrf_jeton' => $jetonKarim])['code']);
    verifierEgal('proposer en GET → 405', 405, $karim->get('programmes/proposer&id=' . $id)['code']);
    verifierEgal('proposer sans jeton → 403', 403, $karim->requete('POST', 'programmes/proposer&id=' . $id)['code']);
    verifierEgal('proposer avec un faux jeton → 403', 403, $karim->requete('POST', 'programmes/proposer&id=' . $id, ['csrf_jeton' => 'faux'])['code']);
    verifierEgal('Sarah (autre nutritionniste) propose → 403', 403, $sarah->requete('POST', 'programmes/proposer&id=' . $id, ['csrf_jeton' => $jetonSarah])['code']);
    verifierEgal('la patiente appelle la route du nutritionniste → 403', 403,
        $alpha->requete('POST', 'programmes/proposer&id=' . $id, ['csrf_jeton' => $alpha->jeton('compte/index')])['code']);
    verifierEgal('… toujours brouillon', 'brouillon', statut($db, $id));
    $r = $karim->requete('POST', 'programmes/proposer&id=' . $id, ['csrf_jeton' => $jetonKarim]);
    verifier('Karim propose → proposé (redirection vers l\'éditeur)', redirigeVers($r, 'programmes/voir&id=' . $id) && statut($db, $id) === 'propose');

    // ------------------------------------------------------------------
    section('Proposé : lecture seule pour le nutritionniste');
    // ------------------------------------------------------------------
    $r = $karim->get('programmes/voir&id=' . $id);
    verifier('éditeur : 200, bandeau « En attente de la réponse du patient », bouton « Retirer la proposition »', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && str_contains($r['corps'], 'En attente de la réponse du patient') && str_contains($r['corps'], 'route=programmes/retirer-proposition'));
    verifier('… ni « Modifier les infos » ni « Supprimer »', !str_contains($r['corps'], 'Modifier les infos') && !str_contains($r['corps'], 'route=programmes/supprimer'));
    $s = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, ['recette_id' => (string) $chorba->getId(), 'date' => jour(3), 'type' => 'diner', 'nb_portions' => '1'], $jetonKarim);
    verifier('ajout d\'un repas → 422 « retirez d\'abord la proposition »', $s['code'] === 422 && str_contains((string) $s['json']['erreur'], 'retirez d\'abord la proposition'));
    verifierEgal('retirer un repas → 422', 422, appelJson($karim, 'POST', 'programmes/retirer-repas-json&repas=' . $repasChorba, [], $jetonKarim)['code']);
    verifierEgal('vider un jour → 422', 422, appelJson($karim, 'POST', 'programmes/vider-jour-json&id=' . $id, ['date' => jour(2)], $jetonKarim)['code']);
    verifier('« Modifier les infos » renvoie vers l\'éditeur', redirigeVers($karim->get('programmes/modifier&id=' . $id), 'programmes/voir&id=' . $id));
    verifier('… semaine-json indique « non modifiable »', appelJson($karim, 'GET', 'programmes/semaine-json&id=' . $id)['json']['semaine']['modifiable'] === false);

    // ------------------------------------------------------------------
    section('Patiente : bandeau et page « Programme proposé »');
    // ------------------------------------------------------------------
    $r = $alpha->get('patient/aujourdhui');
    verifier('« Aujourd\'hui » : bandeau « Votre nutritionniste vous propose un programme — Consulter »', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && str_contains($r['corps'], 'vous propose un programme') && str_contains($r['corps'], 'route=patient/programme-propose&amp;id=' . $id));
    verifier('« Mon programme » : même bandeau', str_contains($alpha->get('patient/programme')['corps'], 'vous propose un programme'));
    $r = $alpha->get('patient/programme-propose&id=' . $id);
    verifier('page « Programme proposé » : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('… plats, « Ce plat ne me convient pas », « Accepter » et « Demander des modifications »', str_contains($r['corps'], 'Rechta')
        && str_contains($r['corps'], 'Ce plat ne me convient pas') && str_contains($r['corps'], 'route=patient/accepter-programme')
        && str_contains($r['corps'], 'route=patient/demander-modifications'));
    verifier('… script de la page, aucune ressource externe', str_contains($r['corps'], 'js/programme-propose.js') && !preg_match('#(src|href)="https?://#', $r['corps']));
    verifier('… lien vers la fiche d\'un repas', str_contains($r['corps'], 'route=patient/repas&amp;id=' . $repasRechta));
    $r = $alpha->get('patient/repas&id=' . $repasRechta);
    verifier('fiche du repas : 200, retour « Programme proposé », pas de boutons de suivi', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && str_contains($r['corps'], 'Programme proposé') && !str_contains($r['corps'], 'data-statut="realise"'));
    verifier('« Mon programme ?id= » d\'un programme proposé → page d\'examen', redirigeVers($alpha->get('patient/programme&id=' . $id), 'patient/programme-propose&id=' . $id));
    $jetonAlpha = $alpha->jeton('patient/programme-propose&id=' . $id);

    // ------------------------------------------------------------------
    section('Cloisonnement des nouvelles adresses');
    // ------------------------------------------------------------------
    $jetonBeta = $beta->jeton('compte/index');
    verifierEgal('Beta ouvre la proposition d\'Alpha → 403', 403, $beta->get('patient/programme-propose&id=' . $id)['code']);
    verifierEgal('Beta signale un repas d\'Alpha → 403', 403, appelJson($beta, 'POST', 'patient/signaler-repas-json&repas=' . $repasRechta, ['motif' => 'n_aime_pas'], $jetonBeta)['code']);
    verifierEgal('Beta accepte le programme d\'Alpha → 403', 403, $beta->requete('POST', 'patient/accepter-programme&id=' . $id, ['csrf_jeton' => $jetonBeta, 'tour' => '1'])['code']);
    verifierEgal('Beta demande des modifications pour Alpha → 403', 403,
        $beta->requete('POST', 'patient/demander-modifications&id=' . $id, ['csrf_jeton' => $jetonBeta, 'tour' => '1', 'commentaire' => 'Non'])['code']);
    verifierEgal('Beta « accepte » son propre brouillon → 403 (jamais visible)', 403,
        $beta->requete('POST', 'patient/accepter-programme&id=' . $brouillonBeta->getId(), ['csrf_jeton' => $jetonBeta, 'tour' => '0'])['code']);
    verifierEgal('Beta signale un repas de son brouillon → 403', 403, appelJson($beta, 'POST', 'patient/signaler-repas-json&repas=' . $repasBeta, ['motif' => 'n_aime_pas'], $jetonBeta)['code']);
    verifier('… le brouillon de Beta reste un brouillon, la proposition d\'Alpha est inchangée', statut($db, $brouillonBeta->getId()) === 'brouillon' && statut($db, $id) === 'propose');
    verifierEgal('Karim ouvre la page patient → 403', 403, $karim->get('patient/programme-propose&id=' . $id)['code']);
    verifierEgal('Karim accepte à la place de la patiente → 403', 403, $karim->requete('POST', 'patient/accepter-programme&id=' . $id, ['csrf_jeton' => $jetonKarim, 'tour' => '1'])['code']);
    verifierEgal('Karim signale un repas → 403', 403, appelJson($karim, 'POST', 'patient/signaler-repas-json&repas=' . $repasRechta, ['motif' => 'n_aime_pas'], $jetonKarim)['code']);
    verifierEgal('… toujours proposé (le nutritionniste n\'atteint jamais « actif »)', 'propose', statut($db, $id));
    $anonyme = new Navigateur($base);
    verifierEgal('sans session : signaler-repas-json → 401', 401, appelJson($anonyme, 'POST', 'patient/signaler-repas-json&repas=' . $repasRechta, ['motif' => 'n_aime_pas'])['code']);
    verifier('sans session : page d\'examen → connexion', redirigeVers($anonyme->get('patient/programme-propose&id=' . $id), 'auth/connexion'));

    // ------------------------------------------------------------------
    section('« Ce plat ne me convient pas » (points d\'accès JSON)');
    // ------------------------------------------------------------------
    verifierEgal('GET → 405', 405, $alpha->get('patient/signaler-repas-json&repas=' . $repasRechta)['code']);
    verifierEgal('sans jeton → 403', 403, appelJson($alpha, 'POST', 'patient/signaler-repas-json&repas=' . $repasRechta, ['motif' => 'n_aime_pas'])['code']);
    verifierEgal('faux jeton → 403', 403, appelJson($alpha, 'POST', 'patient/signaler-repas-json&repas=' . $repasRechta, ['motif' => 'n_aime_pas'], 'faux')['code']);
    verifierEgal('repas inexistant → 404', 404, appelJson($alpha, 'POST', 'patient/signaler-repas-json&repas=999999999', ['motif' => 'n_aime_pas'], $jetonAlpha)['code']);
    $s = appelJson($alpha, 'POST', 'patient/signaler-repas-json&repas=' . $repasRechta, ['motif' => 'pas_faim'], $jetonAlpha);
    verifier('motif inconnu → 422 avec un message en français', $s['code'] === 422 && str_contains((string) $s['json']['erreur'], 'Choisissez une raison'));
    verifierEgal('« Autre raison » sans précision → 422', 422, appelJson($alpha, 'POST', 'patient/signaler-repas-json&repas=' . $repasRechta, ['motif' => 'autre', 'precision' => ' '], $jetonAlpha)['code']);
    $xss = '<script>alert("navets")</script>Je n\'aime pas les navets';
    $s = appelJson($alpha, 'POST', 'patient/signaler-repas-json&repas=' . $repasRechta, ['motif' => 'n_aime_pas', 'precision' => $xss], $jetonAlpha);
    verifier('signalement valide → 200, 1 plat signalé', $s['code'] === 200 && $s['json']['nombre'] === 1);
    appelJson($alpha, 'POST', 'patient/signaler-repas-json&repas=' . $repasChorba, ['motif' => 'difficile_a_preparer'], $jetonAlpha);
    $s = appelJson($alpha, 'POST', 'patient/annuler-signalement-json&repas=' . $repasChorba, [], $jetonAlpha);
    verifier('annuler un signalement → 200, 1 plat signalé', $s['code'] === 200 && $s['json']['nombre'] === 1);
    $s = appelJson($alpha, 'POST', 'patient/signaler-repas-json&repas=' . $repasCouscous, ['motif' => 'trop_copieux'], $jetonAlpha);
    verifierEgal('couscous « trop copieux » → 2 plats signalés', 2, $s['json']['nombre'] ?? null);
    $r = $alpha->get('patient/programme-propose&id=' . $id);
    verifier('page : plats marqués « Signalé », résumé « Plats signalés : 2 »', substr_count($r['corps'], 'repas-propose repas-signale') === 2
        && str_contains($r['corps'], 'id="nombreSignalements">2<'));
    verifier('… précision échappée (XSS)', !str_contains($r['corps'], '<script>alert("navets")') && str_contains($r['corps'], '&lt;script&gt;alert'));
    verifierEgal('rien n\'est encore écrit en base (panier en session)', 0, (int) $db->query("SELECT COUNT(*) FROM retour_programme WHERE programme_id = $id")->fetchColumn());

    // ------------------------------------------------------------------
    section('« Demander des modifications » (formulaire POST)');
    // ------------------------------------------------------------------
    verifierEgal('GET → 405', 405, $alpha->get('patient/demander-modifications&id=' . $id)['code']);
    verifierEgal('sans jeton → 403', 403, $alpha->requete('POST', 'patient/demander-modifications&id=' . $id, ['tour' => '1', 'commentaire' => 'x'])['code']);
    $commentaire = '<b>Dîners</b> plus légers <script>alert(1)</script>';
    $r = $alpha->requete('POST', 'patient/demander-modifications&id=' . $id, ['csrf_jeton' => $jetonAlpha, 'tour' => '1', 'commentaire' => $commentaire]);
    verifier('envoi → « à revoir », retour vers « Aujourd\'hui »', redirigeVers($r, 'patient/aujourdhui') && statut($db, $id) === 'a_revoir');
    $q = $db->query("SELECT r.decision, r.commentaire, COUNT(a.id) AS nb FROM retour_programme r LEFT JOIN avis_repas a ON a.retour_id = r.id WHERE r.programme_id = $id GROUP BY r.id");
    $ligne = $q->fetch();
    verifier('base : 1 réponse « modifications demandées », commentaire tel quel, 2 avis', $ligne !== false
        && $ligne['decision'] === 'modifications_demandees' && $ligne['commentaire'] === $commentaire && (int) $ligne['nb'] === 2);
    $r = $alpha->get('patient/aujourdhui');
    verifier('« Aujourd\'hui » : bandeau « Demande de modifications envoyée »', str_contains($r['corps'], 'Demande de modifications envoyée'));
    $r = $alpha->get('patient/programme-propose&id=' . $id);
    verifier('page d\'examen en lecture seule (plus de boutons de réponse), commentaire échappé', $r['code'] === 200
        && !str_contains($r['corps'], 'route=patient/accepter-programme') && !str_contains($r['corps'], '<script>alert(1)')
        && str_contains($r['corps'], '&lt;b&gt;Dîners&lt;/b&gt;'));
    verifierEgal('signaler un repas d\'un programme à revoir → 422', 422, appelJson($alpha, 'POST', 'patient/signaler-repas-json&repas=' . $repasRechta, ['motif' => 'n_aime_pas'], $jetonAlpha)['code']);

    // ------------------------------------------------------------------
    section('Nutritionniste : retours du patient, badge, dossier, tableau de bord');
    // ------------------------------------------------------------------
    $r = $karim->get('programmes/voir&id=' . $id);
    verifier('éditeur : bandeau « À revoir », panneau « Retours du patient », bouton « Proposer à nouveau »', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && str_contains($r['corps'], 'À revoir : le patient a demandé des modifications') && str_contains($r['corps'], 'Retours du patient')
        && str_contains($r['corps'], 'Proposer à nouveau'));
    verifier('… commentaire et précision échappés (XSS)', !str_contains($r['corps'], '<script>alert') && str_contains($r['corps'], '&lt;b&gt;Dîners&lt;/b&gt;'));
    verifier('… historique des propositions : « Modifications demandées »', str_contains($r['corps'], 'Historique des propositions') && str_contains($r['corps'], 'Modifications demandées'));
    $semaine = appelJson($karim, 'GET', 'programmes/semaine-json&id=' . $id . '&semaine=1')['json']['semaine'];
    $avisGrille = [];
    foreach ($semaine['jours'] as $j) {
        foreach ($j['repas'] as $case) {
            foreach ($case as $repas) {
                if ($repas['avis'] !== null) {
                    $avisGrille[$repas['id']] = $repas['avis'];
                }
            }
        }
    }
    verifier('semaine-json : les 2 plats signalés portent leur raison', count($avisGrille) === 2
        && str_starts_with($avisGrille[$repasCouscous] ?? '', 'Trop copieux') && str_contains($avisGrille[$repasRechta] ?? '', 'navets'));
    verifier('… programme de nouveau modifiable', $semaine['modifiable'] === true);
    $s = appelJson($karim, 'GET', 'programmes/recettes-json&id=' . $id . '&q=rechta');
    $ligneRechta = array_values(array_filter($s['json']['recettes'] ?? [], fn ($x) => $x['id'] === $rechta->getId()))[0] ?? null;
    verifierEgal('recettes-json : badge « Déjà refusé par le patient : n\'aime pas » sur la rechta', 'n\'aime pas', $ligneRechta['refus'] ?? null);
    $s = appelJson($karim, 'GET', 'programmes/recettes-json&id=' . $id . '&q=' . rawurlencode('chorba frik'));
    $premiere = $s['json']['recettes'][0] ?? [];
    verifier('… pas de badge sur une recette jamais refusée', array_key_exists('refus', $premiere) && $premiere['refus'] === null);
    $r = $karim->get('recherche/repas&q=rechta');
    verifier('« Rechercher un repas » : refus du patient dans « Ajouter au programme… »', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && str_contains($r['corps'], '&quot;' . $rechta->getId() . '&quot;:&quot;n&#039;aime pas&quot;'));
    $r = $karim->get('patients/voir&id=' . $alphaModele->getId());
    verifier('dossier : « Plats refusés par le patient » avec la rechta et sa raison', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && str_contains($r['corps'], 'Plats refusés par le patient') && str_contains($r['corps'], 'navets') && !str_contains($r['corps'], '<script>alert'));
    verifier('… programme « À revoir » dans « En préparation »', str_contains($r['corps'], 'badge-programme-a_revoir'));
    $r = $karim->get('tableau-de-bord/index');
    verifier('tableau de bord : « Programmes à revoir » contient le programme', $r['code'] === 200 && str_contains($r['corps'], 'Programmes à revoir')
        && str_contains($r['corps'], 'Programme proposé HTTP') && str_contains($r['corps'], 'Programmes en attente de réponse'));
    verifier('… Sarah ne le voit pas', !str_contains($sarah->get('tableau-de-bord/index')['corps'], 'Programme proposé HTTP'));
    $r = $karim->get('programmes/liste&statut=a_revoir');
    verifier('liste des programmes filtrée « À revoir »', $r['code'] === 200 && str_contains($r['corps'], 'Programme proposé HTTP'));
    $karim->requete('POST', 'programmes/retirer-proposition&id=' . $id, ['csrf_jeton' => $jetonKarim]);
    verifierEgal('retirer la proposition d\'un programme à revoir → refusé (statut inchangé)', 'a_revoir', statut($db, $id));

    // Karim remplace la rechta par une chorba, puis propose de nouveau.
    appelJson($karim, 'POST', 'programmes/retirer-repas-json&repas=' . $repasRechta, [], $jetonKarim);
    appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, ['recette_id' => (string) $chorba->getId(), 'date' => jour(1), 'type' => 'dejeuner', 'nb_portions' => '1'], $jetonKarim);
    $r = $karim->get('programmes/voir&id=' . $id);
    verifier('plat signalé retiré : l\'avis reste, marqué « repas retiré depuis »', str_contains($r['corps'], 'repas retiré depuis'));
    $karim->requete('POST', 'programmes/proposer&id=' . $id, ['csrf_jeton' => $jetonKarim]);
    verifierEgal('« Proposer à nouveau » → proposé, tour 2', ['propose', '2'], [statut($db, $id), tour($db, $id)]);

    // ------------------------------------------------------------------
    section('Acceptation par la patiente');
    // ------------------------------------------------------------------
    $r = $alpha->get('patient/programme-propose&id=' . $id);
    verifier('nouvelle proposition : boutons de réponse, aucun plat signalé (nouveau tour)', str_contains($r['corps'], 'route=patient/accepter-programme')
        && str_contains($r['corps'], 'id="nombreSignalements">0<'));
    verifierEgal('accepter en GET → 405', 405, $alpha->get('patient/accepter-programme&id=' . $id)['code']);
    verifierEgal('accepter sans jeton → 403', 403, $alpha->requete('POST', 'patient/accepter-programme&id=' . $id, ['tour' => '2'])['code']);
    $r = $alpha->requete('POST', 'patient/accepter-programme&id=' . $id, ['csrf_jeton' => $jetonAlpha, 'tour' => '1']);
    verifier('accepter avec l\'ancien tour (page périmée) → refusé, toujours proposé', redirigeVers($r, 'patient/programme-propose&id=' . $id) && statut($db, $id) === 'propose');
    $r = $alpha->requete('POST', 'patient/accepter-programme&id=' . $id, ['csrf_jeton' => $jetonAlpha, 'tour' => '2']);
    verifier('accepter (tour 2) → actif, retour vers « Aujourd\'hui »', redirigeVers($r, 'patient/aujourdhui') && statut($db, $id) === 'actif');
    verifierEgal('… date d\'acceptation = aujourd\'hui', jour(0), substr((string) Programme::trouverParId($id)->getDateAcceptation(), 0, 10));
    $r = $alpha->get('patient/aujourdhui');
    verifier('« Aujourd\'hui » : le programme actif, plus de bandeau', $r['code'] === 200 && str_contains($r['corps'], 'Programme proposé HTTP')
        && !str_contains($r['corps'], 'vous propose un programme'));
    verifier('la page d\'examen renvoie vers « Mon programme »', redirigeVers($alpha->get('patient/programme-propose&id=' . $id), 'patient/programme'));
    $r = $karim->get('programmes/voir&id=' . $id);
    verifier('éditeur : « Accepté par le patient le … », historique avec les 2 réponses', str_contains($r['corps'], 'Accepté par le patient le')
        && str_contains($r['corps'], 'Programme accepté') && str_contains($r['corps'], 'Modifications demandées'));
    verifierEgal('supprimer un programme accepté → refusé (RG11)', 'actif',
        (function () use ($karim, $jetonKarim, $id, $db): ?string {
            $karim->requete('POST', 'programmes/supprimer&id=' . $id, ['csrf_jeton' => $jetonKarim]);
            return statut($db, $id);
        })());
    $r = $karim->get('programmes/suivi&id=' . $id);
    verifier('onglet « Suivi » : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    $r = $karim->get('tableau-de-bord/index');
    verifier('tableau de bord : 200, le programme n\'est plus « à revoir »', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && !str_contains($r['corps'], 'Programme proposé HTTP</a>'));
} finally {
    nettoyer($db);
}

resume();
