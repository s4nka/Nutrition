<?php
/**
 * Espace patient — « Programme proposé » (phase 8C) : le patient lit le programme que son
 * nutritionniste lui propose, signale les plats qui ne lui conviennent pas, puis l'accepte
 * ou demande des modifications. Mobile d'abord.
 *
 * Variables : $programme, $enAttente (bool : proposé, il attend la réponse ; sinon « à revoir »),
 *             $semaines, $numero, $jours (PropositionController::donneesJour()),
 *             $resume (plats signalés, pas encore envoyés), $commentaire (brouillon du commentaire),
 *             $dernierRetour (?RetourProgramme), $concurrent (?Programme actif qui sera terminé, RG09),
 *             $nutritionniste (?Nutritionniste), $motifs (code => libellé).
 *
 * Les boutons « Ce plat ne me convient pas » / « Annuler » sont gérés par
 * assets/js/programme-propose.js (fetch + jeton CSRF ; textes insérés avec textContent).
 */
use App\Core\Csrf;
use App\Core\Format;
use App\Models\AvisRepas;
use App\Models\Programme;

$pr = $programme;
$objectifs = [['energie', 'kcal', 'Énergie'], ['proteines', 'g', 'Protéines'], ['glucides', 'g', 'Glucides'], ['lipides', 'g', 'Lipides']];
$aObjectif = array_filter($pr->getObjectifs(), fn ($v) => $v !== null) !== [];

// RG09 : la confirmation d'acceptation nomme le programme actif qui sera terminé.
$messageAcceptation = 'Accepter le programme « ' . $pr->getTitre() . ' » ? Il deviendra votre programme du '
    . Format::date($pr->getDateDebut()) . ' au ' . Format::date($pr->getDateFin()) . '.';
if ($concurrent !== null) {
    $messageAcceptation .= ' Votre programme actuel, « ' . $concurrent->getTitre() . ' », sera terminé et rejoindra votre historique.';
}
if ($resume !== []) {
    $messageAcceptation .= ' Vos remarques sur ' . count($resume) . ' plat' . (count($resume) > 1 ? 's' : '') . ' seront transmises à votre nutritionniste, pour information.';
}
?>
<a href="<?= e(url('patient/aujourdhui')) ?>" class="lien-retour"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Aujourd'hui</a>
<p class="text-body-secondary small mb-1">
    <?= $enAttente ? 'Programme proposé' : 'Demande de modifications envoyée' ?>
    <?php if ($nutritionniste !== null): ?>par <?= e($nutritionniste->getNomComplet()) ?><?php endif; ?>
</p>
<h1 class="titre-page mb-1"><?= e($pr->getTitre()) ?></h1>
<p class="text-body-secondary small mb-3">
    Du <?= e(Format::dateLongue($pr->getDateDebut())) ?> au <?= e(Format::dateLongue($pr->getDateFin())) ?>
</p>

<?php if ($enAttente): ?>
    <section class="carte bandeau-proposition mb-3" aria-labelledby="titreExplication">
        <h2 class="h6" id="titreExplication"><i class="bi bi-info-circle text-primary me-1" aria-hidden="true"></i>Comment ça marche ?</h2>
        <ol class="small mb-0 ps-3">
            <li>Parcourez les semaines et ouvrez un plat pour voir ses ingrédients.</li>
            <li>Si un plat ne vous convient pas, touchez « Ce plat ne me convient pas » et dites pourquoi.</li>
            <li>En bas de la page : <strong>acceptez</strong> le programme, ou <strong>demandez des modifications</strong> à votre nutritionniste.</li>
        </ol>
        <p class="small text-body-secondary mb-0 mt-2">Le programme ne commence à compter qu'une fois accepté : les repas d'avant votre acceptation ne seront pas suivis.</p>
    </section>
<?php else: ?>
    <section class="carte bandeau-proposition bandeau-proposition-attente mb-3" role="status">
        <p class="mb-1 fw-semibold"><i class="bi bi-hourglass-split text-primary me-1" aria-hidden="true"></i>Votre nutritionniste prépare une nouvelle version</p>
        <p class="small mb-0">
            <?php if ($dernierRetour !== null): ?>
                Demande envoyée le <?= e(Format::dateHeure($dernierRetour->getDateRetour())) ?>.
            <?php endif; ?>
            Vous recevrez la nouvelle proposition ici, sur « Aujourd'hui ».
        </p>
        <?php if ($dernierRetour !== null && $dernierRetour->getCommentaire() !== null): ?>
            <p class="small mb-0 mt-2 texte-multiligne"><strong>Votre commentaire :</strong> <?= e($dernierRetour->getCommentaire()) ?></p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($aObjectif): ?>
    <p class="small mb-3">
        <span class="fw-semibold text-body-secondary me-1">Objectifs par jour :</span>
        <?php foreach ($objectifs as [$code, $unite, $libelle]): ?>
            <?php if ($pr->getObjectif($code) !== null): ?>
                <span class="pastille-objectif"><?= e($libelle) ?> <strong><?= e(Format::quantite($pr->getObjectif($code), $unite)) ?></strong></span>
            <?php endif; ?>
        <?php endforeach; ?>
    </p>
