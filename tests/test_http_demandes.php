<?php

/**
 * Tests HTTP des demandes des patients au chef (phase 8A, WAMP doit être démarré).
 *
 * - RG18 : un nutritionniste reçoit 403 sur TOUTES les adresses des demandes (même le
 *   nutritionniste actuel ou l'ancien du patient) ; un patient ne voit que ses demandes ;
 *   le dossier patient montre l'historique des nutritionnistes SANS le motif ni la note ;
 * - RG19 / RG20 de bout en bout (formulaire du patient, refus, acceptation avec réaffectation) ;
 * - réaffectation directe avec note interne ; lignes d'historique pour les deux chemins ;
 * - POST uniquement, jeton CSRF, XSS dans le motif et la réponse ;
 * - données de démonstration (Rachid : changement en attente ; M. Cherif : signalement traité).
 *
 * Les patients de test (@http-demandes.test) sont supprimés au début et à la fin.
 * Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_demandes.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Models\Affectation;
use App\Models\Demande;
use App\Models\Utilisateur;

$db = Database::getConnexion();

/** Supprime les patients de ce test et leurs lignes (seulement pour les tests). */
function nettoyer(PDO $db): void
{
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%@http-demandes.test') AS t";
    $db->exec("DELETE FROM retour_programme WHERE patient_id IN ($ids)");   // phase 8C
    $db->exec("DELETE FROM affectation WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM demande WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($ids)");
}

const MOT_DE_PASSE_TEST = 'Provisoire1';
const XSS = '<script>alert("xss")</script>';

$chefCompte = Utilisateur::trouverParEmail('chef@nutrition.dz');
$karimCompte = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
$sarahCompte = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');

/** Patient de test suivi par Karim. */
function creerPatientTest(object $karim, string $prenom): int
{
    return $karim->creerPatient(['nom' => 'Http', 'prenom' => $prenom, 'email' => strtolower($prenom) . '@http-demandes.test',
        'sexe' => 'femme', 'date_naissance' => '1991-02-03'], MOT_DE_PASSE_TEST)->getId();
}

/** Toutes les adresses des demandes (GET et POST) pour un identifiant de demande. */
function adressesDemandes(int $id): array
{
    return [['GET', 'demandes/liste'], ['GET', 'demandes/voir&id=' . $id], ['POST', 'demandes/accepter&id=' . $id],
        ['POST', 'demandes/refuser&id=' . $id], ['GET', 'patient/demandes'], ['GET', 'patient/nouvelle-demande'],
        ['POST', 'patient/envoyer-demande']];
}

$referentEnBase = fn (int $patientId): int => (int) $db->query('SELECT nutritionniste_id FROM patient WHERE utilisateur_id = ' . $patientId)->fetchColumn();

