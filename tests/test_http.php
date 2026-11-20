<?php

/**
 * Tests HTTP de bout en bout contre http://localhost/nutrition/ (WAMP doit être démarré).
 *
 * Ils jouent le rôle d'un navigateur (cookies de session, jetons CSRF) et
 * vérifient les codes HTTP, les redirections et les contrôles d'accès.
 * Les comptes temporaires créés pour les tests sont supprimés à la fin.
 * Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_http.php [url-de-base]
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Utilisateur;

const BASE = 'http://localhost/nutrition/';
$base = $argv[1] ?? BASE;

/**
 * Navigateur minimal : garde ses cookies dans un fichier, ne suit pas les redirections.
 */
final class Navigateur
{
    private string $cookies;

    public function __construct(private string $base)
    {
        $this->cookies = tempnam(sys_get_temp_dir(), 'nutrition_cookies_');
    }

    public function __destruct()
    {
        @unlink($this->cookies);
    }

    /** @return array{code: int, corps: string, redirection: string, entetes: string} */
    public function requete(string $methode, string $route, array $donnees = [], array $entetes = []): array
    {
        $url = $this->base . ($route === '' ? '' : 'index.php?route=' . $route);
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $entetes,
        ]);
        if ($methode === 'POST') {
            curl_setopt($c, CURLOPT_POST, true);
            curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($donnees));
        }
        $reponse = curl_exec($c);
        if ($reponse === false) {
            throw new RuntimeException('Serveur injoignable : ' . curl_error($c));
        }
        $tailleEntetes = curl_getinfo($c, CURLINFO_HEADER_SIZE);
        $resultat = [
            'code' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE),
            'entetes' => substr($reponse, 0, $tailleEntetes),
            'corps' => substr($reponse, $tailleEntetes),
            'redirection' => (string) curl_getinfo($c, CURLINFO_REDIRECT_URL),
        ];
        curl_close($c);
        return $resultat;
    }

    public function get(string $route): array
    {
        return $this->requete('GET', $route);
    }

    /** Lit le jeton CSRF présent dans une page (champ caché). */
    public function jeton(string $route): string
    {
        $page = $this->get($route);
        preg_match('/name="csrf_jeton" value="([a-f0-9]+)"/', $page['corps'], $m);
        return $m[1] ?? '';
    }

    /** Se connecte avec le formulaire, comme un utilisateur. */
    public function connecter(string $email, string $motDePasse): array
    {
        $jeton = $this->jeton('auth/connexion');
        return $this->requete('POST', 'auth/connexion', ['csrf_jeton' => $jeton, 'email' => $email, 'mot_de_passe' => $motDePasse]);
    }
}

/** La page ne contient-elle aucun message d'erreur PHP ? */
function sansErreurPhp(string $html): bool
{
    return !preg_match('/(Warning|Notice|Deprecated|Fatal error|Parse error|Uncaught|Stack trace)\b/', $html);
}

function redirigeVers(array $reponse, string $route): bool
{
    return $reponse['code'] === 302 && str_ends_with($reponse['redirection'], 'route=' . $route);
}

// Le serveur répond-il ?
try {
    (new Navigateur($base))->get('auth/connexion');
} catch (RuntimeException $e) {
    echo "IGNORÉ : {$e->getMessage()} — démarrez WAMP puis relancez ce test.\n";
    exit(1);
}

/** Supprime les comptes temporaires des tests (seulement pour les tests : l'application ne supprime jamais un compte). */
function supprimerComptesTemporaires(PDO $db): void
{
    $ids = 'SELECT id FROM (SELECT id FROM utilisateur WHERE email IN '
        . "('temporaire.http@exemple.dz', 'patient.http@exemple.dz')) AS t";
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM nutritionniste WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($ids)");
}

// Comptes temporaires (créés directement en base, supprimés à la fin).
// On efface d'abord ceux qu'un test interrompu aurait pu laisser.
$db = Database::getConnexion();
supprimerComptesTemporaires($db);
$chefModele = Utilisateur::trouverParEmail('chef@nutrition.dz');
$temporaire = $chefModele->ajouterNutritionniste(
    ['nom' => 'Temporaire', 'prenom' => 'Test', 'email' => 'temporaire.http@exemple.dz'], 'Temporaire1');
$db->exec("INSERT INTO utilisateur (nom, prenom, email, mot_de_passe, role) VALUES ('Patient', 'Http', 'patient.http@exemple.dz', "
    . $db->quote(Utilisateur::hacherMotDePasse('Patient123')) . ", 'patient')");
