/*
 * Visite guidée de l'espace patient (phase 8F), JavaScript sans bibliothèque.
 *
 * Montrée une seule fois, sur « Aujourd'hui » : 4 étapes, chacune met en valeur un élément de la page
 * (un halo autour de l'élément, le reste de la page assombri) avec une bulle d'explication.
 * « Passer la visite », Échap ou « Terminer » ferment la visite et préviennent le serveur
 * (POST compte/tour-vu-json, jeton CSRF dans l'en-tête) : elle ne réapparaîtra plus.
 *
 * Accessibilité : la bulle est une fenêtre (role="dialog", aria-modal) ; le focus y est placé
 * et reste dans la bulle (Tab boucle sur ses boutons) ; il revient à la page à la fermeture.
 * Mouvement réduit : pas de glissement du halo, la bulle apparaît directement.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const config = document.getElementById('visiteGuidee');
    if (!config) {
        return;
    }
    // Étapes dont l'élément existe sur la page (ex. pas de boutons de suivi un jour sans repas).
    const etapes = Array.from(config.querySelectorAll('[data-etape-visite]'))
        .map(function (e) { return { cible: premierTrouve(e.dataset.cible), titre: e.dataset.titre, texte: e.dataset.texte }; })
        .filter(function (e) { return e.cible !== null; });
    if (etapes.length === 0) {
        return;
    }
    /** Sélecteurs séparés par « | », par ordre de préférence : le premier présent sur la page. */
    function premierTrouve(selecteurs) {
        return selecteurs.split('|').map(function (s) { return document.querySelector(s); })
            .find(function (el) { return el !== null; }) || null;
    }

    const reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const focusAvant = document.activeElement;
    let indice = 0;

    // Halo (le « trou » lumineux) et bulle.
    const halo = document.createElement('div');
    halo.className = 'visite-halo';
    halo.setAttribute('aria-hidden', 'true');

    const bulle = document.createElement('div');
    bulle.className = 'visite-bulle';
    bulle.setAttribute('role', 'dialog');
    bulle.setAttribute('aria-modal', 'true');
    bulle.setAttribute('aria-labelledby', 'visiteTitre');
    bulle.setAttribute('aria-describedby', 'visiteTexte');

    const compteur = document.createElement('p');
    compteur.className = 'visite-compteur';
    const titre = document.createElement('h2');
    titre.className = 'visite-titre';
    titre.id = 'visiteTitre';
    const texte = document.createElement('p');
    texte.className = 'visite-texte';
    texte.id = 'visiteTexte';
    const points = document.createElement('div');
    points.className = 'visite-points';
    points.setAttribute('aria-hidden', 'true');
    etapes.forEach(function () { points.appendChild(document.createElement('span')); });

    const actions = document.createElement('div');
    actions.className = 'visite-actions';
    const passer = bouton('Passer la visite', 'btn btn-link btn-sm px-0');
    const precedent = bouton('Précédent', 'btn btn-outline-secondary btn-sm');
    const suivant = bouton('Suivant', 'btn btn-primary btn-sm');
    actions.append(passer, precedent, suivant);
    bulle.append(compteur, titre, texte, points, actions);
    document.body.append(halo, bulle);
    document.body.classList.add('visite-en-cours');

    function bouton(libelle, classes) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = classes;
        b.textContent = libelle;
        return b;
    }

    /** Place le halo autour de l'élément de l'étape et la bulle juste en dessous (ou au-dessus). */
    function placer() {
        const etape = etapes[indice];
        const cadre = etape.cible.getBoundingClientRect();
        const marge = 8;
        halo.style.width = (cadre.width + marge * 2) + 'px';
        halo.style.height = (cadre.height + marge * 2) + 'px';
        halo.style.transform = 'translate(' + (cadre.left - marge) + 'px, ' + (cadre.top - marge) + 'px)';

        const hauteurBulle = bulle.offsetHeight;
        const largeurBulle = bulle.offsetWidth;
        let haut = cadre.bottom + marge + 12;
        if (haut + hauteurBulle > window.innerHeight - 8) {
            haut = Math.max(8, cadre.top - marge - 12 - hauteurBulle);   // pas la place dessous : au-dessus
        }
        const gauche = Math.min(Math.max(8, cadre.left + cadre.width / 2 - largeurBulle / 2), window.innerWidth - largeurBulle - 8);
        bulle.style.transform = 'translate(' + gauche + 'px, ' + haut + 'px)';
    }

    function afficher() {
        const etape = etapes[indice];
        compteur.textContent = 'Étape ' + (indice + 1) + ' sur ' + etapes.length;
        titre.textContent = etape.titre;
        texte.textContent = etape.texte;
        precedent.hidden = indice === 0;
        suivant.textContent = indice === etapes.length - 1 ? 'Terminer' : 'Suivant';
        Array.from(points.children).forEach(function (p, i) { p.classList.toggle('actif', i === indice); });
        bulle.classList.remove('visite-bulle-change');
        void bulle.offsetWidth;
        bulle.classList.add('visite-bulle-change');
        // L'élément peut être plus bas dans la page : on le fait venir à l'écran, puis on place le halo.
        const cadre = etape.cible.getBoundingClientRect();
        if (cadre.top < 70 || cadre.bottom > window.innerHeight - 90) {
            etape.cible.scrollIntoView({ block: 'center', behavior: reduit ? 'auto' : 'smooth' });
            setTimeout(placer, reduit ? 0 : 400);
        }
        placer();
        suivant.focus();
    }

    function fermer() {
        document.removeEventListener('keydown', clavier);
        window.removeEventListener('resize', placer);
        window.removeEventListener('scroll', placer);
        halo.remove();
        bulle.remove();
        document.body.classList.remove('visite-en-cours');
        if (focusAvant && typeof focusAvant.focus === 'function') {
            focusAvant.focus();
        }
        // Le serveur note la date : la visite ne sera plus montrée (sans réseau, elle reviendra une fois de plus).
        fetch(config.dataset.url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': config.dataset.jeton }
        }).catch(function () { /* rien à faire */ });
    }

    function clavier(evenement) {
        if (evenement.key === 'Escape') {
            evenement.preventDefault();
            fermer();
        } else if (evenement.key === 'Tab') {
            // Le focus reste dans la bulle.
            const boutons = Array.from(bulle.querySelectorAll('button')).filter(function (b) { return !b.hidden; });
            const premier = boutons[0];
            const dernier = boutons[boutons.length - 1];
            if (evenement.shiftKey && document.activeElement === premier) {
                evenement.preventDefault();
                dernier.focus();
            } else if (!evenement.shiftKey && document.activeElement === dernier) {
                evenement.preventDefault();
                premier.focus();
            } else if (!bulle.contains(document.activeElement)) {
                evenement.preventDefault();
                premier.focus();
            }
        }
    }

    passer.addEventListener('click', fermer);
    precedent.addEventListener('click', function () {
        indice = Math.max(0, indice - 1);
        afficher();
    });
    suivant.addEventListener('click', function () {
        if (indice === etapes.length - 1) {
            fermer();
        } else {
            indice++;
            afficher();
        }
    });
    document.addEventListener('keydown', clavier);
    window.addEventListener('resize', placer);
    window.addEventListener('scroll', placer, { passive: true });
    afficher();
});
