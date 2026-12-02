<?php

/**
 * Réglages propres au serveur InfinityFree (MODÈLE).
 *
 * 1. Copiez ce fichier sous le nom « config.local.php » dans le dossier config/ du serveur
 *    (htdocs/config/config.local.php).
 * 2. Remplacez les valeurs ci-dessous par celles de la page « MySQL Databases » de votre compte.
 *
 * config/config.php charge ce fichier en premier : les constantes définies ici
 * remplacent donc les valeurs par défaut (celles de WAMP).
 * Ne mettez jamais le fichier rempli sur GitHub : il contient un mot de passe.
 */

declare(strict_types=1);

// 'prod' : les erreurs sont écrites dans logs/ et le visiteur voit une page d'erreur en français.
define('ENV', 'prod');

// --- Base de données ---
define('DB_HOST', 'sqlXXX.infinityfree.com');       // « MySQL Hostname » (jamais localhost)
define('DB_PORT', 3306);
define('DB_NAME', 'if0_XXXXXXXX_nutrition');        // nom complet de la base, avec le préfixe
define('DB_USER', 'if0_XXXXXXXX');                  // « MySQL Username »
define('DB_PASS', 'VOTRE_MOT_DE_PASSE');            // mot de passe du compte d'hébergement
