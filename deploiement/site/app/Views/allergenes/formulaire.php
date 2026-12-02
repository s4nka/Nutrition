<?php
/**
 * Ajout ou modification d'une famille d'allergènes (chef, phase 8D).
 * Variables : $famille (null = création), $valeurs, $erreurs.
 */
use App\Core\Csrf;
use App\Models\Allergene;

$creation = $famille === null;
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    ['Paramètres'],
    ['Allergènes', 'allergenes/liste'],
];
if (!$creation) {
    $filAriane[] = [$famille->getNom(), 'allergenes/voir', ['id' => $famille->getId()]];
}
$filAriane[] = [$creation ? 'Nouvelle famille' : 'Modifier', null];
$valeur = fn (string $champ): string => (string) ($valeurs[$champ] ?? '');
$action = $creation ? url('allergenes/enregistrer') : url('allergenes/mettre-a-jour', ['id' => $famille->getId()]);
$annuler = $creation ? url('allergenes/liste') : url('allergenes/voir', ['id' => $famille->getId()]);
?>
<h1 class="titre-page"><?= e($titre) ?></h1>

<form method="post" action="<?= e($action) ?>" class="carte" novalidate>
    <?= Csrf::champ() ?>
    <p class="small text-body-secondary">Les champs marqués <span class="obligatoire">*</span> sont obligatoires.</p>
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <label for="nom" class="form-label">Nom de la famille <span class="obligatoire" aria-hidden="true">*</span></label>
            <input type="text" class="<?= classeChamp($erreurs, 'nom') ?>" id="nom" name="nom" value="<?= e($valeur('nom')) ?>"
                   placeholder="Ex. : Noix de coco" maxlength="100" required <?= decritErreur($erreurs, 'nom') ?>>
            <?= erreurChamp($erreurs, 'nom') ?>
        </div>
        <div class="col-md-6">
            <span class="form-label d-block">Type <span class="obligatoire" aria-hidden="true">*</span></span>
            <?php foreach (Allergene::TYPES as $code => $libelle): ?>
                <div class="form-check">
                    <input class="<?= isset($erreurs['type']) ? 'form-check-input is-invalid' : 'form-check-input' ?>" type="radio" name="type"
                           id="type-<?= e($code) ?>" value="<?= e($code) ?>" <?= $valeur('type') === $code ? 'checked' : '' ?>>
                    <label class="form-check-label" for="type-<?= e($code) ?>">
                        <?= e($libelle) ?>
                        <span class="small text-body-secondary">
                            <?= $code === Allergene::TYPE_MAJEUR ? '(règlement UE n° 1169/2011, annexe II)' : '(ajoutée par la clinique)' ?>
                        </span>
                    </label>
                </div>
            <?php endforeach; ?>
            <?= erreurChamp($erreurs, 'type') ?>
        </div>
        <div class="col-12">
            <label for="synonymes" class="form-label">Synonymes</label>
            <input type="text" class="<?= classeChamp($erreurs, 'synonymes') ?>" id="synonymes" name="synonymes" value="<?= e($valeur('synonymes')) ?>"
                   placeholder="Ex. : coco, lait de coco, coprah" maxlength="500" aria-describedby="aideSynonymes" <?= decritErreur($erreurs, 'synonymes') ?>>
            <div id="aideSynonymes" class="form-text">Séparés par des virgules. Ils servent à trouver la famille quand on tape un autre mot.</div>
            <?= erreurChamp($erreurs, 'synonymes') ?>
        </div>
    </div>
    <div class="d-flex justify-content-end gap-2">
        <a href="<?= e($annuler) ?>" class="btn btn-outline-secondary">Annuler</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Enregistrer</button>
    </div>
</form>
