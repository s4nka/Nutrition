<?php
/**
 * Liste des aliments (recherche, filtres, pagination).
 * Variables : $aliments, $categories, $nutriments (principaux affichés en colonnes : énergie, protéines,
 * glucides, lipides), $recherche, $categorieId, $source, $total, $pagination.
 */
use App\Core\Format;
use App\Models\Aliment;

$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Aliments', null]];
$filtreActif = $recherche !== '' || $categorieId !== null || $source !== '';
// Colonnes affichées : les quatre macronutriments principaux, s'ils existent.
$colonnes = array_values(array_filter($nutriments, fn ($n) => in_array($n->getCode(), ['energie', 'proteines', 'glucides', 'lipides'], true)));
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="titre-page mb-0">Aliments</h1>
    <a href="<?= e(url('aliments/creer')) ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Ajouter un aliment
    </a>
</div>

<form method="get" action="<?= e(BASE_URL . 'index.php') ?>" class="carte barre-filtres mb-3" role="search">
    <input type="hidden" name="route" value="aliments/liste">
    <div class="row g-2 align-items-end">
        <div class="col-lg-5">
            <label for="q" class="form-label">Rechercher</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($recherche) ?>"
                       placeholder="Ex. : semoule, pois chiche…">
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <label for="categorie" class="form-label">Catégorie</label>
            <select class="form-select" id="categorie" name="categorie">
                <option value="">Toutes</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= e((string) $c->getId()) ?>" <?= $c->getId() === $categorieId ? 'selected' : '' ?>>
                        <?= e($c->getNom()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label for="source" class="form-label">Source</label>
            <select class="form-select" id="source" name="source">
                <option value="">Toutes</option>
                <?php foreach (Aliment::SOURCES as $valeur => $libelle): ?>
                    <option value="<?= e($valeur) ?>" <?= $valeur === $source ? 'selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filtrer</button>
            <?php if ($filtreActif): ?>
                <a href="<?= e(url('aliments/liste')) ?>" class="btn btn-outline-secondary" title="Effacer les filtres">
                    <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Effacer les filtres</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($aliments === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'panier'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <?php if ($filtreActif): ?>
            <h2 class="h5">Aucun aliment ne correspond à votre recherche</h2>
            <p class="text-body-secondary">Vérifiez l'orthographe, essayez un mot plus court ou effacez les filtres.</p>
            <a href="<?= e(url('aliments/liste')) ?>" class="btn btn-outline-primary">Effacer les filtres</a>
        <?php else: ?>
            <h2 class="h5">Aucun aliment pour l'instant</h2>
            <p class="text-body-secondary">La table Ciqual n'a pas encore été importée. Vous pouvez aussi ajouter vos propres aliments.</p>
            <a href="<?= e(url('aliments/creer')) ?>" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Ajouter un aliment
            </a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="small text-body-secondary mb-2">
        <?= e(Format::nombre((float) $total, 0)) ?> aliment<?= $total > 1 ? 's' : '' ?> — valeurs pour 100 g (ou 100 ml)
    </p>
    <div class="carte p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col">Aliment</th>
                    <th scope="col" class="d-none d-xl-table-cell">Catégorie</th>
                    <?php foreach ($colonnes as $n): ?>
                        <th scope="col" class="text-end text-nowrap"><?= e($n->getNom()) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($aliments as $a): ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('aliments/voir', ['id' => $a->getId()])) ?>" class="fw-semibold text-decoration-none">
                                <?= e($a->getNom()) ?>
                            </a>
                            <span class="d-block small text-body-secondary">
                                <?php if ($a->estCiqual()): ?>
                                    <span class="badge badge-source-ciqual">Ciqual</span>
                                <?php else: ?>
                                    <span class="badge badge-source-perso">Personnalisé</span>
                                <?php endif; ?>
                                <?php if ($a->getUnite() === 'ml'): ?><span class="ms-1">pour 100 ml</span><?php endif; ?>
                                <span class="d-xl-none ms-1"><?= e($a->getCategorieNom()) ?></span>
                            </span>
                        </td>
                        <td class="d-none d-xl-table-cell small"><?= e($a->getCategorieNom()) ?></td>
                        <?php foreach ($colonnes as $n): ?>
                            <td class="text-end text-nowrap"><?= Format::valeurHtml($a->getValeur($n->getCode()), $n->getUnite()) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php require RACINE . '/app/Views/partials/pagination.php'; ?>
<?php endif; ?>
