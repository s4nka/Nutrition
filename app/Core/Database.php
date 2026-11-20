<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Connexion unique à la base de données (patron « singleton »).
 *
 * Toute l'application partage le même objet PDO : on ne se connecte
 * qu'une fois par requête, et les transactions ouvertes par un modèle
 * sont visibles par les autres modèles.
 */
final class Database
{
    /** L'unique connexion, créée au premier appel de getConnexion(). */
    private static ?PDO $connexion = null;

    /** Constructeur privé : on n'instancie jamais cette classe. */
    private function __construct()
    {
    }

    /**
     * Renvoie la connexion PDO, en la créant si nécessaire.
     */
    public static function getConnexion(): PDO
    {
        if (self::$connexion === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT
                . ';dbname=' . DB_NAME . ';charset=utf8mb4';

            self::$connexion = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,       // une erreur SQL lève une exception
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,  // lignes sous forme de tableaux associatifs
                PDO::ATTR_EMULATE_PREPARES => false,               // vraies requêtes préparées côté MySQL
            ]);

            // Le serveur WAMP n'est pas en mode strict : on l'active pour cette
            // connexion, afin qu'une valeur invalide provoque une erreur au lieu
            // d'être tronquée en silence.
            self::$connexion->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,"
                . "NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

            // Même fuseau horaire que PHP (Algérie, UTC+1 toute l'année) :
            // CURDATE() et NOW() donnent ainsi la même date que date() en PHP.
            self::$connexion->exec("SET time_zone = '+01:00'");
        }
        return self::$connexion;
    }
}
