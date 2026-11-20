<?php

declare(strict_types=1);

namespace App\Core;

use App\Controllers\AuthController;
use App\Controllers\CompteController;
use App\Controllers\EspacePatientController;
use App\Controllers\ErreurController;
use App\Controllers\NutritionnisteController;
use App\Controllers\TableauDeBordController;

/**
 * Routeur : associe chaque route (?route=module/action) à une méthode
 * de contrôleur et vérifie le rôle de l'utilisateur avant de l'appeler.
 *
 * Toutes les routes sont écrites explicitement dans ROUTES : on voit d'un
 * coup d'œil ce que l'application expose et qui y a droit.
 */
final class Router
{
    private const CHEF = 'chef';
    private const NUTRITIONNISTE = 'nutritionniste';
    private const PATIENT = 'patient';

    /** Valeur de la 3e colonne pour une route accessible sans être connecté. */
    private const PUBLIQUE = null;

    /**
     * route => [classe du contrôleur, méthode, rôles autorisés (null = publique)]
     */
    private const ROUTES = [
        // Authentification
        'auth/connexion' => [AuthController::class, 'connexion', self::PUBLIQUE],
        'auth/deconnexion' => [AuthController::class, 'deconnexion', [self::CHEF, self::NUTRITIONNISTE, self::PATIENT]],

        // Mon compte (tous les rôles)
        'compte/index' => [CompteController::class, 'index', [self::CHEF, self::NUTRITIONNISTE, self::PATIENT]],
        'compte/mot-de-passe' => [CompteController::class, 'motDePasse', [self::CHEF, self::NUTRITIONNISTE, self::PATIENT]],

        // Tableau de bord de l'équipe
        'tableau-de-bord/index' => [TableauDeBordController::class, 'index', [self::CHEF, self::NUTRITIONNISTE]],

        // Gestion des nutritionnistes (chef uniquement)
        'nutritionnistes/liste' => [NutritionnisteController::class, 'liste', [self::CHEF]],
        'nutritionnistes/voir' => [NutritionnisteController::class, 'voir', [self::CHEF]],
        'nutritionnistes/creer' => [NutritionnisteController::class, 'creer', [self::CHEF]],
        'nutritionnistes/enregistrer' => [NutritionnisteController::class, 'enregistrer', [self::CHEF]],
        'nutritionnistes/modifier' => [NutritionnisteController::class, 'modifier', [self::CHEF]],
        'nutritionnistes/mettre-a-jour' => [NutritionnisteController::class, 'mettreAJour', [self::CHEF]],
        'nutritionnistes/activer' => [NutritionnisteController::class, 'activer', [self::CHEF]],
        'nutritionnistes/desactiver' => [NutritionnisteController::class, 'desactiver', [self::CHEF]],

        // Espace patient
        'patient/aujourdhui' => [EspacePatientController::class, 'aujourdhui', [self::PATIENT]],
    ];

    /**
     * Traite la requête : trouve la route, contrôle l'accès, appelle l'action.
     */
    public static function dispatch(string $route): void
    {
        $route = trim($route, '/');

        // Session expirée par inactivité : retour à la connexion avec un message.
        if (!Auth::verifierInactivite()) {
            Flash::info('Votre session a expiré après une période d\'inactivité. Veuillez vous reconnecter.');
            self::rediriger('auth/connexion');
        }

        // Adresse de base (sans route) : page d'accueil selon le rôle.
        if ($route === '') {
            self::rediriger(Auth::routeAccueil());
        }

        if (!isset(self::ROUTES[$route])) {
            (new ErreurController())->afficherErreur(404);
        }

        [$classe, $methode, $roles] = self::ROUTES[$route];

        if ($roles !== self::PUBLIQUE) {
            if (!Auth::estConnecte()) {
                Flash::info('Veuillez vous connecter pour accéder à cette page.');
                self::rediriger('auth/connexion');
            }
            if (!Auth::aRole($roles)) {
                (new ErreurController())->afficherErreur(403);
            }
        }

        (new $classe())->$methode();
    }

    /** Indique si une route existe (utile pour n'afficher que les liens valides). */
    public static function existe(string $route): bool
    {
        return isset(self::ROUTES[$route]);
    }

    private static function rediriger(string $route): void
    {
        header('Location: ' . url($route));
        exit;
    }
}
