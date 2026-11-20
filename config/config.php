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

// Surcharges propres à une machine (facultatif, ignoré par git)
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// --- Application ---
defined('APP_NAME') || define('APP_NAME', 'Nutrition');
defined('ENV') || define('ENV', 'dev');                       // 'dev' ou 'prod'
defined('FUSEAU_HORAIRE') || define('FUSEAU_HORAIRE', 'Africa/Algiers');
defined('DUREE_INACTIVITE') || define('DUREE_INACTIVITE', 3600); // 60 minutes, en secondes
defined('ELEMENTS_PAR_PAGE') || define('ELEMENTS_PAR_PAGE', 20);

// --- Base de données (WAMP : MySQL 8.4 sur le port 3306) ---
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
