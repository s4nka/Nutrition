<?php

/**
 * Configuration de l'application Nutrition.
 *
 * Chaque constante n'est définie que si elle ne l'est pas déjà :
 * un fichier config.local.php (non versionné) ou un script en ligne
 * de commande (installateur, tests) peut ainsi en fixer une autre valeur
 * avant le chargement de ce fichier.
 */

declare(strict_types=1);

// Surcharges propres à une machine (facultatif, ignoré par git) : ENV, DB_HOST, DB_NAME, DB_USER,
// DB_PASS… Modèle pour l'hébergement en ligne : deploiement/config.local.exemple.php
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// --- Application ---
defined('APP_NAME') || define('APP_NAME', 'Nutrition');
defined('ENV') || define('ENV', 'dev');                       // 'dev' ou 'prod'
defined('FUSEAU_HORAIRE') || define('FUSEAU_HORAIRE', 'Africa/Algiers');
defined('DUREE_INACTIVITE') || define('DUREE_INACTIVITE', 3600); // 60 minutes, en secondes
defined('ELEMENTS_PAR_PAGE') || define('ELEMENTS_PAR_PAGE', 20);

// --- Coordonnées de la clinique (page d'accueil, inscription, page d'attente) ---
// Valeurs FICTIVES pour la démonstration : à remplacer par celles de la clinique réelle.
defined('CLINIQUE_ADRESSE') || define('CLINIQUE_ADRESSE', '24, boulevard des Oliviers, Ben Aknoun, 16030 Alger');
defined('CLINIQUE_TELEPHONE') || define('CLINIQUE_TELEPHONE', '023 45 67 89');
defined('CLINIQUE_EMAIL') || define('CLINIQUE_EMAIL', 'contact@nutrition.dz');
// Jours => horaires (le week-end algérien est le vendredi et le samedi).
defined('CLINIQUE_HORAIRES') || define('CLINIQUE_HORAIRES', [
    'Dimanche au jeudi' => '8 h 30 – 17 h 00',
    'Samedi' => '9 h 00 – 13 h 00',
    'Vendredi' => 'Fermé',
]);

// --- Base de données (valeurs par défaut : MySQL 8.4 de WAMP, port 3306) ---
defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', 3306);
defined('DB_NAME') || define('DB_NAME', 'nutrition');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');

// --- URL de base, calculée à partir du script appelé ---
// Exemple : /nutrition/index.php → /nutrition/ . L'application fonctionne
// ainsi quel que soit le nom du dossier dans www.
if (!defined('BASE_URL')) {
    if (PHP_SAPI === 'cli') {
        define('BASE_URL', '/');
    } else {
        $dossier = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
        define('BASE_URL', rtrim($dossier, '/') . '/');
    }
}
