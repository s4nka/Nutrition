<?php
/**
 * Onglet « Suivi » d'un programme (nutritionniste et chef) : taux d'adhésion RG13
 * (grand nombre + anneau Chart.js), taux par semaine (barres Chart.js), calendrier
 * jours × repas coloré par statut, commentaires du patient, repas non réalisés.
 *
 * Variables : $programme, $patient, $stats (Programme::getStatistiquesSuivi()), $semaines,
 *             $jours (dates AAAA-MM-JJ), $calendrier (date => type => pastilles), $aujourdhui,
 *             $commentaires et $nonRealises (RepasProgramme[]), $graphiques, $estChef.
 */
use App\Core\Format;
use App\Models\Programme;
use App\Models\RepasProgramme;
use App\Models\SuiviRepas;

$pr = $programme;
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    [$estChef ? 'Tous les patients' : 'Mes patients', 'patients/liste'],
    [$patient->getNomComplet(), 'patients/voir', ['id' => $patient->getId()]],
    [$pr->getTitre(), 'programmes/voir', ['id' => $pr->getId()]],
    ['Suivi', null],
];
$legende = [
    ['realise', 'Réalisés', $stats['realises']],
    ['partiel', 'Partiellement', $stats['partiels']],
    ['non_realise', 'Non réalisés', $stats['non_realises']],
    ['sans', 'Sans suivi (comptés non réalisés)', $stats['sans_suivi']],
];
?>
<section class="carte entete-programme mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <h1 class="titre-page mb-0"><?= e($pr->getTitre()) ?></h1>
        <span class="badge badge-etat badge-programme-<?= e($pr->getStatut()) ?>"><?= e($pr->getLibelleStatut()) ?></span>
    </div>
    <p class="mb-1">
        <i class="bi bi-person text-primary me-1" aria-hidden="true"></i>
        <a href="<?= e(url('patients/voir', ['id' => $patient->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($patient->getNomComplet()) ?></a>
        <span class="text-body-secondary mx-1">·</span>
        Du <?= e(Format::date($pr->getDateDebut())) ?> au <?= e(Format::date($pr->getDateFin())) ?>
    </p>
    <p class="small text-body-secondary mb-0">Élaboré par <?= e($pr->getAuteurNom()) ?></p>
</section>

<?php $ongletActif = 'suivi'; require __DIR__ . '/_onglets.php'; ?>

