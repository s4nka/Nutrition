<?php

/**
 * Tests du modèle Inscription et des règles de la phase 8B (sans serveur web) :
 * - RG21 : 18 ans et plus (veille et jour des 18 ans, date future, âge improbable) ;
 * - RG23 : champ piège, envoi trop rapide, 3 inscriptions par heure et par adresse IP, e-mail unique ;
 * - validation des champs (obligatoires, téléphone, mot de passe, confirmation, consentement, souhait, motif) ;
 * - RG22 : compte + demande d'inscription dans UNE transaction (ROLLBACK si la demande échoue) ;
 *   patient sans nutritionniste invisible pour les nutritionnistes (RG15), pas de programme,
 *   pas de nouvelle demande, pas d'affectation directe pendant l'attente ;
 * - validation par le chef (première ligne d'historique liée à la demande) et refus (réponse obligatoire).
 *
 * Les comptes de test (@inscription.test) sont supprimés au début et à la fin.
 * Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_inscription.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Affectation;
use App\Models\Demande;
use App\Models\Inscription;
use App\Models\Nutritionniste;
use App\Models\NutritionnisteChef;
use App\Models\Patient;
use App\Models\Programme;
use App\Models\Utilisateur;

$db = Database::getConnexion();

/** Supprime les comptes de ce test (patients d'abord, puis le nutritionniste de test). */
function nettoyer(PDO $db): void
{
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%@inscription.test' AND role = 'patient') AS t";
    $db->exec("DELETE FROM retour_programme WHERE patient_id IN ($ids)");   // phase 8C
    $db->exec("DELETE FROM affectation WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM demande WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($ids)");
    $nutri = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%@inscription.test') AS t";
    $db->exec("DELETE FROM nutritionniste WHERE utilisateur_id IN ($nutri)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($nutri)");
    $db->exec("DELETE FROM demande WHERE adresse_ip = '203.0.113.7'");
}

const IP_TEST = '203.0.113.7';   // adresse réservée à la documentation (RFC 5737)

/** Saisie valide, modifiable champ par champ. */
function saisie(array $remplacements = []): array
{
    static $numero = 0;
    $numero++;
    return $remplacements + [
        'prenom' => 'Nadia', 'nom' => 'Test', 'sexe' => 'femme', 'date_naissance' => '1990-04-15',
        'telephone' => '0552 11 22 33', 'email' => "personne$numero@inscription.test",
        'mot_de_passe' => 'Secret123', 'mot_de_passe_confirmation' => 'Secret123',
        'nutritionniste_souhaite_id' => '', 'motif' => 'Rééquilibrage alimentaire', 'consentement' => '1', 'site_web' => '',
    ];
}

/** Erreurs de validation d'une saisie (formulaire affiché il y a 10 s, sans limite d'IP). */
function erreurs(array $donnees, ?string $ip = null): array
{
    return (new Inscription($donnees))->valider(time() - 10, $ip);
}

/** Inscrit une personne (validée puis enregistrée) et renvoie le patient. */
function inscrire(array $donnees, ?string $ip = null): Patient
{
    $inscription = new Inscription($donnees);
    $e = $inscription->valider(time() - 10, $ip);
    if ($e !== []) {
        throw new RuntimeException('Inscription de test invalide : ' . implode(' ', $e));
    }
    return $inscription->enregistrer($ip);
}

$chef = NutritionnisteChef::trouverPremier();
$karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
$sarah = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');
$aujourdhui = new DateTimeImmutable('today');

