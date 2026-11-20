<?php
/**
 * Fenêtre de confirmation commune, utilisée par assets/js/app.js :
 * tout formulaire portant l'attribut data-confirmation="…" l'affiche
 * avant d'être envoyé.
 */
?>
<div class="modal fade" id="modalConfirmation" tabindex="-1" aria-labelledby="modalConfirmationTitre" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="modalConfirmationTitre">
                    <i class="bi bi-question-circle text-accent me-1" aria-hidden="true"></i> Confirmation
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body" id="modalConfirmationMessage"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-primary" id="modalConfirmationValider">Confirmer</button>
            </div>
        </div>
    </div>
</div>
