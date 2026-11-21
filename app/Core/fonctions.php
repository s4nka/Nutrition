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
 * Classe CSS d'un champ de formulaire : ajoute « is-invalid » (Bootstrap) s'il a une erreur.
 * Exemple : class="<?= classeChamp($erreurs, 'nom') ?>"
 */
function classeChamp(array $erreurs, string $champ, string $base = 'form-control'): string
{
    return $base . (isset($erreurs[$champ]) ? ' is-invalid' : '');
}

/** Message d'erreur affiché sous un champ (HTML déjà échappé), ou chaîne vide. */
function erreurChamp(array $erreurs, string $champ): string
{
    if (!isset($erreurs[$champ])) {
        return '';
    }
    return '<div class="invalid-feedback" id="erreur-' . e($champ) . '">' . e($erreurs[$champ]) . '</div>';
}

/** Attribut d'accessibilité qui relie un champ à son message d'erreur. */
function decritErreur(array $erreurs, string $champ): string
{
    return isset($erreurs[$champ]) ? 'aria-describedby="erreur-' . e($champ) . '"' : '';
}

/**
 * URL d'un fichier statique du dossier assets/ (CSS, JS, images, bibliothèques).
 * On ajoute « ?v=date de modification » : quand le fichier change, l'adresse change,
 * et le navigateur recharge la nouvelle version au lieu de garder l'ancienne en cache.
 */
function asset(string $chemin): string
{
    $chemin = ltrim($chemin, '/');
    $fichier = RACINE . '/assets/' . $chemin;
    $version = is_file($fichier) ? '?v=' . filemtime($fichier) : '';
    return BASE_URL . 'assets/' . $chemin . $version;
}
