<?php

/**
 * Tests de l'authentification et des modèles d'utilisateurs.
 *
 * Tout se passe dans une transaction annulée à la fin : la base
 * « nutrition » n'est pas modifiée. Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_auth.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Nutritionniste;
use App\Models\NutritionnisteChef;
use App\Models\Patient;
use App\Models\Utilisateur;

$db = Database::getConnexion();
$db->beginTransaction();

try {
    section('Hachage des mots de passe');
    $hash = Utilisateur::hacherMotDePasse('Secret123');
    verifier('le hachage est différent du mot de passe', $hash !== 'Secret123');
    verifier('password_verify reconnaît le bon mot de passe', password_verify('Secret123', $hash));
    verifier('deux hachages du même mot de passe diffèrent (sel aléatoire)', $hash !== Utilisateur::hacherMotDePasse('Secret123'));

    section('Fabrique depuisLigne() : la bonne sous-classe selon le rôle');
    $ligne = ['id' => 99, 'nom' => 'N', 'prenom' => 'P', 'email' => 'x@x.dz', 'mot_de_passe' => $hash, 'actif' => 1];
    verifier('role chef → NutritionnisteChef', Utilisateur::depuisLigne($ligne + ['role' => 'chef']) instanceof NutritionnisteChef);
    $n = Utilisateur::depuisLigne($ligne + ['role' => 'nutritionniste']);
    verifier('role nutritionniste → Nutritionniste (et pas chef)', $n instanceof Nutritionniste && !$n instanceof NutritionnisteChef);
    verifier('role patient → Patient', Utilisateur::depuisLigne($ligne + ['role' => 'patient']) instanceof Patient);
    verifier('un chef EST un nutritionniste (héritage)', Utilisateur::depuisLigne($ligne + ['role' => 'chef']) instanceof Nutritionniste);
    verifierException('rôle inconnu refusé', UnexpectedValueException::class,
        fn () => Utilisateur::depuisLigne($ligne + ['role' => 'pirate']));

    section('Méthodes redéfinies (polymorphisme)');
    $chef = Utilisateur::trouverParEmail('chef@nutrition.dz');
    verifier('le compte chef de démonstration existe', $chef instanceof NutritionnisteChef);
    verifierEgal('getRole() du chef', 'chef', $chef->getRole());
    verifierEgal('getLibelleRole() du chef', 'Nutritionniste chef', $chef->getLibelleRole());
    verifierEgal('getRole() d\'un nutritionniste', 'nutritionniste', $n->getRole());
    $patientDeN = Utilisateur::depuisLigne($ligne + ['role' => 'patient', 'nutritionniste_id' => 99]);
    $patientAutre = Utilisateur::depuisLigne($ligne + ['role' => 'patient', 'nutritionniste_id' => 12345]);
    verifier('un nutritionniste gère son patient', $n->peutGererPatient($patientDeN));
    verifier('un nutritionniste ne gère pas le patient d\'un autre', !$n->peutGererPatient($patientAutre));
    verifier('le chef gère tous les patients', $chef->peutGererPatient($patientAutre));
    verifier('un nutritionniste modifie son propre contenu', $n->peutModifierContenuDe(99));
    verifier('un nutritionniste ne modifie pas le contenu d\'un autre', !$n->peutModifierContenuDe(1));
    verifier('… ni un aliment importé (auteur NULL)', !$n->peutModifierContenuDe(null));
    verifier('le chef modifie tout contenu', $chef->peutModifierContenuDe(null));

    section('Création d\'un compte et connexion');
    $nouveau = $chef->ajouterNutritionniste(
        ['nom' => 'Test', 'prenom' => 'Yacine', 'email' => 'Test.Auth@Exemple.dz', 'telephone' => '', 'specialite' => ''],
        'Provisoire1'
    );
    verifier('le compte reçoit un identifiant', $nouveau->getId() !== null);
    verifierEgal('e-mail enregistré en minuscules', 'test.auth@exemple.dz', $nouveau->getEmail());
    $stocke = $db->query('SELECT mot_de_passe FROM utilisateur WHERE id = ' . $nouveau->getId())->fetchColumn();
    verifier('le mot de passe n\'est pas stocké en clair', $stocke !== 'Provisoire1' && password_verify('Provisoire1', $stocke));
    $telephone = $db->query('SELECT telephone FROM nutritionniste WHERE utilisateur_id = ' . $nouveau->getId())->fetchColumn();
    verifier('champ facultatif vide enregistré comme NULL', $telephone === null);

    $connecte = Utilisateur::seConnecter('test.auth@exemple.dz', 'Provisoire1');
    verifier('connexion avec le bon mot de passe', $connecte instanceof Nutritionniste && $connecte->getId() === $nouveau->getId());
    verifier('dernière connexion enregistrée', $connecte->getDerniereConnexion() !== null);
    verifier('connexion insensible à la casse de l\'e-mail', Utilisateur::seConnecter('TEST.AUTH@exemple.dz', 'Provisoire1') !== null);
    verifier('mauvais mot de passe refusé', Utilisateur::seConnecter('test.auth@exemple.dz', 'Mauvais123') === null);
    verifier('e-mail inconnu refusé', Utilisateur::seConnecter('inconnu@exemple.dz', 'Provisoire1') === null);
    verifier('mot de passe vide refusé', Utilisateur::seConnecter('test.auth@exemple.dz', '') === null);

    section('Désactivation (RG06)');
    $chef->desactiverCompte($nouveau);
    verifier('compte désactivé en base', Utilisateur::trouverParId($nouveau->getId())->estActif() === false);
    verifier('un compte désactivé ne peut plus se connecter', Utilisateur::seConnecter('test.auth@exemple.dz', 'Provisoire1') === null);
    $chef->activerCompte($nouveau);
    verifier('après réactivation, la connexion fonctionne', Utilisateur::seConnecter('test.auth@exemple.dz', 'Provisoire1') !== null);
    verifierException('le chef ne peut pas se désactiver lui-même', LogicException::class, fn () => $chef->desactiverCompte($chef));
    verifier('le compte du chef est toujours actif', Utilisateur::trouverParId($chef->getId())->estActif());

    section('Changement de mot de passe');
    verifierException('ancien mot de passe faux refusé', InvalidArgumentException::class,
        fn () => $nouveau->changerMotDePasse('Faux12345', 'Nouveau123'));
    $nouveau->changerMotDePasse('Provisoire1', 'Nouveau123');
    verifier('connexion avec le nouveau mot de passe', Utilisateur::seConnecter('test.auth@exemple.dz', 'Nouveau123') !== null);
    verifier('l\'ancien mot de passe ne fonctionne plus', Utilisateur::seConnecter('test.auth@exemple.dz', 'Provisoire1') === null);

    section('Modification d\'un nutritionniste');
    $chef->modifierNutritionniste($nouveau, ['nom' => 'Testeur', 'prenom' => 'Yacine', 'email' => 'test.auth@exemple.dz',
        'telephone' => '0550 12 34 56', 'specialite' => 'Pédiatrie']);
    $relu = Utilisateur::trouverParId($nouveau->getId());
    verifierEgal('nom modifié', 'Testeur', $relu->getNom());
    verifierEgal('téléphone modifié (table nutritionniste)', '0550 12 34 56', $relu->getTelephone());
    verifierEgal('spécialité modifiée', 'Pédiatrie', $relu->getSpecialite());

    section('Patient : lecture depuis la base');
    $db->exec("INSERT INTO utilisateur (nom, prenom, email, mot_de_passe, role) VALUES
        ('Patient', 'Test', 'patient.test@exemple.dz', " . $db->quote(Utilisateur::hacherMotDePasse('Patient123')) . ", 'patient')");
    $patientId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO patient (utilisateur_id, nutritionniste_id, sexe, date_naissance, taille_cm, poids_kg)
        VALUES ($patientId, {$nouveau->getId()}, 'femme', '1990-05-01', 165.0, 62.50)");
    $patient = Utilisateur::seConnecter('patient.test@exemple.dz', 'Patient123');
    verifier('le patient se connecte et obtient un objet Patient', $patient instanceof Patient);
    verifierEgal('son nutritionniste est bien rattaché', $nouveau->getId(), $patient->getNutritionnisteId());
    verifierEgal('poids lu en nombre décimal', 62.5, $patient->getPoidsKg());
    verifier('son nutritionniste le gère', $relu->peutGererPatient($patient));
    verifierEgal('getNutritionniste() renvoie le bon compte', $nouveau->getId(), $patient->getNutritionniste()->getId());

    section('RG15 : l\'accès suit le nutritionniste actuel du patient');
    $karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    verifier('avant réaffectation : Karim n\'a pas accès au patient', !$karim->peutGererPatient($patient));
    // Réaffectation simulée en base (la méthode reaffecterPatient() arrive en phase 4).
    $db->exec("UPDATE patient SET nutritionniste_id = {$karim->getId()} WHERE utilisateur_id = $patientId");
    $patientReaffecte = Utilisateur::trouverParId($patientId);
    verifier('après réaffectation : le nouveau nutritionniste a accès', $karim->peutGererPatient($patientReaffecte));
    verifier('après réaffectation : l\'ancien nutritionniste perd l\'accès', !$relu->peutGererPatient($patientReaffecte));
    verifier('le chef garde l\'accès', $chef->peutGererPatient($patientReaffecte));

    section('Liste des nutritionnistes (recherche, filtre, pagination)');
    verifierEgal('recherche « testeur » → 1 résultat', 1, Nutritionniste::compterRecherche('testeur', null));
    verifierEgal('recherche par « prénom nom »', 1, Nutritionniste::compterRecherche('Yacine Testeur', null));
    verifierEgal('le chef n\'apparaît pas dans la liste', 0, Nutritionniste::compterRecherche('chef@nutrition.dz', null));
    verifierEgal('« % » cherché littéralement (pas un joker)', 0, Nutritionniste::compterRecherche('%', null));
    $actifs = Nutritionniste::compterRecherche('', true);
    $tous = Nutritionniste::compterRecherche('', null);
    verifierEgal('filtre actifs + désactivés = total', $tous, $actifs + Nutritionniste::compterRecherche('', false));
    verifierEgal('pagination : 1 élément par page', 1, count(Nutritionniste::rechercher('', null, 2, 1)));
} finally {
    $db->rollBack();
}

section('Expiration de session après 60 minutes d\'inactivité');
// Simulation d'une session (pas de navigateur ici : on manipule $_SESSION directement).
$_SESSION = ['utilisateur_id' => 1, 'role' => 'chef', 'derniere_activite' => time() - DUREE_INACTIVITE + 60];
verifier('59 minutes d\'inactivité : la session reste ouverte', App\Core\Auth::verifierInactivite() && isset($_SESSION['utilisateur_id']));
verifier('… et l\'heure de dernière activité est remise à jour', $_SESSION['derniere_activite'] >= time() - 1);
$_SESSION['derniere_activite'] = time() - DUREE_INACTIVITE - 1;
verifier('plus de 60 minutes : la session expire', App\Core\Auth::verifierInactivite() === false);
verifier('… et ses données sont effacées', !isset($_SESSION['utilisateur_id']));
$_SESSION = [];

section('Nettoyage');
verifier('transaction annulée : aucun compte de test ne reste',
    Utilisateur::trouverParEmail('test.auth@exemple.dz') === null && Utilisateur::trouverParEmail('patient.test@exemple.dz') === null);

resume();