<?php if (!$pr->estAccepte()): ?>
    <div class="etat-vide carte">
        <?php $illustration = 'loupe'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <h2 class="h5">Programme pas encore accepté par le patient</h2>
        <p class="text-body-secondary">Statut : <?= e(mb_strtolower($pr->getLibelleStatut())) ?>. Le patient pourra indiquer ses repas une fois le programme accepté (RG24 : seuls les repas à partir du jour de l'acceptation sont suivis).</p>
        <a href="<?= e(url('programmes/voir', ['id' => $pr->getId()])) ?>" class="btn btn-primary">
            <i class="bi bi-grid-3x3-gap me-1" aria-hidden="true"></i> Revenir à la grille
        </a>
    </div>
    <?php return; ?>
<?php endif; ?>

<div class="row g-3 mb-3">
    <!-- Taux d'adhésion global (RG13) -->
    <div class="col-lg-5">
        <section class="carte h-100" aria-labelledby="titreTaux">
            <h2 class="h5" id="titreTaux">Taux d'adhésion</h2>
            <div class="d-flex flex-wrap align-items-center gap-4">
                <div>
                    <p class="taux-adhesion mb-1"><span data-compteur><?= e(Format::pourcentage($stats['taux'])) ?></span></p>
                    <p class="small text-body-secondary mb-0">
                        sur <?= e((string) $stats['prevus']) ?> repas prévus jusqu'à aujourd'hui<br>
                        (réalisés + ½ partiels) ÷ repas prévus
                    </p>
                </div>
                <div class="zone-graphique zone-graphique-anneau flex-grow-1">
                    <canvas id="graphiqueRepartition" role="img"
                            aria-label="Répartition des repas prévus : <?= e($stats['realises'] . ' réalisés, ' . $stats['partiels'] . ' partiels, ' . $stats['non_realises'] . ' non réalisés, ' . $stats['sans_suivi'] . ' sans suivi') ?>"></canvas>
                </div>
            </div>
            <ul class="legende-suivi mt-3">
                <?php foreach ($legende as [$classe, $libelle, $nombre]): ?>
                    <li><span><span class="puce-suivi puce-suivi-<?= e($classe) ?>" aria-hidden="true"></span><?= e($libelle) ?></span><strong><?= e((string) $nombre) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
    <!-- Taux par semaine -->
    <div class="col-lg-7">
        <section class="carte h-100" aria-labelledby="titreSemaines">
            <h2 class="h5" id="titreSemaines">Adhésion par semaine</h2>
            <div class="zone-graphique">
                <canvas id="graphiqueSemaines" role="img" aria-label="Taux d'adhésion par semaine"></canvas>
            </div>
            <?php // Le tableau est dans un div masqué : un <table> ignore la largeur de 1 px de .visually-hidden et ferait déborder la page sur mobile. ?>
            <div class="visually-hidden"><table>
                <caption>Taux d'adhésion par semaine</caption>
                <?php foreach ($semaines as $s): ?>
                    <tr><th scope="row"><?= e($s['periode']) ?></th><td><?= $s['taux'] === null ? 'pas encore de repas' : e(Format::nombre($s['taux'], 0) . ' %') ?></td></tr>
                <?php endforeach; ?>
            </table></div>
        </section>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <section class="carte h-100" aria-labelledby="titreCommentaires">
            <h2 class="h5" id="titreCommentaires"><i class="bi bi-chat-quote text-primary me-1" aria-hidden="true"></i> Commentaires du patient</h2>
            <?php if ($commentaires === []): ?>
                <p class="text-body-secondary mb-0">Le patient n'a laissé aucun commentaire pour l'instant.</p>
            <?php else: ?>
                <ul class="liste-suivi">
                    <?php foreach ($commentaires as $r): ?>
                        <?php $s = $r->getSuivi(); ?>
                        <li>
                            <div class="d-flex justify-content-between gap-2">
                                <span class="small text-body-secondary"><?= e(Format::dateAvecJour($r->getDateRepas()) . ' · ' . $r->getLibelleType()) ?></span>
                                <span class="pastille-suivi pastille-suivi-<?= e($s->getStatut()) ?>"><?= e($s->getLibelleStatut()) ?></span>
                            </div>
                            <div class="fw-semibold"><?= e($r->getRecette()->getNom()) ?></div>
                            <div class="fst-italic">« <?= e($s->getCommentaire()) ?> »</div>
                            <div class="small text-body-secondary">Saisi le <?= e(Format::dateHeure($s->getDateSaisie())) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="carte h-100" aria-labelledby="titreNonRealises">
            <h2 class="h5" id="titreNonRealises"><i class="bi bi-x-octagon text-danger me-1" aria-hidden="true"></i> Repas non réalisés
                <span class="badge text-bg-light"><?= e((string) count($nonRealises)) ?></span></h2>
            <?php if ($nonRealises === []): ?>
                <p class="text-body-secondary mb-0">Aucun repas non réalisé jusqu'à aujourd'hui.</p>
            <?php else: ?>
                <ul class="liste-suivi">
                    <?php foreach ($nonRealises as $r): ?>
                        <li class="d-flex justify-content-between gap-2">
                            <span>
                                <span class="small text-body-secondary d-block"><?= e(Format::dateAvecJour($r->getDateRepas()) . ' · ' . $r->getLibelleType()) ?></span>
                                <?= e($r->getRecette()->getNom()) ?>
                            </span>
                            <?php if ($r->getSuivi() !== null): ?>
                                <span class="pastille-suivi pastille-suivi-non_realise align-self-center">Non réalisé</span>
                            <?php else: ?>
                                <span class="pastille-suivi pastille-suivi-sans align-self-center">Pas de suivi</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>

<!-- Calendrier jours × repas -->
<section class="carte" aria-labelledby="titreCalendrier">
    <h2 class="h5" id="titreCalendrier"><i class="bi bi-calendar3 text-primary me-1" aria-hidden="true"></i> Calendrier du suivi</h2>
    <p class="legende-niveaux small text-body-secondary mb-2">
        <?php foreach (SuiviRepas::STATUTS as $code => $libelle): ?>
            <span><span class="puce-suivi puce-suivi-<?= e($code) ?>" aria-hidden="true"></span><?= e($libelle) ?></span>
        <?php endforeach; ?>
        <span><span class="puce-suivi puce-suivi-sans" aria-hidden="true"></span>Pas de suivi</span>
        <span><span class="puce-suivi puce-suivi-futur" aria-hidden="true"></span>À venir</span>
    </p>
    <div class="table-responsive">
        <table class="table table-sm align-middle calendrier-suivi mb-0">
            <caption class="visually-hidden">Statut de chaque repas planifié, jour par jour</caption>
            <thead>
            <tr>
                <th scope="col">Jour</th>
                <?php foreach (RepasProgramme::TYPES as $libelle): ?>
                    <th scope="col"><?= e($libelle) ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($jours as $date): ?>
                <tr class="<?= $date > $aujourdhui ? 'ligne-future' : '' ?><?= $date === $aujourdhui ? ' table-warning' : '' ?>">
                    <th scope="row"><?= e(Format::dateAvecJour($date)) ?></th>
                    <?php foreach (array_keys(RepasProgramme::TYPES) as $type): ?>
                        <td>
                            <?php foreach ($calendrier[$date][$type] ?? [] as $p): ?>
                                <span class="pastille-suivi pastille-suivi-<?= e($p['classe']) ?>"
                                      title="<?= e($p['nom'] . ' — ' . $p['libelle'] . ($p['commentaire'] !== null ? ' — « ' . $p['commentaire'] . ' »' : '')) ?>">
                                    <?= $p['commentaire'] !== null ? '<i class="bi bi-chat-fill" aria-hidden="true"></i> ' : '' ?><?= e($p['nom']) ?>
                                    <span class="visually-hidden">(<?= e($p['libelle']) ?>)</span>
                                </span>
                            <?php endforeach; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php // Données des graphiques. JSON_HEX_* : rien ne peut refermer la balise <script>. ?>
<script type="application/json" id="donneesSuivi"><?= json_encode($graphiques, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
