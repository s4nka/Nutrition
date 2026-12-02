<?php
/**
 * Espace patient — « Aujourd'hui » : repas du jour avec les boutons de suivi,
 * journée prévue comparée aux objectifs, puis les jours suivants.
 *
 * Variables : $utilisateurConnecte, $aujourdhui (AAAA-MM-JJ), $programme (?Programme), $aDesHistoriques,
 *             $enExamen (?Programme proposé ou à revoir : bandeau de la phase 8C),
 *             et si un programme est actif : $jour (EspacePatientController::donneesJour()),
 *             $joursSuivants (date => type => noms des recettes), $numeroSemaine,
 *             $serie (int, Patient::calculerSerie) et $bilanSemaine (Programme::getBilanSemaine) : phase 8E.
 */
use App\Core\Format;
use App\Models\Encouragement;
use App\Models\RepasProgramme;

$avecBoutons = true;
$avecLien = true;
?>
<header class="entete-jour entree">
    <p class="entete-jour-date mb-1"><?= e(Format::majuscule(Format::dateLongue($aujourdhui))) ?></p>
    <h1 class="titre-page salutation"><?= e(Format::salutation()) ?>, <?= e($utilisateurConnecte->getPrenom()) ?></h1>
</header>

<?php require __DIR__ . '/_bandeau_proposition.php'; ?>

<?php if ($programme === null): ?>
    <?php if ($enExamen !== null) {
        return;   // le bandeau ci-dessus suffit : pas d'état vide « Aucun programme »
    } ?>
    <div class="etat-vide carte">
        <?php $illustration = 'calendrier'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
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
        <?php $illustration = 'the'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <h2 class="h5">Aucun repas prévu aujourd'hui</h2>
        <p class="mb-0 text-body-secondary">Votre nutritionniste n'a pas encore préparé cette journée.</p>
    </div>
