<?php

/**
 * Tests du modèle Patient : création en transaction, cloisonnement par
 * nutritionniste, réaffectation (RG07, RG15), désactivation (RG06), âge, IMC,
 * mots de passe provisoires.
 * Prérequis : installer.php --demo (5 patients de démonstration + 1 inscription en ligne en attente).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_patient.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Core\Validator;
use App\Models\Patient;
use App\Models\Utilisateur;

$db = Database::getConnexion();
$chef = Utilisateur::trouverParEmail('chef@nutrition.dz');
$karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
$sarah = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');

/** Données d'un patient de test (date de naissance relative à aujourd'hui). */
function donneesPatient(string $email, array $autres = []): array
{
    return $autres + [
        'nom' => 'Test', 'prenom' => 'Patient', 'email' => $email, 'sexe' => 'femme',
        'date_naissance' => (new DateTimeImmutable('today'))->modify('-30 years')->format('Y-m-d'),
        'telephone' => '0550 00 00 00', 'taille_cm' => 165.0, 'poids_kg' => 60.0,
        'niveau_activite' => 'modere', 'objectif' => 'maintien', 'allergies' => '', 'notes' => '',
    ];
}

function compterEmail(PDO $db, string $email): int
{
    $requete = $db->prepare('SELECT COUNT(*) FROM utilisateur WHERE email = ?');
    $requete->execute([$email]);
    return (int) $requete->fetchColumn();
}

// ======================================================================
section('Création en une transaction (hors transaction de test : le modèle décide)');
// ======================================================================

// 1. E-mail déjà utilisé : la création échoue et rien n'est écrit.
$avant = (int) $db->query('SELECT COUNT(*) FROM patient')->fetchColumn();
verifierException('e-mail déjà utilisé (y.boudiaf@patient.dz) → exception', PDOException::class,
    fn () => $karim->creerPatient(donneesPatient('y.boudiaf@patient.dz'), 'Provisoire1'));
verifierEgal('aucun dossier patient ajouté', $avant, (int) $db->query('SELECT COUNT(*) FROM patient')->fetchColumn());

// 2. La ligne « utilisateur » passe, mais la ligne « patient » est refusée (taille 300 cm, contrainte CHECK) :
//    la transaction doit annuler AUSSI la ligne « utilisateur ».
verifierException('taille impossible refusée par la base → exception', PDOException::class,
    fn () => $karim->creerPatient(donneesPatient('rollback.test@exemple.dz', ['taille_cm' => 300.0]), 'Provisoire1'));
verifierEgal('ROLLBACK : la ligne « utilisateur » insérée en premier a été annulée', 0, compterEmail($db, 'rollback.test@exemple.dz'));

