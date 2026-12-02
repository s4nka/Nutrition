<?php
/**
 * Saisie des allergies et exclusions par étiquettes (phase 8D) : composant
 * assets/js/saisie-etiquettes.js (la page doit l'ajouter à $scripts).
 *
 * Variables :
 * - $etiquettes : array[] (PatientExclusion::versEtiquette()) — étiquettes déjà choisies ;
 * - $idChamp    : identifiant du champ de saisie ;
 * - $libelle    : texte du libellé ;
 * - $aide       : texte d'aide (facultatif) ;
 * - $erreurEtiquettes : message d'erreur du serveur (facultatif).
 *
 * Sans JavaScript, les champs cachés écrits ici renvoient les étiquettes telles quelles :
 * enregistrer le formulaire ne supprime donc rien par accident.
 */
use App\Models\PatientExclusion;

$aide = $aide ?? null;
$erreurEtiquettes = $erreurEtiquettes ?? null;
$idAide = $idChamp . '-aide';
?>
<div class="saisie-etiquettes<?= $erreurEtiquettes !== null ? ' is-invalid' : '' ?>" data-saisie-etiquettes data-nom="exclusions"
     data-url="<?= e(url('exclusions/suggestions-json')) ?>"
     data-etiquettes="<?= e(json_encode($etiquettes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
    <label for="<?= e($idChamp) ?>" class="form-label"><?= e($libelle) ?></label>
    <input type="text" id="<?= e($idChamp) ?>" class="saisie-etiquettes-champ" maxlength="100"
           aria-describedby="<?= e($idAide) ?>" placeholder="Tapez au moins 2 lettres : arachide, lait, navet…">
    <div class="saisie-etiquettes-caches">
        <input type="hidden" name="exclusions_envoyees" value="1">
        <?php foreach ($etiquettes as $i => $etiquette): ?>
            <?php if (!$etiquette['verrouillee']): ?>
                <input type="hidden" name="exclusions[<?= (int) $i ?>][type]" value="<?= e($etiquette['type']) ?>">
                <input type="hidden" name="exclusions[<?= (int) $i ?>][id]" value="<?= (int) $etiquette['id'] ?>">
                <input type="hidden" name="exclusions[<?= (int) $i ?>][niveau]" value="<?= e($etiquette['niveau']) ?>">
                <input type="hidden" name="exclusions[<?= (int) $i ?>][precision]" value="<?= e($etiquette['precision']) ?>">
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <div id="<?= e($idAide) ?>" class="form-text">
        <?= e($aide ?? 'Choisissez une famille (« Arachides », « Lait »…) ou un aliment précis. Cliquez sur une étiquette pour changer son niveau.') ?>
        <span class="legende-niveaux">
            <?php foreach (PatientExclusion::NIVEAUX as $code => $libelleNiveau): ?>
                <span class="pastille-niveau pastille-<?= e($code) ?>" aria-hidden="true"></span><?= e($libelleNiveau) ?>
            <?php endforeach; ?>
        </span>
    </div>
    <?php if ($erreurEtiquettes !== null): ?>
        <div class="invalid-feedback d-block"><?= e($erreurEtiquettes) ?></div>
    <?php endif; ?>
    <noscript><p class="small text-danger mb-0">Activez JavaScript pour ajouter ou retirer des allergies.</p></noscript>
</div>
