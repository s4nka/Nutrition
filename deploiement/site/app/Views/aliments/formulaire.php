<?php
/**
 * Formulaire d'ajout ou de modification d'un aliment.
 * Variables : $aliment (null = création), $valeurs, $erreurs, $categories, $principaux, $secondaires.
 */
use App\Core\Csrf;
use App\Models\Aliment;

$creation = $aliment === null;
$ciqual = !$creation && $aliment->estCiqual();
$filAriane = [['Tableau de bord', 'tableau-de-bord/index'], ['Aliments', 'aliments/liste']];
if (!$creation) {
    $filAriane[] = [$aliment->getNom(), 'aliments/voir', ['id' => $aliment->getId()]];
}
$filAriane[] = [$creation ? 'Nouvel aliment' : 'Modifier', null];
$scripts = ['js/aliment-form.js'];

$action = $creation ? url('aliments/enregistrer') : url('aliments/mettre-a-jour', ['id' => $aliment->getId()]);
$annuler = $creation ? url('aliments/liste') : url('aliments/voir', ['id' => $aliment->getId()]);
$valeur = fn (string $champ): string => (string) ($valeurs[$champ] ?? '');
$unite = $valeur('unite') === 'ml' ? 'ml' : 'g';

/** Affiche les champs d'un groupe de nutriments. */
$champsNutriments = function (array $nutriments) use ($valeur, $erreurs, $unite): void {
    foreach ($nutriments as $n) {
        $champ = 'valeur_' . $n->getCode(); ?>
        <div class="col-sm-6 col-lg-4">
            <label for="<?= e($champ) ?>" class="form-label"><?= e($n->getNom()) ?></label>
            <div class="input-group has-validation">
                <input type="text" inputmode="decimal" class="<?= classeChamp($erreurs, $champ) ?>" id="<?= e($champ) ?>"
                       name="<?= e($champ) ?>" value="<?= e($valeur($champ)) ?>" placeholder="inconnue"
                       autocomplete="off" <?= decritErreur($erreurs, $champ) ?>>
                <span class="input-group-text unite-nutriment"><?= e($n->getUnite()) ?> / 100 <span data-unite-aliment><?= e($unite) ?></span></span>
                <?= erreurChamp($erreurs, $champ) ?>
            </div>
        </div>
    <?php }
};
?>
<h1 class="titre-page"><?= e($titre) ?></h1>

<?php if ($erreurs !== []): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
        Le formulaire contient des erreurs. Corrigez les champs signalés en rouge.
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" novalidate>
    <?= Csrf::champ() ?>

    <section class="carte mb-4">
        <h2 class="h5 mb-3">Description</h2>
        <p class="small text-body-secondary">Les champs marqués <span class="obligatoire">*</span> sont obligatoires.</p>
        <div class="row g-3">
            <div class="col-lg-6">
                <label for="nom" class="form-label">Nom <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="text" class="<?= classeChamp($erreurs, 'nom') ?>" id="nom" name="nom" value="<?= e($valeur('nom')) ?>"
                       placeholder="Ex. : Frik (blé vert concassé), cru" maxlength="255" required <?= decritErreur($erreurs, 'nom') ?>>
                <?= erreurChamp($erreurs, 'nom') ?>
            </div>
            <div class="col-sm-8 col-lg-4">
                <label for="categorie_id" class="form-label">Catégorie <span class="obligatoire" aria-hidden="true">*</span></label>
                <select class="<?= classeChamp($erreurs, 'categorie_id', 'form-select') ?>" id="categorie_id" name="categorie_id" required <?= decritErreur($erreurs, 'categorie_id') ?>>
                    <option value="">Choisir…</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= e((string) $c->getId()) ?>" <?= (string) $c->getId() === $valeur('categorie_id') ? 'selected' : '' ?>>
                            <?= e($c->getNom()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= erreurChamp($erreurs, 'categorie_id') ?>
                <?php if ($categories === []): ?>
                    <div class="form-text text-danger">
                        Aucune catégorie n'existe encore : elles sont créées par l'import Ciqual ou par le nutritionniste chef
                        (Administration › Catégories d'aliments).
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-sm-4 col-lg-2">
                <label for="unite" class="form-label">Valeurs pour <span class="obligatoire" aria-hidden="true">*</span></label>
                <?php if ($ciqual): ?>
                    <input type="text" class="form-control" id="unite" value="100 g" disabled>
                    <input type="hidden" name="unite" value="g">
                    <div class="form-text">Ciqual : toujours 100 g.</div>
                <?php else: ?>
                    <select class="<?= classeChamp($erreurs, 'unite', 'form-select') ?>" id="unite" name="unite" required <?= decritErreur($erreurs, 'unite') ?>>
                        <?php foreach (Aliment::UNITES as $code => $libelle): ?>
                            <option value="<?= e($code) ?>" <?= $code === $unite ? 'selected' : '' ?>><?= e($libelle) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= erreurChamp($erreurs, 'unite') ?>
                <?php endif; ?>
            </div>
            <div class="col-12">
                <label for="remarque" class="form-label">
                    <?= $ciqual ? 'Remarque' : 'Origine des valeurs' ?>
                    <?php if (!$ciqual): ?><span class="obligatoire" aria-hidden="true">*</span><?php endif; ?>
                </label>
                <textarea class="<?= classeChamp($erreurs, 'remarque') ?>" id="remarque" name="remarque" rows="2" maxlength="2000"
                          placeholder="Ex. : Valeurs reprises de « Blé dur précuit, cru » (Ciqual 2025) — approximation"
                          aria-describedby="aideRemarque" <?= $ciqual ? '' : 'required' ?>><?= e($valeur('remarque')) ?></textarea>
                <div id="aideRemarque" class="form-text">Indiquez d'où viennent les valeurs (étiquette, table de référence, aliment Ciqual le plus proche…).</div>
                <?= erreurChamp($erreurs, 'remarque') ?>
            </div>
        </div>
    </section>

    <section class="carte mb-4">
        <h2 class="h5 mb-1">Valeurs nutritionnelles</h2>
        <p class="small text-body-secondary mb-3">
            Pour 100 <span data-unite-aliment><?= e($unite) ?></span> de partie comestible crue.
            Laissez vide une valeur <strong>inconnue</strong> (ce n'est pas la même chose que 0).
            La virgule et le point sont acceptés (12,5 ou 12.5).
        </p>
        <h3 class="h6 text-uppercase text-body-secondary mb-3">Nutriments principaux</h3>
        <div class="row g-3 mb-4">
            <?php $champsNutriments($principaux); ?>
        </div>
        <?php if ($secondaires !== []): ?>
            <h3 class="h6 text-uppercase text-body-secondary mb-3">Minéraux et vitamines</h3>
            <div class="row g-3">
                <?php $champsNutriments($secondaires); ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= e($annuler) ?>" class="btn btn-outline-secondary">Annuler</a>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1" aria-hidden="true"></i> Enregistrer
        </button>
    </div>
</form>