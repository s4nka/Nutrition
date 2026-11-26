<?php
/**
 * Formulaire des informations d'un programme (création ou modification).
 * Variables : $patient, $programme (null = création), $valeurs, $erreurs, $estChef.
 */
use App\Core\Csrf;

$creation = $programme === null;
$filAriane = [
    ['Tableau de bord', 'tableau-de-bord/index'],
    [$estChef ? 'Tous les patients' : 'Mes patients', 'patients/liste'],
    [$patient->getNomComplet(), 'patients/voir', ['id' => $patient->getId()]],
];
if (!$creation) {
    $filAriane[] = [$programme->getTitre(), 'programmes/voir', ['id' => $programme->getId()]];
}
$filAriane[] = [$creation ? 'Nouveau programme' : 'Modifier les informations', null];

$action = $creation ? url('programmes/enregistrer', ['patient' => $patient->getId()]) : url('programmes/mettre-a-jour', ['id' => $programme->getId()]);
$annuler = $creation ? url('patients/voir', ['id' => $patient->getId()]) : url('programmes/voir', ['id' => $programme->getId()]);
$valeur = fn (string $champ): string => (string) ($valeurs[$champ] ?? '');

// Objectifs journaliers : [champ, libellé, unité, exemple]
$objectifs = [
    ['objectif_energie', 'Énergie', 'kcal', '1 800'],
    ['objectif_proteines', 'Protéines', 'g', '90'],
    ['objectif_glucides', 'Glucides', 'g', '220'],
    ['objectif_lipides', 'Lipides', 'g', '60'],
];
?>
<h1 class="titre-page"><?= e($creation ? 'Nouveau programme pour ' . $patient->getNomComplet() : $titre) ?></h1>

<?php if (isset($erreurs['general'])): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i> <?= e($erreurs['general']) ?>
    </div>
<?php elseif ($erreurs !== []): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
        Le programme n'a pas été enregistré : corrigez les champs signalés en rouge.
    </div>
<?php endif; ?>

<?php if ($patient->aDesExclusions()): ?>
    <div class="alert alert-warning d-flex gap-2" role="note">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        <div class="flex-grow-1">
            <strong class="d-block mb-1">Allergies et aliments à éviter</strong>
            <?php
            $exclusions = $patient->getExclusions();
            $avecDeclarant = false;
            $autresPrecisions = $patient->getAllergies();
            require RACINE . '/app/Views/partials/exclusions_lecture.php';
            ?>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" novalidate>
    <?= Csrf::champ() ?>
    <p class="small text-body-secondary">Les champs marqués <span class="obligatoire">*</span> sont obligatoires.</p>

    <section class="carte mb-4">
        <h2 class="h5 mb-3">Programme</h2>
        <div class="row g-3">
            <div class="col-12">
                <label for="titre" class="form-label">Titre <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="text" class="<?= classeChamp($erreurs, 'titre') ?>" id="titre" name="titre" value="<?= e($valeur('titre')) ?>"
                       placeholder="Ex. : Rééquilibrage — décembre" maxlength="150" required <?= decritErreur($erreurs, 'titre') ?>>
                <?= erreurChamp($erreurs, 'titre') ?>
            </div>
            <div class="col-sm-6 col-lg-4">
                <label for="date_debut" class="form-label">Date de début <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="date" class="<?= classeChamp($erreurs, 'date_debut') ?>" id="date_debut" name="date_debut" value="<?= e($valeur('date_debut')) ?>"
                       required <?= decritErreur($erreurs, 'date_debut') ?>>
                <?= erreurChamp($erreurs, 'date_debut') ?>
            </div>
            <div class="col-sm-6 col-lg-4">
                <label for="date_fin" class="form-label">Date de fin <span class="obligatoire" aria-hidden="true">*</span></label>
                <input type="date" class="<?= classeChamp($erreurs, 'date_fin') ?>" id="date_fin" name="date_fin" value="<?= e($valeur('date_fin')) ?>"
                       required <?= decritErreur($erreurs, 'date_fin') ?>>
                <?= erreurChamp($erreurs, 'date_fin') ?>
            </div>
            <div class="col-lg-4 small text-body-secondary align-self-end pb-2">
                La grille est découpée en semaines de 7 jours à partir de la date de début.
            </div>
        </div>
    </section>

    <section class="carte mb-4">
        <h2 class="h5 mb-1">Objectifs journaliers</h2>
        <p class="small text-body-secondary mb-3">Facultatifs. Les totaux de chaque jour seront comparés à ces valeurs (vert : écart ≤ 10 %, orange : ≤ 20 %, rouge : au-delà).</p>
        <div class="row g-3">
            <?php foreach ($objectifs as [$champ, $libelle, $unite, $exemple]): ?>
                <div class="col-sm-6 col-lg-3">
                    <label for="<?= e($champ) ?>" class="form-label"><?= e($libelle) ?></label>
                    <div class="input-group has-validation">
                        <input type="text" inputmode="decimal" class="<?= classeChamp($erreurs, $champ) ?>" id="<?= e($champ) ?>" name="<?= e($champ) ?>"
                               value="<?= e($valeur($champ)) ?>" placeholder="Ex. : <?= e($exemple) ?>" <?= decritErreur($erreurs, $champ) ?>>
                        <span class="input-group-text"><?= e($unite) ?> / jour</span>
                        <?= erreurChamp($erreurs, $champ) ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="carte mb-4">
        <h2 class="h5 mb-3">Remarques</h2>
        <label for="remarques" class="form-label visually-hidden">Remarques</label>
        <textarea class="<?= classeChamp($erreurs, 'remarques') ?>" id="remarques" name="remarques" rows="3" maxlength="5000"
                  placeholder="Ex. : limiter le sel, privilégier les cuissons à la vapeur…" <?= decritErreur($erreurs, 'remarques') ?>><?= e($valeur('remarques')) ?></textarea>
        <?= erreurChamp($erreurs, 'remarques') ?>
    </section>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= e($annuler) ?>" class="btn btn-outline-secondary">Annuler</a>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1" aria-hidden="true"></i> <?= $creation ? 'Créer le programme' : 'Enregistrer' ?>
        </button>
    </div>
</form>
