<?php
/**
 * Espace patient — « Mon programme » (programme actif) ou un programme terminé de l'historique,
 * semaine par semaine. Chaque repas mène à sa fiche ; son statut de suivi est affiché.
 * Les repas futurs se consultent mais ne se renseignent pas (RG12).
 *
 * Variables : $programme (?Programme), et si un programme existe : $semaines, $numero,
 *             $jours (journées de la semaine, voir EspacePatientController::donneesJour()),
 *             $taux (?float : taux d'adhésion d'un programme terminé),
 *             $enExamen (?Programme proposé ou à revoir : bandeau de la phase 8C).
 */
use App\Core\Format;
use App\Models\Programme;

$avecBoutons = false;   // le suivi se renseigne sur « Aujourd'hui » ou sur la fiche du repas
$avecLien = true;
?>
<?php if ($programme === null): ?>
    <h1 class="titre-page">Mon programme</h1>
    <?php require __DIR__ . '/_bandeau_proposition.php'; ?>
    <?php if ($enExamen !== null) {
        return;
    } ?>
    <div class="etat-vide carte">
        <?php $illustration = 'calendrier'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <h2 class="h5">Aucun programme en cours</h2>
        <p class="mb-0 text-body-secondary">Votre nutritionniste ne vous a pas encore attribué de programme.</p>
        <a href="<?= e(url('patient/historique')) ?>" class="btn btn-outline-primary mt-3">
            <i class="bi bi-clock-history me-1" aria-hidden="true"></i> Voir l'historique
        </a>
    </div>
    <?php return; ?>
<?php endif; ?>

<?php
$termine = $programme->getStatut() === Programme::STATUT_TERMINE;
// Paramètres des liens de navigation : l'identifiant n'est utile que pour un programme de l'historique.
$parametres = $termine ? ['id' => $programme->getId()] : [];
?>
<?php if ($termine): ?>
    <a href="<?= e(url('patient/historique')) ?>" class="lien-retour"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Historique</a>
<?php endif; ?>
<?php require __DIR__ . '/_bandeau_proposition.php'; ?>
<h1 class="titre-page mb-1"><?= e($programme->getTitre()) ?></h1>
<p class="text-body-secondary small mb-3">
    Du <?= e(Format::dateLongue($programme->getDateDebut())) ?> au <?= e(Format::dateLongue($programme->getDateFin())) ?>
    <?php if ($termine): ?>
        <br><span class="badge badge-etat badge-programme-termine">Terminé</span>
        Taux de suivi : <strong><?= e(Format::pourcentage($taux)) ?></strong>
    <?php endif; ?>
</p>

<!-- Navigation par semaine (liens : fonctionne sans JavaScript) -->
<nav class="navigation-semaines-patient mb-3" aria-label="Semaines du programme">
    <?php if ($numero > 1): ?>
        <a class="btn btn-outline-secondary" href="<?= e(url('patient/programme', $parametres + ['semaine' => $numero - 1])) ?>" aria-label="Semaine précédente">
            <i class="bi bi-chevron-left" aria-hidden="true"></i>
        </a>
    <?php else: ?>
        <span class="btn btn-outline-secondary disabled" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
    <?php endif; ?>
    <span class="semaine-courante"><?= e($semaines[$numero]['libelle']) ?></span>
    <?php if ($numero < count($semaines)): ?>
        <a class="btn btn-outline-secondary" href="<?= e(url('patient/programme', $parametres + ['semaine' => $numero + 1])) ?>" aria-label="Semaine suivante">
            <i class="bi bi-chevron-right" aria-hidden="true"></i>
        </a>
    <?php else: ?>
        <span class="btn btn-outline-secondary disabled" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
    <?php endif; ?>
</nav>

<?php foreach ($jours as $jour): ?>
    <section class="carte carte-jour-patient mb-3<?= $jour['aujourdhui'] ? ' jour-patient-aujourdhui' : '' ?>" aria-labelledby="jour-<?= e($jour['date']) ?>">
        <div class="d-flex justify-content-between align-items-baseline gap-2 mb-2">
            <h2 class="h6 mb-0" id="jour-<?= e($jour['date']) ?>">
                <?= e($jour['libelle']) ?>
                <?php if ($jour['aujourdhui']): ?><span class="badge badge-aujourdhui ms-1">Aujourd'hui</span><?php endif; ?>
            </h2>
            <?php if ($jour['nb_repas'] > 0): ?>
                <span class="small text-body-secondary"><?= e($jour['objectifs'][0]['valeur']) ?></span>
            <?php endif; ?>
        </div>
        <?php if ($jour['nb_repas'] === 0): ?>
            <p class="small text-body-secondary mb-0">Aucun repas prévu ce jour-là.</p>
        <?php endif; ?>
        <?php foreach ($jour['types'] as $type): ?>
            <h3 class="titre-type-repas-petit type-repas-<?= e($type['code']) ?>"><span class="point-type-repas" aria-hidden="true"></span><?= e($type['libelle']) ?></h3>
            <?php foreach ($type['repas'] as $carte): ?>
                <?php require __DIR__ . '/_repas.php'; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <?php if ($jour['aujourdhui'] && !$termine): ?>
            <a href="<?= e(url('patient/aujourdhui')) ?>" class="btn btn-primary w-100 mt-2">
                <i class="bi bi-check2-square me-1" aria-hidden="true"></i> Renseigner mes repas du jour
            </a>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
