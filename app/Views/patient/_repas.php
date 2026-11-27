<?php
/**
 * Carte d'un repas dans l'espace patient (incluse par aujourdhui.php, programme.php et repas.php).
 *
 * Variables : $carte (tableau préparé par EspacePatientController::donneesRepas()),
 *             $avecBoutons (bool : afficher les boutons de suivi si le repas est saisissable),
 *             $avecLien (bool : le nom du plat mène à la fiche du repas).
 *
 * Les boutons Réalisé / Partiellement / Non réalisé et « Ajouter un commentaire » sont
 * gérés par assets/js/suivi-patient.js (fetch, sans rechargement de la page).
 * Ils n'apparaissent que si RG12 le permet ($carte['raison'] === null).
 */
use App\Models\SuiviRepas;

$suivi = $carte['suivi'];
$saisissable = $carte['raison'] === null;
?>
<article class="repas-patient" data-repas="<?= e((string) $carte['id']) ?>">
    <div class="repas-patient-entete">
        <?php if (isset($carte['illustration'])): ?>
            <img src="<?= e(asset($carte['illustration'])) ?>" alt="" width="44" height="44" class="illustration-repas" loading="lazy">
        <?php endif; ?>
        <?php if ($avecLien): ?>
            <a href="<?= e($carte['url']) ?>" class="repas-patient-nom"><?= e($carte['nom']) ?></a>
        <?php else: ?>
            <span class="repas-patient-nom">Mon suivi</span>
        <?php endif; ?>
        <span class="badge badge-suivi <?= $suivi !== null ? 'badge-suivi-' . e($suivi->getStatut()) : '' ?>" data-badge-suivi>
            <?php if ($suivi !== null): ?>
                <i class="bi bi-<?= e($suivi->getIcone()) ?>" aria-hidden="true"></i> <?= e($suivi->getLibelleStatut()) ?>
            <?php elseif ($saisissable): ?>
                À renseigner
            <?php elseif ($carte['avant_acceptation'] && !$carte['futur']): ?>
                Avant l'acceptation
            <?php elseif ($carte['futur']): ?>
                À venir
            <?php else: ?>
                Non renseigné
            <?php endif; ?>
        </span>
    </div>
    <p class="repas-patient-detail mb-1">
        <strong><?= e($carte['portions']) ?></strong> · <?= e($carte['energie']) ?>
        <span class="d-block small text-body-secondary"><?= e($carte['macros']) ?></span>
    </p>
    <?php if ($carte['remarque'] !== null): ?>
        <p class="repas-patient-remarque mb-1"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>Conseil : <?= e($carte['remarque']) ?></p>
    <?php endif; ?>
    <?php if (($carte['alerte'] ?? null) !== null): ?>
        <?php // Phase 8D (RG27) : le plat contient une allergie ou exclusion déclarée. ?>
        <p class="alert <?= $carte['alerte_niveau'] === 'allergie' ? 'alert-danger' : 'alert-warning' ?> alerte-conflit alerte-conflit-<?= e($carte['alerte_niveau']) ?> small py-2 px-3 mb-2" role="note">
            <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i><?= e($carte['alerte']) ?>
        </p>
    <?php endif; ?>
    <p class="repas-patient-commentaire mb-1 <?= ($suivi?->getCommentaire() ?? null) === null ? 'd-none' : '' ?>" data-commentaire>
        <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Mon commentaire : <span data-commentaire-texte><?= e($suivi?->getCommentaire()) ?></span>
    </p>

    <?php if ($avecBoutons && $saisissable): ?>
        <div class="boutons-suivi" role="group" aria-label="Avez-vous mangé « <?= e($carte['nom']) ?> » ?">
            <?php foreach (SuiviRepas::STATUTS as $code => $libelle): ?>
                <?php $actif = $suivi !== null && $suivi->getStatut() === $code; ?>
                <button type="button" class="btn btn-suivi btn-suivi-<?= e($code) ?><?= $actif ? ' active' : '' ?>"
                        data-statut="<?= e($code) ?>" aria-pressed="<?= $actif ? 'true' : 'false' ?>">
                    <i class="bi bi-<?= e(SuiviRepas::ICONES[$code]) ?>" aria-hidden="true"></i>
                    <span><?= e($libelle) ?></span>
                </button>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-link btn-sm px-0 mt-1" data-ouvrir-commentaire
                data-nom="<?= e($carte['nom']) ?>" data-statut-actuel="<?= e($suivi?->getStatut()) ?>">
            <i class="bi bi-chat-dots me-1" aria-hidden="true"></i><?= ($suivi?->getCommentaire() ?? null) === null ? 'Ajouter un commentaire' : 'Modifier mon commentaire' ?>
        </button>
    <?php elseif ($avecBoutons && !$saisissable && $suivi === null && !$carte['futur']): ?>
        <p class="small text-body-secondary mb-0"><?= e($carte['raison']) ?></p>
    <?php endif; ?>
</article>
