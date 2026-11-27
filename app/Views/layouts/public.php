<?php
/**
 * Gabarit des pages publiques (phase 8B) : page d'accueil de la clinique et inscription en ligne.
 * Mobile d'abord : barre du haut avec le logo, le nom de la clinique et les boutons
 * « Se connecter » / « S'inscrire » ; pied de page avec les coordonnées.
 * Aucune ressource externe : logo SVG, Bootstrap Icons et formes CSS seulement.
 *
 * Variables : $titre, $description (meta), $contenu.
 */

$routeActuelle = (string) ($_GET['route'] ?? '');
$surAccueil = $routeActuelle === '' || $routeActuelle === 'accueil/index';
// Sur l'accueil, les liens du menu sont des ancres ; ailleurs, ils ramènent à la section de l'accueil.
$ancre = fn (string $id): string => ($surAccueil ? '' : url('accueil/index')) . '#' . $id;
?>
<!doctype html>
<html lang="fr">
<head>
    <?php require RACINE . '/app/Views/partials/head.php'; ?>
</head>
<body class="page-publique">
<a class="visually-hidden-focusable lien-evitement" href="#contenu">Aller au contenu</a>

<header class="barre-publique" data-barre-retractable>
    <div class="container d-flex align-items-center gap-2">
        <a class="marque marque-publique" href="<?= e(url('accueil/index')) ?>">
            <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="36" height="36">
            <span><?= e(APP_NAME) ?></span>
        </a>
        <nav class="menu-public d-none d-xl-flex" aria-label="Sections de la page d'accueil">
            <a href="<?= e($ancre('calcul')) ?>">Le calcul</a>
            <a href="<?= e($ancre('fonctionnalites')) ?>">Fonctionnalités</a>
            <a href="<?= e($ancre('equipe')) ?>">Équipe</a>
            <a href="<?= e($ancre('questions')) ?>">Questions</a>
            <a href="<?= e($ancre('contact')) ?>">Contact</a>
        </nav>
        <div class="ms-auto d-flex align-items-center gap-2">
            <?php require RACINE . '/app/Views/partials/bouton_theme.php'; ?>
            <a href="<?= e(url('auth/connexion')) ?>" class="btn btn-outline-primary btn-sm-mobile">
                <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Se connecter
            </a>
            <a href="<?= e(url('inscription/formulaire')) ?>" class="btn btn-accent btn-sm-mobile">
                <i class="bi bi-person-plus me-1" aria-hidden="true"></i>S'inscrire
            </a>
        </div>
    </div>
</header>

<main id="contenu">
    <?php if (!$surAccueil): ?>
        <div class="container pt-3">
            <?php require RACINE . '/app/Views/partials/flash.php'; ?>
        </div>
    <?php endif; ?>
    <?= $contenu ?>
</main>

<footer class="pied-public">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-5">
                <p class="marque marque-pied mb-2">
                    <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="32" height="32">
                    <span><?= e(APP_NAME) ?></span>
                </p>
                <p class="mb-0 small">Clinique de nutrition : consultations, programmes alimentaires personnalisés et suivi de vos repas en ligne.</p>
            </div>
            <div class="col-sm-6 col-md-4">
                <h2 class="h6 text-uppercase">Nous trouver</h2>
                <p class="small mb-1"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i><?= e(CLINIQUE_ADRESSE) ?></p>
                <p class="small mb-1"><i class="bi bi-telephone me-1" aria-hidden="true"></i><?= e(CLINIQUE_TELEPHONE) ?></p>
                <p class="small mb-0"><i class="bi bi-envelope me-1" aria-hidden="true"></i><?= e(CLINIQUE_EMAIL) ?></p>
            </div>
            <div class="col-sm-6 col-md-3">
                <h2 class="h6 text-uppercase">Votre espace</h2>
                <ul class="list-unstyled small mb-0">
                    <li><a href="<?= e(url('auth/connexion')) ?>">Se connecter</a></li>
                    <li><a href="<?= e(url('inscription/formulaire')) ?>">S'inscrire en ligne</a></li>
                    <li><a href="<?= e($ancre('contact')) ?>">Horaires et contact</a></li>
                </ul>
            </div>
        </div>
        <p class="small mt-4 mb-0 pied-mentions">
            © <?= e(date('Y')) ?> <?= e(APP_NAME) ?> — Vos données de santé sont protégées (loi n° 18-07) et ne sont lues que par l'équipe de la clinique.
        </p>
    </div>
</footer>
<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/animations.js')) ?>"></script>
<?php foreach ($scripts ?? [] as $script): ?>
    <script src="<?= e(asset($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
