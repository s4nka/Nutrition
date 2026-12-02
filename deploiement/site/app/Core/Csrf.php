<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Protection contre les attaques CSRF (requêtes forgées depuis un autre site).
 *
 * Un jeton aléatoire est gardé en session. Chaque formulaire POST le renvoie
 * dans un champ caché, et chaque appel fetch() dans l'en-tête X-CSRF-Token.
 * Un autre site ne connaît pas ce jeton : sa requête est refusée.
 */
final class Csrf
{
    private const CLE = 'csrf_jeton';
    public const NOM_CHAMP = 'csrf_jeton';

    /** Renvoie le jeton de la session (créé au premier appel). */
    public static function jeton(): string
    {
        if (empty($_SESSION[self::CLE])) {
            $_SESSION[self::CLE] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::CLE];
    }

    /** Champ caché à placer dans chaque formulaire POST. */
    public static function champ(): string
    {
        return '<input type="hidden" name="' . self::NOM_CHAMP . '" value="' . e(self::jeton()) . '">';
    }

    /**
     * Vérifie le jeton reçu (champ de formulaire ou en-tête X-CSRF-Token).
     * hash_equals() compare en temps constant.
     */
    public static function verifier(): bool
    {
        $recu = $_POST[self::NOM_CHAMP] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $attendu = $_SESSION[self::CLE] ?? '';
        return is_string($recu) && $attendu !== '' && hash_equals($attendu, $recu);
    }

    /** Crée un nouveau jeton (après la connexion, par exemple). */
    public static function renouveler(): void
    {
        unset($_SESSION[self::CLE]);
    }
}
