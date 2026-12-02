<?php

/**
 * Point d'entrée unique de l'application Nutrition (contrôleur frontal).
 *
 * Toutes les pages passent par ce fichier : index.php?route=module/action.
 * Il démarre l'application, ouvre la session et confie la requête au routeur.
 */

declare(strict_types=1);

require __DIR__ . '/app/demarrage.php';

use App\Core\Auth;
use App\Core\Router;

// En-têtes de sécurité de base
header('X-Frame-Options: DENY');                  // interdit l'affichage dans une iframe (clickjacking)
header('X-Content-Type-Options: nosniff');        // le navigateur respecte le type annoncé
header('Referrer-Policy: same-origin');           // l'URL n'est pas transmise aux autres sites

Auth::demarrerSession();

$route = $_GET['route'] ?? '';
Router::dispatch(is_string($route) ? $route : '');
