<?php
/**
 * Bibliothèque de recettes (cartes avec les apports par portion).
 * Variables : $recettes, $categories, $recherche, $categorieId, $origine, $auteur, $total, $pagination.
 */
use App\Core\Format;
use App\Models\IllustrationPlat;
use App\Models\Recette;

$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Recettes', null]];
$filtreActif = $recherche !== '' || $categorieId !== null || $origine !== '' || $auteur !== '';
// Nutriments affichés sur chaque carte (par portion)
$resume = [['energie', 'Énergie', 'kcal'], ['proteines', 'Protéines', 'g'], ['glucides', 'Glucides', 'g'], ['lipides', 'Lipides', 'g']];
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="titre-page mb-0">Recettes</h1>
    <a href="<?= e(url('recettes/creer')) ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Créer une recette
    </a>
</div>

<form method="get" action="<?= e(BASE_URL . 'index.php') ?>" class="carte barre-filtres mb-3" role="search">
    <input type="hidden" name="route" value="recettes/liste">
    <div class="row g-2 align-items-end">
        <div class="col-lg-4">
            <label for="q" class="form-label">Rechercher</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($recherche) ?>" placeholder="Ex. : couscous, chorba…">
            </div>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label for="categorie" class="form-label">Catégorie</label>
            <select class="form-select" id="categorie" name="categorie">
                <option value="">Toutes</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= e((string) $c->getId()) ?>" <?= $c->getId() === $categorieId ? 'selected' : '' ?>><?= e($c->getNom()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label for="origine" class="form-label">Origine</label>
            <select class="form-select" id="origine" name="origine">
                <option value="">Toutes</option>
                <?php foreach (Recette::ORIGINES as $valeur => $libelle): ?>
                    <option value="<?= e($valeur) ?>" <?= $valeur === $origine ? 'selected' : '' ?>><?= e($libelle) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label for="auteur" class="form-label">Auteur</label>
            <select class="form-select" id="auteur" name="auteur">
                <option value="">Toutes les recettes</option>
                <option value="moi" <?= $auteur === 'moi' ? 'selected' : '' ?>>Mes recettes</option>
            </select>
        </div>
        <div class="col-sm-6 col-lg-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filtrer</button>
            <?php if ($filtreActif): ?>
                <a href="<?= e(url('recettes/liste')) ?>" class="btn btn-outline-secondary" title="Effacer les filtres">
                    <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Effacer les filtres</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($recettes === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'tajine'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <?php if ($filtreActif): ?>
            <h2 class="h5">Aucune recette ne correspond à votre recherche</h2>
            <p class="text-body-secondary">Essayez un autre mot ou effacez les filtres.</p>
            <a href="<?= e(url('recettes/liste')) ?>" class="btn btn-outline-primary">Effacer les filtres</a>
        <?php else: ?>
            <h2 class="h5">Aucune recette pour l'instant</h2>
            <p class="text-body-secondary">Créez la première recette de la bibliothèque : ses apports seront calculés automatiquement.</p>
            <a href="<?= e(url('recettes/creer')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Créer une recette</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="small text-body-secondary mb-2"><?= e((string) $total) ?> recette<?= $total > 1 ? 's' : '' ?> — valeurs pour une portion</p>
    <div class="row g-3 cartes-cascade">
        <?php foreach ($recettes as $r): ?>
            <?php $portion = $r->calculerApportsParPortion(); ?>
            <div class="col-md-6 col-xl-4">
                <article class="carte carte-recette h-100">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <span class="badge badge-categorie"><?= e($r->getCategorieNom()) ?></span>
                        <span class="small text-body-secondary"><?= e(Recette::ORIGINES[$r->getOrigine()]) ?></span>
                    </div>
                    <div class="d-flex align-items-center gap-3 mb-1">
                        <?php // Phase 8F : illustration de la catégorie du plat (décorative). ?>
                        <img src="<?= e(asset(IllustrationPlat::fichier(IllustrationPlat::pour($r->getNom(), $r->getCategorieNom())))) ?>" alt=""
                             width="52" height="52" class="illustration-carte" loading="lazy">
                        <h2 class="h6 mb-0">
                            <a href="<?= e(url('recettes/voir', ['id' => $r->getId()])) ?>" class="stretched-link text-decoration-none titre-recette"><?= e($r->getNom()) ?></a>
                        </h2>
                    </div>
                    <p class="small text-body-secondary mb-3">
                        <i class="bi bi-people me-1" aria-hidden="true"></i><?= e((string) $r->getNbPortions()) ?> portion<?= $r->getNbPortions() > 1 ? 's' : '' ?>
                        <?php if ($r->getTempsPreparation() !== null): ?>
                            · <i class="bi bi-clock me-1" aria-hidden="true"></i><?= e((string) $r->getTempsPreparation()) ?> min
                        <?php endif; ?>
                        · <?= e($r->getAuteurNom()) ?>
                    </p>
                    <dl class="apports-carte mb-0">
                        <?php foreach ($resume as [$code, $libelle, $unite]): ?>
                            <div>
                                <dt><?= e($libelle) ?></dt>
                                <dd>
                                    <?= Format::valeurHtml($portion->get($code), $unite) ?>
                                    <?php if (!$portion->estComplet($code)): ?>
                                        <span class="marque-incomplet" title="Estimation incomplète">*</span>
                                    <?php endif; ?>
                                </dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="small text-body-secondary mt-2 mb-0"><span class="marque-incomplet">*</span> Estimation incomplète : la valeur d'au moins un ingrédient est inconnue.</p>
    <?php require RACINE . '/app/Views/partials/pagination.php'; ?>
<?php endif; ?>
