<?php

/**
 * Tests HTTP de l'espace patient et du suivi (phase 6, WAMP doit être démarré).
 *
 * - Pages du patient : Aujourd'hui, Mon programme, fiche d'un repas (quantités ajustées),
 *   Historique, Mon compte (nutritionniste et son e-mail).
 * - Suivi (point d'accès JSON) : jeton CSRF obligatoire, repas du jour ou passé accepté,
 *   repas futur refusé (RG12, 422), statut inconnu refusé, GET refusé (405).
 * - Cloisonnement (URL modifiée) : patient A sur le repas / le programme du patient B → 403,
 *   POST de suivi sur le repas de B → 403, brouillon de A → 403 ; nutritionniste sur les pages
 *   du patient → 403.
 * - Côté équipe : onglet « Suivi » (200 pour le référent, 403 pour une autre nutritionniste,
 *   403 pour un patient), colonne « Dernier suivi » de la liste des patients, XSS échappé.
 *
 * Deux patients de test sont créés pour Karim puis supprimés à la fin (avec leurs programmes et
 * leurs suivis) : les données de démonstration ne sont pas modifiées.
 * Prérequis : installer.php --demo et seed_recettes_algeriennes.php.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_suivi.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Models\Recette;
use App\Models\Utilisateur;

$db = Database::getConnexion();

/** Supprime les patients de test, leurs programmes, repas et suivis (seulement pour les tests). */
function nettoyer(PDO $db): void
{
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%@http-suivi.test') AS t";
    $db->exec("DELETE FROM programme WHERE patient_id IN ($ids)");   // repas et suivis : CASCADE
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

/** POST du suivi d'un repas (fetch) : en-têtes Accept et X-CSRF-Token. @return array{code: int, json: ?array} */
function suivre(Navigateur $n, int $repasId, array $donnees, ?string $jeton): array
{
    $entetes = ['Accept: application/json'];
    if ($jeton !== null) {
        $entetes[] = 'X-CSRF-Token: ' . $jeton;
    }
    $r = $n->requete('POST', 'suivi/enregistrer-json&repas=' . $repasId, $donnees, $entetes);
    return ['code' => $r['code'], 'json' => json_decode($r['corps'], true)];
}

function statutSuivi(PDO $db, int $repasId): ?string
{
    $q = $db->prepare('SELECT statut FROM suivi_repas WHERE repas_programme_id = ?');
    $q->execute([$repasId]);
    $s = $q->fetchColumn();
    return $s === false ? null : $s;
}

try {
    $karimModele = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $couscous = Recette::trouverParNom('Couscous aux légumes et à la viande');
    $chorba = Recette::trouverParNom('Chorba frik');
    if ($couscous === null || $chorba === null) {
        echo "IGNORÉ : recettes algériennes absentes — lancez seed_recettes_algeriennes.php.\n";
        exit(1);
    }

    // Patient A : programme actif (jours −3 à +3), un couscous au déjeuner chaque jour et 1,5 chorba au dîner
    // d'aujourd'hui ; plus un brouillon. Patient B : programme actif avec un repas aujourd'hui.
    $patientA = $karimModele->creerPatient(['nom' => 'Suivi', 'prenom' => 'Alpha', 'email' => 'alpha@http-suivi.test',
        'sexe' => 'femme', 'date_naissance' => '1990-01-01'], 'Patient@2026');
    $patientB = $karimModele->creerPatient(['nom' => 'Suivi', 'prenom' => 'Bravo', 'email' => 'bravo@http-suivi.test',
        'sexe' => 'homme', 'date_naissance' => '1985-05-05'], 'Patient@2026');
    $programmeA = $karimModele->creerProgramme($patientA, ['titre' => 'Programme suivi A', 'date_debut' => jour(-3), 'date_fin' => jour(3),
        'objectifs' => ['energie' => 2000.0]]);
    $repasA = [];
    for ($i = -3; $i <= 3; $i++) {
        $repasA[$i] = $programmeA->ajouterRepas(jour($i), 'dejeuner', $couscous, 1.0)['repas']->getId();
    }
    $chorbaA = $programmeA->ajouterRepas(jour(0), 'diner', $chorba, 1.5)['repas']->getId();
    $programmeA = accepterPourTest($programmeA);
    $brouillonA = $karimModele->creerProgramme($patientA, ['titre' => 'Brouillon suivi A', 'date_debut' => jour(5), 'date_fin' => jour(9), 'objectifs' => []]);
    $programmeB = $karimModele->creerProgramme($patientB, ['titre' => 'Programme suivi B', 'date_debut' => jour(-1), 'date_fin' => jour(5), 'objectifs' => []]);
    $repasB = $programmeB->ajouterRepas(jour(0), 'dejeuner', $chorba, 1.0)['repas']->getId();
    $programmeB = accepterPourTest($programmeB);

    $alpha = new Navigateur($base);
    $alpha->connecter('alpha@http-suivi.test', 'Patient@2026');

    // ------------------------------------------------------------------
    section('Pages de l\'espace patient');
    // ------------------------------------------------------------------
    $r = $alpha->get('patient/aujourdhui');
    verifier('Aujourd\'hui : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('… les repas du jour et les boutons de suivi', str_contains($r['corps'], 'Couscous aux légumes et à la viande')
        && str_contains($r['corps'], 'data-statut="realise"') && str_contains($r['corps'], 'Partiellement'));
    verifier('… le compteur « Repas renseignés : 0 / 2 »', (bool) preg_match('/Repas renseignés : <strong data-nb-suivis>0<\/strong> \/ 2/', $r['corps']));
    verifier('… les jours suivants', str_contains($r['corps'], 'Les jours suivants'));
    verifier('… navigation : Mon programme et Historique', str_contains($r['corps'], 'route=patient/programme') && str_contains($r['corps'], 'route=patient/historique'));
    $jeton = $alpha->jeton('patient/aujourdhui');

    $r = $alpha->get('patient/programme');
    verifier('Mon programme : 200 sans erreur PHP, titre du programme', $r['code'] === 200 && sansErreurPhp($r['corps']) && str_contains($r['corps'], 'Programme suivi A'));
    verifier('… le brouillon n\'apparaît nulle part', !str_contains($r['corps'], 'Brouillon suivi A'));
    verifier('… les repas futurs sont « À venir »', str_contains($r['corps'], 'À venir'));

    $r = $alpha->get('patient/repas&id=' . $chorbaA);
    verifier('fiche du repas : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('… portions recommandées : 1,5 portion', str_contains($r['corps'], '<strong>1,5 portion</strong>'));
    // Quantité ajustée du 1er ingrédient de la chorba : quantité × 1,5 / portions de la recette.
    $premier = $chorba->getIngredients()[0];
    $ajuste = App\Core\Format::quantite($premier->getQuantite() * 1.5 / $chorba->getNbPortions(), $premier->getAliment()->getUnite());
    verifier('… quantité ajustée affichée (' . $ajuste . ' de ' . $premier->getAliment()->getNom() . ')', str_contains($r['corps'], $ajuste));
    verifier('… étapes de préparation', str_contains($r['corps'], 'Préparation'));

    $r = $alpha->get('patient/historique');
    verifier('Historique : 200, état vide (aucun programme terminé)', $r['code'] === 200 && sansErreurPhp($r['corps']) && str_contains($r['corps'], 'Aucun programme terminé'));
    $r = $alpha->get('compte/index');
    verifier('Mon compte : nutritionniste et son e-mail', $r['code'] === 200 && str_contains($r['corps'], 'Karim Haddad') && str_contains($r['corps'], 'k.haddad@nutrition.dz'));

    // ------------------------------------------------------------------
    section('Suivi d\'un repas (point d\'accès JSON)');
    // ------------------------------------------------------------------
    $s = suivre($alpha, $repasA[-1], ['statut' => 'realise'], null);
    verifier('sans en-tête CSRF → 403, rien d\'enregistré', $s['code'] === 403 && statutSuivi($db, $repasA[-1]) === null);
    $s = suivre($alpha, $repasA[-1], ['statut' => 'realise'], 'faux-jeton');
    verifierEgal('faux jeton → 403', 403, $s['code']);
    $s = suivre($alpha, $repasA[-1], ['statut' => 'realise'], $jeton);
    verifier('repas d\'hier « Réalisé » → 200, statut renvoyé', $s['code'] === 200 && ($s['json']['libelle'] ?? '') === 'Réalisé');
    verifierEgal('… enregistré en base', 'realise', statutSuivi($db, $repasA[-1]));
    $s = suivre($alpha, $repasA[0], ['statut' => 'partiel', 'commentaire' => 'Trop salé <script>alert(1)</script>'], $jeton);
    verifier('repas du jour « Partiellement » avec commentaire → 200, compteur du jour 1 / 2', $s['code'] === 200
        && ($s['json']['jour']['nb_suivis'] ?? null) === 1 && ($s['json']['jour']['nb_repas'] ?? null) === 2);
    verifierEgal('… phase 8E : 1 repas « fait » (réalisé ou partiel) dans le JSON', 1, $s['json']['jour']['nb_faits'] ?? null);
    verifier('… phase 8E : série et bilan de la semaine dans le JSON', is_int($s['json']['serie'] ?? null)
        && ($s['json']['semaine']['numero'] ?? null) === 1 && ($s['json']['semaine']['renseignes'] ?? 0) >= 1
        && ($s['json']['semaine']['prevus'] ?? 0) >= 2);
    $s = suivre($alpha, $repasA[0], ['statut' => 'realise'], $jeton);
    verifier('modifier le statut sans renvoyer le commentaire → commentaire conservé', $s['code'] === 200
        && ($s['json']['commentaire'] ?? '') === 'Trop salé <script>alert(1)</script>');
    $s = suivre($alpha, $repasA[1], ['statut' => 'realise'], $jeton);
    verifier('RG12 : repas de demain → 422 avec un message en français', $s['code'] === 422 && str_contains($s['json']['erreur'] ?? '', 'prévu le'));
    verifier('… rien d\'enregistré', statutSuivi($db, $repasA[1]) === null);
    $s = suivre($alpha, $repasA[-2], ['statut' => 'mange'], $jeton);
    verifierEgal('statut inconnu → 422', 422, $s['code']);
    $s = suivre($alpha, $repasA[-2], ['statut' => 'realise', 'commentaire' => str_repeat('x', 501)], $jeton);
    verifierEgal('commentaire trop long → 422', 422, $s['code']);
    verifierEgal('GET sur le point d\'accès → 405', 405, $alpha->get('suivi/enregistrer-json&repas=' . $repasA[-2])['code']);
    $s = suivre($alpha, 999999999, ['statut' => 'realise'], $jeton);
    verifierEgal('repas inexistant → 404', 404, $s['code']);

    $r = $alpha->get('patient/aujourdhui');
    verifier('commentaire réaffiché ÉCHAPPÉ (pas de balise <script> active)', str_contains($r['corps'], 'Trop salé &lt;script&gt;')
        && !str_contains($r['corps'], '<script>alert(1)</script>'));
    verifier('… compteur « 1 / 2 » et badge « Réalisé »', (bool) preg_match('/<strong data-nb-suivis>1<\/strong> \/ 2/', $r['corps']));
    verifier('… phase 8E : anneau à 50 % et message « Encore 1 repas à renseigner »',
        str_contains($r['corps'], 'stroke-dashoffset: 50') && str_contains($r['corps'], 'Bien parti ! Encore 1 repas à renseigner.'));
    verifier('… phase 8E : salutation, petit mot du jour, couleur du type de repas',
        (bool) preg_match('/(Bonjour|Bon après-midi|Bonsoir), Alpha/', $r['corps'])
        && str_contains($r['corps'], 'Le petit mot du jour') && str_contains($r['corps'], 'type-repas-dejeuner'));
    verifier('… phase 8E : cartes « Ma série » et « Cette semaine »', str_contains($r['corps'], 'Ma série')
        && str_contains($r['corps'], 'data-serie-nombre') && str_contains($r['corps'], 'Cette semaine'));

    // ------------------------------------------------------------------
    section('Cloisonnement : le patient A modifie l\'URL');
    // ------------------------------------------------------------------
    verifierEgal('fiche d\'un repas du patient B → 403', 403, $alpha->get('patient/repas&id=' . $repasB)['code']);
    verifierEgal('programme du patient B → 403', 403, $alpha->get('patient/programme&id=' . $programmeB->getId())['code']);
    verifierEgal('son propre brouillon → 403', 403, $alpha->get('patient/programme&id=' . $brouillonA->getId())['code']);
    verifierEgal('programme inexistant → 404', 404, $alpha->get('patient/programme&id=999999999')['code']);
    $s = suivre($alpha, $repasB, ['statut' => 'non_realise'], $jeton);
    verifier('suivi du repas du patient B (jeton valide) → 403, rien d\'enregistré', $s['code'] === 403 && statutSuivi($db, $repasB) === null);
    verifierEgal('page de l\'équipe (programmes/suivi) → 403', 403, $alpha->get('programmes/suivi&id=' . $programmeA->getId())['code']);

    // ------------------------------------------------------------------
    section('Côté nutritionniste');
    // ------------------------------------------------------------------
    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
    verifierEgal('Karim sur une page du patient → 403', 403, $karim->get('patient/aujourdhui')['code']);
    verifierEgal('Karim sur le point d\'accès de suivi → 403', 403, suivre($karim, $repasA[-3], ['statut' => 'realise'], $karim->jeton('programmes/liste'))['code']);
    $r = $karim->get('programmes/suivi&id=' . $programmeA->getId());
    verifier('onglet « Suivi » : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    // 5 repas prévus jusqu'à aujourd'hui (jours −3 à 0, plus la chorba du jour) : hier réalisé, aujourd'hui
    // réalisé → (2 + 0) ÷ 5 = 40 %.
    verifier('… taux d\'adhésion 40 % (2 réalisés sur 5 prévus)', str_contains($r['corps'], '40' . "\u{00A0}" . '%'));
    verifier('… commentaire du patient échappé', str_contains($r['corps'], 'Trop salé &lt;script&gt;') && !str_contains($r['corps'], '<script>alert(1)</script>'));
    verifier('… calendrier et graphiques (Chart.js local)', str_contains($r['corps'], 'Calendrier du suivi') && str_contains($r['corps'], 'vendor/chartjs/chart.umd.min.js')
        && str_contains($r['corps'], 'id="donneesSuivi"'));
    verifier('… aucune ressource externe', !preg_match('/(src|href)="https?:\/\//', $r['corps']));
    $r = $karim->get('programmes/voir&id=' . $programmeA->getId());
    verifier('éditeur : onglets « Grille » et « Suivi »', $r['code'] === 200 && str_contains($r['corps'], 'route=programmes/suivi'));
    $r = $karim->get('patients/liste');
    verifier('liste des patients : « Dernier suivi » rempli pour Alpha', (bool) preg_match('/Alpha.*?' . preg_quote(date('d/m/Y'), '/') . ' à/s', $r['corps']));
    $r = $karim->get('patients/voir&id=' . $patientA->getId());
    verifier('dossier patient : taux d\'adhésion et lien « Voir le suivi »', str_contains($r['corps'], 'Taux d\'adhésion') && str_contains($r['corps'], 'Voir le suivi'));
    $r = $karim->get('programmes/suivi&id=' . $brouillonA->getId());
    verifier('onglet « Suivi » d\'un brouillon : état vide explicite', $r['code'] === 200 && str_contains($r['corps'], 'pas encore accepté par le patient'));

    $sarah = new Navigateur($base);
    $sarah->connecter('s.meziane@nutrition.dz', 'Demo@2026');
    verifierEgal('autre nutritionniste sur l\'onglet « Suivi » → 403 (RG15)', 403, $sarah->get('programmes/suivi&id=' . $programmeA->getId())['code']);
    $chef = new Navigateur($base);
    $chef->connecter('chef@nutrition.dz', 'Demo@2026');
    verifierEgal('le chef → 200', 200, $chef->get('programmes/suivi&id=' . $programmeA->getId())['code']);

    // ------------------------------------------------------------------
    section('Programme terminé : historique en lecture seule');
    // ------------------------------------------------------------------
    $db->prepare("UPDATE programme SET statut = 'termine' WHERE id = ?")->execute([$programmeA->getId()]);
    $r = $alpha->get('patient/historique');
    verifier('Historique : le programme terminé et son taux (40 %)', str_contains($r['corps'], 'Programme suivi A') && str_contains($r['corps'], '40' . "\u{00A0}" . '%'));
    $r = $alpha->get('patient/programme&id=' . $programmeA->getId());
    verifier('consultation du programme terminé : 200, sans bouton de suivi', $r['code'] === 200 && !str_contains($r['corps'], 'data-statut="realise"'));
    $r = $alpha->get('patient/repas&id=' . $repasA[-2]);
    verifier('fiche d\'un repas terminé : lecture seule, raison affichée', $r['code'] === 200 && !str_contains($r['corps'], 'data-statut="realise"')
        && str_contains($r['corps'], 'Ce programme est terminé'));
    $s = suivre($alpha, $repasA[-2], ['statut' => 'realise'], $jeton);
    verifier('suivi d\'un programme terminé → 422', $s['code'] === 422 && str_contains($s['json']['erreur'] ?? '', 'terminé'));
    $r = $alpha->get('patient/aujourdhui');
    verifier('Aujourd\'hui sans programme actif : état vide + lien vers l\'historique', str_contains($r['corps'], 'Aucun programme pour l\'instant')
        && str_contains($r['corps'], 'Voir mes programmes passés'));
} finally {
    nettoyer($db);
}

resume();
