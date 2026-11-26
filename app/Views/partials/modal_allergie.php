<?php
/**
 * Phase 8D (RG27) : fenêtre ROUGE de confirmation avant d'ajouter à un programme une recette
 * qui contient un aliment auquel le patient est allergique. Utilisée par l'éditeur de programme
 * et par la page « Rechercher un repas » ; le texte est rempli en JavaScript (textContent) à
 * partir de la réponse 409 du serveur.
 */
?>
<div class="modal fade modal-allergie" id="modalAllergie" tabindex="-1" aria-labelledby="modalAllergieTitre" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="modalAllergieTitre">
                    <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i> Allergie du patient
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <p class="fw-semibold" id="modalAllergieMessage"></p>
                <ul class="mb-3" id="modalAllergieListe"></ul>
                <p class="small text-body-secondary mb-0">Vous pouvez quand même l'ajouter (par exemple si la recette sera adaptée), mais vérifiez avec le patient.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Ne pas ajouter</button>
                <button type="button" class="btn btn-danger" id="modalAllergieConfirmer">Ajouter quand même</button>
            </div>
        </div>
    </div>
</div>
