<?php
/**
 * Espace patient — formulaire « Nouvelle demande » au nutritionniste responsable.
 * Variables : $valeurs (type, motif, nutritionniste_souhaite_id), $erreurs (champ => message),
 *             $referent (?Nutritionniste : celui qui suit le patient), $nutritionnistes (Nutritionniste[] :
 *             actifs, sauf le sien), $changementEnAttente (bool : RG19).
 */
use App\Core\Csrf;
use App\Models\Demande;
?>
<p class="mb-2"><a href="<?= e(url('patient/demandes')) ?>" class="text-decoration-none"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Mes demandes</a></p>
<h1 class="titre-page">Nouvelle demande</h1>

<div class="alert alert-success d-flex gap-2 small" role="note">
    <i class="bi bi-shield-lock fs-5" aria-hidden="true"></i>
    <div>
        <strong>Votre demande est confidentielle.</strong>
        Elle est lue uniquement par le nutritionniste responsable de la clinique<?= $referent !== null ? ', pas par ' . e($referent->getNomComplet()) : '' ?>.
        Exprimez-vous librement : la confiance avec votre nutritionniste est importante pour la réussite de votre suivi.
    </div>
</div>

<form method="post" action="<?= e(url('patient/envoyer-demande')) ?>" class="carte" novalidate>
    <?= Csrf::champ() ?>

    <fieldset class="mb-4">
        <legend class="form-label fs-6 fw-semibold">Objet de votre demande <span class="obligatoire" aria-hidden="true">*</span></legend>
        <div class="choix-type <?= isset($erreurs['type']) ? 'is-invalid' : '' ?>" <?= decritErreur($erreurs, 'type') ?>>
            <?php foreach (Demande::TYPES_PATIENT as $code): ?>
                <?php $libelle = Demande::TYPES[$code]; ?>
                <?php $indisponible = $code === Demande::TYPE_CHANGEMENT && $changementEnAttente; ?>
                <input type="radio" class="btn-check" name="type" id="type-<?= e($code) ?>" value="<?= e($code) ?>"
                       <?= $valeurs['type'] === $code ? 'checked' : '' ?> <?= $indisponible ? 'disabled' : '' ?> required>
                <label for="type-<?= e($code) ?>">
                    <i class="bi bi-<?= e(Demande::ICONES_TYPES[$code]) ?>" aria-hidden="true"></i>
                    <span>
                        <span class="d-block fw-semibold"><?= e($libelle) ?></span>
                        <span class="d-block small text-body-secondary">
                            <?= $indisponible ? 'Vous avez déjà une demande de changement en attente.' : e(Demande::AIDES_TYPES[$code]) ?>
                        </span>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
        <?php if (isset($erreurs['type'])): ?>
            <div class="invalid-feedback d-block" id="erreur-type"><?= e($erreurs['type']) ?></div>
        <?php endif; ?>
    </fieldset>

    <div id="blocChangement" class="mb-4" <?= $valeurs['type'] === Demande::TYPE_CHANGEMENT ? '' : 'hidden' ?>>
        <label for="nutritionniste_souhaite_id" class="form-label fw-semibold">Nutritionniste souhaité <span class="small text-body-secondary fw-normal">(facultatif)</span></label>
        <select class="<?= classeChamp($erreurs, 'nutritionniste_souhaite_id', 'form-select') ?>" id="nutritionniste_souhaite_id"
                name="nutritionniste_souhaite_id" <?= decritErreur($erreurs, 'nutritionniste_souhaite_id') ?>>
            <option value="">Sans préférence</option>
            <?php foreach ($nutritionnistes as $n): ?>
                <option value="<?= e((string) $n->getId()) ?>" <?= $valeurs['nutritionniste_souhaite_id'] === (string) $n->getId() ? 'selected' : '' ?>>
                    <?= e($n->getNomComplet()) ?><?= $n->getSpecialite() !== null ? ' — ' . e($n->getSpecialite()) : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?= erreurChamp($erreurs, 'nutritionniste_souhaite_id') ?>
        <div class="small text-body-secondary mt-2">
            <strong>Et ensuite ?</strong> Le responsable lit votre demande et choisit avec vous le nutritionniste le mieux adapté
            (il tient compte de votre souhait). S'il l'accepte, votre nouveau nutritionniste reprend tout votre dossier et vos
            programmes ; vous continuez votre suivi sans rien perdre. Vous verrez sa réponse dans « Mes demandes ».
        </div>
    </div>

    <div class="mb-4">
        <label for="motif" class="form-label fw-semibold">Votre message <span class="obligatoire" aria-hidden="true">*</span></label>
        <textarea class="<?= classeChamp($erreurs, 'motif') ?>" id="motif" name="motif" rows="6" required
                  minlength="<?= e((string) Demande::MOTIF_LONGUEUR_MIN) ?>" maxlength="<?= e((string) Demande::MOTIF_LONGUEUR_MAX) ?>"
                  placeholder="Expliquez votre situation en quelques phrases."
                  aria-describedby="aideMotif<?= isset($erreurs['motif']) ? ' erreur-motif' : '' ?>"><?= e($valeurs['motif']) ?></textarea>
        <div id="aideMotif" class="form-text">
            Au moins <?= e((string) Demande::MOTIF_LONGUEUR_MIN) ?> caractères.
            <span id="compteurMotif" aria-live="polite"></span>
        </div>
        <?= erreurChamp($erreurs, 'motif') ?>
    </div>

    <div class="d-flex flex-wrap gap-2 justify-content-end">
        <a href="<?= e(url('patient/demandes')) ?>" class="btn btn-outline-secondary btn-lg">Annuler</a>
        <button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-send me-1" aria-hidden="true"></i> Envoyer ma demande</button>
    </div>
</form>
