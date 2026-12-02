<?php
/**
 * Liste des programmes : ceux des patients suivis (tous pour le chef), filtres statut, patient et recherche.
 * Variables : $programmes, $estChef, $recherche, $statut, $patientFiltre (?Patient), $total, $pagination.
 */
use App\Core\Format;
use App\Models\Programme;

$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Programmes', null]];
$filtreActif = $recherche !== '' || $statut !== '' || $patientFiltre !== null;
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="titre-page mb-0">Programmes</h1>
    <a href="<?= e(url('patients/liste')) ?>" class="btn btn-outline-primary">
        <i class="bi bi-person-vcard me-1" aria-hidden="true"></i> Créer depuis un dossier patient
    </a>
</div>

<form method="get" action="<?= e(BASE_URL . 'index.php') ?>" class="carte barre-filtres mb-3" role="search">
    <input type="hidden" name="route" value="programmes/liste">
    <?php if ($patientFiltre !== null): ?>
        <input type="hidden" name="patient" value="<?= e((string) $patientFiltre->getId()) ?>">
    <?php endif; ?>
    <div class="row g-2 align-items-end">
        <div class="col-lg-5">
            <label for="q" class="form-label">Rechercher</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($recherche) ?>" placeholder="Nom du patient ou titre du programme">
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <label for="statut" class="form-label">Statut</label>
            <select class="form-select" id="statut" name="statut">
                <option value="">Tous</option>
                <?php foreach (Programme::STATUTS as $valeur => $libelle): ?>
                    <option value="<?= e($valeur) ?>" <?= $valeur === $statut ? 'selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-lg-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filtrer</button>
            <?php if ($filtreActif): ?>
                <a href="<?= e(url('programmes/liste')) ?>" class="btn btn-outline-secondary" title="Effacer les filtres">
                    <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Effacer les filtres</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($patientFiltre !== null): ?>
        <p class="mb-0 mt-2 small">
            <i class="bi bi-funnel me-1" aria-hidden="true"></i>
            Patient : <strong><?= e($patientFiltre->getNomComplet()) ?></strong>
            — <a href="<?= e(url('programmes/liste', array_filter(['q' => $recherche, 'statut' => $statut]))) ?>">voir tous les patients</a>
        </p>
    <?php endif; ?>
</form>

<?php if ($programmes === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'calendrier'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <?php if ($filtreActif): ?>
            <h2 class="h5">Aucun programme ne correspond à votre recherche</h2>
            <p class="text-body-secondary">Essayez un autre nom ou effacez les filtres.</p>
            <a href="<?= e(url('programmes/liste')) ?>" class="btn btn-outline-primary">Effacer les filtres</a>
        <?php else: ?>
            <h2 class="h5">Aucun programme pour l'instant</h2>
            <p class="text-body-secondary">Ouvrez le dossier d'un patient et cliquez sur « Nouveau programme ».</p>
            <a href="<?= e(url('patients/liste')) ?>" class="btn btn-primary"><i class="bi bi-person-vcard me-1" aria-hidden="true"></i> Voir les patients</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="small text-body-secondary mb-2"><?= e((string) $total) ?> programme<?= $total > 1 ? 's' : '' ?></p>
    <div class="carte p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col">Programme</th>
                    <th scope="col">Patient</th>
                    <th scope="col" class="d-none d-md-table-cell">Période</th>
                    <th scope="col" class="d-none d-lg-table-cell">Élaboré par</th>
                    <th scope="col">Statut</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($programmes as $p): ?>
                    <tr>
                        <td><a href="<?= e(url('programmes/voir', ['id' => $p->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($p->getTitre()) ?></a></td>
                        <td><a href="<?= e(url('patients/voir', ['id' => $p->getPatientId()])) ?>" class="text-decoration-none"><?= e($p->getPatientNom()) ?></a></td>
                        <td class="d-none d-md-table-cell text-nowrap small">
                            <?= e(Format::date($p->getDateDebut())) ?> → <?= e(Format::date($p->getDateFin())) ?>
                            <span class="text-body-secondary">(<?= e((string) $p->getNbSemaines()) ?> sem.)</span>
                        </td>
                        <td class="d-none d-lg-table-cell small"><?= e($p->getAuteurNom()) ?></td>
                        <td><span class="badge badge-etat badge-programme-<?= e($p->getStatut()) ?>"><?= e($p->getLibelleStatut()) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php require RACINE . '/app/Views/partials/pagination.php'; ?>
<?php endif; ?>
