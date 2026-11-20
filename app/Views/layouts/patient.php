<?php
/**
 * Gabarit de l'espace patient, pensé d'abord pour le téléphone :
 * barre du haut simple et navigation en bas d'écran (grandes zones tactiles).
 *
 * Variables : $titre, $contenu, $utilisateurConnecte.
 */

use App\Core\Csrf;

$moduleActuel = (string) ($_GET['route'] ?? '');

// Seules les pages déjà réalisées apparaissent (Mon programme et Historique arrivent en phase 6).
$navigation = [
    ['patient/aujourdhui', 'sun', "Aujourd'hui"],
    ['compte/index', 'person-circle', 'Mon compte'],
];
?>
<!doctype html>
<html lang="fr">
<head>
    <?php require RACINE . '/app/Views/partials/head.php'; ?>
</head>
<body class="espace-patient">
<a class="visually-hidden-focusable lien-evitement" href="#contenu">Aller au contenu</a>

<header class="barre-patient">
    <div class="container-patient d-flex align-items-center">
        <a class="marque marque-patient" href="<?= e(url('patient/aujourdhui')) ?>">
            <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="32" height="32">
            <span><?= e(APP_NAME) ?></span>
        </a>
        <form method="post" action="<?= e(url('auth/deconnexion')) ?>" class="ms-auto m-0">
            <?= Csrf::champ() ?>
            <button type="submit" class="btn btn-icone btn-icone-clair" aria-label="Déconnexion" title="Déconnexion">
                <i class="bi bi-box-arrow-right fs-5" aria-hidden="true"></i>
            </button>
        </form>
    </div>
</header>

<main id="contenu" class="container-patient contenu-patient">
    <?php require RACINE . '/app/Views/partials/flash.php'; ?>
    <?= $contenu ?>
</main>

<nav class="navigation-patient" aria-label="Navigation de l'espace patient">
    <?php foreach ($navigation as [$route, $icone, $libelle]): ?>
        <a href="<?= e(url($route)) ?>" class="<?= $route === $moduleActuel ? 'active' : '' ?>"
            <?= $route === $moduleActuel ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-<?= e($icone) ?>" aria-hidden="true"></i>
            <span><?= e($libelle) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php require RACINE . '/app/Views/partials/modal_confirmation.php'; ?>
<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