<?php else: ?>
    <?php
    // Phase 8E : message sous l'anneau, selon l'avancement de la journée (repris par suivi-patient.js).
    $messagesJour = [
        'debut' => 'Renseignez vos repas au fil de la journée.',
        'en_cours' => 'Bien parti ! Encore {n} repas à renseigner.',
        'complete' => 'Journée complète, bravo !',
        'renseignee' => 'Journée renseignée, merci ! Chaque information aide votre nutritionniste.',
    ];
    if ($jour['nb_suivis'] === 0) {
        $etatJour = 'debut';
    } elseif ($jour['nb_suivis'] < $jour['nb_repas']) {
        $etatJour = 'en_cours';
    } else {
        $etatJour = $jour['nb_faits'] === $jour['nb_repas'] ? 'complete' : 'renseignee';
    }
    $pourcentJour = (int) round(100 * $jour['nb_suivis'] / $jour['nb_repas']);
    ?>
    <!-- Progression de la journée : anneau qui se remplit à chaque repas renseigné -->
    <section class="carte carte-journee mb-3 entree <?= $etatJour === 'complete' ? 'journee-complete' : '' ?>" style="--i: 1" aria-labelledby="titreJournee"
             data-journee data-nb-repas="<?= e((string) $jour['nb_repas']) ?>"
             <?php foreach ($messagesJour as $cle => $texte): ?>data-message-<?= e(str_replace('_', '-', $cle)) ?>="<?= e($texte) ?>" <?php endforeach; ?>>
        <div class="journee-resume">
            <div class="anneau-jour" role="progressbar" aria-label="Repas renseignés aujourd'hui"
                 aria-valuenow="<?= e((string) $jour['nb_suivis']) ?>" aria-valuemin="0" aria-valuemax="<?= e((string) $jour['nb_repas']) ?>" data-barre-suivi>
                <svg viewBox="0 0 100 100" aria-hidden="true" focusable="false">
                    <circle class="anneau-fond" cx="50" cy="50" r="42" pathLength="100"/>
                    <circle class="anneau-valeur" cx="50" cy="50" r="42" pathLength="100" style="stroke-dashoffset: <?= e((string) (100 - $pourcentJour)) ?>"/>
                </svg>
                <span class="anneau-centre" aria-hidden="true">
                    <span class="anneau-nombre" data-anneau-nombre><?= e((string) $jour['nb_suivis']) ?></span><span class="anneau-total">/<?= e((string) $jour['nb_repas']) ?></span>
                </span>
                <i class="bi bi-check-lg anneau-coche" aria-hidden="true"></i>
            </div>
            <div class="flex-grow-1">
                <h2 class="h5 mb-1" id="titreJournee">Ma journée</h2>
                <span class="compteur-suivi" data-compteur-jour="<?= e($jour['date']) ?>">
                    Repas renseignés : <strong data-nb-suivis><?= e((string) $jour['nb_suivis']) ?></strong> / <?= e((string) $jour['nb_repas']) ?>
                </span>
                <p class="message-journee mb-0" data-message-journee aria-live="polite">
                    <?= e(str_replace('{n}', (string) ($jour['nb_repas'] - $jour['nb_suivis']), $messagesJour[$etatJour])) ?>
                </p>
            </div>
        </div>
        <p class="small text-body-secondary mb-2 mt-3">Ce que prévoit votre programme aujourd'hui :</p>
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
                            <?php // Phase 8E : la barre se remplit par transform: scaleX (fluide), --valeur entre 0 et 1. ?>
                            <div class="progress-bar barre-anim" style="--valeur: <?= e((string) ($o['largeur'] / 100)) ?>"></div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php
    // Phase 8E : série de jours complets (Patient::calculerSerie) et bilan de la semaine.
    // Jamais culpabilisant : une série interrompue devient « Nouvelle série à partir d'aujourd'hui ! ».
    $messagesSerie = [
        'zero' => 'Nouvelle série à partir d\'aujourd\'hui !',
        'un' => 'Une journée complète : c\'est un bon début !',
        'plusieurs' => 'Journées complètes d\'affilée : continuez ainsi !',
    ];
    $cleSerie = $serie === 0 ? 'zero' : ($serie === 1 ? 'un' : 'plusieurs');
    ?>
    <div class="row g-2 g-sm-3 mb-3 motivation entree" style="--i: 2">
        <div class="col-6">
            <section class="carte carte-serie h-100 <?= $serie > 0 ? 'serie-active' : '' ?>" aria-labelledby="titreSerie" data-serie
                     data-message-zero="<?= e($messagesSerie['zero']) ?>" data-message-un="<?= e($messagesSerie['un']) ?>"
                     data-message-plusieurs="<?= e($messagesSerie['plusieurs']) ?>">
                <h2 class="motivation-titre" id="titreSerie"><span class="flamme" aria-hidden="true"><i class="bi bi-fire"></i></span> Ma série</h2>
                <p class="serie-nombre mb-0"><span data-serie-nombre><?= e((string) $serie) ?></span> <span class="serie-unite" data-serie-unite><?= $serie > 1 ? 'jours' : 'jour' ?></span></p>
                <p class="motivation-texte mb-0" data-serie-message aria-live="polite"><?= e($messagesSerie[$cleSerie]) ?></p>
            </section>
        </div>
        <?php if ($bilanSemaine['prevus'] > 0): ?>
            <div class="col-6">
                <section class="carte carte-semaine h-100" aria-labelledby="titreSemaine" data-bilan-semaine="<?= e((string) $numeroSemaine) ?>">
                    <h2 class="motivation-titre" id="titreSemaine"><span class="pastille-semaine" aria-hidden="true"><i class="bi bi-calendar-check"></i></span> Cette semaine</h2>
                    <p class="semaine-texte mb-2">
                        <strong data-semaine-renseignes><?= e((string) $bilanSemaine['renseignes']) ?></strong> repas sur
                        <?= e((string) $bilanSemaine['prevus']) ?> renseignés
                    </p>
                    <div class="progress progress-semaine" role="progressbar" aria-label="Repas renseignés cette semaine"
                         aria-valuenow="<?= e((string) $bilanSemaine['renseignes']) ?>" aria-valuemin="0" aria-valuemax="<?= e((string) $bilanSemaine['prevus']) ?>"
                         data-semaine-barre data-prevus="<?= e((string) $bilanSemaine['prevus']) ?>">
                        <div class="progress-bar barre-anim" style="--valeur: <?= e((string) round($bilanSemaine['renseignes'] / $bilanSemaine['prevus'], 3)) ?>"></div>
                    </div>
                </section>
            </div>
        <?php endif; ?>
    </div>

    <!-- Phase 8E : un petit message positif, différent chaque jour -->
    <aside class="carte carte-conseil mb-3 entree" style="--i: 3" aria-labelledby="titreConseil">
        <span class="conseil-icone" aria-hidden="true"><i class="bi bi-flower2"></i></span>
        <div>
            <h2 class="conseil-titre" id="titreConseil">Le petit mot du jour</h2>
            <p class="mb-0"><?= e(Encouragement::duJour($aujourdhui)) ?></p>
        </div>
    </aside>

    <!-- Repas du jour, dans l'ordre de la journée ; couleur et icône propres à chaque type de repas -->
    <?php foreach ($jour['types'] as $rang => $type): ?>
        <section class="carte carte-type-repas type-repas-<?= e($type['code']) ?> mb-3 entree" style="--i: <?= e((string) ($rang + 4)) ?>" aria-labelledby="type-<?= e($type['code']) ?>">
            <h2 class="h5 titre-type-repas" id="type-<?= e($type['code']) ?>">
                <span class="pastille-type-repas" aria-hidden="true"><i class="bi bi-<?= e(RepasProgramme::ICONES[$type['code']]) ?>"></i></span>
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
    <section class="mt-4" aria-labelledby="titreSuivants" data-reveler>
        <h2 class="h5" id="titreSuivants">Les jours suivants</h2>
        <?php foreach ($joursSuivants as $date => $types): ?>
            <div class="carte carte-jour-suivant mb-2">
                <h3 class="h6 mb-2"><?= e(Format::majuscule(Format::dateLongue($date))) ?></h3>
                <ul class="liste-jour-suivant">
                    <?php foreach (RepasProgramme::TYPES as $code => $libelle): ?>
                        <?php if (isset($types[$code])): ?>
                            <li class="type-repas-<?= e($code) ?>"><span class="point-type-repas" aria-hidden="true"></span><span class="text-body-secondary"><?= e($libelle) ?> :</span> <?= e(implode(', ', $types[$code])) ?></li>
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
