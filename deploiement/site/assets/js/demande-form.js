/**
 * Formulaire « Nouvelle demande » de l'espace patient (confort seulement :
 * la validation qui fait foi est faite par le serveur, RG19).
 *  - le choix du nutritionniste souhaité n'apparaît que pour un changement de nutritionniste ;
 *  - un compteur indique combien de caractères il reste à écrire (20 au minimum).
 */
(function () {
    'use strict';

    var bloc = document.getElementById('blocChangement');
    var choix = document.querySelectorAll('input[name="type"]');
    var motif = document.getElementById('motif');
    var compteur = document.getElementById('compteurMotif');

    /** Affiche ou masque le bloc « Nutritionniste souhaité » selon le type coché. */
    function majBlocChangement() {
        var coche = document.querySelector('input[name="type"]:checked');
        if (bloc) {
            bloc.hidden = !coche || coche.value !== 'changement_nutritionniste';
        }
    }

    /** Met à jour le compteur de caractères du message. */
    function majCompteur() {
        if (!motif || !compteur) {
            return;
        }
        var minimum = parseInt(motif.getAttribute('minlength'), 10) || 0;
        var longueur = motif.value.trim().length;
        if (longueur < minimum) {
            var reste = minimum - longueur;
            compteur.textContent = 'Encore ' + reste + ' caractère' + (reste > 1 ? 's' : '') + '.';
        } else {
            compteur.textContent = longueur + ' caractères.';
        }
    }

    choix.forEach(function (radio) {
        radio.addEventListener('change', majBlocChangement);
    });
    if (motif) {
        motif.addEventListener('input', majCompteur);
    }
    majBlocChangement();
    majCompteur();
})();
