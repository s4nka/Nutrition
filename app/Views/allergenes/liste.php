<?php
/**
 * Paramètres : familles d'allergènes (chef, phase 8D).
 * Variables : $familles (Allergene[]).
 */
$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Paramètres'], ['Allergènes', null]];
$recherche = trim((string) ($_GET['q'] ?? ''));
$visibles = $recherche === '' ? $familles : array_values(array_filter(
    $familles,
    fn ($f) => mb_stripos($f->getNom() . ' ' . $f->getSynonymes(), $recherche) !== false
));
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="titre-page mb-0">Familles d'allergènes</h1>
    <a href="<?= e(url('allergenes/creer')) ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Ajouter une famille
    </a>
</div>
<p class="text-body-secondary">
    Quand un patient déclare une famille (par exemple « Arachides »), <strong>tous les aliments de la famille</strong>
    sont exclus pour lui (RG26) : les recettes qui en contiennent sont signalées au nutritionniste.
    Les 14 allergènes <strong>majeurs</strong> sont ceux du règlement (UE) n° 1169/2011 ;
    les synonymes servent seulement à la recherche (« cacahuète » trouve « Arachides »).
</p>

<form method="get" action="<?= e(BASE_URL . 'index.php') ?>" class="carte barre-filtres mb-3" role="search">
    <input type="hidden" name="route" value="allergenes/liste">
    <div class="row g-2 align-items-end">
        <div class="col-sm-8 col-md-6">
            <label for="q" class="form-label">Rechercher une famille</label>
            <input type="search" class="form-control" id="q" name="q" value="<?= e($recherche) ?>" placeholder="Nom ou synonyme : lait, blé…">
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search me-1" aria-hidden="true"></i> Rechercher</button>
        </div>
    </div>
</form>

<?php if ($visibles === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'feuille'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <h2 class="h5"><?= $familles === [] ? 'Aucune famille d\'allergènes pour l\'instant' : 'Aucune famille ne correspond à « ' . e($recherche) . ' »' ?></h2>
        <p class="text-body-secondary">Les familles regroupent les aliments à exclure pour un patient allergique.</p>
        <a href="<?= e(url('allergenes/creer')) ?>" class="btn btn-primary">Ajouter une famille</a>
    </div>
<?php else: ?>
    <div class="carte p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col">Famille</th>
                    <th scope="col">Type</th>
                    <th scope="col" class="d-none d-md-table-cell">Synonymes</th>
                    <th scope="col" class="text-end">Aliments</th>
                    <th scope="col" class="text-end">Patients</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($visibles as $f): ?>
                    <tr>
                        <td><a href="<?= e(url('allergenes/voir', ['id' => $f->getId()])) ?>" class="fw-semibold text-decoration-none"><?= e($f->getNom()) ?></a></td>
                        <td><span class="badge <?= $f->estMajeur() ? 'badge-allergene-majeur' : 'badge-allergene-famille' ?>"><?= e($f->getBadge()) ?></span></td>
                        <td class="d-none d-md-table-cell small text-body-secondary"><?= e($f->getSynonymes() ?? '—') ?></td>
                        <td class="text-end"><?= e((string) $f->getNbAliments()) ?></td>
                        <td class="text-end"><?= e((string) $f->getNbPatients()) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('allergenes/voir', ['id' => $f->getId()])) ?>" class="btn btn-sm btn-outline-primary" title="Voir les aliments">
                                <i class="bi bi-list-ul" aria-hidden="true"></i><span class="visually-hidden">Voir les aliments de <?= e($f->getNom()) ?></span>
                            </a>
                            <a href="<?= e(url('allergenes/modifier', ['id' => $f->getId()])) ?>" class="btn btn-sm btn-outline-primary" title="Modifier">
                                <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifier <?= e($f->getNom()) ?></span>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <p class="small text-body-secondary mt-2"><?= e((string) count($visibles)) ?> famille<?= count($visibles) > 1 ? 's' : '' ?>.</p>
<?php endif; ?>
