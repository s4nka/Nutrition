/*
 * Suivi des repas par le patient (JavaScript sans bibliothèque, Bootstrap pour la fenêtre).
 *
 * Sur « Aujourd'hui » et la fiche d'un repas, chaque carte de repas (article[data-repas])
 * a trois boutons Réalisé / Partiellement / Non réalisé et un lien « Ajouter un commentaire ».
 * Un clic envoie le statut au serveur (fetch POST suivi/enregistrer-json, jeton CSRF dans
 * l'en-tête X-CSRF-Token). Le serveur vérifie tout (repas du patient, RG12) et répond avec
 * le statut enregistré : la carte est mise à jour sans recharger la page.
 *
 * Les textes venant du serveur sont insérés avec textContent (jamais innerHTML).
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const config = document.getElementById('suiviPatient');
    if (!config) {
        return;
    }
    const modal = document.getElementById('modalCommentaire');
    const formulaire = document.getElementById('formCommentaire');
    let carteCourante = null;   // carte dont la fenêtre « commentaire » est ouverte

    /** Petit message en bas de l'écran (succes ou erreur). */
    function afficherToast(message, type) {
        const toast = document.createElement('div');
        toast.className = 'toast align-items-center border-0 ' + (type === 'erreur' ? 'text-bg-danger' : 'text-bg-success');
        toast.setAttribute('role', type === 'erreur' ? 'alert' : 'status');
        const ligne = document.createElement('div');
        ligne.className = 'd-flex';
        const texte = document.createElement('div');
        texte.className = 'toast-body';
        texte.textContent = message;
        const fermer = document.createElement('button');
        fermer.type = 'button';
        fermer.className = 'btn-close btn-close-white me-2 m-auto';
        fermer.setAttribute('data-bs-dismiss', 'toast');
        fermer.setAttribute('aria-label', 'Fermer');
        ligne.appendChild(texte);
        ligne.appendChild(fermer);
        toast.appendChild(ligne);
        document.getElementById('zoneToasts').appendChild(toast);
        toast.addEventListener('hidden.bs.toast', function () { toast.remove(); });
        new bootstrap.Toast(toast, { delay: type === 'erreur' ? 8000 : 3000 }).show();
    }

    /**
     * Envoie le suivi d'un repas. « commentaire » vaut undefined pour un simple bouton
     * de statut : le champ n'est alors pas envoyé et le commentaire existant est conservé.
     * « boutonClique » reçoit un indicateur de chargement pendant l'envoi.
     */
    async function envoyer(carte, statut, commentaire, boutonClique) {
        const donnees = new FormData();
        donnees.append('statut', statut);
        if (commentaire !== undefined) {
            donnees.append('commentaire', commentaire);
        }
        const boutons = carte.querySelectorAll('[data-statut]');
        boutons.forEach(function (b) { b.disabled = true; });   // pas de double envoi
        const indicateur = document.createElement('span');
        indicateur.className = 'spinner-border spinner-border-sm me-1';
        indicateur.setAttribute('aria-hidden', 'true');
        if (boutonClique) {
            boutonClique.prepend(indicateur);
        }
        carte.setAttribute('aria-busy', 'true');
        try {
            const reponse = await fetch(config.dataset.url + '&repas=' + encodeURIComponent(carte.dataset.repas), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-Token': config.dataset.jeton },
                body: donnees
            });
            const json = await reponse.json();
            if (!reponse.ok) {
                afficherToast(json.erreur || 'Le suivi n\'a pas pu être enregistré.', 'erreur');
                return false;
            }
            mettreAJourCarte(carte, json);
            mettreAJourCompteur(json.jour);
            afficherToast(json.message, 'succes');
            return true;
        } catch (e) {
            afficherToast('Le serveur ne répond pas. Vérifiez votre connexion puis réessayez.', 'erreur');
            return false;
        } finally {
            boutons.forEach(function (b) { b.disabled = false; });
            indicateur.remove();
            carte.setAttribute('aria-busy', 'false');
        }
    }

    /** Met en évidence le statut choisi, met à jour le badge et le commentaire de la carte. */
    function mettreAJourCarte(carte, suivi) {
        carte.querySelectorAll('[data-statut]').forEach(function (bouton) {
            const actif = bouton.dataset.statut === suivi.statut;
            bouton.classList.toggle('active', actif);
            bouton.setAttribute('aria-pressed', actif ? 'true' : 'false');
        });
        const badge = carte.querySelector('[data-badge-suivi]');
        badge.className = 'badge badge-suivi badge-suivi-' + suivi.statut;
        badge.replaceChildren();
        const icone = document.createElement('i');
        icone.className = 'bi bi-' + suivi.icone;
        icone.setAttribute('aria-hidden', 'true');
        badge.appendChild(icone);
        badge.appendChild(document.createTextNode(' ' + suivi.libelle));

        const zoneCommentaire = carte.querySelector('[data-commentaire]');
        zoneCommentaire.querySelector('[data-commentaire-texte]').textContent = suivi.commentaire || '';
        zoneCommentaire.classList.toggle('d-none', !suivi.commentaire);
        const lien = carte.querySelector('[data-ouvrir-commentaire]');
        if (lien) {
            lien.dataset.statutActuel = suivi.statut;
            lien.lastChild.textContent = suivi.commentaire ? 'Modifier mon commentaire' : 'Ajouter un commentaire';
        }
    }

    /** Compteur « Repas renseignés : 3 / 5 » et sa barre (page « Aujourd'hui »). */
    function mettreAJourCompteur(jour) {
        const compteur = document.querySelector('[data-compteur-jour="' + jour.date + '"]');
        if (!compteur) {
            return;
        }
        compteur.querySelector('[data-nb-suivis]').textContent = String(jour.nb_suivis);
        const barre = document.querySelector('[data-barre-suivi]');
        if (barre) {
            barre.setAttribute('aria-valuenow', String(jour.nb_suivis));
            barre.querySelector('.progress-bar').style.width = Math.round(100 * jour.nb_suivis / jour.nb_repas) + '%';
        }
    }

    // Boutons de statut
    document.querySelectorAll('article[data-repas] [data-statut]').forEach(function (bouton) {
        bouton.addEventListener('click', function () {
            envoyer(bouton.closest('article[data-repas]'), bouton.dataset.statut, undefined, bouton);
        });
    });

    // Fenêtre « Ajouter un commentaire » : statut (obligatoire) + commentaire
    document.querySelectorAll('[data-ouvrir-commentaire]').forEach(function (lien) {
        lien.addEventListener('click', function () {
            carteCourante = lien.closest('article[data-repas]');
            document.getElementById('commentaireContexte').textContent = lien.dataset.nom;
            document.getElementById('commentaireTexte').value = carteCourante.querySelector('[data-commentaire-texte]').textContent;
            formulaire.querySelectorAll('input[name="statut"]').forEach(function (choix) {
                choix.checked = choix.value === lien.dataset.statutActuel;
            });
            bootstrap.Modal.getOrCreateInstance(modal).show();
        });
    });

    modal.addEventListener('shown.bs.modal', function () { document.getElementById('commentaireTexte').focus(); });

    formulaire.addEventListener('submit', async function (e) {
        e.preventDefault();
        const choix = formulaire.querySelector('input[name="statut"]:checked');
        if (!choix) {
            afficherToast('Indiquez d\'abord si le repas a été réalisé, partiellement ou non.', 'erreur');
            return;
        }
        const bouton = formulaire.querySelector('button[type="submit"]');
        bouton.disabled = true;
        const ok = await envoyer(carteCourante, choix.value, document.getElementById('commentaireTexte').value, bouton);
        bouton.disabled = false;
        if (ok) {
            bootstrap.Modal.getOrCreateInstance(modal).hide();
        }
    });
});