<?php endif; ?>
<?php if ($pr->getRemarques() !== null): ?>
    <p class="small mb-3 texte-multiligne"><i class="bi bi-chat-left-text text-primary me-1" aria-hidden="true"></i><?= e($pr->getRemarques()) ?></p>
<?php endif; ?>

<!-- Navigation par semaine (liens : fonctionne sans JavaScript) -->
<nav class="navigation-semaines-patient mb-3" aria-label="Semaines du programme">
    <?php if ($numero > 1): ?>
        <a class="btn btn-outline-secondary" href="<?= e(url('patient/programme-propose', ['id' => $pr->getId(), 'semaine' => $numero - 1])) ?>" aria-label="Semaine précédente">
            <i class="bi bi-chevron-left" aria-hidden="true"></i>
        </a>
    <?php else: ?>
        <span class="btn btn-outline-secondary disabled" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
    <?php endif; ?>
    <span class="semaine-courante"><?= e($semaines[$numero]['libelle']) ?></span>
    <?php if ($numero < count($semaines)): ?>
        <a class="btn btn-outline-secondary" href="<?= e(url('patient/programme-propose', ['id' => $pr->getId(), 'semaine' => $numero + 1])) ?>" aria-label="Semaine suivante">
            <i class="bi bi-chevron-right" aria-hidden="true"></i>
        </a>
    <?php else: ?>
        <span class="btn btn-outline-secondary disabled" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
    <?php endif; ?>
</nav>

<?php if ($enAttente): ?>
    <div id="examenProgramme" hidden
         data-url-signaler="<?= e(url('patient/signaler-repas-json')) ?>"
         data-url-annuler="<?= e(url('patient/annuler-signalement-json')) ?>"
         data-jeton="<?= e(Csrf::jeton()) ?>"></div>
<?php endif; ?>

<?php foreach ($jours as $jour): ?>
    <section class="carte carte-jour-patient mb-3" aria-labelledby="jour-<?= e($jour['date']) ?>">
        <h2 class="h6 mb-2" id="jour-<?= e($jour['date']) ?>"><?= e($jour['libelle']) ?></h2>
        <?php if ($jour['types'] === []): ?>
            <p class="small text-body-secondary mb-0">Aucun repas prévu ce jour-là.</p>
        <?php endif; ?>
        <?php foreach ($jour['types'] as $type): ?>
            <h3 class="titre-type-repas-petit type-repas-<?= e($type['code']) ?>"><span class="point-type-repas" aria-hidden="true"></span><?= e($type['libelle']) ?></h3>
            <?php foreach ($type['repas'] as $carte): ?>
                <?php $signale = $carte['signalement'] !== null; ?>
                <article class="repas-patient repas-propose<?= $signale ? ' repas-signale' : '' ?>" data-repas-propose="<?= e((string) $carte['id']) ?>" data-nom="<?= e($carte['nom']) ?>">
                    <div class="repas-patient-entete">
                        <a href="<?= e($carte['url']) ?>" class="repas-patient-nom"><?= e($carte['nom']) ?></a>
                        <span class="badge badge-signalement<?= $signale ? '' : ' d-none' ?>" data-badge-signalement>
                            <i class="bi bi-hand-thumbs-down" aria-hidden="true"></i> Signalé
                        </span>
                    </div>
                    <p class="repas-patient-detail mb-1">
                        <strong><?= e($carte['portions']) ?></strong> · <?= e($carte['energie']) ?>
                        <span class="d-block small text-body-secondary"><?= e($carte['macros']) ?></span>
                    </p>
                    <?php if ($carte['remarque'] !== null): ?>
                        <p class="repas-patient-remarque mb-1"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>Conseil : <?= e($carte['remarque']) ?></p>
                    <?php endif; ?>
                    <?php if ($carte['alerte'] !== null): ?>
                        <p class="alert <?= $carte['alerte_niveau'] === 'allergie' ? 'alert-danger' : 'alert-warning' ?> alerte-conflit alerte-conflit-<?= e($carte['alerte_niveau']) ?> small py-2 px-3 mb-2" role="note">
                            <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i><?= e($carte['alerte']) ?>
                        </p>
                    <?php endif; ?>
                    <p class="texte-signalement small mb-1<?= $signale ? '' : ' d-none' ?>" data-texte-signalement>
                        <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i><span data-texte><?= e($carte['signalement']) ?></span>
                    </p>
                    <?php if ($enAttente): ?>
                        <div class="d-flex flex-wrap gap-2 mt-1">
                            <button type="button" class="btn btn-outline-warning btn-signaler" data-signaler>
                                <i class="bi bi-hand-thumbs-down me-1" aria-hidden="true"></i>
                                <span data-libelle-signaler><?= $signale ? 'Changer la raison' : 'Ce plat ne me convient pas' ?></span>
                            </button>
                            <button type="button" class="btn btn-link btn-sm<?= $signale ? '' : ' d-none' ?>" data-annuler-signalement>Annuler le signalement</button>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </section>
