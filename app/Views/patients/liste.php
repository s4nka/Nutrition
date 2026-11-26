<?php
/**
 * « Mes patients » (nutritionniste) ou « Tous les patients » (chef).
 * Variables : $titre, $estChef, $patients, $nutritionnistes, $recherche, $etat, $filtreNutritionniste, $total, $pagination,
 *             $programmesActifs (patient => Programme), $derniersSuivis (patient => date du dernier suivi).
 */
use App\Core\Format;
use App\Models\Patient;

$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], [$titre, null]];
$filtreActif = $recherche !== '' || $etat !== 'actif' || $filtreNutritionniste !== null;
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="titre-page mb-0"><?= e($titre) ?></h1>
    <a href="<?= e(url('patients/creer')) ?>" class="btn btn-primary">
        <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Nouveau patient
    </a>
</div>

<form method="get" action="<?= e(BASE_URL . 'index.php') ?>" class="carte barre-filtres mb-3" role="search">
    <input type="hidden" name="route" value="patients/liste">
    <div class="row g-2 align-items-end">
        <div class="<?= $estChef ? 'col-lg-4' : 'col-lg-6' ?>">
            <label for="q" class="form-label">Rechercher</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($recherche) ?>" placeholder="Nom, prénom ou e-mail">
            </div>
        </div>
        <?php if ($estChef): ?>
            <div class="col-sm-6 col-lg-3">
                <label for="nutritionniste" class="form-label">Nutritionniste</label>
                <select class="form-select" id="nutritionniste" name="nutritionniste">
                    <option value="">Tous</option>
                    <option value="aucun" <?= $filtreNutritionniste === Patient::SANS_NUTRITIONNISTE ? 'selected' : '' ?>>En attente d'affectation</option>
                    <?php foreach ($nutritionnistes as $n): ?>
                        <option value="<?= e((string) $n->getId()) ?>" <?= $n->getId() === $filtreNutritionniste ? 'selected' : '' ?>><?= e($n->getNomComplet()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-sm-6 col-lg-3">
            <label for="etat" class="form-label">Compte</label>
            <select class="form-select" id="etat" name="etat">
                <option value="actif" <?= $etat === 'actif' ? 'selected' : '' ?>>Actifs</option>
                <option value="inactif" <?= $etat === 'inactif' ? 'selected' : '' ?>>Désactivés</option>
                <option value="tous" <?= $etat === 'tous' ? 'selected' : '' ?>>Tous</option>
            </select>
        </div>
        <div class="col-lg-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filtrer</button>
            <?php if ($filtreActif): ?>
                <a href="<?= e(url('patients/liste')) ?>" class="btn btn-outline-secondary" title="Effacer les filtres">
                    <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Effacer les filtres</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($patients === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'personnes'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <?php if ($filtreActif): ?>
            <h2 class="h5">Aucun patient ne correspond à votre recherche</h2>
            <p class="text-body-secondary">Essayez un autre nom ou effacez les filtres.</p>
            <a href="<?= e(url('patients/liste')) ?>" class="btn btn-outline-primary">Effacer les filtres</a>
        <?php else: ?>
            <h2 class="h5">Aucun patient pour l'instant</h2>
            <p class="text-body-secondary">Créez le dossier de votre premier patient : il recevra ses identifiants de connexion.</p>
            <a href="<?= e(url('patients/creer')) ?>" class="btn btn-primary"><i class="bi bi-person-plus me-1" aria-hidden="true"></i> Nouveau patient</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="small text-body-secondary mb-2"><?= e((string) $total) ?> patient<?= $total > 1 ? 's' : '' ?></p>
    <div class="carte p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col">Nom</th>
                    <th scope="col" class="text-end">Âge</th>
                    <th scope="col" class="d-none d-md-table-cell">Objectif</th>
                    <?php if ($estChef): ?><th scope="col" class="d-none d-lg-table-cell">Nutritionniste</th><?php endif; ?>
                    <th scope="col" class="d-none d-lg-table-cell">Programme actif</th>
                    <th scope="col" class="d-none d-xl-table-cell">Dernier suivi</th>
                    <th scope="col">Compte</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($patients as $p): ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('patients/voir', ['id' => $p->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($p->getNom() . ' ' . $p->getPrenom()) ?></a>
                            <?php if ($p->getAllergies() !== null || isset($patientsAvecExclusions[$p->getId()])): ?>
                                <i class="bi bi-exclamation-triangle-fill text-accent ms-1" title="Allergies ou aliments à éviter" aria-label="Allergies ou aliments à éviter"></i>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap"><?= e($p->getAge() === null ? Format::INCONNU : $p->getAge() . ' ans') ?></td>
                        <td class="d-none d-md-table-cell"><?= e($p->getObjectif() === null ? Format::INCONNU : Patient::OBJECTIFS[$p->getObjectif()]) ?></td>
                        <?php if ($estChef): ?>
                            <td class="d-none d-lg-table-cell small">
                                <?php if ($p->estInscriptionRefusee()): ?>
                                    <span class="badge badge-etat badge-demande-refusee">Inscription refusée</span>
                                <?php elseif ($p->estEnAttenteAffectation()): ?>
                                    <span class="badge badge-etat badge-demande-attente">Inscription en attente</span>
                                <?php else: ?>
                                    <?= e($p->getNutritionnisteNom()) ?>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td class="d-none d-lg-table-cell small">
                            <?php if (isset($programmesActifs[$p->getId()])): ?>
                                <?php $actif = $programmesActifs[$p->getId()]; ?>
                                <a href="<?= e(url('programmes/voir', ['id' => $actif->getId()])) ?>" class="text-decoration-none"><?= e($actif->getTitre()) ?></a>
                                <span class="d-block text-body-secondary">jusqu'au <?= e(Format::date($actif->getDateFin())) ?></span>
                            <?php else: ?>
                                <span class="text-body-secondary"><?= e(Format::INCONNU) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="d-none d-xl-table-cell small text-nowrap">
                            <?php if (isset($derniersSuivis[$p->getId()])): ?>
                                <?= e(Format::dateHeure($derniersSuivis[$p->getId()])) ?>
                            <?php else: ?>
                                <span class="text-body-secondary"><?= e(Format::INCONNU) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($p->estActif()): ?>
                                <span class="badge badge-etat badge-actif">Actif</span>
                            <?php else: ?>
                                <span class="badge badge-etat badge-inactif">Désactivé</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php require RACINE . '/app/Views/partials/pagination.php'; ?>
<?php endif; ?>
