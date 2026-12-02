<?php
/**
 * Espace patient — « Historique » : programmes terminés, avec leur taux de suivi (RG13).
 * Variables : $programmes (liste de ['programme' => Programme, 'taux' => float]).
 */
use App\Core\Format;
?>
<h1 class="titre-page">Historique</h1>

<?php if ($programmes === []): ?>
    <div class="etat-vide carte">
        <?php $illustration = 'calendrier'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <h2 class="h5">Aucun programme terminé</h2>
        <p class="mb-0 text-body-secondary">Vos programmes passés apparaîtront ici, une fois terminés.</p>
        <a href="<?= e(url('patient/aujourdhui')) ?>" class="btn btn-outline-primary mt-3">
            <i class="bi bi-sun me-1" aria-hidden="true"></i> Revenir à aujourd'hui
        </a>
    </div>
<?php else: ?>
    <p class="text-body-secondary">Vos programmes passés, consultables en lecture seule.</p>
    <?php foreach ($programmes as ['programme' => $p, 'taux' => $taux]): ?>
        <a href="<?= e(url('patient/programme', ['id' => $p->getId(), 'semaine' => 1])) ?>" class="carte carte-historique mb-2">
            <div>
                <h2 class="h6 mb-1"><?= e($p->getTitre()) ?></h2>
                <p class="small text-body-secondary mb-0">Du <?= e(Format::date($p->getDateDebut())) ?> au <?= e(Format::date($p->getDateFin())) ?></p>
            </div>
            <div class="text-end">
                <span class="taux-historique"><?= e(Format::pourcentage($taux)) ?></span>
                <span class="d-block small text-body-secondary">taux de suivi</span>
            </div>
        </a>
    <?php endforeach; ?>
<?php endif; ?>
