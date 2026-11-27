/*
 * Mode clair / mode sombre (phase 8E, évolution n° 10 du cahier §9).
 *
 * Ce petit fichier est chargé dans <head>, AVANT l'affichage de la page : le thème est posé
 * sur <html data-bs-theme="…"> tout de suite, sans « flash » de la page claire.
 * - Par défaut, on suit le réglage du système (prefers-color-scheme), y compris s'il change.
 * - Un clic sur un bouton [data-basculer-theme] inverse le thème et mémorise le choix
 *   dans localStorage (dans un try/catch : navigation privée ou stockage bloqué → on ne mémorise
 *   simplement pas, sans erreur).
 * - Un événement « nutrition:theme » est envoyé sur document à chaque changement
 *   (les graphiques Chart.js se redessinent avec les bonnes couleurs).
 */
'use strict';

(function () {
    const CLE = 'nutrition-theme';
    const systeme = window.matchMedia('(prefers-color-scheme: dark)');

    function lireChoix() {
        try {
            const valeur = window.localStorage.getItem(CLE);
            return valeur === 'clair' || valeur === 'sombre' ? valeur : null;
        } catch (e) {
            return null;
        }
    }

    function memoriser(choix) {
        try {
            window.localStorage.setItem(CLE, choix);
        } catch (e) {
            // Stockage indisponible : le choix vaut pour cette page seulement.
        }
    }

    function appliquer(sombre, annoncer) {
        document.documentElement.setAttribute('data-bs-theme', sombre ? 'dark' : 'light');
        document.querySelectorAll('[data-basculer-theme]').forEach(function (bouton) {
            const libelle = sombre ? 'Activer le mode clair' : 'Activer le mode sombre';
            bouton.setAttribute('aria-label', libelle);
            bouton.setAttribute('title', libelle);
            bouton.setAttribute('aria-pressed', sombre ? 'true' : 'false');
        });
        if (annoncer) {
            document.dispatchEvent(new CustomEvent('nutrition:theme', { detail: { sombre: sombre } }));
        }
    }

    function estSombre() {
        const choix = lireChoix();
        return choix === null ? systeme.matches : choix === 'sombre';
    }

    // 1. Tout de suite (le <body> n'existe pas encore : seul <html> est modifié).
    document.documentElement.setAttribute('data-bs-theme', estSombre() ? 'dark' : 'light');

    // Phase 8F : fondu entre les pages (API View Transitions, app.css §21.1). Quand le navigateur
    // ne peut pas jouer la transition (onglet en arrière-plan…), il l'abandonne : c'est normal,
    // on l'ignore au lieu de laisser une erreur dans la console. Ce script est dans <head> : il est
    // en place avant que la nouvelle page s'affiche.
    function ignorerAbandon(evenement) {
        const transition = evenement.viewTransition;
        if (transition) {
            if (document.visibilityState !== 'visible') {
                transition.skipTransition();   // page invisible : aucun fondu à jouer
            }
            [transition.ready, transition.finished, transition.updateCallbackDone].forEach(function (promesse) {
                if (promesse) {
                    promesse.catch(function () { /* transition abandonnée : rien à faire */ });
                }
            });
        }
    }
    window.addEventListener('pagereveal', ignorerAbandon);
    window.addEventListener('pageswap', ignorerAbandon);

    // 2. Le système change de thème et l'utilisateur n'a rien choisi : on suit.
    systeme.addEventListener('change', function () {
        if (lireChoix() === null) {
            appliquer(systeme.matches, true);
        }
    });

    // 3. Boutons de bascule (barre du haut).
    document.addEventListener('DOMContentLoaded', function () {
        appliquer(estSombre(), false);   // libellés des boutons seulement
        document.querySelectorAll('[data-basculer-theme]').forEach(function (bouton) {
            bouton.addEventListener('click', function () {
                const sombre = document.documentElement.getAttribute('data-bs-theme') !== 'dark';
                memoriser(sombre ? 'sombre' : 'clair');
                appliquer(sombre, true);
            });
        });
    });
}());
