<?php
/**
 * Formulaire de création / modification d'une recette, avec les lignes
 * d'ingrédients dynamiques et le panneau des totaux en direct (assets/js/recette-form.js).
 * Variables : $recette (null = création), $valeurs, $lignes (aliment_id, quantite, aliment ?Aliment),
 * $erreurs, $categories.
 */
use App\Core\Csrf;
use App\Models\Recette;

$creation = $recette === null;
$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Recettes', 'recettes/liste']];
if (!$creation) {
    $filAriane[] = [$recette->getNom(), 'recettes/voir', ['id' => $recette->getId()]];
}
$filAriane[] = [$creation ? 'Nouvelle recette' : 'Modifier', null];
$scripts = ['js/recette-form.js'];

$action = $creation ? url('recettes/enregistrer') : url('recettes/mettre-a-jour', ['id' => $recette->getId()]);
$annuler = $creation ? url('recettes/liste') : url('recettes/voir', ['id' => $recette->getId()]);
$valeur = fn (string $champ): string => (string) ($valeurs[$champ] ?? '');
// Au moins une ligne vide pour commencer une nouvelle recette.
if ($lignes === []) {
    $lignes = [['aliment_id' => '', 'quantite' => '', 'aliment' => null]];
}

/** Affiche une ligne d'ingrédient (aussi utilisée, vide, comme modèle pour le JavaScript). */
$ligneIngredient = function (string $index, array $ligne) use ($erreurs): void {
    $aliment = $ligne['aliment'] ?? null;
    $erreurAliment = $erreurs["ingredients.$index.aliment"] ?? null;
    $erreurQuantite = $erreurs["ingredients.$index.quantite"] ?? null; ?>
    <div class="ligne-ingredient" data-ligne>
        <div class="champ-aliment-conteneur">
            <label class="visually-hidden" for="aliment_<?= e($index) ?>">Aliment</label>
            <input type="text" id="aliment_<?= e($index) ?>" class="form-control<?= $erreurAliment ? ' is-invalid' : '' ?>"
                   value="<?= e($aliment?->getNom() ?? '') ?>" placeholder="Rechercher un aliment (2 lettres minimum)…"
                   autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false"
                   aria-controls="suggestions_<?= e($index) ?>" data-recherche-aliment>
            <input type="hidden" name="ingredients[<?= e($index) ?>][aliment_id]" value="<?= e($ligne['aliment_id']) ?>" data-aliment-id>
            <ul class="liste-suggestions" id="suggestions_<?= e($index) ?>" role="listbox" hidden></ul>
            <?php if ($erreurAliment): ?><div class="invalid-feedback d-block"><?= e($erreurAliment) ?></div><?php endif; ?>
        </div>
        <div class="champ-quantite">
            <label class="visually-hidden" for="quantite_<?= e($index) ?>">Quantité</label>
            <div class="input-group">
                <input type="text" inputmode="decimal" id="quantite_<?= e($index) ?>" name="ingredients[<?= e($index) ?>][quantite]"
                       value="<?= e($ligne['quantite']) ?>" class="form-control text-end<?= $erreurQuantite ? ' is-invalid' : '' ?>"
                       placeholder="Quantité" autocomplete="off" data-quantite>
                <span class="input-group-text" data-unite><?= e($aliment?->getUnite() ?? 'g') ?></span>
            </div>
            <?php if ($erreurQuantite): ?><div class="invalid-feedback d-block"><?= e($erreurQuantite) ?></div><?php endif; ?>
        </div>
        <button type="button" class="btn btn-outline-danger btn-retirer" data-retirer aria-label="Retirer cet ingrédient" title="Retirer cet ingrédient">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
<?php };
?>
<h1 class="titre-page"><?= e($titre) ?></h1>

