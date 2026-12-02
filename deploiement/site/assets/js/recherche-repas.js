/*
 * « Rechercher un repas » : fenêtre « Ajouter au programme… » (JavaScript sans bibliothèque).
 *
 * Le bouton d'un résultat ouvre la fenêtre avec la recette choisie. On choisit un
 * programme (brouillon ou actif d'un de ses patients), une date et un type de repas ;
 * l'envoi passe par fetch() vers programmes/ajouter-repas-json, le même point d'accès
 * que l'éditeur de programme : le serveur contrôle les droits (RG15), la date (RG08),
 * les portions (RG14) et une recette déjà présente dans la case (RG16).
 *
 * Pendant l'envoi, le bouton est désactivé et affiche un indicateur de chargement ;
 * en cas d'erreur, le message du serveur (ou un message de connexion) s'affiche dans la fenêtre.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const fenetre = document.getElementById('modalAjoutProgramme');
    const formulaire = document.getElementById('formAjoutProgramme');
    const choixProgramme = document.getElementById('ajoutProgramme');
    if (!fenetre || !formulaire || !choixProgramme) {
        return;   // aucun programme disponible : la fenêtre n'affiche qu'un message
    }
    const champDate = document.getElementById('ajoutDate');
    const zoneErreur = document.getElementById('ajoutErreur');
    const bouton = document.getElementById('ajoutValider');
    const indicateur = bouton.querySelector('.spinner-border');
    const libelle = bouton.querySelector('.libelle-bouton');

    /** Date du jour au format AAAA-MM-JJ (heure locale du navigateur). */
    function aujourdhui() {
        const d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    /** Limite la date aux dates du programme choisi (RG08) et propose aujourd'hui si possible. */
    function adapterDate() {
        const option = choixProgramme.selectedOptions[0];
        champDate.min = option.dataset.debut;
        champDate.max = option.dataset.fin;
        if (!champDate.value || champDate.value < champDate.min || champDate.value > champDate.max) {
            const jour = aujourdhui();
            champDate.value = jour >= champDate.min && jour <= champDate.max ? jour : champDate.min;
        }
    }

    /**
     * Phase 8C : si le patient du programme choisi a déjà signalé cette recette
     * (« Ce plat ne me convient pas »), on l'indique avant l'ajout.
     */
    function adapterAvertissementRefus() {
        const zone = document.getElementById('ajoutRefus');
        const option = choixProgramme.selectedOptions[0];
        let refus = {};
        try {
            refus = JSON.parse(option.dataset.refus || '{}');
        } catch (e) {
            refus = {};
        }
        const motifs = refus[document.getElementById('ajoutRecetteId').value];
        zone.textContent = motifs ? 'Déjà refusé par le patient : ' + motifs : '';
        zone.classList.toggle('d-none', !motifs);

        // Phase 8D (RG27) : la recette contient-elle une exclusion du patient de ce programme ?
        const zoneConflit = document.getElementById('ajoutConflit');
        let conflits = {};
        try {
            conflits = JSON.parse(option.dataset.conflits || '{}');
        } catch (e) {
            conflits = {};
        }
        const conflit = conflits[document.getElementById('ajoutRecetteId').value];
        zoneConflit.textContent = conflit ? conflit.textes.join(' ; ') : '';
        zoneConflit.className = 'alert py-2 small alerte-conflit' + (conflit
            ? ' alerte-conflit-' + conflit.niveau + (conflit.niveau === 'allergie' ? ' alert-danger' : ' alert-warning')
            : ' d-none');
    }

    function afficherErreur(message) {
        zoneErreur.textContent = message;
        zoneErreur.classList.toggle('d-none', !message);
    }

    function chargement(actif) {
        bouton.disabled = actif;
        indicateur.classList.toggle('d-none', !actif);
        libelle.textContent = actif ? 'Ajout…' : 'Ajouter';
    }

    // Ouverture : on retient la recette du bouton cliqué.
    fenetre.addEventListener('show.bs.modal', function (evenement) {
        const declencheur = evenement.relatedTarget;
        if (!declencheur) {
            return;   // fenêtre rouverte après la fenêtre d'allergie : on garde la saisie
        }
        document.getElementById('ajoutRecetteId').value = declencheur.dataset.recetteId;
        document.getElementById('ajoutRecetteNom').textContent = declencheur.dataset.recetteNom;
        afficherErreur('');
        chargement(false);
        adapterDate();
        adapterAvertissementRefus();
    });
    fenetre.addEventListener('shown.bs.modal', function () { choixProgramme.focus(); });
    choixProgramme.addEventListener('change', function () {
        adapterDate();
        adapterAvertissementRefus();
    });

    formulaire.addEventListener('submit', function (e) {
        e.preventDefault();
        envoyer(false);
    });

    /** Envoi de l'ajout ; confirmation = vrai après « Ajouter quand même » (allergie, RG27). */
    async function envoyer(confirmation) {
        afficherErreur('');
        if (!champDate.value) {
            afficherErreur('Choisissez une date.');
            champDate.focus();
            return;
        }
        const option = choixProgramme.selectedOptions[0];
        const donnees = new FormData();
        donnees.append('recette_id', document.getElementById('ajoutRecetteId').value);
        donnees.append('date', champDate.value);
        donnees.append('type', document.getElementById('ajoutType').value);
        donnees.append('nb_portions', document.getElementById('ajoutPortionsProgramme').value);
        if (confirmation) {
            donnees.append('confirmer_allergie', '1');
        }

        chargement(true);
        try {
            const reponse = await fetch(option.dataset.urlAjouter, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-Token': formulaire.dataset.jeton },
                body: donnees
            });
            let json = {};
            try {
                json = await reponse.json();
            } catch (erreurLecture) {
                json = {};   // réponse qui n'est pas du JSON (erreur du serveur)
            }
            if (reponse.status === 409 && json.confirmation_requise) {
                // Allergie du patient : fenêtre rouge, puis nouvel envoi avec la confirmation.
                const modalAjout = bootstrap.Modal.getOrCreateInstance(fenetre);
                modalAjout.hide();
                confirmerAllergie(json, function () {
                    envoyer(true);
                }, function () {
                    modalAjout.show();
                });
                return;
            }
            if (!reponse.ok) {
                afficherErreur(json.erreur || 'L\'ajout n\'a pas pu être effectué. Réessayez.');
                bootstrap.Modal.getOrCreateInstance(fenetre).show();   // fermée si l'envoi suivait une confirmation
                return;
            }
            bootstrap.Modal.getOrCreateInstance(fenetre).hide();
            afficherToast(json.message, json.type, lienVersSemaine(option, champDate.value));
        } catch (erreurReseau) {
            afficherErreur('Le serveur ne répond pas. Vérifiez la connexion puis réessayez.');
        } finally {
            chargement(false);
        }
    }

    /** Lien vers l'éditeur, ouvert à la semaine de la date choisie (semaines de 7 jours depuis le début). */
    function lienVersSemaine(option, date) {
        const ecart = (Date.parse(date) - Date.parse(option.dataset.debut)) / 86400000;
        return option.dataset.urlVoir + '&semaine=' + (Math.floor(ecart / 7) + 1);
    }

    /** Message en bas de l'écran, avec un lien « Ouvrir le programme ». Textes insérés avec textContent. */
    function afficherToast(message, type, lien) {
        const toast = document.createElement('div');
        toast.className = 'toast align-items-center border-0 ' + (type === 'avertissement' ? 'text-bg-warning' : 'text-bg-success');
        toast.setAttribute('role', 'status');
        const ligne = document.createElement('div');
        ligne.className = 'd-flex';
        const corps = document.createElement('div');
        corps.className = 'toast-body';
        corps.textContent = message + ' ';
        const a = document.createElement('a');
        a.href = lien;
        a.className = 'fw-semibold ' + (type === 'avertissement' ? 'link-dark' : 'link-light');
        a.textContent = 'Ouvrir le programme';
        corps.appendChild(a);
        ligne.appendChild(corps);
        const fermer = document.createElement('button');
        fermer.type = 'button';
        fermer.className = 'btn-close me-2 m-auto' + (type === 'avertissement' ? '' : ' btn-close-white');
        fermer.setAttribute('data-bs-dismiss', 'toast');
        fermer.setAttribute('aria-label', 'Fermer');
        ligne.appendChild(fermer);
        toast.appendChild(ligne);
        document.getElementById('zoneToasts').appendChild(toast);
        toast.addEventListener('hidden.bs.toast', function () { toast.remove(); });
        new bootstrap.Toast(toast, { delay: 8000 }).show();
    }
});
