/*
 * « Programme proposé » (espace patient, phase 8C) — JavaScript sans bibliothèque.
 *
 * Sur chaque repas (article[data-repas-propose]) :
 * - « Ce plat ne me convient pas » ouvre une fenêtre (raison + précision), puis envoie le
 *   signalement (fetch POST patient/signaler-repas-json, jeton CSRF dans l'en-tête X-CSRF-Token) ;
 * - « Annuler le signalement » le retire (patient/annuler-signalement-json).
 * Le serveur garde les signalements dans la session du patient jusqu'à sa réponse, et vérifie
 * tout (repas de ce patient, programme proposé, raison valide).
 *
 * Les textes venant du serveur sont insérés avec textContent (jamais innerHTML).
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const config = document.getElementById('examenProgramme');
    if (!config) {
        return;   // programme « à revoir » : lecture seule
    }
    const modalElement = document.getElementById('modalSignalement');
    const modal = new bootstrap.Modal(modalElement);
    const formulaire = document.getElementById('formSignalement');
    const precision = document.getElementById('precisionSignalement');
    const erreur = document.getElementById('erreurSignalement');
    let carteCourante = null;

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
        const delai = type === 'erreur' ? 8000 : 3500;
        toast.style.setProperty('--duree-toast', delai + 'ms');   // barre de temps restant (app.css)
        new bootstrap.Toast(toast, { delay: delai }).show();
    }

    /** Envoie une requête POST et renvoie { ok, json }. */
    async function envoyer(url, repasId, donnees) {
        try {
            const reponse = await fetch(url + '&repas=' + encodeURIComponent(repasId), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-Token': config.dataset.jeton },
                body: donnees
            });
            const json = await reponse.json();
            return { ok: reponse.ok, json: json };
        } catch (e) {
            return { ok: false, json: { erreur: 'Connexion impossible. Vérifiez votre réseau puis réessayez.' } };
        }
    }

    /** Met à jour l'affichage d'une carte (signalée ou non) et le compteur du bas de page. */
    function mettreAJour(carte, texte, nombre) {
        const signale = texte !== null;
        carte.classList.toggle('repas-signale', signale);
        carte.querySelector('[data-badge-signalement]').classList.toggle('d-none', !signale);
        carte.querySelector('[data-texte-signalement]').classList.toggle('d-none', !signale);
        carte.querySelector('[data-texte]').textContent = signale ? texte : '';
        carte.querySelector('[data-annuler-signalement]').classList.toggle('d-none', !signale);
        carte.querySelector('[data-libelle-signaler]').textContent = signale ? 'Changer la raison' : 'Ce plat ne me convient pas';
        document.getElementById('nombreSignalements').textContent = String(nombre);
        const aucun = document.getElementById('aucunSignalement');
        if (aucun) {
            aucun.classList.add('d-none');
        }
        document.getElementById('signalementsModifies').classList.remove('d-none');
        // Phase 8E : le badge « Signalé » apparaît en se balançant ; la carte s'éclaire un instant.
        carte.classList.remove('vient-signale', 'vient-annule');
        void carte.offsetWidth;   // relance l'animation CSS
        carte.classList.add(signale ? 'vient-signale' : 'vient-annule');
    }

    // Ouverture de la fenêtre « Ce plat ne me convient pas ».
    document.querySelectorAll('[data-signaler]').forEach(function (bouton) {
        bouton.addEventListener('click', function () {
            carteCourante = bouton.closest('[data-repas-propose]');
            formulaire.reset();
            erreur.textContent = '';
            document.getElementById('signalementContexte').textContent = carteCourante.dataset.nom;
            modal.show();
        });
    });

    // Envoi du signalement.
    formulaire.addEventListener('submit', async function (evenement) {
        evenement.preventDefault();
        const choix = formulaire.querySelector('input[name="motif"]:checked');
        if (!choix) {
            erreur.textContent = 'Choisissez une raison dans la liste.';
            return;
        }
        if (choix.value === 'autre' && precision.value.trim() === '') {
            erreur.textContent = 'Précisez la raison (champ obligatoire pour « Autre raison »).';
            precision.focus();
            return;
        }
        const donnees = new FormData();
        donnees.append('motif', choix.value);
        donnees.append('precision', precision.value);
        const bouton = formulaire.querySelector('button[type="submit"]');
        bouton.disabled = true;
        const resultat = await envoyer(config.dataset.urlSignaler, carteCourante.dataset.repasPropose, donnees);
        bouton.disabled = false;
        if (!resultat.ok) {
            erreur.textContent = resultat.json.erreur || 'Le signalement n\'a pas pu être enregistré.';
            return;
        }
        mettreAJour(carteCourante, resultat.json.texte, resultat.json.nombre);
        modal.hide();
        afficherToast(resultat.json.message, 'succes');
    });

    // Annulation d'un signalement.
    document.querySelectorAll('[data-annuler-signalement]').forEach(function (bouton) {
        bouton.addEventListener('click', async function () {
            const carte = bouton.closest('[data-repas-propose]');
            bouton.disabled = true;
            const resultat = await envoyer(config.dataset.urlAnnuler, carte.dataset.repasPropose, new FormData());
            bouton.disabled = false;
            if (!resultat.ok) {
                afficherToast(resultat.json.erreur || 'L\'annulation n\'a pas pu être enregistrée.', 'erreur');
                return;
            }
            mettreAJour(carte, null, resultat.json.nombre);
            afficherToast(resultat.json.message, 'succes');
        });
    });
});
