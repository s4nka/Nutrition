<?php
/**
 * Espace patient — « Mes demandes » : les demandes du patient au nutritionniste responsable,
 * avec leur statut et la réponse du chef (RG18 : le patient ne voit que les siennes).
 * Variables : $demandes (Demande[]), $changementEnAttente (bool),
 *             $peutEcrire (bool : faux tant qu'aucun nutritionniste n'est attribué, RG22).
 */
use App\Core\Format;
use App\Models\Demande;
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
    <h1 class="titre-page mb-0">Mes demandes</h1>
    <?php if ($peutEcrire): ?>
        <a href="<?= e(url('patient/nouvelle-demande')) ?>" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Nouvelle demande
        </a>
    <?php endif; ?>
</div>
<?php if (!$peutEcrire): ?>
    <p class="alert alert-info small">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        Vous pourrez écrire une demande au responsable quand un nutritionniste vous aura été attribué.
    </p>
<?php endif; ?>
<p class="text-body-secondary small mb-3">
    <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>
    Vos demandes sont <strong>confidentielles</strong> : seul le nutritionniste responsable de la clinique les lit.
    Votre nutritionniste n'y a pas accès.
</p>

<?php if ($demandes === []): ?>
    <div class="etat-vide carte">
        <?php $illustration = 'enveloppe'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <h2 class="h5">Aucune demande pour l'instant</h2>
        <p class="text-body-secondary">
            Le suivi ne vous convient pas, ou vous avez un problème à signaler ?
            Écrivez au nutritionniste responsable : il vous répondra ici.
        </p>
        <?php if ($peutEcrire): ?>
            <a href="<?= e(url('patient/nouvelle-demande')) ?>" class="btn btn-primary">
                <i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Écrire une demande
            </a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <?php foreach ($demandes as $d): ?>
        <article class="carte carte-demande mb-3">
            <div class="entete-demande mb-2">
                <h2 class="h6 mb-0">
                    <i class="bi bi-<?= e($d->getIconeType()) ?> text-primary me-1" aria-hidden="true"></i><?= e($d->getLibelleType()) ?>
                </h2>
                <span class="badge badge-etat <?= e($d->getClasseStatut()) ?>"><?= e($d->getLibelleStatut()) ?></span>
            </div>
            <p class="small text-body-secondary mb-2">Envoyée le <?= e(Format::dateHeure($d->getDateCreation())) ?></p>
            <?php if ($d->getMotif() !== ''): ?>
                <div class="bloc-message texte-multiligne mb-2"><?= e($d->getMotif()) ?></div>
            <?php elseif ($d->estInscription()): ?>
                <p class="small text-body-secondary mb-2">Aucun motif de consultation indiqué.</p>
            <?php endif; ?>
            <?php if ($d->attribueUnNutritionniste() && $d->getNutritionnisteSouhaiteNom() !== null): ?>
                <p class="small mb-2">Nutritionniste souhaité : <strong><?= e($d->getNutritionnisteSouhaiteNom()) ?></strong></p>
            <?php endif; ?>

            <?php if ($d->estEnAttente()): ?>
                <p class="small mb-0 text-body-secondary">
                    <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>
                    Votre demande a bien été reçue. Le nutritionniste responsable vous répondra sur cette page.
                </p>
            <?php else: ?>
                <div class="<?= $d->getStatut() === Demande::STATUT_REFUSEE ? 'bloc-reponse bloc-reponse-refus' : 'bloc-reponse' ?>">
                    <p class="small fw-semibold mb-1">
                        Réponse de <?= e($d->getTraiteeParNom()) ?>, le <?= e(Format::date(substr((string) $d->getDateTraitement(), 0, 10))) ?>
                    </p>
                    <?php if ($d->getReponse() !== null): ?>
                        <p class="mb-0 texte-multiligne"><?= e($d->getReponse()) ?></p>
                    <?php elseif ($d->estInscription() && $d->getStatut() === Demande::STATUT_ACCEPTEE): ?>
                        <p class="mb-0">Votre inscription est validée : un nutritionniste vous suit désormais (voir « Mon compte »).</p>
                    <?php elseif ($d->estChangement()): ?>
                        <p class="mb-0">Votre demande a été acceptée : vous êtes maintenant suivi(e) par un nouveau nutritionniste (voir « Mon compte »).</p>
                    <?php else: ?>
                        <p class="mb-0">Votre demande a été prise en compte par le responsable.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
<?php endif; ?>
