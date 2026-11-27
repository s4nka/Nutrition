<?php
/**
 * En-tête HTML commun aux gabarits.
 * Variables : $titre (titre de la page), $description (facultative : pages publiques, pour les moteurs de recherche).
 */
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(isset($titre) ? $titre . ' — ' . APP_NAME : APP_NAME) ?></title>
<?php if (isset($description)): ?>
    <meta name="description" content="<?= e($description) ?>">
<?php endif; ?>
<meta name="color-scheme" content="light dark">
<link rel="icon" href="<?= e(asset('img/logo.svg')) ?>" type="image/svg+xml">
<?php // Phase 8E : thème posé avant l'affichage (pas de flash blanc en mode sombre). ?>
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<?php // Même adresse exacte que dans app.css (sans ?v=…), sinon la police serait téléchargée deux fois. ?>
<link rel="preload" href="<?= e(BASE_URL . 'assets/vendor/fonts/nunito/nunito-latin-wght-normal.woff2') ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