<?php endforeach; ?>

<?php if ($enAttente): ?>
    <!-- Réponse du patient -->
    <section class="carte reponse-proposition mb-3" aria-labelledby="titreReponse">
        <h2 class="h5" id="titreReponse"><i class="bi bi-reply text-primary me-1" aria-hidden="true"></i>Ma réponse</h2>

        <p class="small mb-1 fw-semibold">Plats signalés : <span id="nombreSignalements"><?= e((string) count($resume)) ?></span></p>
        <?php if ($resume !== []): ?>
            <ul class="small liste-signalements mb-2">
                <?php foreach ($resume as $s): ?>
                    <li><strong><?= e($s['nom']) ?></strong> — <?= e($s['quand']) ?> : <?= e($s['texte']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="small text-body-secondary mb-2" id="aucunSignalement">Aucun pour l'instant. Utilisez « Ce plat ne me convient pas » sur un repas, dans n'importe quelle semaine.</p>
        <?php endif; ?>
        <p class="small text-body-secondary d-none" id="signalementsModifies">La liste sera mise à jour au prochain affichage de la page.</p>

        <form method="post" action="<?= e(url('patient/accepter-programme', ['id' => $pr->getId()])) ?>" class="mb-4"
              data-confirmation="<?= e($messageAcceptation) ?>" data-confirmation-bouton="Accepter le programme">
            <?= Csrf::champ() ?>
            <input type="hidden" name="tour" value="<?= e((string) $pr->getNumeroTour()) ?>">
            <button type="submit" class="btn btn-primary btn-lg w-100">
                <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Accepter le programme
            </button>
            <?php if ($concurrent !== null): ?>
                <p class="small text-warning-emphasis mt-2 mb-0">
                    <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>
                    Votre programme actuel, « <?= e($concurrent->getTitre()) ?> », sera terminé si vous acceptez celui-ci.
                </p>
            <?php endif; ?>
        </form>

        <form method="post" action="<?= e(url('patient/demander-modifications', ['id' => $pr->getId()])) ?>"
              data-confirmation="Envoyer votre demande de modifications à votre nutritionniste ? Le programme ne commencera pas tant que vous ne l'aurez pas accepté."
              data-confirmation-bouton="Envoyer ma demande">
            <?= Csrf::champ() ?>
            <input type="hidden" name="tour" value="<?= e((string) $pr->getNumeroTour()) ?>">
            <label for="commentaireGeneral" class="form-label fw-semibold">Demander des modifications</label>
            <textarea class="form-control mb-1" id="commentaireGeneral" name="commentaire" rows="3"
                      maxlength="<?= e((string) Programme::COMMENTAIRE_MAX) ?>"
                      placeholder="Ex. : je travaille le soir, je préfère des dîners légers et rapides…"><?= e($commentaire) ?></textarea>
            <div class="form-text mb-2">Commentaire général, facultatif si vous avez signalé au moins un plat (<?= e(Format::nombre(Programme::COMMENTAIRE_MAX, 0)) ?> caractères au plus).</div>
            <button type="submit" class="btn btn-outline-primary btn-lg w-100">
                <i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Demander des modifications
            </button>
        </form>
    </section>

    <!-- Fenêtre « Ce plat ne me convient pas » -->
    <div class="modal fade" id="modalSignalement" tabindex="-1" aria-labelledby="modalSignalementTitre" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="formSignalement" novalidate>
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title fs-5" id="modalSignalementTitre">Ce plat ne me convient pas</h2>
                        <p class="small text-body-secondary mb-0" id="signalementContexte"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6">Pourquoi ? <span class="obligatoire" aria-hidden="true">*</span></legend>
                        <?php foreach ($motifs as $code => $libelle): ?>
                            <div class="form-check choix-motif">
                                <input class="form-check-input" type="radio" name="motif" id="motif-<?= e($code) ?>" value="<?= e($code) ?>" required>
                                <label class="form-check-label" for="motif-<?= e($code) ?>"><?= e($libelle) ?></label>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                    <label for="precisionSignalement" class="form-label">Précision <span class="small text-body-secondary">(obligatoire pour « Autre raison »)</span></label>
                    <input type="text" class="form-control" id="precisionSignalement" name="precision" maxlength="<?= e((string) AvisRepas::PRECISION_MAX) ?>"
                           placeholder="Ex. : je n'aime pas les navets">
                    <div class="invalid-feedback d-block" id="erreurSignalement" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Signaler ce plat</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="toast-container position-fixed start-50 translate-middle-x zone-toasts-patient p-3" id="zoneToasts" aria-live="polite" aria-atomic="false"></div>
