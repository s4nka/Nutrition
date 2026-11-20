<?php
/**
 * Gabarit de l'espace équipe (nutritionniste et chef) :
 * menu latéral fixe (repliable sur mobile), barre du haut, contenu.
 *
 * Variables : $titre, $contenu, $utilisateurConnecte, $filAriane (facultatif :
 * liste de [libellé, route|null, paramètres]), définie par la vue.
 */

use App\Core\Csrf;
use App\Models\Utilisateur;

$estChef = $utilisateurConnecte->getRole() === Utilisateur::ROLE_CHEF;
$moduleActuel = explode('/', (string) ($_GET['route'] ?? ''))[0];

// Menu : seuls les modules déjà réalisés apparaissent (aucun lien mort).
$menu = [
    ['tableau-de-bord/index', 'tableau-de-bord', 'speedometer2', 'Tableau de bord', false],
    ['nutritionnistes/liste', 'nutritionnistes', 'people', 'Nutritionnistes', true],
    ['compte/index', 'compte', 'person-gear', 'Mon compte', false],
];
?>
<!doctype html>
<html lang="fr">
<head>
    <?php require RACINE . '/app/Views/partials/head.php'; ?>
</head>
<body class="espace-equipe">
<a class="visually-hidden-focusable lien-evitement" href="#contenu">Aller au contenu</a>

<aside class="offcanvas-lg offcanvas-start barre-laterale" tabindex="-1" id="barreLaterale" aria-labelledby="barreLateraleTitre">
    <div class="offcanvas-header">
        <span class="offcanvas-title" id="barreLateraleTitre">Menu</span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#barreLaterale" aria-label="Fermer le menu"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column p-0">
        <a class="marque" href="<?= e(url('tableau-de-bord/index')) ?>">
            <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="36" height="36">
            <span><?= e(APP_NAME) ?></span>
        </a>
        <nav class="menu-principal" aria-label="Menu principal">
            <ul class="nav flex-column">
                <?php foreach ($menu as [$route, $module, $icone, $libelle, $chefSeulement]): ?>
                    <?php if ($chefSeulement && !$estChef) {
                        continue;
                    } ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $module === $moduleActuel ? 'active' : '' ?>"
                           href="<?= e(url($route)) ?>"
                           <?= $module === $moduleActuel ? 'aria-current="page"' : '' ?>>
                            <i class="bi bi-<?= e($icone) ?>" aria-hidden="true"></i>
                            <span><?= e($libelle) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <p class="mt-auto px-4 pb-3 small barre-laterale-pied">Votre suivi nutritionnel, plat par plat</p>
    </div>
</aside>

<div class="zone-principale">
    <header class="barre-haut">
        <button class="btn btn-icone d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#barreLaterale"
                aria-controls="barreLaterale" aria-label="Ouvrir le menu">
            <i class="bi bi-list fs-4" aria-hidden="true"></i>
        </button>
        <div class="ms-auto d-flex align-items-center gap-3">
            <a class="utilisateur-courant text-decoration-none" href="<?= e(url('compte/index')) ?>">
                <span class="avatar" aria-hidden="true"><?= e($utilisateurConnecte->getInitiales()) ?></span>
                <span class="d-none d-sm-inline">
                    <span class="d-block fw-semibold lh-sm"><?= e($utilisateurConnecte->getNomComplet()) ?></span>
                    <span class="badge badge-role <?= $estChef ? 'badge-chef' : '' ?>"><?= e($utilisateurConnecte->getLibelleRole()) ?></span>
                </span>
            </a>
            <form method="post" action="<?= e(url('auth/deconnexion')) ?>" class="m-0">
                <?= Csrf::champ() ?>
                <button type="submit" class="btn btn-outline-secondary btn-sm" aria-label="Déconnexion" title="Déconnexion">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                    <span class="d-none d-md-inline">Déconnexion</span>
                </button>
            </form>
        </div>
    </header>

    <main id="contenu" class="contenu">
        <?php if (!empty($filAriane)): ?>
            <nav aria-label="Fil d'Ariane">
                <ol class="breadcrumb">
                    <?php foreach ($filAriane as $element): ?>
                        <?php
                        // Chaque élément : [libellé, route ou null pour la page courante, paramètres facultatifs]
                        $libelle = $element[0];
                        $route = $element[1] ?? null;
                        $parametres = $element[2] ?? [];
                        ?>
                        <?php if ($route === null): ?>
                            <li class="breadcrumb-item active" aria-current="page"><?= e($libelle) ?></li>
                        <?php else: ?>
                            <li class="breadcrumb-item"><a href="<?= e(url($route, $parametres)) ?>"><?= e($libelle) ?></a></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ol>
            </nav>
        <?php endif; ?>

        <?php require RACINE . '/app/Views/partials/flash.php'; ?>
        <?= $contenu ?>
    </main>
</div>

<?php require RACINE . '/app/Views/partials/modal_confirmation.php'; ?>
<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
