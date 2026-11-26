<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Petit message positif affiché au patient sur « Aujourd'hui » (phase 8E), un par jour.
 *
 * Liste fixe de messages non médicaux : hydratation, plaisir de manger, régularité, partage.
 * Volontairement, aucun message ne parle de poids, de calories ni de régime (rien de culpabilisant).
 * Le message du jour se déduit de la date : le même toute la journée, un autre le lendemain.
 */
final class Encouragement
{
    public const MESSAGES = [
        'Un verre d\'eau au réveil, c\'est une belle façon de commencer la journée.',
        'Prenez le temps de vous asseoir pour manger : votre repas mérite toute votre attention.',
        'Mâcher lentement aide à savourer chaque bouchée.',
        'Pensez à garder une bouteille d\'eau à portée de main.',
        'Un repas partagé en famille a toujours meilleur goût.',
        'Chaque repas renseigné aide votre nutritionniste à vous accompagner au plus juste.',
        'La régularité compte plus que la perfection : continuez à votre rythme.',
        'Un plat coloré dans l\'assiette, c\'est aussi un plaisir pour les yeux.',
        'Les épices et les herbes fraîches donnent du goût à tous vos plats.',
        'Un thé à la menthe après le repas : un moment de calme bien mérité.',
        'Écoutez votre faim et votre satiété : votre corps sait vous parler.',
        'Préparer un repas, c\'est déjà prendre soin de soi.',
        'Une petite marche après le repas, c\'est agréable et ça fait du bien.',
        'Les fruits de saison sont souvent les plus savoureux.',
        'Un repas oublié ? Ce n\'est pas grave : le suivant est une nouvelle occasion.',
        'Pensez à boire un peu plus quand il fait chaud.',
        'Cuisiner avec ceux que vous aimez rend le repas encore plus agréable.',
        'Un petit-déjeuner tranquille aide à bien démarrer la journée.',
        'Notez vos questions au fil de la semaine pour en parler à votre nutritionniste.',
        'Bravo pour votre suivi : chaque jour compte.',
    ];

    /**
     * Message du jour pour une date « AAAA-MM-JJ » : on fait tourner la liste,
     * un message par jour (numéro du jour depuis le 1er janvier 1970, modulo le nombre de messages).
     */
    public static function duJour(string $date): string
    {
        $jour = new \DateTimeImmutable($date . ' 00:00:00', new \DateTimeZone('UTC'));
        $numeroJour = intdiv($jour->getTimestamp(), 86400);
        return self::MESSAGES[$numeroJour % count(self::MESSAGES)];
    }
}
