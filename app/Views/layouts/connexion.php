<?php
/**
 * Gabarit de la page de connexion (et des erreurs vues sans être connecté) :
 * une carte centrée avec le nom de l'application et son slogan.
 *
 * Variables : $titre, $contenu.
 */
?>
<!doctype html>
<html lang="fr">
<head>
    <?php require RACINE . '/app/Views/partials/head.php'; ?>
</head>
<body class="page-connexion">
<div class="connexion-fond" aria-hidden="true"><span class="tache tache-1"></span><span class="tache tache-2"></span><span class="tache tache-3"></span></div>
<div class="connexion-theme"><?php require RACINE . '/app/Views/partials/bouton_theme.php'; ?></div>
<main id="contenu" class="connexion-conteneur">
    <div class="carte-connexion">
        <div class="text-center mb-4">
            <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="64" height="64" class="mb-2">
            <h1 class="h3 mb-1 nom-application"><?= e(APP_NAME) ?></h1>
            <p class="text-body-secondary mb-0">Votre suivi nutritionnel, plat par plat</p>
        </div>
        <?php require RACINE . '/app/Views/partials/flash.php'; ?>
        <?= $contenu ?>
    </div>
</main>
<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/animations.js')) ?>"></script>
</body>
</html>
