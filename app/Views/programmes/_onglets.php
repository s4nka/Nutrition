<?php
/**
 * Onglets d'un programme : « Grille » (éditeur) et « Suivi » (taux d'adhésion, calendrier, commentaires).
 * Variables : $programme (Programme), $ongletActif ('grille' ou 'suivi').
 */
$onglets = [
    'grille' => ['programmes/voir', 'grid-3x3-gap', 'Grille des repas'],
    'suivi' => ['programmes/suivi', 'graph-up-arrow', 'Suivi du patient'],
];
?>
<ul class="nav nav-tabs onglets-programme mb-3">
    <?php foreach ($onglets as $code => [$route, $icone, $libelle]): ?>
        <li class="nav-item">
            <a class="nav-link<?= $code === $ongletActif ? ' active' : '' ?>" <?= $code === $ongletActif ? 'aria-current="page"' : '' ?>
               href="<?= e(url($route, ['id' => $programme->getId()])) ?>">
                <i class="bi bi-<?= e($icone) ?> me-1" aria-hidden="true"></i><?= e($libelle) ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
