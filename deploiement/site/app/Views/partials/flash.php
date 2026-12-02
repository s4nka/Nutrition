<?php
/**
 * Messages flash (succès, erreur…) en attente, affichés une seule fois.
 */
use App\Core\Flash;

$icones = ['succes' => 'check-circle-fill', 'erreur' => 'exclamation-octagon-fill',
    'avertissement' => 'exclamation-triangle-fill', 'info' => 'info-circle-fill'];
?>
<?php foreach (Flash::recuperer() as $flash): ?>
    <div class="alert alert-<?= e(Flash::TYPES[$flash['type']]) ?> alert-dismissible fade show d-flex align-items-start gap-2" role="alert">
        <i class="bi bi-<?= e($icones[$flash['type']]) ?> mt-1" aria-hidden="true"></i>
        <div><?= e($flash['message']) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
    </div>
<?php endforeach; ?>
