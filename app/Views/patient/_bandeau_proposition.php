<?php
/**
 * Espace patient — bandeau d'un programme en cours d'examen (phase 8C), inclus par
 * « Aujourd'hui » et « Mon programme ».
 *
 * Variable : $enExamen (?Programme : proposé, ou à revoir s'il n'y en a pas de proposé).
 */
use App\Core\Format;
use App\Models\Programme;

if (($enExamen ?? null) === null) {
    return;
}
?>
<?php if ($enExamen->getStatut() === Programme::STATUT_PROPOSE): ?>
    <div class="carte bandeau-proposition mb-3" role="status">
        <p class="mb-2 fw-semibold">
            <i class="bi bi-envelope-paper-heart text-primary me-1" aria-hidden="true"></i>
            Votre nutritionniste vous propose un programme
        </p>
        <p class="small mb-3">
            « <?= e($enExamen->getTitre()) ?> », du <?= e(Format::date($enExamen->getDateDebut())) ?> au <?= e(Format::date($enExamen->getDateFin())) ?>.
            Lisez-le, puis acceptez-le ou demandez des modifications.
        </p>
        <a href="<?= e(url('patient/programme-propose', ['id' => $enExamen->getId()])) ?>" class="btn btn-primary btn-lg w-100">
            <i class="bi bi-eye me-1" aria-hidden="true"></i> Consulter
        </a>
    </div>
<?php else: ?>
    <div class="carte bandeau-proposition bandeau-proposition-attente mb-3" role="status">
        <p class="mb-1 fw-semibold">
            <i class="bi bi-hourglass-split text-primary me-1" aria-hidden="true"></i>
            Demande de modifications envoyée
        </p>
        <p class="small mb-2">
            Vous avez demandé des modifications pour « <?= e($enExamen->getTitre()) ?> ».
            Votre nutritionniste prépare une nouvelle version.
        </p>
        <a href="<?= e(url('patient/programme-propose', ['id' => $enExamen->getId()])) ?>" class="small">Revoir ma demande</a>
    </div>
<?php endif; ?>
