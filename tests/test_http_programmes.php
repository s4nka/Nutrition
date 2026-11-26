<?php

/**
 * Tests HTTP des programmes (WAMP doit être démarré).
 *
 * - Pages : liste, création (avec erreurs RG08), éditeur, modification, activation (RG09),
 *   suppression refusée d'un programme actif (RG11), dossier patient, menu.
 * - Points d'accès JSON de l'éditeur : semaine, recettes, ajout (RG16, RG14, RG08),
 *   portions, retrait, copies, vider.
 * - Sécurité : une autre nutritionniste qui appelle les points d'accès JSON de mon
 *   programme → 403 (RG15) ; en-tête CSRF absent → refusé ; sans session → 401 ;
 *   compte patient → 403. RG10 appliquée à la connexion.
 *
 * Un patient de test est créé pour Karim puis supprimé à la fin, avec ses programmes :
 * les données de démonstration ne sont pas modifiées. Prérequis : installer.php --demo
 * et seed_recettes_algeriennes.php. Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_programmes.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Core\Format;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\Utilisateur;

$db = Database::getConnexion();

/** Supprime le patient de test et ses programmes (seulement pour les tests). */
function nettoyer(PDO $db): void
{
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%@http-programmes.test') AS t";
    $db->exec("DELETE FROM programme WHERE patient_id IN ($ids)");
    // Historique et demandes des patients de test (phase 8A), avant les patients eux-mêmes.
    $db->exec("DELETE FROM retour_programme WHERE patient_id IN ($ids)");   // phase 8C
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

function nbRepas(PDO $db, int $programmeId): int
{
    $q = $db->prepare('SELECT COUNT(*) FROM repas_programme WHERE programme_id = ?');
    $q->execute([$programmeId]);
    return (int) $q->fetchColumn();
}

try {
    $karimModele = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $patient = $karimModele->creerPatient(['nom' => 'Programme', 'prenom' => 'Test', 'email' => 'patient@http-programmes.test',
        'sexe' => 'femme', 'date_naissance' => '1990-01-01'], 'Patient@2026');
    $pid = $patient->getId();
    $couscous = Recette::trouverParNom('Couscous aux légumes et à la viande');
    $chorba = Recette::trouverParNom('Chorba frik');
    if ($couscous === null || $chorba === null) {
        echo "IGNORÉ : recettes algériennes absentes — lancez seed_recettes_algeriennes.php.\n";
        exit(1);
    }

    // RG10 à la connexion : programme « actif » dont la date de fin était hier (simulé en SQL).
    $perime = $karimModele->creerProgramme($patient, ['titre' => 'Test périmé', 'date_debut' => jour(-10), 'date_fin' => jour(-1), 'objectifs' => []]);
    $db->prepare('UPDATE programme SET statut = ?, date_acceptation = ? WHERE id = ?')->execute([Programme::STATUT_ACTIF, jour(-10), $perime->getId()]);

    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
    section('RG10 à la connexion');
    verifierEgal('programme dont la date de fin est passée → terminé dès la connexion', Programme::STATUT_TERMINE, statut($db, $perime->getId()));

    // ------------------------------------------------------------------
    section('Création d\'un programme');
    // ------------------------------------------------------------------
    $r = $karim->get('programmes/creer&patient=' . $pid);
    verifier('formulaire « Nouveau programme » : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    $jeton = $karim->jeton('programmes/creer&patient=' . $pid);
    $formulaire = ['csrf_jeton' => $jeton, 'titre' => 'Programme HTTP', 'date_debut' => jour(0), 'date_fin' => jour(-1),
        'objectif_energie' => '1800', 'objectif_proteines' => '90,5', 'objectif_glucides' => '', 'objectif_lipides' => '', 'remarques' => ''];
    $r = $karim->requete('POST', 'programmes/enregistrer&patient=' . $pid, $formulaire);
    verifier('RG08 : date de fin avant le début → formulaire réaffiché avec le message',
        $r['code'] === 200 && str_contains($r['corps'], 'La date de fin doit être égale ou postérieure à la date de début.'));
    $r = $karim->requete('POST', 'programmes/enregistrer&patient=' . $pid, ['objectif_energie' => 'beaucoup', 'date_fin' => jour(13)] + $formulaire);
    verifier('objectif non numérique → erreur', str_contains($r['corps'], 'Saisissez un nombre'));
    $r = $karim->requete('POST', 'programmes/enregistrer&patient=' . $pid, ['date_fin' => jour(13)] + $formulaire);
    verifier('création valide → redirection vers l\'éditeur', $r['code'] === 302 && str_contains($r['redirection'], 'route=programmes/voir'));
    parse_str((string) parse_url($r['redirection'], PHP_URL_QUERY), $q);
    $id = (int) $q['id'];
    $programme = Programme::trouverParId($id);
    verifier('enregistré en brouillon, objectif « 90,5 » lu avec la virgule', $programme->getStatut() === 'brouillon' && $programme->getObjectif('proteines') === 90.5);
    verifierEgal('créer un programme pour le patient d\'une collègue → 403', 403,
        $karim->get('programmes/creer&patient=' . Utilisateur::trouverParEmail('m.cherif@patient.dz')->getId())['code']);

    // ------------------------------------------------------------------
    section('Éditeur (page)');
    // ------------------------------------------------------------------
    $r = $karim->get('programmes/voir&id=' . $id);
    verifier('éditeur : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('« Élaboré par Karim Haddad » (RG15)', str_contains($r['corps'], 'Élaboré par Karim Haddad'));
    verifier('brouillon vide : « Proposer au patient » désactivé et expliqué, Modifier les infos, Supprimer (plus de bouton « Activer »)',
        str_contains($r['corps'], 'Proposer au patient') && !str_contains($r['corps'], 'route=programmes/proposer')
        && str_contains($r['corps'], 'Planifiez au moins un repas avant de proposer') && !str_contains($r['corps'], 'programmes/activer')
        && str_contains($r['corps'], 'Modifier les infos') && str_contains($r['corps'], 'route=programmes/supprimer'));
    verifier('navigation par semaine (2 semaines)', str_contains($r['corps'], 'Semaine 2 — du'));
    verifier('données de la semaine intégrées en JSON et script de l\'éditeur', str_contains($r['corps'], 'id="donneesSemaine"') && str_contains($r['corps'], 'js/programme-editeur.js'));
    verifier('entrée « Programmes » dans le menu', str_contains($r['corps'], 'route=programmes/liste'));
    $jeton = $karim->jeton('programmes/voir&id=' . $id);

    // ------------------------------------------------------------------
    section('Points d\'accès JSON (propriétaire)');
    // ------------------------------------------------------------------
    $s = appelJson($karim, 'GET', 'programmes/semaine-json&id=' . $id . '&semaine=2');
    verifier('semaine-json : 200, semaine 2, 7 jours, 4 types', $s['code'] === 200 && $s['json']['semaine']['numero'] === 2
        && count($s['json']['semaine']['jours']) === 7 && count($s['json']['semaine']['types']) === 4);
    verifierEgal('… la semaine 2 a 7 jours dans le programme (jours 7 à 13)', 7, count(array_filter($s['json']['semaine']['jours'], fn ($j) => $j['dans_programme'])));

    $s = appelJson($karim, 'GET', 'programmes/recettes-json&id=' . $id . '&q=chorba&energie_max=280');
    $nomsRecettes = array_column($s['json']['recettes'] ?? [], 'nom');
    verifier('recettes-json : « chorba » avec énergie max. 280 kcal → Chorba frik (273), pas la harira', $s['code'] === 200
        && in_array('Chorba frik', $nomsRecettes, true) && !in_array('Harira', $nomsRecettes, true));
    verifier('… valeurs par portion au format français', str_contains($s['json']['recettes'][0]['valeurs']['energie'] ?? '', 'kcal'));

    $ajout = ['date' => jour(1), 'type' => 'dejeuner', 'recette_id' => (string) $couscous->getId(), 'nb_portions' => '1', 'semaine' => '1'];
    $s = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, $ajout);
    verifier('ajout SANS en-tête CSRF → 403, rien d\'enregistré', $s['code'] === 403 && nbRepas($db, $id) === 0);
    $s = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, $ajout, 'faux-jeton');
    verifierEgal('ajout avec un faux jeton → 403', 403, $s['code']);
    $s = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, $ajout, $jeton);
    verifier('ajout avec le jeton → 200, message et semaine mise à jour', $s['code'] === 200 && str_contains($s['json']['message'], 'ajouté')
        && $s['json']['semaine']['jours'][1]['nb_repas'] === 1);
    $s = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, ['nb_portions' => '1,5'] + $ajout, $jeton);
    verifierEgal('RG16 : même recette dans la case → « Portions mises à jour : 2,5 portions »', 'Portions mises à jour : 2,5 portions', $s['json']['message'] ?? null);
    verifierEgal('… toujours un seul repas', 1, nbRepas($db, $id));
    $s = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, ['nb_portions' => '1,3'] + $ajout, $jeton);
    verifier('RG14 : 1,3 portion → 422 avec message', $s['code'] === 422 && str_contains($s['json']['erreur'], '0,5 et 5'));
    $s = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, ['date' => jour(30)] + $ajout, $jeton);
    verifier('RG08 : date hors du programme → 422', $s['code'] === 422 && str_contains($s['json']['erreur'], 'en dehors du programme'));
    $totaux = $s['code'] === 422 ? appelJson($karim, 'GET', 'programmes/semaine-json&id=' . $id . '&semaine=1')['json']['semaine']['jours'][1]['totaux'] : [];
    verifier('totaux du jour comparés à l\'objectif (énergie : niveau et info-bulle)', ($totaux[0]['nom'] ?? '') === 'Énergie'
        && in_array($totaux[0]['niveau'], ['vert', 'orange', 'rouge'], true) && str_contains($totaux[0]['infobulle'], 'sur ' . Format::valeur(1800.0, 'kcal')));   // espace insécable

    $repasId = (int) $db->query('SELECT id FROM repas_programme WHERE programme_id = ' . $id)->fetchColumn();
    $s = appelJson($karim, 'POST', 'programmes/modifier-repas-json&repas=' . $repasId, ['nb_portions' => '2', 'remarque' => 'Sans pain'], $jeton);
    verifier('modifier les portions et la remarque → 200', $s['code'] === 200 && Programme::trouverParId($id)->getRepasDuJour(jour(1))[0]->getRemarque() === 'Sans pain');
    $s = appelJson($karim, 'POST', 'programmes/copier-jour-json&id=' . $id, ['source' => jour(1), 'cibles' => [jour(2), jour(3), jour(20)], 'mode' => 'ajouter'], $jeton);
    verifier('copier un jour vers 3 dates (dont 1 hors programme) → bilan annoncé', $s['code'] === 200
        && str_contains($s['json']['message'], '2 repas copiés') && str_contains($s['json']['message'], 'hors des dates'));
    $s = appelJson($karim, 'POST', 'programmes/copier-semaine-json&id=' . $id, ['semaine_source' => '1', 'semaine_cible' => '2', 'mode' => 'ajouter'], $jeton);
    verifier('copier la semaine 1 vers la semaine 2 → 3 repas copiés', $s['code'] === 200 && str_contains($s['json']['message'], '3 repas copiés'));
    $s = appelJson($karim, 'POST', 'programmes/vider-jour-json&id=' . $id, ['date' => jour(2)], $jeton);
    verifier('vider un jour → 1 repas retiré', $s['code'] === 200 && str_contains($s['json']['message'], '1 repas retiré'));
    $s = appelJson($karim, 'POST', 'programmes/retirer-repas-json&repas=' . $repasId, [], $jeton);
    verifier('retirer un repas → 200', $s['code'] === 200 && str_contains($s['json']['message'], 'retiré'));

    // ------------------------------------------------------------------
    section('RG17 : repas déjà suivi par le patient (verrouillé) via les points d\'accès JSON');
    // ------------------------------------------------------------------
    // Jour 3 : le couscous copié plus haut ; on y ajoute une 2e recette, libre. Le suivi est écrit en base (test).
    $chorba = Recette::trouverParNom('Chorba frik');
    appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, ['date' => jour(3), 'type' => 'diner', 'recette_id' => (string) $chorba->getId(), 'nb_portions' => '1', 'semaine' => '1'], $jeton);
    $q = $db->prepare('SELECT id FROM repas_programme WHERE programme_id = ? AND date_repas = ? AND type_repas = ?');
    $q->execute([$id, jour(3), 'dejeuner']);
    $repasSuivi = (int) $q->fetchColumn();
    $db->prepare("INSERT INTO suivi_repas (repas_programme_id, statut) VALUES (?, 'realise')")->execute([$repasSuivi]);
    $s = appelJson($karim, 'GET', 'programmes/semaine-json&id=' . $id . '&semaine=1');
    $repasJour3 = $s['json']['semaine']['jours'][3]['repas']['dejeuner'][0] ?? [];
    verifier('semaine-json : le repas suivi est marqué verrouillé, avec son statut « Réalisé »',
        ($repasJour3['verrouille'] ?? false) === true && ($repasJour3['suivi_libelle'] ?? '') === 'Réalisé');
    verifierEgal('… 1 repas modifiable sur 2 ce jour-là', 1, $s['json']['semaine']['jours'][3]['nb_repas_modifiables'] ?? null);
    $s = appelJson($karim, 'POST', 'programmes/modifier-repas-json&repas=' . $repasSuivi, ['nb_portions' => '3', 'remarque' => ''], $jeton);
    verifier('modifier les portions d\'un repas suivi → 422 avec message en français', $s['code'] === 422 && str_contains($s['json']['erreur'] ?? '', 'verrouillé'));
    $s = appelJson($karim, 'POST', 'programmes/retirer-repas-json&repas=' . $repasSuivi, [], $jeton);
    verifier('retirer un repas suivi → 422', $s['code'] === 422 && str_contains($s['json']['erreur'] ?? '', 'déjà été suivi'));
    $s = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, ['date' => jour(3)] + $ajout, $jeton);
    verifier('rajouter la même recette dans sa case (RG16) → 422', $s['code'] === 422 && str_contains($s['json']['erreur'] ?? '', 'déjà été suivi'));
    $s = appelJson($karim, 'POST', 'programmes/vider-jour-json&id=' . $id, ['date' => jour(3)], $jeton);
    verifier('vider le jour → « 1 repas retiré, 1 repas déjà suivi conservé »', $s['code'] === 200
        && str_contains($s['json']['message'], '1 repas retiré') && str_contains($s['json']['message'], '1 repas déjà suivi conservé'));
    $s = appelJson($karim, 'POST', 'programmes/copier-jour-json&id=' . $id, ['source' => jour(1), 'cibles' => [jour(3)], 'mode' => 'remplacer'], $jeton);
    verifier('copie « remplacer » vers ce jour → le repas suivi est conservé et annoncé', $s['code'] === 200
        && str_contains($s['json']['message'], '1 repas déjà suivi conservé'));
    $q = $db->prepare('SELECT COUNT(*) FROM suivi_repas WHERE repas_programme_id = ?');
    $q->execute([$repasSuivi]);
    verifierEgal('… le suivi est intact', 1, (int) $q->fetchColumn());
    $db->prepare('DELETE FROM suivi_repas WHERE repas_programme_id = ?')->execute([$repasSuivi]);
    verifierEgal('ajout en GET → 405 (action POST uniquement)', 405, $karim->get('programmes/ajouter-repas-json&id=' . $id)['code']);

    // ------------------------------------------------------------------
    section('RG15 : une autre nutritionniste appelle les points d\'accès de mon programme');
    // ------------------------------------------------------------------
    $avant = nbRepas($db, $id);
    $repasRestant = (int) $db->query('SELECT id FROM repas_programme WHERE programme_id = ' . $id . ' LIMIT 1')->fetchColumn();
    $sarah = new Navigateur($base);
    $sarah->connecter('s.meziane@nutrition.dz', 'Demo@2026');
    $jetonSarah = $sarah->jeton('programmes/liste');
    verifierEgal('éditeur (page) → 403', 403, $sarah->get('programmes/voir&id=' . $id)['code']);
    verifierEgal('modifier les infos → 403', 403, $sarah->get('programmes/modifier&id=' . $id)['code']);
    verifierEgal('semaine-json → 403', 403, appelJson($sarah, 'GET', 'programmes/semaine-json&id=' . $id)['code']);
    verifierEgal('recettes-json → 403', 403, appelJson($sarah, 'GET', 'programmes/recettes-json&id=' . $id)['code']);
    verifierEgal('ajouter-repas-json (jeton valide) → 403', 403, appelJson($sarah, 'POST', 'programmes/ajouter-repas-json&id=' . $id, $ajout, $jetonSarah)['code']);
    verifierEgal('modifier-repas-json → 403', 403, appelJson($sarah, 'POST', 'programmes/modifier-repas-json&repas=' . $repasRestant, ['nb_portions' => '5'], $jetonSarah)['code']);
    verifierEgal('retirer-repas-json → 403', 403, appelJson($sarah, 'POST', 'programmes/retirer-repas-json&repas=' . $repasRestant, [], $jetonSarah)['code']);
    verifierEgal('copier-jour-json → 403', 403, appelJson($sarah, 'POST', 'programmes/copier-jour-json&id=' . $id, ['source' => jour(1), 'cibles' => [jour(4)], 'mode' => 'ajouter'], $jetonSarah)['code']);
    verifierEgal('copier-semaine-json → 403', 403, appelJson($sarah, 'POST', 'programmes/copier-semaine-json&id=' . $id, ['semaine_source' => '1', 'semaine_cible' => '2', 'mode' => 'remplacer'], $jetonSarah)['code']);
    verifierEgal('vider-jour-json → 403', 403, appelJson($sarah, 'POST', 'programmes/vider-jour-json&id=' . $id, ['date' => jour(8)], $jetonSarah)['code']);
    verifierEgal('proposer (formulaire) → 403', 403, $sarah->requete('POST', 'programmes/proposer&id=' . $id, ['csrf_jeton' => $jetonSarah])['code']);
    verifierEgal('retirer la proposition (formulaire) → 403', 403, $sarah->requete('POST', 'programmes/retirer-proposition&id=' . $id, ['csrf_jeton' => $jetonSarah])['code']);
    verifier('… le programme n\'a pas changé (repas et statut)', nbRepas($db, $id) === $avant && statut($db, $id) === 'brouillon');
    verifier('… et n\'apparaît pas dans sa liste', !str_contains($sarah->get('programmes/liste')['corps'], 'Programme HTTP'));

    $chef = new Navigateur($base);
    $chef->connecter('chef@nutrition.dz', 'Demo@2026');
    verifierEgal('le chef ouvre l\'éditeur → 200', 200, $chef->get('programmes/voir&id=' . $id)['code']);
    verifierEgal('… et ses points d\'accès JSON → 200', 200, appelJson($chef, 'GET', 'programmes/semaine-json&id=' . $id)['code']);

    $anonyme = new Navigateur($base);
    verifierEgal('sans session : semaine-json → 401', 401, appelJson($anonyme, 'GET', 'programmes/semaine-json&id=' . $id)['code']);
    $compte = new Navigateur($base);
    $compte->connecter('patient@http-programmes.test', 'Patient@2026');
    verifierEgal('compte patient : liste des programmes de l\'équipe → 403', 403, $compte->get('programmes/liste')['code']);
    verifierEgal('compte patient : semaine-json → 403', 403, appelJson($compte, 'GET', 'programmes/semaine-json&id=' . $id)['code']);

    // ------------------------------------------------------------------
    section('Modification des informations (RG08), proposition et acceptation (RG09, phase 8C)');
    // ------------------------------------------------------------------
    $r = $karim->requete('POST', 'programmes/mettre-a-jour&id=' . $id, ['csrf_jeton' => $jeton, 'titre' => 'Programme HTTP',
        'date_debut' => jour(0), 'date_fin' => jour(5), 'objectif_energie' => '1800', 'objectif_proteines' => '', 'objectif_glucides' => '', 'objectif_lipides' => '', 'remarques' => '']);
    verifier('raccourcir en excluant des repas → refusé avec le nombre de repas', $r['code'] === 200 && preg_match('/\d+ repas planifiés? serai(en)?t en dehors/u', $r['corps']) === 1);

    $actif = $karimModele->creerProgramme($patient, ['titre' => 'Test actif en cours', 'date_debut' => jour(-2), 'date_fin' => jour(5), 'objectifs' => []]);
    $actif = accepterPourTest($actif);
    verifierEgal('l\'ancienne route « programmes/activer » n\'existe plus → 404', 404,
        $karim->requete('POST', 'programmes/activer&id=' . $id, ['csrf_jeton' => $jeton, 'termine_id' => '0'])['code']);
    verifierEgal('… le programme reste un brouillon', 'brouillon', statut($db, $id));
    $karim->requete('POST', 'programmes/proposer&id=' . $id, ['csrf_jeton' => $jeton]);
    verifierEgal('« Proposer au patient » → proposé (jamais actif)', 'propose', statut($db, $id));
    $tour = (string) Programme::trouverParId($id)->getNumeroTour();
    $r = $compte->get('patient/programme-propose&id=' . $id);
    verifier('page « Programme proposé » : la confirmation nomme le programme qui sera terminé (RG09)', $r['code'] === 200
        && str_contains($r['corps'], 'Test actif en cours') && str_contains($r['corps'], 'sera terminé'));
    $compte->requete('POST', 'patient/accepter-programme&id=' . $id, ['csrf_jeton' => $compte->jeton('patient/programme-propose&id=' . $id), 'tour' => $tour]);
    verifier('acceptation par la patiente → nouveau actif, ancien terminé', statut($db, $id) === 'actif' && statut($db, $actif->getId()) === 'termine');
    $karim->requete('POST', 'programmes/supprimer&id=' . $id, ['csrf_jeton' => $jeton]);
    verifierEgal('RG11 : suppression d\'un programme actif refusée', 'actif', statut($db, $id));

    $r = $karim->get('patients/voir&id=' . $pid);
    verifier('dossier patient : programme actif et historique affichés', str_contains($r['corps'], 'Programme HTTP') && str_contains($r['corps'], 'Test actif en cours')
        && str_contains($r['corps'], 'Ouvrir l\'éditeur'));
    $r = $karim->get('patients/liste');
    verifier('liste des patients : colonne « Programme actif » remplie', str_contains($r['corps'], 'Programme HTTP'));
    $r = $karim->get('programmes/liste&statut=actif');
    verifier('liste des programmes filtrée « Actif » : 200, contient le programme', $r['code'] === 200 && sansErreurPhp($r['corps']) && str_contains($r['corps'], 'Programme HTTP'));
    $r = $karim->get('programmes/liste&patient=' . $pid . '&statut=termine');
    verifier('filtre patient + « Terminé » : les deux programmes terminés, pas l\'actif', str_contains($r['corps'], 'Test actif en cours')
        && str_contains($r['corps'], 'Test périmé') && !str_contains($r['corps'], '>Programme HTTP<'));
    $r = $karim->get('programmes/voir&id=' . $actif->getId());
    verifier('programme terminé : lecture seule, sans bouton de modification', $r['code'] === 200 && str_contains($r['corps'], 'lecture seule')
        && !str_contains($r['corps'], 'Modifier les infos') && !str_contains($r['corps'], 'id="modalAjout"'));
    $s = appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $actif->getId(), $ajout, $jeton);
    verifier('ajout dans un programme terminé → 422', $s['code'] === 422 && str_contains($s['json']['erreur'], 'terminé'));
    $r = $karim->get('tableau-de-bord/index');
    verifier('tableau de bord : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
} finally {
    nettoyer($db);
}

resume();