nettoyer($db);
try {
    $noraId = creerPatientTest($karimCompte, 'Nora');
    $omarId = creerPatientTest($karimCompte, 'Omar');

    $chef = new Navigateur($base);
    $chef->connecter('chef@nutrition.dz', 'Demo@2026');
    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');
    $sarah = new Navigateur($base);
    $sarah->connecter('s.meziane@nutrition.dz', 'Demo@2026');
    $nora = new Navigateur($base);
    $nora->connecter('nora@http-demandes.test', MOT_DE_PASSE_TEST);
    $omar = new Navigateur($base);
    $omar->connecter('omar@http-demandes.test', MOT_DE_PASSE_TEST);

    // ==================================================================
    section('Données de démonstration');
    // ==================================================================
    $rachid = new Navigateur($base);
    $rachid->connecter('r.belkacem@patient.dz', 'Demo@2026');
    $r = $rachid->get('patient/demandes');
    verifier('Rachid : « Mes demandes » 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('Rachid : demande de changement « En attente », souhait Sarah Meziane',
        str_contains($r['corps'], 'Changer de nutritionniste') && str_contains($r['corps'], 'En attente') && str_contains($r['corps'], 'Sarah Meziane'));
    $r = $rachid->get('patient/nouvelle-demande');
    verifier('Rachid : le type « changement » est indisponible (RG19)',
        str_contains($r['corps'], 'Vous avez déjà une demande de changement en attente.') && preg_match('/id="type-changement_nutritionniste"[^>]*disabled/', $r['corps']) === 1);
    $cherif = new Navigateur($base);
    $cherif->connecter('m.cherif@patient.dz', 'Demo@2026');
    $r = $cherif->get('patient/demandes');
    verifier('M. Cherif : signalement « Prise en compte » avec la réponse du chef',
        str_contains($r['corps'], 'Prise en compte') && str_contains($r['corps'], 'Réponse de Amina Benali') && str_contains($r['corps'], 'Merci pour votre message, M. Cherif'));
    $demandeRachid = Demande::trouverChangementEnAttente(Utilisateur::trouverParEmail('r.belkacem@patient.dz')->getId());
    verifier('Rachid : demande en attente en base', $demandeRachid !== null);
    $r = $chef->get('patients/voir&id=' . Utilisateur::trouverParEmail('f.mansouri@patient.dz')->getId());
    verifier('Mme Mansouri (chef) : historique Sarah Meziane → Amina Benali avec la note interne',
        str_contains($r['corps'], 'Historique des nutritionnistes') && str_contains($r['corps'], 'Note interne : Rééquilibrage'));

    // ==================================================================
    section('Patient : formulaire « Nouvelle demande »');
    // ==================================================================
    $r = $nora->get('patient/demandes');
    verifier('Nora : état vide avec action « Écrire une demande »', $r['code'] === 200 && str_contains($r['corps'], 'Aucune demande pour l\'instant'));
    verifier('menu du patient : 5 entrées dont « Demandes » (active)', substr_count($r['corps'], 'class="navigation-patient"') === 1
        && preg_match('/<a href="[^"]*route=patient\/demandes" class="active"/', $r['corps']) === 1);
    $r = $nora->get('patient/nouvelle-demande');
    verifier('formulaire : 200, confidentialité expliquée, nutritionniste actuel absent de la liste',
        $r['code'] === 200 && str_contains($r['corps'], 'Votre demande est confidentielle') && str_contains($r['corps'], 'pas par Karim Haddad')
        && !preg_match('/<option value="' . $karimCompte->getId() . '"/', $r['corps']) && str_contains($r['corps'], 'Sarah Meziane'));
    $jetonNora = $nora->jeton('patient/nouvelle-demande');

    verifierEgal('GET sur l\'envoi → 405', 405, $nora->get('patient/envoyer-demande')['code']);
    $nb = fn (int $patientId): int => (int) $db->query('SELECT COUNT(*) FROM demande WHERE patient_id = ' . $patientId)->fetchColumn();
    verifierEgal('envoi sans jeton → 403', 403, $nora->requete('POST', 'patient/envoyer-demande', ['type' => 'autre', 'motif' => str_repeat('x', 30)])['code']);
    verifierEgal('envoi avec un faux jeton → 403', 403, $nora->requete('POST', 'patient/envoyer-demande',
        ['csrf_jeton' => str_repeat('a', 64), 'type' => 'autre', 'motif' => str_repeat('x', 30)])['code']);
    verifierEgal('… aucune demande enregistrée', 0, $nb($noraId));

    $r = $nora->requete('POST', 'patient/envoyer-demande', ['csrf_jeton' => $jetonNora, 'type' => 'changement_nutritionniste',
        'motif' => 'Trop court', 'nutritionniste_souhaite_id' => (string) $karimCompte->getId()]);
    verifier('RG19 : motif trop court + nutritionniste actuel → 422, messages sous les champs, saisie conservée',
        $r['code'] === 422 && str_contains($r['corps'], 'au moins 20 caractères') && str_contains($r['corps'], 'Ce nutritionniste vous suit déjà')
        && str_contains($r['corps'], '>Trop court</textarea>') && str_contains($r['corps'], 'is-invalid'));
    $r = $nora->requete('POST', 'patient/envoyer-demande', ['csrf_jeton' => $jetonNora, 'type' => 'inconnu', 'motif' => str_repeat('x', 30)]);
    verifier('type inconnu → 422', $r['code'] === 422 && str_contains($r['corps'], 'Choisissez le type de votre demande'));
    verifierEgal('… toujours aucune demande', 0, $nb($noraId));

    $motifNora = 'Je ne me sens pas à l\'aise pendant les consultations. ' . XSS;
    $r = $nora->requete('POST', 'patient/envoyer-demande', ['csrf_jeton' => $jetonNora, 'type' => 'changement_nutritionniste',
        'motif' => $motifNora, 'nutritionniste_souhaite_id' => (string) $sarahCompte->getId()]);
    verifier('demande de changement envoyée → « Mes demandes »', redirigeVers($r, 'patient/demandes'));
    $demandeNora = Demande::trouverChangementEnAttente($noraId);
    verifier('enregistrée en attente avec le souhait (Sarah)', $demandeNora !== null && $demandeNora->getNutritionnisteSouhaiteId() === $sarahCompte->getId());
    $r = $nora->get('patient/demandes');
    verifier('message de confirmation + statut « En attente »', str_contains($r['corps'], 'Votre demande a bien été envoyée') && str_contains($r['corps'], 'En attente'));
    verifier('XSS : motif échappé dans « Mes demandes »', !str_contains($r['corps'], XSS) && str_contains($r['corps'], '&lt;script&gt;'));
    $r = $nora->requete('POST', 'patient/envoyer-demande', ['csrf_jeton' => $jetonNora, 'type' => 'changement_nutritionniste',
        'motif' => 'Deuxième demande de changement, pour voir.']);
    verifier('RG19 : 2e demande de changement en attente → 422', $r['code'] === 422 && str_contains($r['corps'], 'déjà une demande de changement'));
    $r = $omar->requete('POST', 'patient/envoyer-demande', ['csrf_jeton' => $omar->jeton('patient/nouvelle-demande'), 'type' => 'signalement',
        'motif' => 'Mon rendez-vous de lundi a été déplacé sans que je sois prévenu.']);
    verifier('Omar : signalement envoyé', redirigeVers($r, 'patient/demandes'));
    $signalementOmar = Demande::pourPatient($omarId)[0];

    // ==================================================================
    section('RG18 : un patient ne voit que ses demandes');
    // ==================================================================
    $r = $omar->get('patient/demandes');
    verifier('Omar ne voit pas la demande de Nora', !str_contains($r['corps'], 'pas à l\'aise') && str_contains($r['corps'], 'rendez-vous de lundi'));
    $r = $nora->get('patient/demandes');
    verifier('Nora ne voit pas le signalement d\'Omar', !str_contains($r['corps'], 'rendez-vous de lundi'));
    foreach (['demandes/liste', 'demandes/voir&id=' . $signalementOmar->getId()] as $route) {
        verifierEgal("Nora sur $route → 403", 403, $nora->get($route)['code']);
    }
    $jetonNoraDemandes = $nora->jeton('patient/demandes');
    verifierEgal('Nora : POST refuser la demande d\'Omar → 403', 403,
        $nora->requete('POST', 'demandes/refuser&id=' . $signalementOmar->getId(), ['csrf_jeton' => $jetonNoraDemandes, 'reponse' => 'Non'])['code']);
    verifier('… la demande d\'Omar est intacte', Demande::trouverParId($signalementOmar->getId())->estEnAttente());

    // ==================================================================
    section('RG18 : aucun nutritionniste n\'a accès aux demandes');
    // ==================================================================
    $jetonKarim = $karim->jeton('patients/liste');
    $jetonSarah = $sarah->jeton('patients/liste');
    foreach ([['Karim (nutritionniste actuel de Nora)', $karim, $jetonKarim], ['Sarah (souhaitée par Nora)', $sarah, $jetonSarah]] as [$nom, $n, $jeton]) {
        $codes = [];
        foreach (adressesDemandes($demandeNora->getId()) as [$methode, $route]) {
            $codes[] = $n->requete($methode, $route, $methode === 'POST' ? ['csrf_jeton' => $jeton, 'reponse' => 'x', 'type' => 'autre', 'motif' => str_repeat('x', 30)] : [])['code'];
        }
        verifierEgal("$nom : 403 sur les 7 adresses des demandes", array_fill(0, 7, 403), $codes);
    }
    verifier('… la demande de Nora est intacte', Demande::trouverParId($demandeNora->getId())->estEnAttente());
    $r = $karim->get('patients/voir&id=' . $noraId);
    verifier('Karim : dossier de Nora 200, historique visible, sans motif ni section « Demandes du patient »',
        $r['code'] === 200 && str_contains($r['corps'], 'Historique des nutritionnistes') && !str_contains($r['corps'], 'pas à l\'aise')
        && !str_contains($r['corps'], 'Demandes du patient') && !str_contains($r['corps'], 'demandes/voir') && !str_contains($r['corps'], 'demande de changement'));
    $r = $karim->get('tableau-de-bord/index');
    verifier('Karim : ni menu « Demandes » ni indicateur sur son tableau de bord',
        !str_contains($r['corps'], 'route=demandes/liste') && !str_contains($r['corps'], 'Demandes en attente'));

    // ==================================================================
    section('Chef : menu, tableau de bord, liste, page d\'une demande');
    // ==================================================================
    $enAttente = Demande::compterEnAttente();
    $r = $chef->get('tableau-de-bord/index');
    verifier("tableau de bord : indicateur « Demandes en attente » = $enAttente avec lien vers la liste filtrée",
        str_contains($r['corps'], 'Demandes en attente') && str_contains($r['corps'], '<span class="indicateur-valeur">' . $enAttente . '</span>')
        && str_contains($r['corps'], 'route=demandes/liste&amp;statut=en_attente'));
    verifier("menu « Demandes » avec le badge $enAttente", preg_match('/route=demandes\/liste".*?badge-menu[^>]*>' . $enAttente . '</s', $r['corps']) === 1);
    $r = $chef->get('demandes/liste');
    verifier('liste : 200, demandes de Nora, Omar et Rachid', $r['code'] === 200 && sansErreurPhp($r['corps'])
        && str_contains($r['corps'], 'Nora Http') && str_contains($r['corps'], 'Omar Http') && str_contains($r['corps'], 'Rachid Belkacem'));
    $r = $chef->get('demandes/liste&type=signalement&statut=en_attente');
    verifier('filtre signalement + en attente : Omar oui, Nora non', str_contains($r['corps'], 'Omar Http') && !str_contains($r['corps'], 'Nora Http'));
    $r = $chef->get('demandes/liste&statut=refusee&type=autre');
    verifier('filtres sans résultat : état vide avec « Effacer les filtres »', str_contains($r['corps'], 'Aucune demande ne correspond'));
    $r = $chef->get('demandes/voir&id=' . $demandeNora->getId());
    verifier('page de la demande : 200, patiente, nutritionniste actuel, motif échappé',
        $r['code'] === 200 && sansErreurPhp($r['corps']) && str_contains($r['corps'], 'Demande de Nora Http')
        && str_contains($r['corps'], 'Karim Haddad') && !str_contains($r['corps'], XSS) && str_contains($r['corps'], '&lt;script&gt;'));
    verifier('souhait de la patiente présélectionné', preg_match('/<option value="' . $sarahCompte->getId() . '" selected>\s*Sarah Meziane[^<]*\(souhait du patient\)/', $r['corps']) === 1);
    verifier('Karim (actuel) n\'est pas proposé', !preg_match('/<option value="' . $karimCompte->getId() . '"/', $r['corps']));
    verifier('fenêtres de confirmation sur « Accepter et réaffecter » et « Refuser »',
        substr_count($r['corps'], 'data-confirmation=') === 2 && str_contains($r['corps'], 'data-confirmation-style="danger"'));
    verifierEgal('demande inexistante → 404', 404, $chef->get('demandes/voir&id=999999')['code']);

    // ==================================================================
    section('RG20 : refus (réponse obligatoire), POST et CSRF');
    // ==================================================================
    $jetonChef = $chef->jeton('demandes/liste');
    verifierEgal('GET sur accepter → 405', 405, $chef->get('demandes/accepter&id=' . $signalementOmar->getId())['code']);
    verifierEgal('GET sur refuser → 405', 405, $chef->get('demandes/refuser&id=' . $signalementOmar->getId())['code']);
    verifierEgal('refus sans jeton → 403', 403, $chef->requete('POST', 'demandes/refuser&id=' . $signalementOmar->getId(), ['reponse' => 'Non'])['code']);
    verifierEgal('acceptation avec un faux jeton → 403', 403,
        $chef->requete('POST', 'demandes/accepter&id=' . $demandeNora->getId(), ['csrf_jeton' => str_repeat('b', 64), 'nutritionniste_id' => $sarahCompte->getId()])['code']);
    verifier('… rien n\'a changé', Demande::trouverParId($signalementOmar->getId())->estEnAttente() && $referentEnBase($noraId) === $karimCompte->getId());
    $r = $chef->requete('POST', 'demandes/refuser&id=' . $signalementOmar->getId(), ['csrf_jeton' => $jetonChef, 'reponse' => '   ']);
    verifier('refus sans réponse → retour à la page avec un message', redirigeVers($r, 'demandes/voir&id=' . $signalementOmar->getId())
        && str_contains($chef->get('demandes/voir&id=' . $signalementOmar->getId())['corps'], 'écrivez une réponse au patient'));
    verifier('… toujours en attente', Demande::trouverParId($signalementOmar->getId())->estEnAttente());
    $reponseRefus = 'Le planning a changé à cause d\'une absence. ' . XSS;
    $r = $chef->requete('POST', 'demandes/refuser&id=' . $signalementOmar->getId(), ['csrf_jeton' => $jetonChef, 'reponse' => $reponseRefus]);
    verifier('refus avec réponse → page de la demande', redirigeVers($r, 'demandes/voir&id=' . $signalementOmar->getId()));
    verifierEgal('refusée en base', Demande::STATUT_REFUSEE, Demande::trouverParId($signalementOmar->getId())->getStatut());
    $r = $omar->get('patient/demandes');
    verifier('Omar voit « Refusée » et la réponse, échappée', str_contains($r['corps'], 'Refusée') && str_contains($r['corps'], 'Le planning a changé')
        && !str_contains($r['corps'], XSS) && str_contains($r['corps'], '&lt;script&gt;'));
    $r = $chef->get('demandes/voir&id=' . $signalementOmar->getId());
    verifier('demande traitée : plus de boutons d\'action, décision affichée', !str_contains($r['corps'], 'demandes/refuser') && str_contains($r['corps'], 'Réponse envoyée au patient'));

    // ==================================================================
    section('RG20 : accepter le changement = réaffectation + historique');
    // ==================================================================
    $r = $chef->requete('POST', 'demandes/accepter&id=' . $demandeNora->getId(), ['csrf_jeton' => $jetonChef, 'nutritionniste_id' => '', 'reponse' => '']);
    verifier('sans nutritionniste choisi → message, rien ne change', redirigeVers($r, 'demandes/voir&id=' . $demandeNora->getId())
        && $referentEnBase($noraId) === $karimCompte->getId() && Demande::trouverParId($demandeNora->getId())->estEnAttente());
    $r = $chef->requete('POST', 'demandes/accepter&id=' . $demandeNora->getId(),
        ['csrf_jeton' => $jetonChef, 'nutritionniste_id' => (string) $karimCompte->getId(), 'reponse' => '']);
    verifier('nouveau = nutritionniste actuel → refusé', $referentEnBase($noraId) === $karimCompte->getId()
        && str_contains($chef->get('demandes/voir&id=' . $demandeNora->getId())['corps'], 'suit déjà ce patient'));
    $r = $chef->requete('POST', 'demandes/accepter&id=' . $demandeNora->getId(),
        ['csrf_jeton' => $jetonChef, 'nutritionniste_id' => (string) $sarahCompte->getId(), 'reponse' => 'Mme Meziane vous appellera cette semaine.']);
    verifier('acceptation → page de la demande', redirigeVers($r, 'demandes/voir&id=' . $demandeNora->getId()));
    verifierEgal('Nora est suivie par Sarah', $sarahCompte->getId(), $referentEnBase($noraId));
    $ligne = Affectation::pourDemande($demandeNora->getId());
    verifier('ligne d\'historique Karim → Sarah, par le chef, liée à la demande',
        $ligne !== null && $ligne->getAncienNutritionnisteId() === $karimCompte->getId() && $ligne->getNouveauNutritionnisteId() === $sarahCompte->getId()
        && $ligne->getEffectueeParId() === $chefCompte->getId());
    verifierEgal('RG15 : Karim (ancien) → 403 sur le dossier', 403, $karim->get('patients/voir&id=' . $noraId)['code']);
    verifierEgal('Karim (ancien) → toujours 403 sur la demande', 403, $karim->get('demandes/voir&id=' . $demandeNora->getId())['code']);
    $r = $sarah->get('patients/voir&id=' . $noraId);
    verifier('Sarah (nouvelle) : dossier 200, historique « Karim Haddad → Sarah Meziane, par Amina Benali »',
        $r['code'] === 200 && preg_match('/Karim Haddad\s*<i class="bi bi-arrow-right"[^>]*><\/i><span class="visually-hidden">vers<\/span>\s*<strong>Sarah Meziane<\/strong>/', $r['corps']) === 1
        && str_contains($r['corps'], 'par Amina Benali'));
    verifier('RG18 : Sarah ne voit ni le motif, ni la réponse, ni l\'origine de la réaffectation',
        !str_contains($r['corps'], 'pas à l\'aise') && !str_contains($r['corps'], 'vous appellera') && !str_contains($r['corps'], 'Suite à une demande')
        && !str_contains($r['corps'], 'demandes/voir'));
    verifierEgal('Sarah (nouvelle) → 403 sur la demande', 403, $sarah->get('demandes/voir&id=' . $demandeNora->getId())['code']);
    $r = $chef->get('patients/voir&id=' . $noraId);
    verifier('chef : historique avec « Suite à une demande du patient » et la section « Demandes du patient »',
        str_contains($r['corps'], 'Suite à une demande du patient') && str_contains($r['corps'], 'Demandes du patient'));
    $r = $nora->get('patient/demandes');
    verifier('Nora : « Acceptée » et la réponse du chef', str_contains($r['corps'], 'Acceptée') && str_contains($r['corps'], 'Mme Meziane vous appellera'));
    verifier('Nora : « Mon compte » indique Sarah Meziane', str_contains($nora->get('compte/index')['corps'], 'Sarah Meziane'));
    $r = $chef->requete('POST', 'demandes/accepter&id=' . $demandeNora->getId(), ['csrf_jeton' => $jetonChef, 'nutritionniste_id' => (string) $chefCompte->getId()]);
    verifier('accepter une 2e fois → « déjà traitée », Nora reste chez Sarah',
        str_contains($chef->get('demandes/voir&id=' . $demandeNora->getId())['corps'], 'déjà été traitée') && $referentEnBase($noraId) === $sarahCompte->getId());

    // ==================================================================
    section('Réaffectation directe par le chef, avec note interne');
    // ==================================================================
    $r = $chef->get('patients/voir&id=' . $omarId);
    verifier('fenêtre « Réaffecter » : champ « Note interne »', str_contains($r['corps'], 'name="note"') && str_contains($r['corps'], 'Visible par vous seul(e)'));
    $avant = count(Affectation::pourPatient($omarId));
    $note = 'Charge de travail de Karim. ' . XSS;
    $r = $chef->requete('POST', 'patients/reaffecter&id=' . $omarId, ['csrf_jeton' => $jetonChef, 'nutritionniste_id' => (string) $sarahCompte->getId(), 'note' => $note]);
    verifier('réaffectation → dossier', redirigeVers($r, 'patients/voir&id=' . $omarId));
    $historique = Affectation::pourPatient($omarId);
    $derniere = end($historique);
    verifier('une ligne d\'historique de plus : Karim → Sarah, sans demande, avec la note',
        count($historique) === $avant + 1 && $derniere->getAncienNutritionnisteId() === $karimCompte->getId()
        && $derniere->getNouveauNutritionnisteId() === $sarahCompte->getId() && $derniere->getDemandeId() === null && $derniere->getNote() === $note);
    $r = $chef->get('patients/voir&id=' . $omarId);
    verifier('chef : note interne affichée, échappée', str_contains($r['corps'], 'Note interne : Charge de travail') && !str_contains($r['corps'], XSS));
    $r = $sarah->get('patients/voir&id=' . $omarId);
    verifier('nutritionniste : historique sans la note interne', str_contains($r['corps'], 'Historique des nutritionnistes') && !str_contains($r['corps'], 'Charge de travail'));
    $r = $chef->requete('POST', 'patients/reaffecter&id=' . $omarId,
        ['csrf_jeton' => $jetonChef, 'nutritionniste_id' => (string) $karimCompte->getId(), 'note' => str_repeat('n', 1001)]);
    verifier('note de plus de 1 000 caractères → refusée, rien ne change',
        $referentEnBase($omarId) === $sarahCompte->getId() && count(Affectation::pourPatient($omarId)) === $avant + 1);
    verifierEgal('réaffectation directe par un nutritionniste → 403', 403,
        $sarah->requete('POST', 'patients/reaffecter&id=' . $omarId, ['csrf_jeton' => $jetonSarah, 'nutritionniste_id' => (string) $karimCompte->getId()])['code']);

    // Pendant qu'une demande de changement est en attente, le dossier (chef) le signale.
    $r = $chef->get('patients/voir&id=' . Utilisateur::trouverParEmail('r.belkacem@patient.dz')->getId());
    verifier('dossier de Rachid (chef) : bandeau « demande de changement en attente » avec lien',
        str_contains($r['corps'], 'demande de changement de nutritionniste en attente') && str_contains($r['corps'], 'demandes/voir&amp;id=' . $demandeRachid->getId()));
} finally {
    nettoyer($db);
}

verifierEgal('nettoyage : aucun patient de test restant', 0,
    (int) $db->query("SELECT COUNT(*) FROM utilisateur WHERE email LIKE '%@http-demandes.test'")->fetchColumn());
resume();
