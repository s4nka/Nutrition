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
        const delai = type === 'erreur' ? 8000 : 3000;
        toast.style.setProperty('--duree-toast', delai + 'ms');   // barre de temps restant (app.css)
        new bootstrap.Toast(toast, { delay: delai }).show();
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
            mettreAJourMotivation(json.serie, json.semaine);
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
        if (suivi.statut === 'realise') {
            // Phase 8E : coche dessinée trait par trait (SVG, voir app.css « coche-dessinee »).
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('viewBox', '0 0 16 16');
            svg.setAttribute('class', 'coche-dessinee');
            svg.setAttribute('aria-hidden', 'true');
            const trait = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            trait.setAttribute('d', 'M3 8.5l3.2 3.2L13 4.8');
            trait.setAttribute('pathLength', '1');
            svg.appendChild(trait);
            badge.appendChild(svg);
        } else {
            const icone = document.createElement('i');
            icone.className = 'bi bi-' + suivi.icone;
            icone.setAttribute('aria-hidden', 'true');
            badge.appendChild(icone);
        }
        badge.appendChild(document.createTextNode(' ' + suivi.libelle));
        animerCarte(carte, suivi.statut);

        const zoneCommentaire = carte.querySelector('[data-commentaire]');
        zoneCommentaire.querySelector('[data-commentaire-texte]').textContent = suivi.commentaire || '';
        zoneCommentaire.classList.toggle('d-none', !suivi.commentaire);
        const lien = carte.querySelector('[data-ouvrir-commentaire]');
        if (lien) {
            lien.dataset.statutActuel = suivi.statut;
            lien.lastChild.textContent = suivi.commentaire ? 'Modifier mon commentaire' : 'Ajouter un commentaire';
        }
    }

    /**
     * Compteur « Repas renseignés : 3 / 5 », anneau de la journée et message d'encouragement
     * (page « Aujourd'hui »). Phase 8E : quand le dernier repas fait passer la journée à
     * « complète » (tous réalisés ou partiels), petite célébration (celebration.js).
     */
    function mettreAJourCompteur(jour) {
        const compteur = document.querySelector('[data-compteur-jour="' + jour.date + '"]');
        if (!compteur) {
            return;
        }
        compteur.querySelector('[data-nb-suivis]').textContent = String(jour.nb_suivis);
        const anneau = document.querySelector('[data-barre-suivi]');
        if (anneau) {
            anneau.setAttribute('aria-valuenow', String(jour.nb_suivis));
            const valeur = anneau.querySelector('.anneau-valeur');
            if (valeur) {
                valeur.style.strokeDashoffset = String(100 - Math.round(100 * jour.nb_suivis / jour.nb_repas));
            }
            const nombre = anneau.querySelector('[data-anneau-nombre]');
            if (nombre) {
                nombre.textContent = String(jour.nb_suivis);
            }
        }
        const carteJour = document.querySelector('[data-journee]');
        if (!carteJour) {
            return;
        }
        // Mêmes règles que la vue aujourdhui.php ; les textes viennent des attributs data-message-… de la carte.
        let etat = 'debut';
        let modele = carteJour.dataset.messageDebut;
        if (jour.nb_suivis > 0 && jour.nb_suivis < jour.nb_repas) {
            etat = 'en_cours';
            modele = carteJour.dataset.messageEnCours;
        } else if (jour.nb_suivis === jour.nb_repas && jour.nb_faits === jour.nb_repas) {
            etat = 'complete';
            modele = carteJour.dataset.messageComplete;
        } else if (jour.nb_suivis === jour.nb_repas) {
            etat = 'renseignee';
            modele = carteJour.dataset.messageRenseignee;
        }
        const message = carteJour.querySelector('[data-message-journee]');
        const texte = (modele || '').replace('{n}', String(jour.nb_repas - jour.nb_suivis));
        if (message.textContent.trim() !== texte) {
            message.textContent = texte;   // zone aria-live : le message est lu par les lecteurs d'écran
        }
        const etaitComplete = carteJour.classList.contains('journee-complete');
        carteJour.classList.toggle('journee-complete', etat === 'complete');
        if (etat === 'complete' && !etaitComplete && typeof lancerCelebration === 'function') {
            lancerCelebration(carteJour);
        }
    }

    /**
     * Phase 8E : cartes « Ma série » et « Cette semaine » (page « Aujourd'hui »), avec les
     * valeurs recalculées par le serveur. Les textes viennent des attributs data-message-… de la carte.
     */
    function mettreAJourMotivation(serie, semaine) {
        const carteSerie = document.querySelector('[data-serie]');
        if (carteSerie && typeof serie === 'number') {
            const nombre = carteSerie.querySelector('[data-serie-nombre]');
            if (nombre.textContent !== String(serie)) {
                nombre.textContent = String(serie);
                carteSerie.classList.remove('serie-change');
                void carteSerie.offsetWidth;   // relance l'animation
                carteSerie.classList.add('serie-change');
            }
            carteSerie.querySelector('[data-serie-unite]').textContent = serie > 1 ? 'jours' : 'jour';
            carteSerie.classList.toggle('serie-active', serie > 0);
            let message = carteSerie.dataset.messagePlusieurs;
            if (serie === 0) {
                message = carteSerie.dataset.messageZero;
            } else if (serie === 1) {
                message = carteSerie.dataset.messageUn;
            }
            const zone = carteSerie.querySelector('[data-serie-message]');
            if (zone.textContent !== message) {
                zone.textContent = message;
            }
        }
        const carteSemaine = semaine ? document.querySelector('[data-bilan-semaine="' + semaine.numero + '"]') : null;
        if (carteSemaine && semaine.prevus > 0) {
            carteSemaine.querySelector('[data-semaine-renseignes]').textContent = String(semaine.renseignes);
            const barre = carteSemaine.querySelector('[data-semaine-barre]');
            barre.setAttribute('aria-valuenow', String(semaine.renseignes));
            barre.querySelector('.progress-bar').style.setProperty('--valeur', String(semaine.renseignes / semaine.prevus));
        }
    }

    /** Petite animation de la carte qui vient d'être renseignée (lueur, coche dessinée). */
    function animerCarte(carte, statut) {
        carte.classList.remove('vient-renseigne', 'vient-renseigne-realise', 'vient-renseigne-partiel', 'vient-renseigne-non_realise');
        void carte.offsetWidth;   // relance l'animation CSS si la même carte est renseignée deux fois de suite
        carte.classList.add('vient-renseigne', 'vient-renseigne-' + statut);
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
