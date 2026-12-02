/*
 * Formulaire patient : bouton « Générer » du mot de passe provisoire.
 * Le mot de passe est produit par le serveur (patients/mot-de-passe-json), avec
 * le même générateur que la réinitialisation : un seul code pour la règle.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const bouton = document.getElementById('genererMotDePasse');
    const champ = document.getElementById('mot_de_passe');
    if (!bouton || !champ) {
        return;
    }
    bouton.addEventListener('click', function () {
        bouton.disabled = true;
        const indicateur = document.createElement('span');
        indicateur.className = 'spinner-border spinner-border-sm me-1';
        indicateur.setAttribute('aria-hidden', 'true');
        bouton.prepend(indicateur);
        fetch(bouton.dataset.url, { headers: { 'Accept': 'application/json' } })
            .then(function (reponse) {
                if (!reponse.ok) {
                    throw new Error('HTTP ' + reponse.status);
                }
                return reponse.json();
            })
            .then(function (donnees) {
                champ.value = donnees.mot_de_passe;
                champ.classList.remove('is-invalid');
                champ.focus();
                champ.select();
            })
            .catch(function () {
                champ.placeholder = 'Génération impossible : saisissez un mot de passe.';
            })
            .finally(function () {
                bouton.disabled = false;
                indicateur.remove();
            });
    });
});
