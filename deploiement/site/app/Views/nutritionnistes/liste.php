<?php
/**
 * Liste des nutritionnistes (chef).
 * Variables : $nutritionnistes, $recherche, $etat, $total, $pagination.
 */
use App\Core\Format;

$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Nutritionnistes', null]];
$filtreActif = $recherche !== '' || $etat !== '';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="titre-page mb-0">Nutritionnistes</h1>
    <a href="<?= e(url('nutritionnistes/creer')) ?>" class="btn btn-primary">
        <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Ajouter un nutritionniste
    </a>
</div>

<form method="get" action="<?= e(BASE_URL . 'index.php') ?>" class="carte barre-filtres mb-3" role="search">
    <input type="hidden" name="route" value="nutritionnistes/liste">
    <div class="row g-2 align-items-end">
        <div class="col-md-6">
            <label for="q" class="form-label">Rechercher</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($recherche) ?>"
                       placeholder="Nom, prénom ou e-mail">
            </div>
        </div>
        <div class="col-md-3">
            <label for="etat" class="form-label">État du compte</label>
            <select class="form-select" id="etat" name="etat">
                <option value="" <?= $etat === '' ? 'selected' : '' ?>>Tous</option>
                <option value="actif" <?= $etat === 'actif' ? 'selected' : '' ?>>Actifs</option>
                <option value="inactif" <?= $etat === 'inactif' ? 'selected' : '' ?>>Désactivés</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filtrer</button>
            <?php if ($filtreActif): ?>
                <a href="<?= e(url('nutritionnistes/liste')) ?>" class="btn btn-outline-secondary" title="Effacer les filtres">
                    <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Effacer les filtres</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($nutritionnistes === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'personnes'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <?php if ($filtreActif): ?>
            <h2 class="h5">Aucun nutritionniste ne correspond à votre recherche</h2>
            <p class="text-body-secondary">Essayez un autre nom ou effacez les filtres.</p>
            <a href="<?= e(url('nutritionnistes/liste')) ?>" class="btn btn-outline-primary">Effacer les filtres</a>
        <?php else: ?>
            <h2 class="h5">Aucun nutritionniste pour l'instant</h2>
            <p class="text-body-secondary">Créez le compte des membres de votre équipe.</p>
            <a href="<?= e(url('nutritionnistes/creer')) ?>" class="btn btn-primary">
                <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Ajouter un nutritionniste
            </a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="small text-body-secondary mb-2"><?= e((string) $total) ?> nutritionniste<?= $total > 1 ? 's' : '' ?></p>
    <div class="carte p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col">Nom</th>
                    <th scope="col">E-mail</th>
                    <th scope="col" class="d-none d-md-table-cell">Spécialité</th>
                    <th scope="col" class="d-none d-lg-table-cell">Dernière connexion</th>
                    <th scope="col">État</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($nutritionnistes as $n): ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('nutritionnistes/voir', ['id' => $n->getId()])) ?>" class="fw-semibold text-decoration-none">
                                <?= e($n->getNom() . ' ' . $n->getPrenom()) ?>
                            </a>
                        </td>
                        <td><?= e($n->getEmail()) ?></td>
                        <td class="d-none d-md-table-cell"><?= e($n->getSpecialite() ?? Format::INCONNU) ?></td>
                        <td class="d-none d-lg-table-cell">
                            <?= e($n->getDerniereConnexion() === null ? 'Jamais' : Format::dateHeure($n->getDerniereConnexion())) ?>
                        </td>
                        <td>
                            <?php if ($n->estActif()): ?>
                                <span class="badge badge-etat badge-actif">Actif</span>
                            <?php else: ?>
                                <span class="badge badge-etat badge-inactif">Désactivé</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('nutritionnistes/voir', ['id' => $n->getId()])) ?>" class="btn btn-sm btn-outline-secondary" title="Voir la fiche">
                                <i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">Voir la fiche de <?= e($n->getNomComplet()) ?></span>
                            </a>
                            <a href="<?= e(url('nutritionnistes/modifier', ['id' => $n->getId()])) ?>" class="btn btn-sm btn-outline-primary" title="Modifier">
                                <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifier <?= e($n->getNomComplet()) ?></span>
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
