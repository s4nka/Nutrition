<?php
/**
 * Gabarit de l'espace patient, pensé d'abord pour le téléphone :
 * barre du haut simple et navigation en bas d'écran (grandes zones tactiles).
 *
 * Variables : $titre, $contenu, $utilisateurConnecte, $scripts (facultatif : JS propres à la page).
 */

use App\Core\Csrf;
use App\Models\Patient;

$moduleActuel = (string) ($_GET['route'] ?? '');
// La fiche d'un repas fait partie de « Mon programme » ; un programme terminé ouvert depuis l'historique, de « Historique ».
if ($moduleActuel === 'patient/repas') {
    $moduleActuel = 'patient/programme';
} elseif ($moduleActuel === 'patient/programme' && isset($_GET['id'])) {
    $moduleActuel = 'patient/historique';
} elseif (in_array($moduleActuel, ['patient/nouvelle-demande', 'patient/envoyer-demande'], true)) {
    $moduleActuel = 'patient/demandes';
}

// RG22 : sans nutritionniste (inscription en ligne en attente ou refusée), le patient n'a ni
// programme ni historique : sa navigation se limite à sa page d'attente, ses demandes et son compte.
$enAttente = $utilisateurConnecte instanceof Patient && $utilisateurConnecte->estEnAttenteAffectation();
if ($enAttente) {
    $navigation = [
        ['patient/bienvenue', 'house-heart', 'Bienvenue'],
        ['patient/demandes', 'envelope', 'Demandes'],
        ['compte/index', 'person-circle', 'Mon compte'],
    ];
} else {
    $navigation = [
        ['patient/aujourdhui', 'sun', "Aujourd'hui"],
        ['patient/programme', 'calendar-week', 'Mon programme'],
        ['patient/historique', 'clock-history', 'Historique'],
        ['patient/demandes', 'envelope', 'Demandes'],
        ['compte/index', 'person-circle', 'Mon compte'],
    ];
}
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
        <a class="marque marque-patient" href="<?= e(url($enAttente ? 'patient/bienvenue' : 'patient/aujourdhui')) ?>">
            <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="32" height="32">
            <span><?= e(APP_NAME) ?></span>
        </a>
        <?php $classeBoutonTheme = 'btn-icone-clair ms-auto'; ?>
        <?php require RACINE . '/app/Views/partials/bouton_theme.php'; ?>
        <form method="post" action="<?= e(url('auth/deconnexion')) ?>" class="m-0">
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
<?php
// Phase 8F : visite guidée, une seule fois, sur « Aujourd'hui » (pas pendant l'attente d'un nutritionniste).
$avecVisite = $moduleActuel === 'patient/aujourdhui' && !$enAttente
    && $utilisateurConnecte instanceof Patient && !$utilisateurConnecte->aVuLeTour();
if ($avecVisite) {
    require RACINE . '/app/Views/partials/visite_guidee.php';
}
?>
<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/animations.js')) ?>"></script>
<?php if ($avecVisite): ?>
    <script src="<?= e(asset('js/visite-guidee.js')) ?>"></script>
<?php endif; ?>
<?php foreach ($scripts ?? [] as $script): ?>
    <script src="<?= e(asset($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
