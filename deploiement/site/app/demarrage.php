<?php

/**
 * Démarrage commun à toutes les entrées de l'application :
 * le site (index.php), l'installateur et les scripts de test.
 *
 * Il charge la configuration, enregistre l'autoload des classes,
 * charge les fonctions d'aide et règle la gestion des erreurs.
 * Il ne démarre pas la session : seul index.php en a besoin.
 */

declare(strict_types=1);

define('RACINE', dirname(__DIR__));

require RACINE . '/config/config.php';

date_default_timezone_set(FUSEAU_HORAIRE);
mb_internal_encoding('UTF-8');

/*
 * Autoload : le namespace App\ correspond au dossier app/.
 * Exemple : App\Models\Nutritionniste → app/Models/Nutritionniste.php
 */
spl_autoload_register(function (string $classe): void {
    $prefixe = 'App\\';
    if (strncmp($classe, $prefixe, strlen($prefixe)) !== 0) {
        return; // classe qui n'appartient pas à l'application
    }
    $relatif = substr($classe, strlen($prefixe));
    $fichier = RACINE . '/app/' . str_replace('\\', '/', $relatif) . '.php';
    if (is_file($fichier)) {
        require $fichier;
    }
});

require RACINE . '/app/Core/fonctions.php';

/*
 * Erreurs : en développement elles sont affichées ; en production elles
 * sont seulement écrites dans logs/php-erreurs.log et l'utilisateur voit
 * une page d'erreur en français.
 */
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', RACINE . '/logs/php-erreurs.log');
ini_set('display_errors', ENV === 'dev' ? '1' : '0');

// Les avertissements PHP deviennent des exceptions : aucune erreur
// ne passe inaperçue (et aucun « Warning » ne s'affiche au milieu d'une page).
set_error_handler(function (int $niveau, string $message, string $fichier, int $ligne): bool {
    if (!(error_reporting() & $niveau)) {
        return false;
    }
    throw new ErrorException($message, 0, $niveau, $fichier, $ligne);
});

set_exception_handler(function (Throwable $e): void {
    error_log(get_class($e) . ' : ' . $e->getMessage() . ' dans ' . $e->getFile() . ':' . $e->getLine());

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Erreur : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ")\n");
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(500);
    }
    // Vide les tampons de sortie : on n'affiche pas une page à moitié construite.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    require RACINE . '/app/Views/erreurs/500.php';
});
