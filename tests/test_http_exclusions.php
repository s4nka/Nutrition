<?php

/**
 * Tests HTTP de la phase 8D : allergies et exclusions structurées (contre Apache).
 *
 * - point d'accès des suggestions (connexion, visiteur de l'inscription, paramètres, données renvoyées) ;
 * - dossier patient : saisie par étiquettes, champs cachés, erreurs, RG28 (autre nutritionniste → 403) ;
 * - « Mon compte » du patient : ses exclusions seulement (celles du nutritionniste conservées), CSRF, rôles ;
 * - RG27 : grille, fenêtre d'ajout (badge, filtre), 409 sans confirmation pour une allergie,
 *   résumé avant la proposition (case obligatoire), recherche par critères, fiche recette dans le
 *   contexte d'un patient, avertissement côté patient ;
 * - gestion des familles par le chef (CSRF, rôles, aperçu, ajout, retrait, suppression) ;
 * - XSS dans les noms et les précisions ; inscription en ligne avec allergies.
 * Données de démonstration requises. Les données de test sont supprimées à la fin.
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Models\Allergene;
use App\Models\Inscription;
use App\Models\PatientExclusion;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\Utilisateur;

$db = Database::getConnexion();

const TITRE_TEST = 'Programme HTTP 8D';
const FAMILLE_XSS = '<script>alert(1)</script> Famille 8D';
const DOMAINE_TEST = '@http-exclusions.test';

function nettoyer(PDO $db): void
{
    $db->exec("DELETE FROM programme WHERE titre = '" . TITRE_TEST . "'");
    $db->exec("DELETE FROM allergene WHERE nom LIKE '%Famille 8D%'");
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%" . DOMAINE_TEST . "') AS t";
    $db->exec("DELETE FROM patient_exclusion WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM demande WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($ids)");
}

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

/** Champs du dossier patient tels que le formulaire les renvoie, + exclusions (champs cachés). */
function formulaireDossier(Utilisateur $p, string $jeton, ?array $exclusions): array
{
    $champs = [
        'csrf_jeton' => $jeton, 'nom' => $p->getNom(), 'prenom' => $p->getPrenom(), 'email' => $p->getEmail(),
        'sexe' => $p->getSexe(), 'date_naissance' => $p->getDateNaissance(), 'telephone' => (string) $p->getTelephone(),
        'taille_cm' => (string) $p->getTailleCm(), 'poids_kg' => (string) $p->getPoidsKg(),
        'niveau_activite' => (string) $p->getNiveauActivite(), 'objectif' => (string) $p->getObjectif(),
        'allergies' => (string) $p->getAllergies(), 'notes' => (string) $p->getNotes(),
    ];
    if ($exclusions !== null) {
        $champs['exclusions_envoyees'] = '1';
        $champs['exclusions'] = $exclusions;
    }
    return $champs;
}

function exclusionsDe(int $patientId): array
{
    return array_map(fn (PatientExclusion $e) => $e->getNiveau() . ':' . $e->getNom() . ($e->getPrecision() !== null ? ':' . $e->getPrecision() : ''),
        PatientExclusion::pourPatient($patientId));
}

$lina = Utilisateur::trouverParEmail('l.hamidi@patient.dz');
$rachid = Utilisateur::trouverParEmail('r.belkacem@patient.dz');
$cherif = Utilisateur::trouverParEmail('m.cherif@patient.dz');
$sarahModele = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');
$arachides = Allergene::trouverParNom('Arachides');
$kiwi = Allergene::trouverParNom('Kiwi');
$collation = Recette::trouverParNom('Collation dattes, lben et amandes');
$couscous = Recette::trouverParNom('Couscous aux légumes et à la viande');
$navet = (int) $db->query("SELECT id FROM aliment WHERE nom = 'Navet, pelé, cru'")->fetchColumn();
$exclusionsRachidAvant = PatientExclusion::pourPatient($rachid->getId());
$allergiesRachidAvant = $rachid->getAllergies();