$db->beginTransaction();
try {
    // ==================================================================
    section('Cloisonnement par nutritionniste (dans le modèle)');
    // ==================================================================
    $emails = fn (array $patients) => array_map(fn (Patient $p) => $p->getEmail(), $patients);
    verifierEgal('Karim ne reçoit que SES 2 patients (triés par nom)', ['r.belkacem@patient.dz', 'y.boudiaf@patient.dz'],
        $emails($karim->getPatients('', null, 1)));
    verifierEgal('Sarah ne reçoit que SES 2 patients', ['m.cherif@patient.dz', 'l.hamidi@patient.dz'],
        $emails($sarah->getPatients('', null, 1)));
    verifierEgal('Karim : un filtre « nutritionniste = Sarah » est ignoré', 2, $karim->compterPatients('', null, $sarah->getId()));
    verifierEgal('Karim : chercher un patient de Sarah ne donne rien', 0, $karim->compterPatients('Cherif', null));
    verifierEgal('le chef voit les 6 patients de la clinique (dont 1 inscription en ligne)', 6, $chef->compterPatients('', null));
    verifierEgal('le chef : 1 patient en attente d\'affectation', ['n.saadi@patient.dz'],
        $emails($chef->getPatients('', null, 1, Patient::SANS_NUTRITIONNISTE)));
    verifierEgal('Karim : le filtre « sans nutritionniste » est ignoré (ses 2 patients)', 2,
        $karim->compterPatients('', null, Patient::SANS_NUTRITIONNISTE));
    verifierEgal('le chef peut filtrer par nutritionniste', ['m.cherif@patient.dz', 'l.hamidi@patient.dz'],
        $emails($chef->getPatients('', null, 1, $sarah->getId())));
    verifierEgal('recherche « prénom nom »', ['y.boudiaf@patient.dz'], $emails($chef->getPatients('Yasmine Boudiaf', null, 1)));
    $yasmine = Utilisateur::trouverParEmail('y.boudiaf@patient.dz');
    $cherif = Utilisateur::trouverParEmail('m.cherif@patient.dz');
    verifier('Karim gère Yasmine', $karim->peutGererPatient($yasmine));
    verifier('Karim ne gère pas M. Cherif (patient de Sarah)', !$karim->peutGererPatient($cherif));
    verifier('le chef gère tous les patients', $chef->peutGererPatient($cherif));
    verifierEgal('liste : nom du nutritionniste chargé', 'Karim Haddad', $chef->getPatients('Yasmine', null, 1)[0]->getNutritionnisteNom());

    // ==================================================================
    section('Création, modification');
    // ==================================================================
    $nouveau = $karim->creerPatient(donneesPatient('creation.test@exemple.dz', ['allergies' => '  ', 'poids_kg' => 61.5]), 'Provisoire1', $sarah);
    verifierEgal('un nutritionniste crée toujours pour lui-même (le référent proposé est ignoré)', $karim->getId(), $nouveau->getNutritionnisteId());
    $relu = Utilisateur::trouverParId($nouveau->getId());
    verifier('relu comme objet Patient', $relu instanceof Patient);
    verifierEgal('poids décimal relu', 61.5, $relu->getPoidsKg());
    verifier('allergies vides → null', $relu->getAllergies() === null);
    verifier('le patient peut se connecter avec son mot de passe provisoire', Utilisateur::seConnecter('creation.test@exemple.dz', 'Provisoire1') instanceof Patient);
    $parChef = $chef->creerPatient(donneesPatient('chef.test@exemple.dz'), 'Provisoire1', $sarah);
    verifierEgal('le chef peut rattacher directement le patient à Sarah', $sarah->getId(), $parChef->getNutritionnisteId());
    $relu->modifierInformations(donneesPatient('creation.test@exemple.dz', ['nom' => 'Modifié', 'objectif' => 'perte_poids', 'taille_cm' => null]));
    $relu->modifier();
    $relu2 = Utilisateur::trouverParId($nouveau->getId());
    verifier('modification enregistrée (nom, objectif, taille effacée)',
        $relu2->getNom() === 'Modifié' && $relu2->getObjectif() === 'perte_poids' && $relu2->getTailleCm() === null);
    verifierException('un patient existant ne change pas de nutritionniste par setNutritionnisteId()', LogicException::class,
        fn () => $relu2->setNutritionnisteId($sarah->getId()));

    // ==================================================================
    section('RG07 / RG15 : réaffectation par le chef');
    // ==================================================================
    $chef->reaffecterPatient($relu2, $sarah);
    $apres = Utilisateur::trouverParId($nouveau->getId());
    verifierEgal('nouveau nutritionniste enregistré (un seul à la fois)', $sarah->getId(), $apres->getNutritionnisteId());
    verifier('Sarah a maintenant accès', $sarah->peutGererPatient($apres));
    verifier('Karim (ancien nutritionniste) perd l\'accès', !$karim->peutGererPatient($apres));
    verifier('le patient disparaît de la liste de Karim', !in_array('creation.test@exemple.dz', $emails($karim->getPatients('', null, 1)), true));
    verifierException('réaffecter au même nutritionniste → refusé', DomainException::class, fn () => $chef->reaffecterPatient($apres, $sarah));
    $karim->modifierActif(false);
    verifierException('réaffecter à un compte désactivé → refusé', DomainException::class,
        fn () => $chef->reaffecterPatient($apres, Utilisateur::trouverParId($karim->getId())));
    $karim->modifierActif(true);

    // ==================================================================
    section('RG06 : désactivation, mot de passe');
    // ==================================================================
    $apres->desactiver();
    verifier('compte désactivé : connexion refusée', Utilisateur::seConnecter('creation.test@exemple.dz', 'Provisoire1') === null);
    verifier('… mais le dossier existe toujours', Utilisateur::trouverParId($nouveau->getId()) !== null);
    $apres->reactiver();
    $motDePasse = $apres->reinitialiserMotDePasse();
    verifier('nouveau mot de passe : connexion possible', Utilisateur::seConnecter('creation.test@exemple.dz', $motDePasse) !== null);
    verifier('l\'ancien ne fonctionne plus', Utilisateur::seConnecter('creation.test@exemple.dz', 'Provisoire1') === null);
    $tousValides = true;
    $differents = [];
    for ($i = 0; $i < 200; $i++) {
        $mdp = Utilisateur::genererMotDePasse();
        $differents[$mdp] = true;
        $valide = (new Validator(['m' => $mdp]))->motDePasse('m')->estValide();
        $tousValides = $tousValides && $valide && preg_match('/^[A-Z][a-z]{7}[2-9]{2}$/', $mdp) === 1 && !preg_match('/[lo01]/', $mdp);
    }
    verifier('200 mots de passe générés : règle respectée, lisibles, sans l/o/0/1', $tousValides);
    verifier('… et tous différents', count($differents) === 200);
} finally {
    $db->rollBack();
}

