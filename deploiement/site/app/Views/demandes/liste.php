<?php
/**
 * Liste des demandes des patients (chef uniquement, RG18).
 * Variables : $demandes (Demande[]), $statut, $type (filtres, '' = tous), $total, $pagination.
 * Ordre : demandes en attente d'abord, la plus ancienne en premier (Demande::rechercher()).
 */
use App\Core\Format;
use App\Models\Demande;

$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Demandes des patients', null]];
$filtreActif = $statut !== '' || $type !== '';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
    <h1 class="titre-page mb-0">Demandes des patients</h1>
</div>
<p class="small text-body-secondary mb-3">
    <i class="bi bi-lock me-1" aria-hidden="true"></i>
    Confidentiel : ces demandes ne sont visibles que par vous et par le patient qui les a écrites, jamais par les nutritionnistes.
</p>

<form method="get" action="<?= e(BASE_URL . 'index.php') ?>" class="carte barre-filtres mb-3" role="search">
    <input type="hidden" name="route" value="demandes/liste">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="statut" class="form-label">Statut</label>
            <select class="form-select" id="statut" name="statut">
                <option value="">Tous</option>
                <?php foreach (Demande::STATUTS as $code => $libelle): ?>
                    <option value="<?= e($code) ?>" <?= $statut === $code ? 'selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-5">
            <label for="type" class="form-label">Type</label>
            <select class="form-select" id="type" name="type">
                <option value="">Tous</option>
                <?php foreach (Demande::TYPES as $code => $libelle): ?>
                    <option value="<?= e($code) ?>" <?= $type === $code ? 'selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filtrer</button>
            <?php if ($filtreActif): ?>
                <a href="<?= e(url('demandes/liste')) ?>" class="btn btn-outline-secondary" title="Effacer les filtres">
                    <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Effacer les filtres</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($demandes === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'enveloppe'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <?php if ($filtreActif): ?>
            <h2 class="h5">Aucune demande ne correspond à ces filtres</h2>
            <p class="text-body-secondary">Essayez un autre statut ou un autre type.</p>
            <a href="<?= e(url('demandes/liste')) ?>" class="btn btn-outline-primary">Effacer les filtres</a>
        <?php else: ?>
            <h2 class="h5">Aucune demande pour l'instant</h2>
            <p class="text-body-secondary">Les patients peuvent vous écrire depuis leur espace (« Demandes »). Leurs messages apparaîtront ici.</p>
            <a href="<?= e(url('patients/liste')) ?>" class="btn btn-outline-primary">Voir tous les patients</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="small text-body-secondary mb-2"><?= e((string) $total) ?> demande<?= $total > 1 ? 's' : '' ?></p>
    <div class="carte p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col">Patient</th>
                    <th scope="col">Type</th>
                    <th scope="col" class="d-none d-md-table-cell">Envoyée le</th>
                    <th scope="col">Statut</th>
                    <th scope="col" class="d-none d-lg-table-cell">Traitée le</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($demandes as $d): ?>
                    <?php // Phase 8E : demande en attente mise en évidence (liseré et point qui « respire » ; le statut reste écrit en toutes lettres). ?>
                    <tr class="<?= $d->estEnAttente() ? 'ligne-nouvelle' : '' ?>">
                        <td>
                            <?php if ($d->estEnAttente()): ?><span class="point-nouveau" aria-hidden="true"></span><?php endif; ?>
                            <a href="<?= e(url('demandes/voir', ['id' => $d->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($d->getPatientNom()) ?></a>
                        </td>
                        <td>
                            <?php if ($d->estInscription()): ?>
                                <span class="badge badge-inscription"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Inscription</span>
                            <?php else: ?>
                                <i class="bi bi-<?= e($d->getIconeType()) ?> text-primary me-1" aria-hidden="true"></i><?= e($d->getLibelleType()) ?>
                            <?php endif; ?>
                        </td>
                        <td class="d-none d-md-table-cell"><?= e(Format::dateHeure($d->getDateCreation())) ?></td>
                        <td><span class="badge badge-etat <?= e($d->getClasseStatut()) ?>"><?= e($d->getLibelleStatut()) ?></span></td>
                        <td class="d-none d-lg-table-cell"><?= e($d->getDateTraitement() === null ? Format::INCONNU : Format::date(substr($d->getDateTraitement(), 0, 10))) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('demandes/voir', ['id' => $d->getId()])) ?>" class="btn btn-sm <?= $d->estEnAttente() ? 'btn-primary' : 'btn-outline-secondary' ?>">
                                <?= $d->estEnAttente() ? 'Traiter' : 'Consulter' ?><span class="visually-hidden"> la demande de <?= e($d->getPatientNom()) ?></span>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php require RACINE . '/app/Views/partials/pagination.php'; ?>
<?php endif; ?>
