<?php
/**
 * Pagination d'une liste.
 * Variable attendue : $pagination = ['page' => int, 'nbPages' => int, 'route' => string, 'parametres' => array]
 */
if ($pagination['nbPages'] <= 1) {
    return;
}
$page = $pagination['page'];
$lien = fn (int $numero): string => url($pagination['route'], $pagination['parametres'] + ['page' => $numero]);
?>
<nav aria-label="Pagination" class="mt-3">
    <ul class="pagination justify-content-center flex-wrap">
        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e($lien(max(1, $page - 1))) ?>" aria-label="Page précédente">
                <i class="bi bi-chevron-left" aria-hidden="true"></i>
            </a>
        </li>
        <?php
        // On affiche la première page, la dernière, et deux pages de chaque côté de la page courante ;
        // les trous sont remplacés par « … ».
        $precedent = 0;
        for ($numero = 1; $numero <= $pagination['nbPages']; $numero++):
            if ($numero !== 1 && $numero !== $pagination['nbPages'] && abs($numero - $page) > 2) {
                continue;
            }
            if ($numero - $precedent > 1): ?>
                <li class="page-item disabled"><span class="page-link">…</span></li>
            <?php endif; $precedent = $numero; ?>
            <li class="page-item <?= $numero === $page ? 'active' : '' ?>">
                <a class="page-link" href="<?= e($lien($numero)) ?>"
                    <?= $numero === $page ? 'aria-current="page"' : '' ?>><?= $numero ?></a>
            </li>
        <?php endfor; ?>
        <li class="page-item <?= $page >= $pagination['nbPages'] ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e($lien(min($pagination['nbPages'], $page + 1))) ?>" aria-label="Page suivante">
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </a>
        </li>
    </ul>
</nav>
