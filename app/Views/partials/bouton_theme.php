<?php
/**
 * Bouton « mode clair / mode sombre » (phase 8E), dans les barres du haut.
 * Son libellé (aria-label) est mis à jour par assets/js/theme.js ; les deux icônes
 * (lune, soleil) sont affichées l'une ou l'autre par app.css selon le thème.
 * Variable facultative : $classeBoutonTheme (classes supplémentaires).
 */
?>
<button type="button" class="btn btn-icone bouton-theme <?= e($classeBoutonTheme ?? '') ?>" data-basculer-theme
        aria-label="Activer le mode sombre" title="Activer le mode sombre" aria-pressed="false">
    <i class="bi bi-moon-stars icone-theme-lune" aria-hidden="true"></i>
    <i class="bi bi-sun icone-theme-soleil" aria-hidden="true"></i>
</button>
