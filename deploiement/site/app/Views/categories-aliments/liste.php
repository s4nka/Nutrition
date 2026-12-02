<?php
/**
 * Paramètres : catégories d'aliments (chef) — liste, ajout, renommage et suppression.
 * Variables : $categories, $erreurs (formulaire d'ajout), $nomSaisi.
 */
use App\Core\Csrf;
use App\Core\Format;

$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Paramètres'], ['Catégories d\'aliments', null]];
?>
<h1 class="titre-page">Catégories d'aliments</h1>

<form method="post" action="<?= e(url('categories-aliments/enregistrer')) ?>" class="carte barre-filtres mb-3" novalidate>
    <?= Csrf::champ() ?>
    <label for="nom" class="form-label">Nouvelle catégorie <span class="obligatoire" aria-hidden="true">*</span></label>
    <div class="input-group has-validation">
        <input type="text" class="<?= classeChamp($erreurs, 'nom') ?>" id="nom" name="nom" value="<?= e($nomSaisi) ?>"
               placeholder="Ex. : Produits du terroir algérien" maxlength="150" required <?= decritErreur($erreurs, 'nom') ?>>
        <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Ajouter</button>
        <?= erreurChamp($erreurs, 'nom') ?>
    </div>
</form>

<?php if ($categories === []): ?>
    <div class="carte etat-vide">
        <?php $illustration = 'feuille'; require RACINE . '/app/Views/partials/illustration_vide.php'; ?>
        <h2 class="h5">Aucune catégorie pour l'instant</h2>
        <p class="text-body-secondary mb-0">L'import Ciqual crée les catégories à partir des groupes d'aliments. Vous pouvez aussi en ajouter ci-dessus.</p>
    </div>
<?php else: ?>
    <div class="carte p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th scope="col">Catégorie</th>
                    <th scope="col" class="text-end">Aliments</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($categories as $c): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($c->getNom()) ?></td>
                        <td class="text-end">
                            <a href="<?= e(url('aliments/liste', ['categorie' => $c->getId()])) ?>"><?= e(Format::nombre((float) $c->getNbAliments(), 0)) ?></a>
                        </td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalRenommer"
                                    data-renommer-action="<?= e(url('categories-aliments/renommer', ['id' => $c->getId()])) ?>"
                                    data-renommer-nom="<?= e($c->getNom()) ?>" title="Renommer">
                                <i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Renommer <?= e($c->getNom()) ?></span>
                            </button>
                            <?php if ($c->getNbAliments() === 0): ?>
                                <form method="post" action="<?= e(url('categories-aliments/supprimer', ['id' => $c->getId()])) ?>" class="d-inline"
                                      data-confirmation="Êtes-vous sûr de vouloir supprimer la catégorie « <?= e($c->getNom()) ?> » ?"
                                      data-confirmation-bouton="Supprimer" data-confirmation-style="danger">
                                    <?= Csrf::champ() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Supprimer">
                                        <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Supprimer <?= e($c->getNom()) ?></span>
                                    </button>
                                </form>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary" disabled
                                        title="Impossible : la catégorie contient des aliments">
                                    <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Suppression impossible : la catégorie contient des aliments</span>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <p class="small text-body-secondary mt-2">Une catégorie ne peut être supprimée que si elle ne contient aucun aliment.</p>
<?php endif; ?>

<!-- Fenêtre de renommage (remplie par assets/js/app.js) -->
<div class="modal fade" id="modalRenommer" tabindex="-1" aria-labelledby="modalRenommerTitre" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="" class="modal-content" id="formulaireRenommer">
            <?= Csrf::champ() ?>
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="modalRenommerTitre">Renommer la catégorie</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <label for="nouveauNom" class="form-label">Nouveau nom <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="text" class="form-control" id="nouveauNom" name="nom" maxlength="150" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>
