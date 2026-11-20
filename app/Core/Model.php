<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

/**
 * Modèle de base : accès partagé à la base de données.
 *
 * Les classes métier (Utilisateur, Aliment, Recette…) en héritent et
 * utilisent ces petites méthodes au lieu de répéter prepare/execute.
 * Toutes les requêtes sont préparées : les valeurs ne sont jamais
 * concaténées dans le SQL (protection contre l'injection SQL).
 */
abstract class Model
{
    /** Connexion PDO partagée. */
    protected static function db(): PDO
    {
        return Database::getConnexion();
    }

    /**
     * Exécute une requête préparée avec ses paramètres.
     * Les entiers sont liés en tant qu'entiers (nécessaire pour LIMIT / OFFSET).
     */
    protected static function executer(string $sql, array $parametres = []): PDOStatement
    {
        $requete = self::db()->prepare($sql);
        foreach ($parametres as $nom => $valeur) {
            $cle = is_int($nom) ? $nom + 1 : ':' . ltrim((string) $nom, ':');
            if (is_int($valeur) || is_bool($valeur)) {
                $requete->bindValue($cle, (int) $valeur, PDO::PARAM_INT);
            } elseif ($valeur === null) {
                $requete->bindValue($cle, null, PDO::PARAM_NULL);
            } else {
                $requete->bindValue($cle, (string) $valeur, PDO::PARAM_STR);
            }
        }
        $requete->execute();
        return $requete;
    }

    /** Renvoie la première ligne du résultat, ou null s'il n'y en a pas. */
    protected static function lireUne(string $sql, array $parametres = []): ?array
    {
        $ligne = self::executer($sql, $parametres)->fetch();
        return $ligne === false ? null : $ligne;
    }

    /** Renvoie toutes les lignes du résultat. */
    protected static function lireTout(string $sql, array $parametres = []): array
    {
        return self::executer($sql, $parametres)->fetchAll();
    }

    /** Renvoie la valeur de la première colonne de la première ligne (ex. un COUNT). */
    protected static function lireValeur(string $sql, array $parametres = []): mixed
    {
        $valeur = self::executer($sql, $parametres)->fetchColumn();
        return $valeur === false ? null : $valeur;
    }

    /**
     * Exécute plusieurs écritures dans une transaction : tout est enregistré, ou rien.
     *
     * Si une transaction est déjà ouverte (par l'installateur, l'import ou un test),
     * les opérations s'y joignent au lieu d'en ouvrir une seconde (MySQL ne gère pas
     * les transactions imbriquées) : c'est alors l'appelant qui valide ou annule.
     *
     * @param callable $operations fonction qui fait les écritures ; sa valeur de retour est renvoyée
     */
    protected static function enTransaction(callable $operations): mixed
    {
        $db = self::db();
        $transactionPropre = !$db->inTransaction();
        if ($transactionPropre) {
            $db->beginTransaction();
        }
        try {
            $resultat = $operations();
            if ($transactionPropre) {
                $db->commit();
            }
            return $resultat;
        } catch (\Throwable $e) {
            if ($transactionPropre) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Prépare un texte de recherche pour LIKE : les caractères spéciaux
     * % et _ saisis par l'utilisateur sont pris au pied de la lettre.
     */
    protected static function motifRecherche(string $texte): string
    {
        return '%' . addcslashes(trim($texte), '%_\\') . '%';
    }
}
