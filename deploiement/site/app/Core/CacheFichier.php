<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Petit cache de données dans des fichiers JSON (phase 8F), pour les pages publiques :
 * évite de recalculer les apports des 35 recettes à chaque visite de la page d'accueil.
 *
 * Les fichiers sont dans cache/ (protégé par .htaccess, ignoré par git). Si le dossier n'est pas
 * accessible en écriture, rien n'est mis en cache et le calcul est simplement refait.
 */
final class CacheFichier
{
    private const DOSSIER = RACINE . '/cache';

    /**
     * Renvoie la valeur en cache si elle a moins de $dureeSecondes, sinon la calcule avec $calculer,
     * l'enregistre et la renvoie.
     *
     * @param callable(): array $calculer
     */
    public static function obtenir(string $cle, int $dureeSecondes, callable $calculer): array
    {
        $fichier = self::chemin($cle);
        if (is_file($fichier) && filemtime($fichier) > time() - $dureeSecondes) {
            $donnees = json_decode((string) file_get_contents($fichier), true);
            if (is_array($donnees)) {
                return $donnees;
            }
        }
        $donnees = $calculer();
        if (is_dir(self::DOSSIER) || @mkdir(self::DOSSIER, 0775, true)) {
            // Écriture dans un fichier temporaire puis renommage : un lecteur ne voit jamais un fichier à moitié écrit.
            $temporaire = $fichier . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($temporaire, json_encode($donnees, JSON_UNESCAPED_UNICODE)) !== false) {
                @rename($temporaire, $fichier);
            }
        }
        return $donnees;
    }

    /** Supprime une entrée (tests, ou après une modification qu'on veut voir tout de suite). */
    public static function oublier(string $cle): void
    {
        $fichier = self::chemin($cle);
        if (is_file($fichier)) {
            @unlink($fichier);
        }
    }

    private static function chemin(string $cle): string
    {
        // La clé est choisie par le code (jamais par l'utilisateur) ; on la limite quand même à [a-z0-9-].
        return self::DOSSIER . '/' . preg_replace('/[^a-z0-9-]/', '', strtolower($cle)) . '.json';
    }
}
