/*
 * Nutrition — comportements communs à toutes les pages (JavaScript sans bibliothèque).
 *
 * 1. Confirmation avant les actions importantes : tout formulaire portant
 *    l'attribut data-confirmation="Message" ouvre la fenêtre de confirmation
 *    avant d'être envoyé (texte du bouton : data-confirmation-bouton ;
 *    bouton rouge avec data-confirmation-style="danger").
 * 2. Bouton « œil » pour afficher / masquer un mot de passe
 *    (attribut data-afficher-mot-de-passe="id-du-champ").
 * 3. Fenêtre « Renommer » (catégories d'aliments).
 * 4. Boutons « Copier ».
 * 5. Boutons « Imprimer » (data-imprimer) : version imprimable de la page
 *    (feuille de style d'impression, app.css §14).
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    initialiserConfirmations();
    initialiserAffichageMotDePasse();
    initialiserRenommage();
    initialiserCopie();
    initialiserImpression();
});

/*
 * 5. Boutons « Imprimer » : ouvrent la boîte d'impression du navigateur. La mise en page
 *    imprimée (sans menu ni boutons) est faite par la feuille de style @media print.
 */
function initialiserImpression() {
    document.querySelectorAll('[data-imprimer]').forEach(function (bouton) {
        bouton.addEventListener('click', function () { window.print(); });
    });
}

/*
 * 4. Boutons « Copier » : data-copier="id-de-l-element" copie son texte dans le
 *    presse-papiers (avec repli si l'API du presse-papiers n'est pas disponible,
 *    par exemple en http hors de localhost).
 */
function initialiserCopie() {
    document.querySelectorAll('[data-copier]').forEach(function (bouton) {
        const source = document.getElementById(bouton.dataset.copier);
        if (!source) {
            return;
        }
        const libelle = bouton.innerHTML;
        bouton.addEventListener('click', function () {
            const texte = source.value !== undefined ? source.value : source.textContent;
            const confirmer = function () {
                bouton.textContent = 'Copié !';
                setTimeout(function () { bouton.innerHTML = libelle; }, 2000);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(texte).then(confirmer);
            } else {
                source.removeAttribute('aria-hidden');
                source.classList.remove('visually-hidden');
                source.select();
                document.execCommand('copy');
                source.classList.add('visually-hidden');
                source.setAttribute('aria-hidden', 'true');
                confirmer();
            }
        });
    });
}

/*
 * 3. Fenêtre « Renommer » (catégories d'aliments) : le bouton cliqué fournit
 *    l'adresse du formulaire (data-renommer-action) et le nom actuel (data-renommer-nom).
 */
function initialiserRenommage() {
    const fenetre = document.getElementById('modalRenommer');
    if (!fenetre) {
        return;
    }
    const formulaire = document.getElementById('formulaireRenommer');
    const champ = document.getElementById('nouveauNom');
    fenetre.addEventListener('show.bs.modal', function (evenement) {
        const bouton = evenement.relatedTarget;
        formulaire.action = bouton.dataset.renommerAction;
        champ.value = bouton.dataset.renommerNom;
    });
    fenetre.addEventListener('shown.bs.modal', function () {
        champ.focus();
        champ.select();
    });
}

function initialiserConfirmations() {
    const fenetre = document.getElementById('modalConfirmation');
    if (!fenetre || typeof bootstrap === 'undefined') {
        return;
    }
    const modal = new bootstrap.Modal(fenetre);
    const zoneMessage = document.getElementById('modalConfirmationMessage');
    const boutonValider = document.getElementById('modalConfirmationValider');
    let formulaireEnAttente = null;

    document.querySelectorAll('form[data-confirmation]').forEach(function (formulaire) {
        formulaire.addEventListener('submit', function (evenement) {
            // Déjà confirmé : on laisse partir le formulaire.
            if (formulaire.dataset.confirme === 'oui') {
                return;
            }
            evenement.preventDefault();
            formulaireEnAttente = formulaire;
            zoneMessage.textContent = formulaire.dataset.confirmation;   // textContent : pas d'injection HTML
            boutonValider.textContent = formulaire.dataset.confirmationBouton || 'Confirmer';
            // Bouton rouge pour une action destructrice (data-confirmation-style="danger").
            boutonValider.className = 'btn btn-' + (formulaire.dataset.confirmationStyle === 'danger' ? 'danger' : 'primary');
            modal.show();
        });
    });

    boutonValider.addEventListener('click', function () {
        if (formulaireEnAttente) {
            formulaireEnAttente.dataset.confirme = 'oui';
            boutonValider.disabled = true;
            formulaireEnAttente.requestSubmit();
        }
    });

    fenetre.addEventListener('hidden.bs.modal', function () {
        boutonValider.disabled = false;
        // Fenêtre fermée sans confirmer : ce formulaire ne doit plus être envoyé par une
        // confirmation ultérieure (la même fenêtre sert aussi à l'éditeur de programme).
        if (formulaireEnAttente && formulaireEnAttente.dataset.confirme !== 'oui') {
            formulaireEnAttente = null;
        }
    });
}

function initialiserAffichageMotDePasse() {
    document.querySelectorAll('[data-afficher-mot-de-passe]').forEach(function (bouton) {
        const champ = document.getElementById(bouton.dataset.afficherMotDePasse);
        if (!champ) {
            return;
        }
        bouton.addEventListener('click', function () {
            const visible = champ.type === 'text';
            champ.type = visible ? 'password' : 'text';
            bouton.querySelector('.bi').className = visible ? 'bi bi-eye' : 'bi bi-eye-slash';
            const libelle = visible ? 'Afficher le mot de passe' : 'Masquer le mot de passe';
            bouton.setAttribute('aria-label', libelle);
            bouton.setAttribute('title', libelle);
        });
    });
}
