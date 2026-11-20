<?php
/**
 * Formulaire d'ajout ou de modification d'un nutriment (chef).
 * Variables : $nutriment (null = création), $valeurs, $erreurs.
 */
use App\Core\Csrf;
use App\Models\Nutriment;

$creation = $nutriment === null;
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    ['Paramètres'],
    ['Nutriments suivis', 'nutriments/liste'],
    [$creation ? 'Nouveau' : $nutriment->getNom(), null],
];
$valeur = fn (string $champ): string => (string) ($valeurs[$champ] ?? '');
$action = $creation ? url('nutriments/enregistrer') : url('nutriments/mettre-a-jour', ['id' => $nutriment->getId()]);
?>
<h1 class="titre-page"><?= e($titre) ?></h1>

<form method="post" action="<?= e($action) ?>" class="carte" novalidate>
    <?= Csrf::champ() ?>
    <p class="small text-body-secondary">Les champs marqués <span class="obligatoire">*</span> sont obligatoires.</p>
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <label for="nom" class="form-label">Nom affiché <span class="obligatoire" aria-hidden="true">*</span></label>
            <input type="text" class="<?= classeChamp($erreurs, 'nom') ?>" id="nom" name="nom" value="<?= e($valeur('nom')) ?>"
                   placeholder="Ex. : Zinc" maxlength="100" required <?= decritErreur($erreurs, 'nom') ?>>
            <?= erreurChamp($erreurs, 'nom') ?>
        </div>
        <div class="col-md-6">
            <label for="code" class="form-label">Code <?php if ($creation): ?><span class="obligatoire" aria-hidden="true">*</span><?php endif; ?></label>
            <?php if ($creation): ?>
                <input type="text" class="<?= classeChamp($erreurs, 'code') ?>" id="code" name="code" value="<?= e($valeur('code')) ?>"
                       placeholder="Ex. : zinc" maxlength="30" required aria-describedby="aideCode" autocomplete="off">
                <div id="aideCode" class="form-text">Identifiant technique : lettres minuscules sans accent, chiffres, « _ ». Il ne pourra plus être modifié.</div>
                <?= erreurChamp($erreurs, 'code') ?>
            <?php else: ?>
                <input type="text" class="form-control" id="code" value="<?= e($nutriment->getCode()) ?>" disabled aria-describedby="aideCode">
                <div id="aideCode" class="form-text">Le code ne peut pas être modifié : il est utilisé par l'application.</div>
            <?php endif; ?>
        </div>
        <div class="col-sm-4">
            <label for="unite" class="form-label">Unité <span class="obligatoire" aria-hidden="true">*</span></label>
            <select class="<?= classeChamp($erreurs, 'unite', 'form-select') ?>" id="unite" name="unite" required <?= decritErreur($erreurs, 'unite') ?>>
                <?php foreach (Nutriment::UNITES as $u): ?>
                    <option value="<?= e($u) ?>" <?= $u === $valeur('unite') ? 'selected' : '' ?>><?= e($u) ?></option>
                <?php endforeach; ?>
            </select>
            <?= erreurChamp($erreurs, 'unite') ?>
        </div>
        <div class="col-sm-4">
            <label for="ordre" class="form-label">Ordre d'affichage <span class="obligatoire" aria-hidden="true">*</span></label>
            <input type="number" class="<?= classeChamp($erreurs, 'ordre') ?>" id="ordre" name="ordre" value="<?= e($valeur('ordre')) ?>"
                   min="0" max="999" step="1" required <?= decritErreur($erreurs, 'ordre') ?>>
            <?= erreurChamp($erreurs, 'ordre') ?>
        </div>
        <div class="col-sm-4">
            <span class="form-label d-block">Affichage</span>
            <div class="form-check mt-2">
                <input class="form-check-input" type="radio" name="principal" id="principal1" value="1" <?= $valeur('principal') === '1' ? 'checked' : '' ?>>
                <label class="form-check-label" for="principal1">Principal (partout)</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="principal" id="principal0" value="0" <?= $valeur('principal') !== '1' ? 'checked' : '' ?>>
                <label class="form-check-label" for="principal0">Secondaire (fiches détaillées)</label>
            </div>
        </div>
    </div>
    <?php if ($creation): ?>
        <p class="small text-body-secondary"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Pour les aliments existants, la valeur de ce nouveau nutriment sera « inconnue » jusqu'à ce qu'elle soit saisie.</p>
    <?php endif; ?>
    <div class="d-flex justify-content-end gap-2">
        <a href="<?= e(url('nutriments/liste')) ?>" class="btn btn-outline-secondary">Annuler</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Enregistrer</button>
    </div>
</form>