<?php if ($erreurs !== []): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
        La recette n'a pas été enregistrée : corrigez les champs signalés en rouge.
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" id="formulaireRecette" novalidate
      data-url-recherche="<?= e(url('aliments/recherche-json')) ?>" data-url-calcul="<?= e(url('recettes/calcul-json')) ?>">
    <?= Csrf::champ() ?>
    <div class="row g-4">
        <div class="col-xl-8">
            <section class="carte mb-4">
                <h2 class="h5 mb-3">Informations générales</h2>
                <p class="small text-body-secondary">Les champs marqués <span class="obligatoire">*</span> sont obligatoires.</p>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label for="nom" class="form-label">Nom de la recette <span class="obligatoire" aria-hidden="true">*</span></label>
                        <input type="text" class="<?= classeChamp($erreurs, 'nom') ?>" id="nom" name="nom" value="<?= e($valeur('nom')) ?>"
                               placeholder="Ex. : Couscous aux légumes et à la viande" maxlength="150" required <?= decritErreur($erreurs, 'nom') ?>>
                        <?= erreurChamp($erreurs, 'nom') ?>
                    </div>
                    <div class="col-md-4">
                        <label for="categorie_id" class="form-label">Catégorie <span class="obligatoire" aria-hidden="true">*</span></label>
                        <select class="<?= classeChamp($erreurs, 'categorie_id', 'form-select') ?>" id="categorie_id" name="categorie_id" required <?= decritErreur($erreurs, 'categorie_id') ?>>
                            <option value="">Choisir…</option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= e((string) $c->getId()) ?>" <?= (string) $c->getId() === $valeur('categorie_id') ? 'selected' : '' ?>><?= e($c->getNom()) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= erreurChamp($erreurs, 'categorie_id') ?>
                    </div>
                    <div class="col-sm-4">
                        <label for="origine" class="form-label">Origine <span class="obligatoire" aria-hidden="true">*</span></label>
                        <select class="<?= classeChamp($erreurs, 'origine', 'form-select') ?>" id="origine" name="origine" required>
                            <?php foreach (Recette::ORIGINES as $code => $libelle): ?>
                                <option value="<?= e($code) ?>" <?= $code === $valeur('origine') ? 'selected' : '' ?>><?= e($libelle) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= erreurChamp($erreurs, 'origine') ?>
                    </div>
                    <div class="col-sm-4">
                        <label for="nb_portions" class="form-label">Nombre de portions <span class="obligatoire" aria-hidden="true">*</span></label>
                        <input type="number" class="<?= classeChamp($erreurs, 'nb_portions') ?>" id="nb_portions" name="nb_portions"
                               value="<?= e($valeur('nb_portions')) ?>" min="<?= Recette::PORTIONS_MIN ?>" max="<?= Recette::PORTIONS_MAX ?>" step="1"
                               required <?= decritErreur($erreurs, 'nb_portions') ?>>
                        <?= erreurChamp($erreurs, 'nb_portions') ?>
                    </div>
                    <div class="col-sm-4">
                        <label for="temps_preparation" class="form-label">Temps de préparation</label>
                        <div class="input-group has-validation">
                            <input type="number" class="<?= classeChamp($erreurs, 'temps_preparation') ?>" id="temps_preparation" name="temps_preparation"
                                   value="<?= e($valeur('temps_preparation')) ?>" min="0" max="1440" step="1" placeholder="Ex. : 90" <?= decritErreur($erreurs, 'temps_preparation') ?>>
                            <span class="input-group-text">min</span>
                            <?= erreurChamp($erreurs, 'temps_preparation') ?>
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="<?= classeChamp($erreurs, 'description') ?>" id="description" name="description" rows="2" maxlength="2000"
                                  placeholder="Ex. : Couscous traditionnel du dimanche, aux sept légumes."><?= e($valeur('description')) ?></textarea>
                        <?= erreurChamp($erreurs, 'description') ?>
                    </div>
                </div>
            </section>

            <section class="carte mb-4">
                <h2 class="h5 mb-1">Ingrédients <span class="obligatoire" aria-hidden="true">*</span></h2>
                <p class="small rappel-quantites mb-3">
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                    Quantités en <strong>poids cru (partie comestible)</strong>, pour la recette entière, dans l'unité de l'aliment (g ou ml).
                </p>
                <?php if (isset($erreurs['ingredients'])): ?>
                    <div class="alert alert-danger py-2"><?= e($erreurs['ingredients']) ?></div>
                <?php endif; ?>
                <div id="lignesIngredients" data-prochain-index="<?= count($lignes) ?>">
                    <?php foreach (array_values($lignes) as $i => $ligne) {
                        $ligneIngredient((string) $i, $ligne);
                    } ?>
                </div>
                <button type="button" class="btn btn-outline-primary mt-2" id="ajouterIngredient">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Ajouter un ingrédient
                </button>
                <template id="modeleLigneIngredient">
                    <?php $ligneIngredient('__INDEX__', ['aliment_id' => '', 'quantite' => '', 'aliment' => null]); ?>
                </template>
            </section>

            <section class="carte mb-4">
                <h2 class="h5 mb-1">Préparation</h2>
                <label for="instructions" class="form-label small text-body-secondary">Une étape par ligne (elles seront numérotées automatiquement).</label>
                <textarea class="<?= classeChamp($erreurs, 'instructions') ?>" id="instructions" name="instructions" rows="8" maxlength="10000"
                          placeholder="Faire revenir la viande et l'oignon dans l'huile.&#10;Ajouter les légumes et couvrir d'eau.&#10;…"><?= e($valeur('instructions')) ?></textarea>
                <?= erreurChamp($erreurs, 'instructions') ?>
            </section>
        </div>

        <div class="col-xl-4">
            <aside class="carte panneau-totaux" aria-labelledby="titreTotaux">
                <h2 class="h5 mb-1" id="titreTotaux">Apports calculés</h2>
                <p class="small text-body-secondary mb-3" id="resumeTotaux">Ajoutez des ingrédients pour voir les apports.</p>
                <div aria-live="polite">
                    <table class="table table-sm tableau-valeurs mb-2" id="tableauTotaux" hidden>
                        <thead>
                        <tr><th scope="col">Nutriment</th><th scope="col" class="text-end">Recette</th><th scope="col" class="text-end">Par portion</th></tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                    <div class="alert alert-warning small py-2 mb-0" id="incompletsTotaux" hidden></div>
                </div>
                <p class="small text-body-secondary mt-3 mb-0">Calcul effectué par le serveur, avec les mêmes règles que la fiche recette.</p>
            </aside>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2 mt-2">
        <a href="<?= e($annuler) ?>" class="btn btn-outline-secondary">Annuler</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Enregistrer</button>
    </div>
</form>