nettoyer($db);
try {
    // ==================================================================
    section('RG23 : protections contre les envois automatiques');
    // ==================================================================
    $ok = new Inscription(saisie());
    verifierEgal('saisie valide → aucune erreur', [], $ok->valider(time() - 10, null));
    verifier('champ piège rempli → refusé (message général)', isset(erreurs(saisie(['site_web' => 'http://pub.example']))['general']));
    $maintenant = time();
    verifier('envoyé 2 s après l\'affichage → « trop vite »',
        str_contains((new Inscription(saisie()))->valider($maintenant - 2, null, $maintenant)['general'] ?? '', 'trop vite'));
    verifierEgal('envoyé 3 s après l\'affichage → accepté (borne incluse)', [], (new Inscription(saisie()))->valider($maintenant - 3, null, $maintenant));
    verifier('heure d\'affichage inconnue (formulaire jamais affiché) → refusé', isset((new Inscription(saisie()))->valider(null, null)['general']));

    for ($i = 1; $i <= Inscription::LIMITE_PAR_HEURE; $i++) {
        verifierEgal("inscription n° $i depuis la même adresse → acceptée", [], erreurs(saisie(), IP_TEST));
        inscrire(saisie(), IP_TEST);
    }
    verifierEgal('3 inscriptions comptées pour cette adresse', 3, Demande::compterInscriptionsRecentes(IP_TEST));
    verifier('4e inscription dans l\'heure → refusée', str_contains(erreurs(saisie(), IP_TEST)['general'] ?? '', 'Trop d\'inscriptions'));
    verifierEgal('une autre adresse n\'est pas limitée', [], erreurs(saisie(), '198.51.100.1'));
    $db->prepare("UPDATE demande SET date_creation = NOW() - INTERVAL 61 MINUTE WHERE adresse_ip = ? ORDER BY id LIMIT 1")->execute([IP_TEST]);
    verifierEgal('une inscription de plus d\'une heure ne compte plus → acceptée', [], erreurs(saisie(), IP_TEST));

    // ==================================================================
    section('RG21 : inscription en ligne réservée aux majeurs');
    // ==================================================================
    $veille18 = $aujourdhui->modify('-18 years')->modify('+1 day')->format('Y-m-d');
    $jour18 = $aujourdhui->modify('-18 years')->format('Y-m-d');
    $e = erreurs(saisie(['date_naissance' => $veille18]));
    verifier('la veille de ses 18 ans → refusé avec le message « personnes majeures »',
        str_contains($e['date_naissance'] ?? '', 'réservée aux personnes majeures') && str_contains($e['date_naissance'], CLINIQUE_TELEPHONE));
    verifierEgal('le jour de ses 18 ans → accepté', [], erreurs(saisie(['date_naissance' => $jour18])));
    verifier('date de naissance future → refusée', isset(erreurs(saisie(['date_naissance' => $aujourdhui->modify('+1 day')->format('Y-m-d')]))['date_naissance']));
    verifier('plus de 120 ans → refusé', isset(erreurs(saisie(['date_naissance' => '1890-01-01']))['date_naissance']));
    verifier('date impossible (31/02) → refusée', isset(erreurs(saisie(['date_naissance' => '1990-02-31']))['date_naissance']));

    // ==================================================================
    section('Validation des champs');
    // ==================================================================
    foreach (['nom', 'prenom', 'sexe', 'date_naissance', 'telephone', 'email', 'mot_de_passe', 'mot_de_passe_confirmation'] as $champ) {
        verifier("« $champ » vide → erreur sur ce champ", isset(erreurs(saisie([$champ => '']))[$champ]));
    }
    verifier('sexe inconnu → refusé', isset(erreurs(saisie(['sexe' => 'autre']))['sexe']));
    verifier('téléphone invalide → refusé', isset(erreurs(saisie(['telephone' => '12ab']))['telephone']));
    verifier('e-mail invalide → refusé', isset(erreurs(saisie(['email' => 'pas-un-email']))['email']));
    verifier('e-mail déjà utilisé (insensible à la casse) → message clair',
        str_contains(erreurs(saisie(['email' => 'Chef@Nutrition.dz']))['email'] ?? '', 'Un compte existe déjà'));
    verifier('mot de passe trop court → refusé (mêmes règles que « Mon compte »)',
        isset(erreurs(saisie(['mot_de_passe' => 'Abc12', 'mot_de_passe_confirmation' => 'Abc12']))['mot_de_passe']));
    verifier('mot de passe sans chiffre → refusé', isset(erreurs(saisie(['mot_de_passe' => 'Abcdefgh', 'mot_de_passe_confirmation' => 'Abcdefgh']))['mot_de_passe']));
    verifier('confirmation différente → refusée', isset(erreurs(saisie(['mot_de_passe_confirmation' => 'Secret124']))['mot_de_passe_confirmation']));
    verifier('consentement non coché → refusé', isset(erreurs(saisie(['consentement' => '']))['consentement']));
    verifier('consentement avec une autre valeur → refusé', isset(erreurs(saisie(['consentement' => 'oui']))['consentement']));
    verifierEgal('nutritionniste souhaité : Sarah (active) → accepté', [], erreurs(saisie(['nutritionniste_souhaite_id' => (string) $sarah->getId()])));
    verifierEgal('nutritionniste souhaité : le chef → accepté', [], erreurs(saisie(['nutritionniste_souhaite_id' => (string) $chef->getId()])));
    $unPatient = Utilisateur::trouverParEmail('y.boudiaf@patient.dz');
    verifier('nutritionniste souhaité = un patient → refusé', isset(erreurs(saisie(['nutritionniste_souhaite_id' => (string) $unPatient->getId()]))['nutritionniste_souhaite_id']));
    verifier('nutritionniste souhaité non numérique → refusé', isset(erreurs(saisie(['nutritionniste_souhaite_id' => 'abc']))['nutritionniste_souhaite_id']));
    verifierEgal('motif vide → accepté (facultatif)', [], erreurs(saisie(['motif' => ''])));
    verifier('motif de 2 001 caractères → refusé', isset(erreurs(saisie(['motif' => str_repeat('m', 2001)]))['motif']));
    $saisieTableau = saisie();
    $saisieTableau['nom'] = ['tableau'];
    verifier('valeur non textuelle (tableau) → traitée comme vide', isset(erreurs($saisieTableau)['nom']));
    $valeurs = (new Inscription(saisie(['site_web' => 'x'])))->getValeurs();
    verifier('getValeurs() ne renvoie ni les mots de passe ni le champ piège',
        !isset($valeurs['mot_de_passe']) && !isset($valeurs['mot_de_passe_confirmation']) && !isset($valeurs['site_web']));
    verifierException('enregistrer() sans valider() → LogicException', LogicException::class,
        fn () => (new Inscription(saisie()))->enregistrer(null));
    $invalide = new Inscription(saisie(['consentement' => '']));
    $invalide->valider(time() - 10, null);
    verifierException('enregistrer() après une validation en échec → LogicException', LogicException::class, fn () => $invalide->enregistrer(null));

    // ==================================================================
    section('RG22 : création du compte et de la demande (une transaction)');
    // ==================================================================
    $nbAffectations = (int) $db->query('SELECT COUNT(*) FROM affectation')->fetchColumn();
    $nadia = inscrire(saisie(['email' => 'nadia@inscription.test', 'nutritionniste_souhaite_id' => (string) $sarah->getId(),
        'motif' => 'Diabète gestationnel']), IP_TEST . '9');
    $relue = Utilisateur::trouverParId($nadia->getId());
    verifier('compte créé : rôle patient, actif', $relue instanceof Patient && $relue->estActif());
    verifier('aucun nutritionniste (RG22)', $relue->getNutritionnisteId() === null && $relue->estEnAttenteAffectation());
    verifier('date du consentement enregistrée', $relue->getDateConsentement() !== null);
    verifier('mot de passe haché (connexion possible)', Utilisateur::seConnecter('nadia@inscription.test', 'Secret123') !== null);
    $demandeNadia = $relue->getDemandeInscription();
    verifier('demande d\'inscription en attente', $demandeNadia !== null && $demandeNadia->estInscription() && $demandeNadia->estEnAttente());
    verifierEgal('souhait et motif conservés', [$sarah->getId(), 'Diabète gestationnel'],
        [$demandeNadia->getNutritionnisteSouhaiteId(), $demandeNadia->getMotif()]);
    verifierEgal('adresse IP enregistrée (RG23)', IP_TEST . '9',
        $db->query('SELECT adresse_ip FROM demande WHERE id = ' . $demandeNadia->getId())->fetchColumn());
    verifierEgal('aucune ligne d\'historique avant la validation', $nbAffectations, (int) $db->query('SELECT COUNT(*) FROM affectation')->fetchColumn());
    verifier('statut d\'inscription lu avec le patient : en attente', $relue->estInscriptionEnAttente() && !$relue->estInscriptionRefusee());

    // ROLLBACK : le nutritionniste souhaité est désactivé entre la validation et l'enregistrement.
    $temporaire = $chef->ajouterNutritionniste(['nom' => 'Temporaire', 'prenom' => 'Test', 'email' => 'nutri@inscription.test'], 'Provisoire1');
    $course = new Inscription(saisie(['email' => 'rollback@inscription.test', 'nutritionniste_souhaite_id' => (string) $temporaire->getId()]));
    verifierEgal('validation acceptée (nutritionniste encore actif)', [], $course->valider(time() - 10, null));
    $chef->desactiverCompte($temporaire);
    verifierException('nutritionniste désactivé avant l\'enregistrement → DomainException', DomainException::class, fn () => $course->enregistrer(null));
    verifierEgal('ROLLBACK : aucun compte utilisateur créé', 0, (int) $db->query("SELECT COUNT(*) FROM utilisateur WHERE email = 'rollback@inscription.test'")->fetchColumn());
    verifierEgal('ROLLBACK : aucune ligne patient orpheline', 0,
        (int) $db->query('SELECT COUNT(*) FROM patient p LEFT JOIN utilisateur u ON u.id = p.utilisateur_id WHERE u.id IS NULL')->fetchColumn());
    verifier('ROLLBACK : la connexion n\'est plus dans une transaction', !$db->inTransaction());

    // ==================================================================
    section('RG22 : pendant l\'attente');
    // ==================================================================
    verifier('RG15 : Karim n\'a pas accès au patient sans nutritionniste', !$karim->peutGererPatient($relue));
    verifier('RG15 : Sarah (souhaitée) n\'a pas accès non plus', !$sarah->peutGererPatient($relue));
    verifier('le chef a accès', $chef->peutGererPatient($relue));
    verifierEgal('Karim ne le trouve pas en le cherchant', 0, $karim->compterPatients('nadia@inscription.test', null));
    verifierEgal('le chef le trouve (filtre « en attente d\'affectation »)', 1, $chef->compterPatients('nadia@inscription.test', null, Patient::SANS_NUTRITIONNISTE));
    verifierException('pas de programme, même créé par le chef → DomainException', DomainException::class,
        fn () => $chef->creerProgramme($relue, ['titre' => 'Essai', 'date_debut' => $aujourdhui->format('Y-m-d'),
            'date_fin' => $aujourdhui->format('Y-m-d'), 'objectifs' => [], 'remarques' => null]));
    verifier('pas de nouvelle demande (signalement) → erreur', isset(Demande::valider($relue, Demande::TYPE_SIGNALEMENT, str_repeat('x', 30), null)['type']));
    verifierException('affectation directe interdite pendant l\'attente → DomainException', DomainException::class,
        fn () => $chef->reaffecterPatient($relue, $karim));
    $tbAvant = $chef->getTableauDeBord()->compterPatientsActifs();
    verifierEgal('tableau de bord du chef : les inscriptions en attente ne sont pas des patients suivis',
        $chef->compterPatients('', true) - $chef->compterPatients('', true, Patient::SANS_NUTRITIONNISTE), $tbAvant);
    verifier('inscriptions en attente comptées à part', Demande::compterEnAttente(Demande::TYPE_INSCRIPTION) >= 2);

    // ==================================================================
    section('Validation de l\'inscription par le chef (RG20 + RG22)');
    // ==================================================================
    verifierException('accepter sans choisir de nutritionniste → DomainException', DomainException::class,
        fn () => $chef->accepterDemande($demandeNadia, null));
    verifierException('accepter vers un compte désactivé → DomainException', DomainException::class,
        fn () => $chef->accepterDemande($demandeNadia, $temporaire));
    verifier('la demande est toujours en attente', Demande::trouverParId($demandeNadia->getId())->estEnAttente());
    $chef->accepterDemande($demandeNadia, $sarah, 'Mme Meziane vous appellera cette semaine.');
    $apres = Utilisateur::trouverParId($nadia->getId());
    verifierEgal('patient affecté à Sarah', $sarah->getId(), $apres->getNutritionnisteId());
    verifier('demande acceptée avec la réponse', Demande::trouverParId($demandeNadia->getId())->getStatut() === Demande::STATUT_ACCEPTEE);
    $historique = $apres->getHistoriqueAffectations();
    verifier('une ligne d\'historique : aucun → Sarah, par le chef, liée à la demande', count($historique) === 1
        && $historique[0]->getAncienNutritionnisteId() === null && $historique[0]->getNouveauNutritionnisteId() === $sarah->getId()
        && $historique[0]->getDemandeId() === $demandeNadia->getId() && $historique[0]->estPremiereAffectation());
    verifier('RG15 : Sarah a maintenant accès, Karim toujours pas', $sarah->peutGererPatient($apres) && !$karim->peutGererPatient($apres));
    verifier('plus en attente d\'affectation', !$apres->estEnAttenteAffectation());
    verifierException('double validation → DomainException', DomainException::class,
        fn () => $chef->accepterDemande(Demande::trouverParId($demandeNadia->getId()), $karim));
    $programme = $sarah->creerProgramme($apres, ['titre' => 'Premier programme', 'date_debut' => $aujourdhui->format('Y-m-d'),
        'date_fin' => $aujourdhui->modify('+6 days')->format('Y-m-d'), 'objectifs' => [], 'remarques' => null]);
    verifier('Sarah peut maintenant lui créer un programme', $programme->getId() > 0);
    $db->exec('DELETE FROM programme WHERE id = ' . $programme->getId());

    // ==================================================================
    section('Refus de l\'inscription');
    // ==================================================================
    $omar = inscrire(saisie(['prenom' => 'Omar', 'email' => 'omar@inscription.test']));
    $demandeOmar = $omar->getDemandeInscription();
    verifierException('refus sans réponse → DomainException (RG20)', DomainException::class, fn () => $chef->refuserDemande($demandeOmar, '  '));
    $chef->refuserDemande($demandeOmar, 'Nous ne suivons pas encore ce type de pathologie.');
    $omarRelu = Utilisateur::trouverParId($omar->getId());
    verifier('inscription refusée : toujours sans nutritionniste, compte conservé et actif',
        $omarRelu->estInscriptionRefusee() && $omarRelu->estEnAttenteAffectation() && $omarRelu->estActif());
    verifier('le compte peut toujours se connecter (lecture seule)', Utilisateur::seConnecter('omar@inscription.test', 'Secret123') !== null);
    $affectation = $chef->reaffecterPatient($omarRelu, $karim, 'Finalement suivi par Karim.');
    verifier('après un refus, le chef peut encore affecter directement (ancien = aucun)',
        $affectation->getAncienNutritionnisteId() === null && Utilisateur::trouverParId($omar->getId())->getNutritionnisteId() === $karim->getId());

    // ==================================================================
    section('Contraintes de la base');
    // ==================================================================
    $colonne = $db->query("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'patient' AND COLUMN_NAME = 'nutritionniste_id'")->fetchColumn();
    verifierEgal('patient.nutritionniste_id peut être NULL', 'YES', $colonne);
    verifierEgal('type « inscription » dans l\'ENUM', 1, (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'demande' AND COLUMN_NAME = 'type' AND COLUMN_TYPE LIKE '%''inscription''%'")->fetchColumn());
} finally {
    nettoyer($db);
}

section('Nettoyage');
verifierEgal('aucun compte de test ne reste', 0, (int) $db->query("SELECT COUNT(*) FROM utilisateur WHERE email LIKE '%@inscription.test'")->fetchColumn());
verifierEgal('inscription de démonstration intacte (Nadia Saadi en attente)', 1,
    (int) $db->query("SELECT COUNT(*) FROM demande d JOIN utilisateur u ON u.id = d.patient_id
        WHERE u.email = 'n.saadi@patient.dz' AND d.type = 'inscription' AND d.statut = 'en_attente'")->fetchColumn());

resume();
