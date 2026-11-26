<?php
/**
 * Espace patient — « Aujourd'hui » : repas du jour avec les boutons de suivi,
 * journée prévue comparée aux objectifs, puis les jours suivants.
 *
 * Variables : $utilisateurConnecte, $aujourdhui (AAAA-MM-JJ), $programme (?Programme), $aDesHistoriques,
 *             $enExamen (?Programme proposé ou à revoir : bandeau de la phase 8C),
 *             et si un programme est actif : $jour (EspacePatientController::donneesJour()),
 *             $joursSuivants (date => type => noms des recettes), $numeroSemaine.
 */
use App\Core\Format;
use App\Models\RepasProgramme;

$avecBoutons = true;
$avecLien = true;
?>
<p class="text-body-secondary mb-1"><?= e(Format::majuscule(Format::dateLongue($aujourdhui))) ?></p>
<h1 class="titre-page">Bonjour, <?= e($utilisateurConnecte->getPrenom()) ?></h1>

<?php require __DIR__ . '/_bandeau_proposition.php'; ?>

<?php if ($programme === null): ?>
    <?php if ($enExamen !== null) {
        return;   // le bandeau ci-dessus suffit : pas d'état vide « Aucun programme »
    } ?>
    <div class="etat-vide carte">
        <i class="bi bi-calendar2-heart etat-vide-icone" aria-hidden="true"></i>
        <h2 class="h5">Aucun programme pour l'instant</h2>
        <p class="mb-0 text-body-secondary">Votre nutritionniste ne vous a pas encore attribué de programme.</p>
        <?php if ($aDesHistoriques): ?>
            <a href="<?= e(url('patient/historique')) ?>" class="btn btn-outline-primary mt-3">
                <i class="bi bi-clock-history me-1" aria-hidden="true"></i> Voir mes programmes passés
            </a>
        <?php endif; ?>
    </div>
    <?php return; ?>
<?php endif; ?>

<p class="mb-3 small">
    <i class="bi bi-calendar-week text-primary me-1" aria-hidden="true"></i>
    <a href="<?= e(url('patient/programme')) ?>" class="fw-semibold text-decoration-none"><?= e($programme->getTitre()) ?></a>
    <span class="text-body-secondary">— jusqu'au <?= e(Format::dateLongue($programme->getDateFin())) ?></span>
</p>

<?php if (!$programme->contientDate($aujourdhui)): ?>
    <div class="carte mb-3">
        <p class="mb-0"><i class="bi bi-hourglass-split text-primary me-1" aria-hidden="true"></i>
            Votre programme commence le <strong><?= e(Format::dateLongue($programme->getDateDebut())) ?></strong>.
            Vous pouvez déjà consulter les repas prévus dans « Mon programme ».</p>
    </div>
<?php elseif ($jour['nb_repas'] === 0): ?>
    <div class="etat-vide carte mb-3">
        <i class="bi bi-cup-hot etat-vide-icone" aria-hidden="true"></i>
        <h2 class="h5">Aucun repas prévu aujourd'hui</h2>
        <p class="mb-0 text-body-secondary">Votre nutritionniste n'a pas encore préparé cette journée.</p>
    </div>
<?php else: ?>
    <!-- Progression de la journée -->
    <section class="carte carte-journee mb-3" aria-labelledby="titreJournee">
        <div class="d-flex justify-content-between align-items-baseline gap-2 mb-2">
            <h2 class="h6 mb-0" id="titreJournee">Ma journée</h2>
            <span class="compteur-suivi" data-compteur-jour="<?= e($jour['date']) ?>">
                Repas renseignés : <strong data-nb-suivis><?= e((string) $jour['nb_suivis']) ?></strong> / <?= e((string) $jour['nb_repas']) ?>
            </span>
        </div>
        <div class="progress progress-suivi mb-3" role="progressbar" aria-label="Repas renseignés aujourd'hui"
             aria-valuenow="<?= e((string) $jour['nb_suivis']) ?>" aria-valuemin="0" aria-valuemax="<?= e((string) $jour['nb_repas']) ?>" data-barre-suivi>
            <div class="progress-bar" style="width: <?= e((string) round(100 * $jour['nb_suivis'] / $jour['nb_repas'])) ?>%"></div>
        </div>
        <p class="small text-body-secondary mb-2">Ce que prévoit votre programme aujourd'hui :</p>
        <div class="objectifs-patient">
            <?php foreach ($jour['objectifs'] as $o): ?>
                <div class="objectif-patient">
                    <div class="d-flex justify-content-between small">
                        <span class="fw-semibold"><?= e($o['nom']) ?></span>
                        <span><?= e($o['valeur']) ?><?= $o['cible'] !== null ? ' <span class="text-body-secondary">/ ' . e($o['cible']) . '</span>' : '' ?></span>
                    </div>
                    <?php if ($o['cible'] !== null): ?>
                        <div class="progress progress-objectif total-<?= e($o['niveau']) ?>" role="progressbar"
                             aria-label="<?= e($o['nom'] . ' : ' . $o['valeur'] . ' sur ' . $o['cible']) ?>"
                             aria-valuenow="<?= e((string) $o['largeur']) ?>" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar" style="width: <?= e((string) $o['largeur']) ?>%"></div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Repas du jour, dans l'ordre de la journée -->
    <?php foreach ($jour['types'] as $type): ?>
        <section class="carte carte-type-repas mb-3" aria-labelledby="type-<?= e($type['code']) ?>">
            <h2 class="h5 titre-type-repas" id="type-<?= e($type['code']) ?>">
                <i class="bi bi-<?= e(RepasProgramme::ICONES[$type['code']]) ?> me-1" aria-hidden="true"></i>
                <?= e($type['libelle']) ?>
            </h2>
            <?php foreach ($type['repas'] as $carte): ?>
                <?php require __DIR__ . '/_repas.php'; ?>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

<!-- Les jours suivants -->
<?php if ($joursSuivants !== []): ?>
    <section class="mt-4" aria-labelledby="titreSuivants">
        <h2 class="h5" id="titreSuivants">Les jours suivants</h2>
        <?php foreach ($joursSuivants as $date => $types): ?>
            <div class="carte carte-jour-suivant mb-2">
                <h3 class="h6 mb-2"><?= e(Format::majuscule(Format::dateLongue($date))) ?></h3>
                <ul class="liste-jour-suivant">
                    <?php foreach (RepasProgramme::TYPES as $code => $libelle): ?>
                        <?php if (isset($types[$code])): ?>
                            <li><span class="text-body-secondary"><?= e($libelle) ?> :</span> <?= e(implode(', ', $types[$code])) ?></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
        <a href="<?= e(url('patient/programme', ['semaine' => $numeroSemaine])) ?>" class="btn btn-outline-primary btn-lg w-100 mt-2">
            <i class="bi bi-calendar-week me-1" aria-hidden="true"></i> Voir toute la semaine
        </a>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/_suivi_commun.php'; ?>
