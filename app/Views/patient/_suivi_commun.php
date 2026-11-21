<?php
/**
 * Éléments communs aux pages où le patient renseigne ses repas (aujourdhui.php, repas.php) :
 * adresse du point d'accès et jeton CSRF (lus par assets/js/suivi-patient.js),
 * fenêtre « Ajouter un commentaire » et zone des messages (toasts).
 */
use App\Core\Csrf;
use App\Models\SuiviRepas;
?>
<div id="suiviPatient" hidden
     data-url="<?= e(url('suivi/enregistrer-json')) ?>"
     data-jeton="<?= e(Csrf::jeton()) ?>"></div>

<div class="modal fade" id="modalCommentaire" tabindex="-1" aria-labelledby="modalCommentaireTitre" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="formCommentaire">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title fs-5" id="modalCommentaireTitre">Mon commentaire</h2>
                    <p class="small text-body-secondary mb-0" id="commentaireContexte"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <fieldset class="mb-3">
                    <legend class="form-label fs-6">Ce repas est… <span class="obligatoire" aria-hidden="true">*</span></legend>
                    <div class="choix-statut">
                        <?php foreach (SuiviRepas::STATUTS as $code => $libelle): ?>
                            <input type="radio" class="btn-check" name="statut" id="commentaireStatut-<?= e($code) ?>" value="<?= e($code) ?>" required>
                            <label class="btn btn-suivi btn-suivi-<?= e($code) ?>" for="commentaireStatut-<?= e($code) ?>">
                                <i class="bi bi-<?= e(SuiviRepas::ICONES[$code]) ?>" aria-hidden="true"></i> <?= e($libelle) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <label for="commentaireTexte" class="form-label">Commentaire pour votre nutritionniste</label>
                <textarea class="form-control" id="commentaireTexte" rows="3" maxlength="<?= e((string) SuiviRepas::COMMENTAIRE_LONGUEUR_MAX) ?>"
                          placeholder="Ex. : portion trop grande, remplacé par une salade…"></textarea>
                <div class="form-text">Facultatif, <?= e((string) SuiviRepas::COMMENTAIRE_LONGUEUR_MAX) ?> caractères au plus.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<div class="toast-container position-fixed start-50 translate-middle-x zone-toasts-patient p-3" id="zoneToasts" aria-live="polite" aria-atomic="false"></div>
