<?php

/**
 * Fonctions d'aide globales, utilisées surtout dans les vues.
 * (Ce ne sont pas des classes : on les appelle simplement e(), url(), asset().)
 */

declare(strict_types=1);

/**
 * Échappe une valeur pour l'afficher sans risque dans le HTML (protection XSS).
 * À utiliser pour CHAQUE variable affichée dans une vue.
 */
function e(?string $valeur): string
{
    return htmlspecialchars($valeur ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Construit l'URL d'une route de l'application.
 * Exemple : url('nutritionnistes/voir', ['id' => 3])
 *   → /nutrition/index.php?route=nutritionnistes/voir&id=3
 * Le résultat doit lui aussi passer par e() dans les vues.
 */
function url(string $route = '', array $parametres = []): string
{
    $adresse = BASE_URL . 'index.php';
    if ($route !== '') {
        $adresse .= '?route=' . $route;
    }
    if ($parametres !== []) {
        $adresse .= ($route !== '' ? '&' : '?') . http_build_query($parametres);
    }
    return $adresse;
}

/**
 * URL d'un fichier statique du dossier assets/ (CSS, JS, images, bibliothèques).
 */
function asset(string $chemin): string
{
    return BASE_URL . 'assets/' . ltrim($chemin, '/');
}
