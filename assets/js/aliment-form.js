/*
 * Formulaire d'aliment : quand on change l'unité (100 g / 100 ml), les libellés
 * « / 100 g » des champs de valeurs sont mis à jour pour éviter toute confusion.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const choixUnite = document.querySelector('select#unite');
    if (!choixUnite) {
        return;
    }
    choixUnite.addEventListener('change', function () {
        document.querySelectorAll('[data-unite-aliment]').forEach(function (element) {
            element.textContent = choixUnite.value;
        });
    });
});