$patientId = (int) $db->lastInsertId();
$db->exec("INSERT INTO patient (utilisateur_id, nutritionniste_id, sexe, date_naissance) VALUES ($patientId, {$temporaire->getId()}, 'homme', '1985-03-15')");

try {
    section('Visiteur non connecté');
    $visiteur = new Navigateur($base);
    $r = $visiteur->get('auth/connexion');
    verifierEgal('page de connexion : HTTP 200', 200, $r['code']);
    verifier('slogan affiché', str_contains($r['corps'], 'Votre suivi nutritionnel, plat par plat'));
    verifier('page en français (lang="fr")', str_contains($r['corps'], '<html lang="fr">'));
    verifier('cookie de session HttpOnly et SameSite=Lax',
        (bool) preg_match('/Set-Cookie: NUTRITION_SESSION=[^\r\n]*HttpOnly[^\r\n]*SameSite=Lax/i', $r['entetes']));
    verifier('en-tête X-Frame-Options: DENY', stripos($r['entetes'], 'X-Frame-Options: DENY') !== false);
    verifier('aucune ressource externe (pas de CDN)', !preg_match('/(src|href)="https?:\/\//', $r['corps']));
    verifier('page protégée → redirection vers la connexion', redirigeVers($visiteur->get('tableau-de-bord/index'), 'auth/connexion'));
    verifier('page du chef → redirection vers la connexion', redirigeVers($visiteur->get('nutritionnistes/liste'), 'auth/connexion'));
    verifier('adresse de base → redirection vers la connexion', redirigeVers($visiteur->get(''), 'auth/connexion'));
    verifierEgal('route inconnue → 404', 404, $visiteur->get('nimporte/quoi')['code']);

    section('Formulaire de connexion');
    $r = $visiteur->requete('POST', 'auth/connexion', ['email' => 'chef@nutrition.dz', 'mot_de_passe' => 'Demo@2026']);
    verifierEgal('POST sans jeton CSRF → 403', 403, $r['code']);
    verifier('… et l\'utilisateur n\'est pas connecté', redirigeVers($visiteur->get('tableau-de-bord/index'), 'auth/connexion'));
    $r = $visiteur->requete('POST', 'auth/connexion', ['csrf_jeton' => 'faux', 'email' => 'chef@nutrition.dz', 'mot_de_passe' => 'Demo@2026']);
    verifierEgal('POST avec un faux jeton → 403', 403, $r['code']);
    $r = $visiteur->connecter('chef@nutrition.dz', 'MauvaisMotDePasse1');
    verifier('mauvais mot de passe : message générique', $r['code'] === 200 && str_contains($r['corps'], 'E-mail ou mot de passe incorrect.'));
    $r = $visiteur->connecter('inconnu@exemple.dz', 'Demo@2026');
    verifier('e-mail inconnu : le même message générique', str_contains($r['corps'], 'E-mail ou mot de passe incorrect.'));
    verifier('l\'e-mail saisi est réaffiché', str_contains($r['corps'], 'value="inconnu@exemple.dz"'));

    section('Nutritionniste chef');
    $chef = new Navigateur($base);
    $avant = $chef->get('auth/connexion');
    preg_match('/NUTRITION_SESSION=([^;]+)/', $avant['entetes'], $sessionAvant);
    $r = $chef->connecter('chef@nutrition.dz', 'Demo@2026');
    verifier('connexion → redirection vers le tableau de bord', redirigeVers($r, 'tableau-de-bord/index'));
    preg_match('/NUTRITION_SESSION=([^;]+)/', $r['entetes'], $sessionApres);
    verifier('identifiant de session régénéré à la connexion', isset($sessionAvant[1], $sessionApres[1]) && $sessionAvant[1] !== $sessionApres[1]);
    $r = $chef->get('tableau-de-bord/index');
    verifierEgal('tableau de bord : HTTP 200', 200, $r['code']);
    verifier('tableau de bord sans erreur PHP', sansErreurPhp($r['corps']));
    verifier('nombre réel de nutritionnistes actifs affiché', str_contains($r['corps'], 'Nutritionnistes actifs'));
    foreach ([
        'nutritionnistes/liste', 'nutritionnistes/creer', 'compte/index',
        'nutritionnistes/voir&id=' . $temporaire->getId(), 'nutritionnistes/modifier&id=' . $temporaire->getId(),
        'nutritionnistes/liste&q=haddad&etat=actif',
    ] as $route) {
        $r = $chef->get($route);
        verifier("$route : HTTP 200 sans erreur PHP", $r['code'] === 200 && sansErreurPhp($r['corps']), 'HTTP ' . $r['code']);
    }
    verifierEgal('fiche d\'un id inexistant → 404', 404, $chef->get('nutritionnistes/voir&id=999999')['code']);
    verifierEgal('fiche avec un id non numérique → 404', 404, $chef->get('nutritionnistes/voir&id=abc')['code']);
    verifierEgal('fiche du chef via la gestion des nutritionnistes → 404', 404, $chef->get('nutritionnistes/voir&id=' . $chefModele->getId())['code']);
    verifierEgal('action POST appelée en GET → 405', 405, $chef->get('nutritionnistes/desactiver&id=' . $temporaire->getId())['code']);
    $r = $chef->requete('POST', 'nutritionnistes/desactiver&id=' . $temporaire->getId());
    verifierEgal('désactivation sans jeton CSRF → 403', 403, $r['code']);
    verifier('… le compte est toujours actif', Utilisateur::trouverParId($temporaire->getId())->estActif());

    section('Création d\'un compte avec erreurs de validation');
    $jeton = $chef->jeton('nutritionnistes/creer');
    $r = $chef->requete('POST', 'nutritionnistes/enregistrer', ['csrf_jeton' => $jeton, 'nom' => '<script>alert(1)</script>',
        'prenom' => '', 'email' => 'k.haddad@nutrition.dz', 'mot_de_passe' => 'court', 'confirmation' => 'autre']);
    verifier('formulaire réaffiché (HTTP 200)', $r['code'] === 200);
    verifier('prénom obligatoire signalé', str_contains($r['corps'], 'Le prénom est obligatoire.'));
    verifier('e-mail déjà utilisé signalé', str_contains($r['corps'], 'Cette adresse e-mail est déjà utilisée'));
    verifier('mot de passe trop faible signalé', str_contains($r['corps'], 'au moins 8 caractères, dont une lettre et un chiffre'));
    verifier('valeur saisie réaffichée et échappée (XSS)',
        str_contains($r['corps'], '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($r['corps'], '<script>alert(1)'));
    verifier('mot de passe jamais réaffiché', !str_contains($r['corps'], 'value="court"'));

    section('Désactivation par le chef (RG06)');
    $jeton = $chef->jeton('nutritionnistes/voir&id=' . $temporaire->getId());
    $r = $chef->requete('POST', 'nutritionnistes/desactiver&id=' . $temporaire->getId(), ['csrf_jeton' => $jeton]);
    verifier('désactivation avec jeton → redirection vers la fiche', $r['code'] === 302);
    verifier('compte désactivé en base', !Utilisateur::trouverParId($temporaire->getId())->estActif());
    $desactive = new Navigateur($base);
    $r = $desactive->connecter('temporaire.http@exemple.dz', 'Temporaire1');
    verifier('un compte désactivé ne peut pas se connecter (message générique)',
        $r['code'] === 200 && str_contains($r['corps'], 'E-mail ou mot de passe incorrect.'));
    $jeton = $chef->jeton('nutritionnistes/voir&id=' . $temporaire->getId());
    $chef->requete('POST', 'nutritionnistes/activer&id=' . $temporaire->getId(), ['csrf_jeton' => $jeton]);
    verifier('réactivation : le compte peut de nouveau se connecter',
        redirigeVers($desactive->connecter('temporaire.http@exemple.dz', 'Temporaire1'), 'tableau-de-bord/index'));

    section('Compte désactivé pendant qu\'il est connecté');
    $jeton = $chef->jeton('nutritionnistes/voir&id=' . $temporaire->getId());
    $chef->requete('POST', 'nutritionnistes/desactiver&id=' . $temporaire->getId(), ['csrf_jeton' => $jeton]);
    verifier('sa requête suivante le renvoie à la connexion', redirigeVers($desactive->get('tableau-de-bord/index'), 'auth/connexion'));
    $chefModele->activerCompte($temporaire);

    section('Nutritionniste (sans droits de chef)');
    $karim = new Navigateur($base);
    verifier('connexion de Karim Haddad', redirigeVers($karim->connecter('k.haddad@nutrition.dz', 'Demo@2026'), 'tableau-de-bord/index'));
    $r = $karim->get('tableau-de-bord/index');
    verifier('son tableau de bord : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('pas d\'entrée « Nutritionnistes » dans son menu', !str_contains($r['corps'], 'route=nutritionnistes/liste'));
    verifierEgal('liste des nutritionnistes → 403', 403, $karim->get('nutritionnistes/liste')['code']);
    verifierEgal('fiche d\'un nutritionniste → 403', 403, $karim->get('nutritionnistes/voir&id=' . $temporaire->getId())['code']);
    $jeton = $karim->jeton('compte/index');
    $r = $karim->requete('POST', 'nutritionnistes/desactiver&id=' . $temporaire->getId(), ['csrf_jeton' => $jeton]);
    verifierEgal('désactiver un collègue, même avec un jeton valide → 403', 403, $r['code']);
    verifier('… le collègue est toujours actif', Utilisateur::trouverParId($temporaire->getId())->estActif());
    verifierEgal('espace patient → 403', 403, $karim->get('patient/aujourdhui')['code']);

    section('Mon compte : changement de mot de passe');
    $temp = new Navigateur($base);
    $temp->connecter('temporaire.http@exemple.dz', 'Temporaire1');
    $jeton = $temp->jeton('compte/index');
    $r = $temp->requete('POST', 'compte/mot-de-passe', ['csrf_jeton' => $jeton, 'ancien' => 'Faux12345', 'nouveau' => 'Nouveau123', 'confirmation' => 'Nouveau123']);
    verifier('ancien mot de passe faux signalé', $r['code'] === 200 && str_contains($r['corps'], 'Le mot de passe actuel est incorrect.'));
    $r = $temp->requete('POST', 'compte/mot-de-passe', ['csrf_jeton' => $jeton, 'ancien' => 'Temporaire1', 'nouveau' => 'Nouveau123', 'confirmation' => 'Autre1234']);
    verifier('confirmation différente signalée', str_contains($r['corps'], 'Les deux mots de passe ne sont pas identiques.'));
    $r = $temp->requete('POST', 'compte/mot-de-passe', ['csrf_jeton' => $jeton, 'ancien' => 'Temporaire1', 'nouveau' => 'Nouveau123', 'confirmation' => 'Nouveau123']);
    verifier('changement réussi → redirection', redirigeVers($r, 'compte/index'));
    verifier('connexion avec le nouveau mot de passe', redirigeVers((new Navigateur($base))->connecter('temporaire.http@exemple.dz', 'Nouveau123'), 'tableau-de-bord/index'));

    section('Patient');
    $patient = new Navigateur($base);
    verifier('connexion → redirection vers « Aujourd\'hui »', redirigeVers($patient->connecter('patient.http@exemple.dz', 'Patient123'), 'patient/aujourdhui'));
    $r = $patient->get('patient/aujourdhui');
    verifier('« Aujourd\'hui » : 200 sans erreur PHP', $r['code'] === 200 && sansErreurPhp($r['corps']));
    verifier('état vide affiché', str_contains($r['corps'], 'Votre nutritionniste ne vous a pas encore attribué de programme.'));
    $r = $patient->get('compte/index');
    verifier('« Mon compte » du patient : 200, avec son nutritionniste', $r['code'] === 200 && str_contains($r['corps'], 'Test Temporaire'));
    verifierEgal('tableau de bord de l\'équipe → 403', 403, $patient->get('tableau-de-bord/index')['code']);
    verifierEgal('gestion des nutritionnistes → 403', 403, $patient->get('nutritionnistes/liste')['code']);

    section('Déconnexion');
    verifierEgal('déconnexion en GET → 405', 405, $patient->get('auth/deconnexion')['code']);
    $r = $patient->requete('POST', 'auth/deconnexion');
    verifierEgal('déconnexion sans jeton → 403', 403, $r['code']);
    $jeton = $patient->jeton('patient/aujourdhui');
    verifier('déconnexion avec jeton → page de connexion', redirigeVers($patient->requete('POST', 'auth/deconnexion', ['csrf_jeton' => $jeton]), 'auth/connexion'));
    verifier('message « Vous êtes déconnecté » affiché', str_contains($patient->get('auth/connexion')['corps'], 'Vous êtes déconnecté'));
    verifier('après déconnexion, l\'espace patient est refusé', redirigeVers($patient->get('patient/aujourdhui'), 'auth/connexion'));
} finally {
    supprimerComptesTemporaires($db);
}

section('Nettoyage');
verifierEgal('comptes temporaires supprimés', 0, (int) $db->query(
    "SELECT COUNT(*) FROM utilisateur WHERE email IN ('temporaire.http@exemple.dz', 'patient.http@exemple.dz')")->fetchColumn());

resume();
