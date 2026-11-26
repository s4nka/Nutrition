<?php

/**
 * Tests HTTP des dossiers patients (WAMP doit être démarré).
 *
 * Accès : son propre patient → 200, patient d'un autre (URL modifiée) → 403,
 * compte patient sur les pages de l'équipe → 403, réaffectation (RG15) vérifiée
 * de bout en bout. Les patients de test sont supprimés à la fin ; les patients de
 * démonstration ne sont pas modifiés. Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http_patients.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';
require __DIR__ . '/navigateur.php';

use App\Core\Database;
use App\Core\Validator;
use App\Models\Patient;
use App\Models\Utilisateur;

$db = Database::getConnexion();

/** Supprime les patients créés par ce test (seulement pour les tests : l'application ne supprime jamais un compte). */
function nettoyer(PDO $db): void
{
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%@http-patients.test') AS t";
    // Historique et demandes des patients de test (phase 8A), avant les patients eux-mêmes.
    $db->exec("DELETE FROM retour_programme WHERE patient_id IN ($ids)");   // phase 8C
    $db->exec("DELETE FROM affectation WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM demande WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($ids)");
}
nettoyer($db);

$idDe = fn (string $email): int => Utilisateur::trouverParEmail($email)->getId();
$yasmine = $idDe('y.boudiaf@patient.dz');     // patiente de Karim
$cherif = $idDe('m.cherif@patient.dz');       // patient de Sarah
$lina = $idDe('l.hamidi@patient.dz');         // patiente de Sarah, avec allergies
$sarahId = $idDe('s.meziane@nutrition.dz');

/** Formulaire de patient valide (date de naissance : il y a 40 ans). */
function formulaire(string $jeton, string $email, array $autres = []): array
{
    return $autres + ['csrf_jeton' => $jeton, 'nom' => 'Test', 'prenom' => 'Http', 'email' => $email, 'sexe' => 'homme',
        'date_naissance' => (new DateTimeImmutable('today'))->modify('-40 years')->format('Y-m-d'), 'telephone' => '+213 550 12 34 56',
        'taille_cm' => '175', 'poids_kg' => '80,5', 'niveau_activite' => 'leger', 'objectif' => 'perte_poids', 'allergies' => '', 'notes' => ''];
}