nettoyer($db);
try {
    $chef = new Navigateur($base);
    $chef->connecter('chef@nutrition.dz', 'Demo@2026');
    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
    $sarah = new Navigateur($base);
    $sarah->connecter('s.meziane@nutrition.dz', 'Demo@2026');
    $patientLina = new Navigateur($base);
    $patientLina->connecter('l.hamidi@patient.dz', 'Demo@2026');
    $patientCherif = new Navigateur($base);
    $patientCherif->connecter('m.cherif@patient.dz', 'Demo@2026');

    // ==================================================================
    section('Suggestions : exclusions/suggestions-json');
    // ==================================================================
    $visiteur = new Navigateur($base);
    verifierEgal('visiteur sans formulaire d\'inscription → 401', 401, appelJson($visiteur, 'GET', 'exclusions/suggestions-json&q=lait')['code']);
    $visiteur->get('inscription/formulaire');
    $r = appelJson($visiteur, 'GET', 'exclusions/suggestions-json&q=lait');
    verifier('visiteur qui a ouvert le formulaire d\'inscription → 200', $r['code'] === 200 && ($r['json']['suggestions'][0]['nom'] ?? '') === 'Lait');
    $r = appelJson($patientCherif, 'GET', 'exclusions/suggestions-json&q=Arach');
    verifier('patient connecté : « Arach » → « Arachides » (allergène majeur) en premier',
        $r['code'] === 200 && $r['json']['suggestions'][0] === ['type' => 'allergene', 'id' => $arachides->getId(), 'nom' => 'Arachides', 'badge' => 'Allergène majeur']);
    $r = appelJson($karim, 'GET', 'exclusions/suggestions-json&q=cacahu%C3%A8te');
    verifier('nutritionniste : « cacahuète » → « Arachides »', ($r['json']['suggestions'][0]['nom'] ?? '') === 'Arachides');
    $r = appelJson($karim, 'GET', 'exclusions/suggestions-json&q=arach&exclus%5B%5D=allergene-' . $arachides->getId());
    verifier('exclus[] : famille déjà choisie non proposée', !in_array('Arachides', array_column($r['json']['suggestions'], 'nom'), true));
    verifierEgal('1 lettre → liste vide', [], appelJson($karim, 'GET', 'exclusions/suggestions-json&q=a')['json']['suggestions']);
    verifierEgal('q absent → liste vide', [], appelJson($karim, 'GET', 'exclusions/suggestions-json')['json']['suggestions']);
    verifierEgal('q en tableau (paramètre piégé) → liste vide', [], appelJson($karim, 'GET', 'exclusions/suggestions-json&q%5B%5D=lait')['json']['suggestions']);
    $r = appelJson($karim, 'GET', 'exclusions/suggestions-json&q=la');
    verifier('10 suggestions au plus, champs id/type/nom/badge seulement',
        count($r['json']['suggestions']) === 10 && array_filter($r['json']['suggestions'], fn ($s) => array_keys($s) !== ['type', 'id', 'nom', 'badge']) === []);
    $r = $karim->requete('GET', 'exclusions/suggestions-json&q=lait', [], ['Accept: application/json']);
    verifier('aucune donnée de patient ni valeur nutritionnelle dans la réponse',
        !preg_match('/energie|kcal|valeur|patient|Lina|Hamidi/i', $r['corps']));

    // ==================================================================
    section('Dossier patient : saisie par étiquettes (Karim → Rachid)');
    // ==================================================================
    $page = $karim->get('patients/modifier&id=' . $rachid->getId());
    verifier('formulaire : composant d\'étiquettes, script local, étiquette « Navet » déjà là',
        $page['code'] === 200 && str_contains($page['corps'], 'data-saisie-etiquettes') && str_contains($page['corps'], 'js/saisie-etiquettes.js')
        && str_contains($page['corps'], 'Navet, pelé, cru') && str_contains($page['corps'], 'Autres précisions (texte libre)') && sansErreurPhp($page['corps']));
    verifier('champs cachés de l\'étiquette existante (fonctionne sans JavaScript)',
        str_contains($page['corps'], 'name="exclusions[0][id]" value="' . $navet . '"') && str_contains($page['corps'], 'name="exclusions_envoyees" value="1"'));
    $jeton = $karim->jeton('patients/modifier&id=' . $rachid->getId());

    $r = $karim->requete('POST', 'patients/mettre-a-jour&id=' . $rachid->getId(), formulaireDossier($rachid, $jeton, [
        ['type' => 'aliment', 'id' => (string) $navet, 'niveau' => 'aversion', 'precision' => ''],
        ['type' => 'allergene', 'id' => (string) $kiwi->getId(), 'niveau' => 'allergie', 'precision' => '<img src=x onerror=alert(1)>'],
    ]));
    verifier('enregistrement → dossier', redirigeVers($r, 'patients/voir&id=' . $rachid->getId()));
    verifierEgal('exclusions enregistrées (kiwi ajouté)', ['allergie:Kiwi:<img src=x onerror=alert(1)>', 'aversion:Navet, pelé, cru'], exclusionsDe($rachid->getId()));
    $dossier = $karim->get('patients/voir&id=' . $rachid->getId())['corps'];
    verifier('dossier : étiquettes groupées par niveau (« Allergie : », « Aversion : »), déclarant',
        str_contains($dossier, 'Allergie :') && str_contains($dossier, 'Aversion :') && str_contains($dossier, 'etiquette-allergie')
        && str_contains($dossier, 'par Dr Karim Haddad'));
    verifier('XSS : la précision est échappée dans le dossier',
        !str_contains($dossier, '<img src=x') && str_contains($dossier, '&lt;img src=x onerror=alert(1)&gt;'));
    $formulaire = $karim->get('patients/modifier&id=' . $rachid->getId())['corps'];
    verifier('XSS : la précision est échappée dans data-etiquettes et dans les champs cachés', !str_contains($formulaire, '<img src=x'));

    $r = $karim->requete('POST', 'patients/mettre-a-jour&id=' . $rachid->getId(), formulaireDossier($rachid, $jeton, null));
    verifier('formulaire sans le composant (exclusions_envoyees absent) → exclusions intactes',
        redirigeVers($r, 'patients/voir&id=' . $rachid->getId()) && count(exclusionsDe($rachid->getId())) === 2);
    $r = $karim->requete('POST', 'patients/mettre-a-jour&id=' . $rachid->getId(), formulaireDossier($rachid, $jeton, [
        ['type' => 'aliment', 'id' => (string) $navet, 'niveau' => 'tres_grave', 'precision' => ''],
    ]));
    verifier('niveau inconnu → formulaire réaffiché avec le message, rien d\'enregistré',
        $r['code'] === 200 && str_contains($r['corps'], 'Choisissez le niveau') && count(exclusionsDe($rachid->getId())) === 2);
    $r = $karim->requete('POST', 'patients/mettre-a-jour&id=' . $rachid->getId(), formulaireDossier($rachid, $jeton, []));
    verifier('toutes les étiquettes retirées → plus aucune exclusion', redirigeVers($r, 'patients/voir&id=' . $rachid->getId()) && exclusionsDe($rachid->getId()) === []);
    $r = $karim->requete('POST', 'patients/mettre-a-jour&id=' . $rachid->getId(), ['csrf_jeton' => 'faux'] + formulaireDossier($rachid, $jeton, []));
    verifierEgal('faux jeton CSRF → 403', 403, $r['code']);

    section('RG28 : accès aux exclusions = accès au dossier');
    verifierEgal('Karim → modifier le dossier de Lina (patiente de Sarah) → 403', 403, $karim->get('patients/modifier&id=' . $lina->getId())['code']);
    $r = $karim->requete('POST', 'patients/mettre-a-jour&id=' . $lina->getId(), formulaireDossier($lina, $jeton, []));
    verifier('Karim → POST sur le dossier de Lina → 403, allergies de Lina intactes', $r['code'] === 403 && count(exclusionsDe($lina->getId())) === 2);
    verifierEgal('Karim → fiche recette dans le contexte de Lina → 403', 403, $karim->get('recettes/voir&id=' . $collation->getId() . '&patient=' . $lina->getId())['code']);
    verifier('Karim → dossier de Lina → 403', $karim->get('patients/voir&id=' . $lina->getId())['code'] === 403);
    $dossierChef = $chef->get('patients/voir&id=' . $lina->getId())['corps'];
    verifier('le chef voit les allergies de Lina (« réaction sévère », « par Dr Sarah Meziane »)',
        str_contains($dossierChef, 'réaction sévère') && str_contains($dossierChef, 'par Dr Sarah Meziane'));
    verifier('liste des patients : icône pour Lina (exclusions structurées)',
        str_contains($sarah->get('patients/liste')['corps'], 'Allergies ou aliments à éviter'));
    $cherifDossier = $sarah->get('patients/voir&id=' . $cherif->getId())['corps'];
    verifier('dossier de M. Cherif : « déclarée par le patient »', str_contains($cherifDossier, 'déclarée par le patient'));

    // ==================================================================
    section('« Mon compte » du patient');
    // ==================================================================
    $page = $patientLina->get('compte/index');
    verifier('carte « Mes allergies et intolérances » avec le composant et les étiquettes verrouillées',
        $page['code'] === 200 && str_contains($page['corps'], 'Mes allergies et intolérances') && str_contains($page['corps'], '&quot;verrouillee&quot;:true')
        && sansErreurPhp($page['corps']));
    $jetonLina = $patientLina->jeton('compte/index');
    $r = $patientLina->requete('POST', 'compte/exclusions', ['csrf_jeton' => $jetonLina, 'exclusions_envoyees' => '1',
        'exclusions' => [['type' => 'allergene', 'id' => (string) $kiwi->getId(), 'niveau' => 'intolerance', 'precision' => 'bouche qui gratte']]]);
    verifier('Lina ajoute « Kiwi » → retour à « Mon compte »', redirigeVers($r, 'compte/index'));
    $e = PatientExclusion::pourPatient($lina->getId());
    verifier('… ses 2 allergies (déclarées par Sarah) sont conservées, le kiwi est déclaré par elle',
        count($e) === 3 && array_values(array_filter($e, fn ($x) => $x->getNom() === 'Kiwi'))[0]->getDeclareePar() === $lina->getId());
    verifier('… le dossier vu par Sarah affiche « déclarée par le patient »', str_contains($sarah->get('patients/voir&id=' . $lina->getId())['corps'], 'déclarée par le patient'));
    $r = $patientLina->requete('POST', 'compte/exclusions', ['csrf_jeton' => $jetonLina, 'exclusions_envoyees' => '1']);
    verifier('Lina vide le formulaire : seul SON kiwi disparaît', redirigeVers($r, 'compte/index') && count(exclusionsDe($lina->getId())) === 2);
    $r = $patientLina->requete('POST', 'compte/exclusions', ['csrf_jeton' => $jetonLina, 'exclusions' => [
        ['type' => 'allergene', 'id' => (string) $arachides->getId(), 'niveau' => 'aversion']]]);
    verifier('Lina ne peut pas changer le niveau d\'une allergie déclarée par Sarah',
        in_array('allergie:Arachides', exclusionsDe($lina->getId()), true));
    $r = $patientLina->requete('POST', 'compte/exclusions', ['csrf_jeton' => $jetonLina, 'exclusions' => [['type' => 'aliment', 'id' => '99999999', 'niveau' => 'allergie']]]);
    verifier('élément inexistant → 422 avec le message', $r['code'] === 422 && str_contains($r['corps'], 'existe plus'));
    verifierEgal('sans jeton CSRF → 403', 403, $patientLina->requete('POST', 'compte/exclusions', ['exclusions' => []])['code']);
    verifierEgal('GET → 405', 405, $patientLina->get('compte/exclusions')['code']);
    verifierEgal('un nutritionniste → compte/exclusions : 403', 403, $karim->requete('POST', 'compte/exclusions', ['csrf_jeton' => $karim->jeton('compte/index')])['code']);
    verifier('« Mon compte » de l\'équipe : pas de carte d\'allergies', !str_contains($karim->get('compte/index')['corps'], 'Mes allergies'));

    // ==================================================================
    section('RG27 : éditeur de programme (Sarah, programme de test pour Lina)');
    // ==================================================================
    $programme = $sarahModele->creerProgramme($lina, ['titre' => TITRE_TEST, 'date_debut' => jour(0), 'date_fin' => jour(6), 'objectifs' => []]);
    $id = $programme->getId();
    $programme->ajouterRepas(jour(1), 'dejeuner', $couscous, 1.0);
    $page = $sarah->get('programmes/voir&id=' . $id);
    verifier('éditeur : encadré des allergies, case « Exclure… » cochée, fenêtre rouge et fenêtre de proposition',
        str_contains($page['corps'], 'Allergies et aliments à éviter') && str_contains($page['corps'], 'id="rechercheExclure" data-critere="exclure" value="1" checked')
        && str_contains($page['corps'], 'id="modalAllergie"') && str_contains($page['corps'], 'id="modalProposition"') && sansErreurPhp($page['corps']));
    $jetonSarah = $sarah->jeton('programmes/voir&id=' . $id);

    $avec = appelJson($sarah, 'GET', 'programmes/recettes-json&id=' . $id . '&q=amandes&exclure=0');
    $ligne = $avec['json']['recettes'][0] ?? [];
    verifier('fenêtre d\'ajout sans filtre : la collation aux amandes, badge allergie',
        ($ligne['nom'] ?? '') === $collation->getNom() && ($ligne['conflit_niveau'] ?? '') === 'allergie'
        && str_contains($ligne['conflits'][0]['texte'] ?? '', 'allergie de Lina'));
    $sans = appelJson($sarah, 'GET', 'programmes/recettes-json&id=' . $id . '&q=amandes&exclure=1');
    verifierEgal('fenêtre d\'ajout avec « Exclure… » : la collation disparaît', [], $sans['json']['recettes']);

    $ajout = ['date' => jour(2), 'type' => 'collation', 'recette_id' => (string) $collation->getId(), 'nb_portions' => '1'];
    $r = appelJson($sarah, 'POST', 'programmes/ajouter-repas-json&id=' . $id, $ajout, $jetonSarah);
    verifier('allergie sans confirmation → 409 « confirmation_requise », aucun repas ajouté',
        $r['code'] === 409 && ($r['json']['confirmation_requise'] ?? false) === true && str_contains($r['json']['erreur'], 'allergique')
        && count($programme->getRepasDuJour(jour(2))) === 0);
    $r = appelJson($sarah, 'POST', 'programmes/ajouter-repas-json&id=' . $id, $ajout + ['confirmer_allergie' => '0'], $jetonSarah);
    verifierEgal('confirmer_allergie=0 → toujours 409', 409, $r['code']);
    $r = appelJson($sarah, 'POST', 'programmes/ajouter-repas-json&id=' . $id, $ajout + ['confirmer_allergie' => '1'], $jetonSarah);
    verifier('confirmation explicite → ajouté, message d\'avertissement',
        $r['code'] === 200 && $r['json']['type'] === 'avertissement' && str_contains($r['json']['message'], 'Attention : Contient')
        && count($programme->getRepasDuJour(jour(2))) === 1);
    $semaine = appelJson($sarah, 'GET', 'programmes/semaine-json&id=' . $id . '&semaine=1')['json']['semaine'];
    $repasGrille = [];
    foreach ($semaine['jours'] as $j) {
        foreach ($j['repas'] as $liste) {
            foreach ($liste as $rp) {
                $repasGrille[$rp['nom']] = $rp;
            }
        }
    }
    verifier('grille : badge sur la collation, rien sur le couscous',
        ($repasGrille[$collation->getNom()]['conflit_niveau'] ?? null) === 'allergie'
        && array_key_exists('conflit_niveau', $repasGrille[$couscous->getNom()] ?? []) && $repasGrille[$couscous->getNom()]['conflit_niveau'] === null);
    verifier('grille : lien vers la fiche recette dans le contexte de la patiente',
        str_contains($repasGrille[$collation->getNom()]['url'], 'patient=' . $lina->getId()));
    verifierEgal('ajout sans jeton → 403', 403, appelJson($sarah, 'POST', 'programmes/ajouter-repas-json&id=' . $id, $ajout + ['confirmer_allergie' => '1'])['code']);
    verifierEgal('Karim (pas le nutritionniste de Lina) → 403', 403,
        appelJson($karim, 'POST', 'programmes/ajouter-repas-json&id=' . $id, $ajout + ['confirmer_allergie' => '1'], $karim->jeton('compte/index'))['code']);

    $c = appelJson($sarah, 'GET', 'programmes/conflits-json&id=' . $id);
    verifier('résumé avant la proposition : 1 repas, allergie, date / repas / plat / aliment',
        $c['code'] === 200 && $c['json']['allergie'] === true && count($c['json']['repas']) === 1
        && $c['json']['repas'][0]['plat'] === $collation->getNom() && $c['json']['repas'][0]['repas'] === 'Collation'
        && $c['json']['repas'][0]['conflits'][0]['aliment'] === 'Amande, émondée, sans sel ajouté');
    verifierEgal('Karim → résumé → 403', 403, appelJson($karim, 'GET', 'programmes/conflits-json&id=' . $id)['code']);
    $r = $sarah->requete('POST', 'programmes/proposer&id=' . $id, ['csrf_jeton' => $jetonSarah, 'confirmer_conflits' => '0']);
    verifier('proposer sans « J\'ai vérifié ces repas » → refusé (reste brouillon)',
        redirigeVers($r, 'programmes/voir&id=' . $id) && Programme::trouverParId($id)->getStatut() === Programme::STATUT_BROUILLON);
    verifier('… avec le message d\'explication', str_contains($sarah->get('programmes/voir&id=' . $id)['corps'], 'J&#039;ai vérifié ces repas'));
    $r = $sarah->requete('POST', 'programmes/proposer&id=' . $id, ['csrf_jeton' => $jetonSarah, 'confirmer_conflits' => '1']);
    verifier('avec la case cochée → proposé', Programme::trouverParId($id)->getStatut() === Programme::STATUT_PROPOSE);
    $sarah->requete('POST', 'programmes/retirer-proposition&id=' . $id, ['csrf_jeton' => $jetonSarah]);

    $r = $sarah->get('recettes/voir&id=' . $collation->getId() . '&patient=' . $lina->getId());
    verifier('fiche recette (contexte Lina) : « Attention pour Lina Hamidi », l\'amande mise en évidence',
        $r['code'] === 200 && str_contains($r['corps'], 'Attention pour Lina Hamidi') && str_contains($r['corps'], 'badge-conflit-allergie') && sansErreurPhp($r['corps']));
    verifier('fiche du couscous (contexte Lina) : aucune exclusion',
        str_contains($sarah->get('recettes/voir&id=' . $couscous->getId() . '&patient=' . $lina->getId())['corps'], 'Aucune des allergies'));
    verifierEgal('fiche recette avec un patient inexistant → 404', 404, $sarah->get('recettes/voir&id=' . $collation->getId() . '&patient=99999999')['code']);
    verifier('fiche recette sans contexte : aucun encadré', !str_contains($sarah->get('recettes/voir&id=' . $collation->getId())['corps'], 'Attention pour'));

    // ==================================================================
    section('RG27 : « Rechercher un repas » et « Ajouter au programme… »');
    // ==================================================================
    $r = $sarah->get('recherche/repas&programme=' . $id . '&q=amandes');
    verifier('programme choisi : case « Exclure… » cochée par défaut, la collation écartée',
        str_contains($r['corps'], 'id="exclure" name="exclure" value="1" checked') && !str_contains($r['corps'], '>' . $collation->getNom() . '</a>'));
    $r = $sarah->get('recherche/repas&programme=' . $id . '&q=amandes&exclure_envoye=1');
    verifier('case décochée : la collation revient avec le badge « allergie de Lina »',
        str_contains($r['corps'], $collation->getNom()) && str_contains($r['corps'], 'badge-conflit-allergie') && str_contains($r['corps'], 'allergie de Lina'));
    verifier('« Ajouter au programme… » : conflits par programme dans data-conflits (échappés)',
        str_contains($r['corps'], 'data-conflits="{&quot;' . $collation->getId() . '&quot;') && sansErreurPhp($r['corps']));
    verifier('sans programme choisi : pas de case « Exclure… »', !str_contains($sarah->get('recherche/repas&q=amandes')['corps'], 'name="exclure"'));
    $r = $karim->get('recherche/repas&programme=' . $id . '&q=amandes');
    verifier('Karim avec le programme de Lina dans l\'URL : ignoré (pas d\'exclusion de Lina affichée)',
        $r['code'] === 200 && !str_contains($r['corps'], 'exclusions de Lina'));

    // ==================================================================
    section('RG27 : côté patient');
    // ==================================================================
    $actifCherif = $cherif->getProgrammeActif();
    $semaineCherif = $actifCherif->numeroSemaineDe(jour(0));
    $attendu = $actifCherif->getRepasEnConflit($actifCherif->getJoursSemaine($semaineCherif)) !== [];
    $page = $patientCherif->get('patient/programme');
    verifier('« Mon programme » de M. Cherif : avertissement « Ce plat contient « Lait » » ' . ($attendu ? 'présent' : 'absent'),
        $attendu === str_contains($page['corps'], 'Ce plat contient « Lait »') && sansErreurPhp($page['corps']));
    $repasLait = $actifCherif->getRepasEnConflit()[0] ?? null;
    if ($repasLait !== null) {
        $fiche = $patientCherif->get('patient/repas&id=' . $repasLait['repas_id']);
        verifier('fiche du repas : « parlez-en à votre nutritionniste »', str_contains($fiche['corps'], 'parlez-en à votre nutritionniste'));
    }
    verifier('« Aujourd\'hui » de M. Cherif sans erreur', sansErreurPhp($patientCherif->get('patient/aujourdhui')['corps']));

    // ==================================================================
    section('Familles d\'allergènes (chef)');
    // ==================================================================
    verifier('liste des familles (chef) : 18 familles, badges', str_contains($p = $chef->get('allergenes/liste')['corps'], 'Fruits à coque') && str_contains($p, 'Allergène majeur') && sansErreurPhp($p));
    verifierEgal('nutritionniste → allergenes/liste : 403', 403, $karim->get('allergenes/liste')['code']);
    verifierEgal('patient → allergenes/liste : 403', 403, $patientLina->get('allergenes/liste')['code']);
    $jetonChef = $chef->jeton('allergenes/creer');
    verifierEgal('nutritionniste → POST allergenes/enregistrer : 403', 403,
        $karim->requete('POST', 'allergenes/enregistrer', ['csrf_jeton' => $karim->jeton('compte/index'), 'nom' => 'X', 'type' => 'courant'])['code']);
    verifierEgal('chef sans jeton → 403', 403, $chef->requete('POST', 'allergenes/enregistrer', ['nom' => 'Sans jeton Famille 8D', 'type' => 'courant'])['code']);
    $r = $chef->requete('POST', 'allergenes/enregistrer', ['csrf_jeton' => $jetonChef, 'nom' => 'lait', 'type' => 'courant']);
    verifier('nom déjà pris → 422 avec le message', $r['code'] === 422 && str_contains($r['corps'], 'Une famille porte déjà ce nom'));
    $r = $chef->requete('POST', 'allergenes/enregistrer', ['csrf_jeton' => $jetonChef, 'nom' => FAMILLE_XSS, 'type' => 'courant', 'synonymes' => 'sarrasin, blé noir']);
    $famille = Allergene::trouverParNom(FAMILLE_XSS);
    verifier('famille créée → sa fiche', $famille !== null && redirigeVers($r, 'allergenes/voir&id=' . $famille->getId()));
    $fiche = $chef->get('allergenes/voir&id=' . $famille->getId())['corps'];
    verifier('XSS : nom de famille échappé (fiche et liste)', !str_contains($fiche, '<script>alert(1)')
        && str_contains($fiche, '&lt;script&gt;') && !str_contains($chef->get('allergenes/liste')['corps'], '<script>alert(1)'));
    verifier('XSS : nom échappé dans les suggestions (JSON)', !str_contains($karim->requete('GET', 'exclusions/suggestions-json&q=Famille%208D', [], ['Accept: application/json'])['corps'], '<script>'));
    $apercu = appelJson($chef, 'GET', 'allergenes/apercu-mot-cle-json&id=' . $famille->getId() . '&mots=sarrasin');
    verifier('aperçu par mot-clé : des aliments « sarrasin », rien d\'enregistré',
        $apercu['code'] === 200 && $apercu['json']['aliments'] !== [] && $famille->compterAliments() === 0);
    verifierEgal('aperçu par un nutritionniste → 403', 403, appelJson($karim, 'GET', 'allergenes/apercu-mot-cle-json&id=' . $famille->getId() . '&mots=sarrasin')['code']);
    verifierEgal('aperçu d\'une famille inexistante → 404', 404, appelJson($chef, 'GET', 'allergenes/apercu-mot-cle-json&id=999999&mots=x')['code']);
    $ids = array_column($apercu['json']['aliments'], 'id');
    $r = $chef->requete('POST', 'allergenes/ajouter-aliments&id=' . $famille->getId(), ['csrf_jeton' => $jetonChef, 'aliments' => $ids]);
    verifierEgal('aliments cochés ajoutés', count($ids), Allergene::trouverParId($famille->getId())->getNbAliments());
    $r = $chef->requete('POST', 'allergenes/ajouter-aliment&id=' . $famille->getId(), ['csrf_jeton' => $jetonChef, 'aliment_id' => (string) $navet]);
    verifier('un aliment ajouté avec l\'auto-complétion', in_array($navet, array_column(Allergene::trouverParId($famille->getId())->getAliments(), 'id'), true));
    $chef->requete('POST', 'allergenes/retirer-aliment&id=' . $famille->getId(), ['csrf_jeton' => $jetonChef, 'aliment_id' => (string) $navet]);
    verifier('… puis retiré', !in_array($navet, array_column(Allergene::trouverParId($famille->getId())->getAliments(), 'id'), true));
    $r = $chef->requete('POST', 'allergenes/mettre-a-jour&id=' . $famille->getId(), ['csrf_jeton' => $jetonChef, 'nom' => 'Sarrasin Famille 8D', 'type' => 'courant', 'synonymes' => 'galette']);
    verifier('renommée, synonymes modifiés', Allergene::trouverParId($famille->getId())->getNom() === 'Sarrasin Famille 8D'
        && Allergene::trouverParId($famille->getId())->getSynonymes() === 'galette');
    $r = $chef->requete('POST', 'allergenes/supprimer&id=' . $arachides->getId(), ['csrf_jeton' => $jetonChef]);
    verifier('supprimer « Arachides » (déclarée par Lina) → refusé', Allergene::trouverParId($arachides->getId()) !== null);
    $r = $chef->requete('POST', 'allergenes/supprimer&id=' . $famille->getId(), ['csrf_jeton' => $jetonChef]);
    verifier('supprimer une famille sans patient → supprimée', redirigeVers($r, 'allergenes/liste') && Allergene::trouverParId($famille->getId()) === null);
    verifierEgal('fiche paginée « Gluten », page 2 : 200', 200, $chef->get('allergenes/voir&id=' . Allergene::trouverParNom('Gluten')->getId() . '&page=2&q=pain')['code']);

    // ==================================================================
    section('Inscription en ligne avec allergies');
    // ==================================================================
    $inscrit = new Navigateur($base);
    $page = $inscrit->get('inscription/formulaire');
    verifier('formulaire : section facultative « Allergies ou intolérances connues »',
        str_contains($page['corps'], 'Allergies ou intolérances connues') && str_contains($page['corps'], 'js/saisie-etiquettes.js'));
    preg_match('/name="csrf_jeton" value="([a-f0-9]+)"/', $page['corps'], $m);
    sleep(Inscription::DELAI_MINIMUM);
    $r = $inscrit->requete('POST', 'inscription/enregistrer', [
        'csrf_jeton' => $m[1] ?? '', 'prenom' => 'Ines', 'nom' => 'Http', 'sexe' => 'femme', 'date_naissance' => '1990-04-15',
        'telephone' => '0552 11 22 33', 'email' => 'ines' . DOMAINE_TEST, 'mot_de_passe' => 'Secret123',
        'mot_de_passe_confirmation' => 'Secret123', 'nutritionniste_souhaite_id' => '', 'motif' => '', 'consentement' => '1', 'site_web' => '',
        'exclusions_envoyees' => '1', 'exclusions' => [['type' => 'allergene', 'id' => (string) $arachides->getId(), 'niveau' => 'allergie', 'precision' => '']],
    ]);
    $ines = Utilisateur::trouverParEmail('ines' . DOMAINE_TEST);
    verifier('inscription → page d\'attente, allergie aux arachides déclarée par elle-même',
        redirigeVers($r, 'patient/bienvenue') && $ines !== null && exclusionsDe($ines->getId()) === ['allergie:Arachides']
        && PatientExclusion::pourPatient($ines->getId())[0]->getDeclareePar() === $ines->getId());
    verifier('en attente d\'affectation : elle peut gérer ses allergies dans « Mon compte »',
        str_contains($inscrit->get('compte/index')['corps'], 'Mes allergies et intolérances'));
} finally {
    nettoyer($db);
    // Rachid : exclusions de démonstration remises comme avant le test.
    PatientExclusion::synchroniser($rachid->getId(), [], $sarahModele);
    $db->prepare('DELETE FROM patient_exclusion WHERE patient_id = ?')->execute([$rachid->getId()]);
    foreach ($exclusionsRachidAvant as $e) {
        $db->prepare('INSERT INTO patient_exclusion (patient_id, allergene_id, aliment_id, niveau, precision_exclusion, declaree_par, date_ajout)
                      VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$rachid->getId(), $e->getAllergeneId(), $e->getAlimentId(), $e->getNiveau(), $e->getPrecision(), $e->getDeclareePar(), $e->getDateAjout()]);
    }
    $db->prepare('UPDATE patient SET allergies = ? WHERE utilisateur_id = ?')->execute([$allergiesRachidAvant, $rachid->getId()]);
    // Lina : uniquement ses 2 allergies de démonstration.
    $db->prepare('DELETE FROM patient_exclusion WHERE patient_id = ? AND declaree_par = ?')->execute([$lina->getId(), $lina->getId()]);
}

resume();
