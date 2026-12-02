<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Patient;
use App\Models\Utilisateur;

/**
 * Gestion de la session et de l'utilisateur connecté.
 *
 * - session protégée : cookie HttpOnly et SameSite=Lax, identifiant
 *   régénéré à la connexion (contre la fixation de session) ;
 * - déconnexion automatique après DUREE_INACTIVITE secondes sans activité ;
 * - un compte désactivé pendant qu'il est connecté est déconnecté
 *   à sa requête suivante.
 */
final class Auth
{
    /** Utilisateur connecté, chargé une seule fois par requête. */
    private static ?Utilisateur $utilisateur = null;

    /** Démarre la session avec des cookies sécurisés. */
    public static function demarrerSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');   // refuse un identifiant de session inventé
        ini_set('session.use_only_cookies', '1');  // jamais d'identifiant dans l'URL
        // La session doit survivre au moins aussi longtemps que le délai d'inactivité
        // (par défaut PHP peut effacer une session après 24 minutes).
        ini_set('session.gc_maxlifetime', (string) (DUREE_INACTIVITE + 600));

        session_name('NUTRITION_SESSION');
        session_set_cookie_params([
            'lifetime' => 0,                       // cookie supprimé à la fermeture du navigateur
            'path' => BASE_URL,
            'httponly' => true,                    // inaccessible au JavaScript
            'samesite' => 'Lax',                   // non envoyé par les requêtes POST d'autres sites
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_start();
    }

    /**
     * Applique le délai d'inactivité. Renvoie false si la session vient d'expirer.
     * À appeler au début de chaque requête.
     */
    public static function verifierInactivite(): bool
    {
        if (!isset($_SESSION['utilisateur_id'])) {
            return true;
        }
        $derniere = (int) ($_SESSION['derniere_activite'] ?? 0);
        if (time() - $derniere > DUREE_INACTIVITE) {
            self::deconnecter();
            return false;
        }
        $_SESSION['derniere_activite'] = time();
        return true;
    }

    /** Ouvre la session d'un utilisateur dont l'identité vient d'être vérifiée. */
    public static function connecter(Utilisateur $utilisateur): void
    {
        // Nouvel identifiant de session : l'ancien (peut-être connu d'un attaquant) devient inutile.
        session_regenerate_id(true);
        Csrf::renouveler();
        $_SESSION['utilisateur_id'] = $utilisateur->getId();
        $_SESSION['role'] = $utilisateur->getRole();
        $_SESSION['derniere_activite'] = time();
        self::$utilisateur = $utilisateur;
    }

    /**
     * Ferme la session : toutes ses données sont effacées et l'ancien
     * identifiant est supprimé. Une session vide et neuve reste ouverte
     * pour pouvoir afficher un message (« Vous êtes déconnecté »).
     */
    public static function deconnecter(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        self::$utilisateur = null;
    }

    public static function estConnecte(): bool
    {
        return self::utilisateur() !== null;
    }

    /**
     * Renvoie l'utilisateur connecté, ou null.
     * Si son compte a été désactivé entre-temps, il est déconnecté.
     */
    public static function utilisateur(): ?Utilisateur
    {
        if (self::$utilisateur === null && isset($_SESSION['utilisateur_id'])) {
            $utilisateur = Utilisateur::trouverParId((int) $_SESSION['utilisateur_id']);
            if ($utilisateur === null || !$utilisateur->estActif()) {
                self::deconnecter();
                return null;
            }
            self::$utilisateur = $utilisateur;
        }
        return self::$utilisateur;
    }

    /** Rôle de l'utilisateur connecté ('chef', 'nutritionniste', 'patient'), ou null. */
    public static function role(): ?string
    {
        $utilisateur = self::utilisateur();
        return $utilisateur === null ? null : $utilisateur->getRole();
    }

    /** L'utilisateur connecté a-t-il l'un de ces rôles ? */
    public static function aRole(array $roles): bool
    {
        return in_array(self::role(), $roles, true);
    }

    /**
     * Route de la page d'accueil selon le rôle :
     * - visiteur (non connecté) : la page d'accueil publique de la clinique ;
     * - patient sans nutritionniste (inscription en ligne en attente ou refusée, RG22) : sa page d'attente ;
     * - autre patient : « Aujourd'hui » ; équipe : le tableau de bord.
     */
    public static function routeAccueil(): string
    {
        $utilisateur = self::utilisateur();
        if ($utilisateur instanceof Patient && $utilisateur->estEnAttenteAffectation()) {
            return 'patient/bienvenue';
        }
        return match (self::role()) {
            Utilisateur::ROLE_PATIENT => 'patient/aujourdhui',
            Utilisateur::ROLE_CHEF, Utilisateur::ROLE_NUTRITIONNISTE => 'tableau-de-bord/index',
            default => 'accueil/index',
        };
    }
}