try {
    $karim = new Navigateur($base);
    $karim->connecter('k.haddad@nutrition.dz', 'Demo@2026');

    section('Nutritionniste : « Mes patients »');
    $r = $karim->get('patients/liste');
    verifier('liste : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('titre « Mes patients » et entrée de menu', str_contains($r['corps'], '<h1 class="titre-page mb-0">Mes patients</h1>') && str_contains($r['corps'], 'route=patients/liste'));
    verifier('ses patients sont listés', str_contains($r['corps'], 'Boudiaf') && str_contains($r['corps'], 'Belkacem'));
    verifier('les patients de Sarah n\'apparaissent pas', !str_contains($r['corps'], 'Cherif') && !str_contains($r['corps'], 'Hamidi'));
    verifier('colonnes « Programme actif » et « Dernier suivi » avec « — »', str_contains($r['corps'], 'Programme actif') && str_contains($r['corps'], 'Dernier suivi'));
    $r = $karim->get('patients/liste&nutritionniste=' . $sarahId);
    verifier('filtre « nutritionniste » forcé dans l\'URL : ignoré', !str_contains($r['corps'], 'Cherif'));
    $r = $karim->get('patients/liste&q=' . rawurlencode('yasmine'));
    verifier('recherche', str_contains($r['corps'], 'Boudiaf') && !str_contains($r['corps'], 'Belkacem'));

    section('Accès aux dossiers (modification de l\'URL)');
    $r = $karim->get('patients/voir&id=' . $yasmine);
    verifierEgal('son propre patient → 200', 200, $r['code']);
    verifier('dossier sans erreur PHP', sansErreurPhp($r['corps']));
    // IMC de Yasmine : 78 ÷ 1,65² = 28,65 → « 28,7 », surpoids
    verifier('IMC affiché « 28,7 » avec la catégorie OMS', str_contains($r['corps'], '28,7') && str_contains($r['corps'], 'Surpoids'));
    // Phase 5 : les sections affichent les vrais programmes (programme actif de démonstration de Yasmine).
    verifier('sections « Programme actif » et « Historique des programmes »', str_contains($r['corps'], 'Programme actif')
        && str_contains($r['corps'], 'Historique des programmes') && str_contains($r['corps'], 'route=programmes/creer&amp;patient=' . $yasmine));
    verifier('pas de bouton « Réaffecter » pour un nutritionniste', !str_contains($r['corps'], 'modalReaffecter'));
    verifierEgal('patient d\'une collègue (URL modifiée) → 403', 403, $karim->get('patients/voir&id=' . $cherif)['code']);
    verifierEgal('… modifier → 403', 403, $karim->get('patients/modifier&id=' . $cherif)['code']);
    $jeton = $karim->jeton('patients/liste');
    verifierEgal('… désactiver (POST avec jeton) → 403', 403, $karim->requete('POST', 'patients/desactiver&id=' . $cherif, ['csrf_jeton' => $jeton])['code']);
    verifierEgal('… réinitialiser son mot de passe → 403', 403, $karim->requete('POST', 'patients/reinitialiser-mot-de-passe&id=' . $cherif, ['csrf_jeton' => $jeton])['code']);
    verifier('… le compte de M. Cherif est toujours actif', Utilisateur::trouverParId($cherif)->estActif());
    verifierEgal('réaffecter (réservé au chef) → 403', 403, $karim->requete('POST', 'patients/reaffecter&id=' . $yasmine, ['csrf_jeton' => $jeton, 'nutritionniste_id' => $sarahId])['code']);
    verifierEgal('un nutritionniste n\'est pas un patient → 404', 404, $karim->get('patients/voir&id=' . $sarahId)['code']);
    verifierEgal('identifiant inexistant → 404', 404, $karim->get('patients/voir&id=999999')['code']);

    section('Création d\'un patient');
    $r = $karim->get('patients/creer');
    verifier('formulaire : 200, bouton « Générer »', $r['code'] === 200 && str_contains($r['corps'], 'id="genererMotDePasse"'));
    $json = json_decode($karim->get('patients/mot-de-passe-json')['corps'], true);
    $genere = $json['mot_de_passe'] ?? '';
    verifier('« Générer » : mot de passe conforme à la règle', (new Validator(['m' => $genere]))->obligatoire('m', 'x')->motDePasse('m')->estValide());
    $jeton = $karim->jeton('patients/creer');
    $r = $karim->requete('POST', 'patients/enregistrer', formulaire($jeton, 'y.boudiaf@patient.dz', [
        'nom' => '', 'date_naissance' => (new DateTimeImmutable('tomorrow'))->format('Y-m-d'), 'taille_cm' => '300', 'poids_kg' => '1',
        'telephone' => '05AB', 'mot_de_passe' => 'court']));
    verifier('erreurs réaffichées (200)', $r['code'] === 200);
    verifier('nom obligatoire', str_contains($r['corps'], 'Le nom est obligatoire.'));
    verifier('e-mail déjà utilisé', str_contains($r['corps'], 'Cette adresse e-mail est déjà utilisée'));
    verifier('date de naissance dans le futur refusée', str_contains($r['corps'], 'La date de naissance doit être dans le passé.'));
    verifier('taille hors limites (50–250 cm)', str_contains($r['corps'], 'comprise entre 50 et 250'));
    verifier('poids hors limites (2–400 kg)', str_contains($r['corps'], 'comprise entre 2 et 400'));
    verifier('téléphone invalide', str_contains($r['corps'], 'numéro de téléphone n&#039;est pas valide'));
    verifier('mot de passe trop faible', str_contains($r['corps'], 'au moins 8 caractères, dont une lettre et un chiffre'));
    verifier('mot de passe jamais réaffiché', !str_contains($r['corps'], 'value="court"'));
    $r = $karim->requete('POST', 'patients/enregistrer', formulaire($jeton, 'age@http-patients.test', [
        'date_naissance' => (new DateTimeImmutable('today'))->modify('-130 years')->format('Y-m-d'), 'mot_de_passe' => 'Provisoire1']));
    verifier('âge supérieur à 120 ans refusé', str_contains($r['corps'], 'L&#039;âge doit être compris entre 1 et 120 ans.'));

    $r = $karim->requete('POST', 'patients/enregistrer', formulaire($jeton, 'nouveau@http-patients.test', ['mot_de_passe' => $genere]));
    $nouveauId = (int) ($db->query("SELECT id FROM utilisateur WHERE email = 'nouveau@http-patients.test'")->fetchColumn() ?: 0);
    verifier('création → page des identifiants', redirigeVers($r, 'patients/identifiants&id=' . $nouveauId));
    $nouveau = Utilisateur::trouverParId($nouveauId);
    verifier('poids « 80,5 » enregistré 80.5, référent = Karim', $nouveau instanceof Patient && $nouveau->getPoidsKg() === 80.5
        && $nouveau->getNutritionnisteId() === $idDe('k.haddad@nutrition.dz'));
    $r = $karim->get('patients/identifiants&id=' . $nouveauId);
    verifier('identifiants : mot de passe affiché, bouton « Copier »', $r['code'] === 200 && str_contains($r['corps'], $genere) && str_contains($r['corps'], 'data-copier'));
    verifier('page non mise en cache (Cache-Control: no-store)', stripos($r['entetes'], 'Cache-Control: no-store') !== false);
    $r = $karim->get('patients/identifiants&id=' . $nouveauId);
    verifier('deuxième visite : mot de passe plus jamais affiché (retour au dossier)', redirigeVers($r, 'patients/voir&id=' . $nouveauId));
    verifier('le patient se connecte avec le mot de passe généré', redirigeVers((new Navigateur($base))->connecter('nouveau@http-patients.test', $genere), 'patient/aujourdhui'));

    section('Modification, mot de passe, désactivation');
    $jeton = $karim->jeton('patients/modifier&id=' . $nouveauId);
    $r = $karim->requete('POST', 'patients/mettre-a-jour&id=' . $nouveauId, formulaire($jeton, 'nouveau@http-patients.test', [
        'allergies' => 'Lactose', 'notes' => 'Test de modification.']));
    verifier('modification → dossier', redirigeVers($r, 'patients/voir&id=' . $nouveauId));
    verifier('allergies mises en évidence dans le dossier (phase 8D : encadré « Allergies et aliments à éviter », texte libre en « Autres précisions »)', str_contains($k = $karim->get('patients/voir&id=' . $nouveauId)['corps'], 'Allergies et aliments à éviter') && str_contains($k, 'Autres précisions'));
    $r = $karim->requete('POST', 'patients/reinitialiser-mot-de-passe&id=' . $nouveauId, ['csrf_jeton' => $jeton]);
    verifier('réinitialisation → identifiants', redirigeVers($r, 'patients/identifiants&id=' . $nouveauId));
    preg_match('/id="motDePasseAffiche">([^<]+)</', $karim->get('patients/identifiants&id=' . $nouveauId)['corps'], $m);
    $nouveauMdp = $m[1] ?? '';
    verifier('nouveau mot de passe affiché une fois et utilisable',
        $nouveauMdp !== '' && redirigeVers((new Navigateur($base))->connecter('nouveau@http-patients.test', $nouveauMdp), 'patient/aujourdhui'));
    $karim->requete('POST', 'patients/desactiver&id=' . $nouveauId, ['csrf_jeton' => $jeton]);
    $r = (new Navigateur($base))->connecter('nouveau@http-patients.test', $nouveauMdp);
    verifier('compte désactivé : connexion refusée', str_contains($r['corps'], 'E-mail ou mot de passe incorrect.'));
    verifier('… visible dans le filtre « Désactivés »', str_contains($karim->get('patients/liste&etat=inactif')['corps'], 'Http'));
    $karim->requete('POST', 'patients/reactiver&id=' . $nouveauId, ['csrf_jeton' => $jeton]);
    verifier('réactivé', Utilisateur::trouverParId($nouveauId)->estActif());

    section('Chef : tous les patients et réaffectation (RG15 de bout en bout)');
    $chef = new Navigateur($base);
    $chef->connecter('chef@nutrition.dz', 'Demo@2026');
    $r = $chef->get('patients/liste');
    verifier('« Tous les patients » : patients de tous les nutritionnistes', str_contains($r['corps'], 'Tous les patients') && str_contains($r['corps'], 'Cherif') && str_contains($r['corps'], 'Boudiaf') && str_contains($r['corps'], 'Mansouri'));
    $r = $chef->get('patients/liste&nutritionniste=' . $sarahId);
    verifier('filtre par nutritionniste', str_contains($r['corps'], 'Cherif') && !str_contains($r['corps'], 'Boudiaf'));
    $r = $chef->get('patients/voir&id=' . $lina);
    verifier('le chef ouvre tout dossier ; allergies de Lina en évidence', $r['code'] === 200 && str_contains($r['corps'], 'Arachides'));
    verifier('IMC d\'une mineure : pas de catégorie adulte', str_contains($r['corps'], 'Moins de 18 ans'));
    verifier('bouton « Réaffecter »', str_contains($r['corps'], 'modalReaffecter'));
    $jeton = $chef->jeton('patients/voir&id=' . $nouveauId);
    $r = $chef->requete('POST', 'patients/reaffecter&id=' . $nouveauId, ['csrf_jeton' => $jeton, 'nutritionniste_id' => $sarahId]);
    verifier('réaffectation à Sarah → dossier', redirigeVers($r, 'patients/voir&id=' . $nouveauId));
    verifierEgal('nutritionniste enregistré', $sarahId, Utilisateur::trouverParId($nouveauId)->getNutritionnisteId());
    verifierEgal('RG15 : l\'ancien nutritionniste (Karim) → 403', 403, $karim->get('patients/voir&id=' . $nouveauId)['code']);
    $sarah = new Navigateur($base);
    $sarah->connecter('s.meziane@nutrition.dz', 'Demo@2026');
    verifierEgal('RG15 : la nouvelle nutritionniste (Sarah) → 200', 200, $sarah->get('patients/voir&id=' . $nouveauId)['code']);
    $r = $chef->requete('POST', 'patients/reaffecter&id=' . $nouveauId, ['csrf_jeton' => $jeton, 'nutritionniste_id' => '999999']);
    verifier('réaffecter à un nutritionniste inexistant → message d\'erreur', redirigeVers($r, 'patients/voir&id=' . $nouveauId)
        && str_contains($chef->get('patients/voir&id=' . $nouveauId)['corps'], 'Choisissez un nutritionniste actif.'));

    section('Compte patient sur les pages de l\'équipe');
    $patient = new Navigateur($base);
    $patient->connecter('y.boudiaf@patient.dz', 'Demo@2026');
    verifierEgal('liste des patients → 403', 403, $patient->get('patients/liste')['code']);
    verifierEgal('dossier (même le sien) → 403', 403, $patient->get('patients/voir&id=' . $yasmine)['code']);
    verifierEgal('recettes → 403', 403, $patient->get('recettes/liste')['code']);
    verifierEgal('aliments → 403', 403, $patient->get('aliments/liste')['code']);
    verifierEgal('génération de mot de passe (JSON) → 403', 403, $patient->get('patients/mot-de-passe-json')['code']);
    $r = $patient->get('compte/index');
    verifier('« Mon compte » du patient : son nutritionniste affiché', $r['code'] === 200 && str_contains($r['corps'], 'Karim Haddad'));
} finally {
    nettoyer($db);
}

section('Nettoyage');
verifierEgal('patients de test supprimés', 0, (int) $db->query("SELECT COUNT(*) FROM utilisateur WHERE email LIKE '%@http-patients.test'")->fetchColumn());
verifierEgal('patients de démonstration intacts (5 + 1 inscription en ligne)', 6, (int) $db->query("SELECT COUNT(*) FROM utilisateur WHERE role = 'patient'")->fetchColumn());

resume();
