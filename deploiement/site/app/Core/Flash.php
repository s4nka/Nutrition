<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Messages « flash » : un message est enregistré en session avant une
 * redirection, puis affiché une seule fois sur la page suivante.
 */
final class Flash
{
    private const CLE = 'flash';

    /** Types possibles et classe d'alerte Bootstrap correspondante. */
    public const TYPES = [
        'succes' => 'success',
        'erreur' => 'danger',
        'avertissement' => 'warning',
        'info' => 'info',
    ];

    public static function succes(string $message): void
    {
        self::ajouter('succes', $message);
    }

    public static function erreur(string $message): void
    {
        self::ajouter('erreur', $message);
    }

    public static function avertissement(string $message): void
    {
        self::ajouter('avertissement', $message);
    }

    public static function info(string $message): void
    {
        self::ajouter('info', $message);
    }

    /** Enregistre un message d'un type donné (succes, erreur, avertissement, info). */
    public static function ajouter(string $type, string $message): void
    {
        if (!isset(self::TYPES[$type])) {
            $type = 'info';
        }
        $_SESSION[self::CLE][] = ['type' => $type, 'message' => $message];
    }

    /**
     * Renvoie les messages en attente et les efface (affichage unique).
     * @return array<int, array{type: string, message: string}>
     */
    public static function recuperer(): array
    {
        $messages = $_SESSION[self::CLE] ?? [];
        unset($_SESSION[self::CLE]);
        return $messages;
    }
}