// ======================================================================
section('Âge et IMC (calculs d\'affichage)');
// ======================================================================
/** Patient en mémoire avec une taille, un poids et un âge donnés. */
function patientMemoire(?float $taille, ?float $poids, int $ans): Patient
{
    $p = new Patient();
    $p->modifierInformations(donneesPatient('memoire@exemple.dz', [
        'taille_cm' => $taille, 'poids_kg' => $poids,
        'date_naissance' => (new DateTimeImmutable('today'))->modify("-$ans years")->format('Y-m-d'),
    ]));
    return $p;
}
$p = patientMemoire(165.0, 78.0, 34);
// IMC = 78 ÷ 1,65² = 78 ÷ 2,7225 = 28,650…
verifier('IMC = 78 ÷ 1,65² = 28,65', abs($p->calculerImc() - 28.6501) < 0.001);
verifierEgal('catégorie OMS : surpoids', 'Surpoids', $p->getCategorieImc());
verifierEgal('âge calculé', 34, $p->getAge());
verifierEgal('IMC 18,4 → insuffisance pondérale', 'Insuffisance pondérale', patientMemoire(100.0, 18.4, 30)->getCategorieImc());
verifierEgal('IMC 18,5 exactement → corpulence normale', 'Corpulence normale', patientMemoire(100.0, 18.5, 30)->getCategorieImc());
verifierEgal('IMC 25 exactement → surpoids', 'Surpoids', patientMemoire(100.0, 25.0, 30)->getCategorieImc());
verifierEgal('IMC 30 → obésité modérée', 'Obésité modérée (classe I)', patientMemoire(100.0, 30.0, 30)->getCategorieImc());
verifierEgal('IMC 37 → obésité sévère', 'Obésité sévère (classe II)', patientMemoire(100.0, 37.0, 30)->getCategorieImc());
verifierEgal('IMC 45 → obésité morbide', 'Obésité morbide (classe III)', patientMemoire(100.0, 45.0, 30)->getCategorieImc());
verifier('moins de 18 ans : pas de catégorie adulte', str_starts_with((string) patientMemoire(160.0, 50.0, 17)->getCategorieImc(), 'Moins de 18 ans'));
verifier('taille inconnue → pas d\'IMC', patientMemoire(null, 60.0, 30)->calculerImc() === null);

section('Nettoyage');
verifierEgal('aucun patient de test ne reste', 0,
    compterEmail($db, 'creation.test@exemple.dz') + compterEmail($db, 'chef.test@exemple.dz') + compterEmail($db, 'rollback.test@exemple.dz'));
verifierEgal('les 6 patients de démonstration sont intacts', 6, $chef->compterPatients('', null));

resume();
