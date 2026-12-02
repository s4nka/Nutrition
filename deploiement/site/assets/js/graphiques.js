/*
 * Outils communs aux graphiques Chart.js (phase 8E) : couleurs de la charte lues dans les
 * variables CSS (donc justes en mode clair ET en mode sombre), animation adoucie (coupée si le
 * système demande de réduire les animations), et nouveau dessin quand le thème change.
 * Chargé avant tableau-de-bord.js et programme-suivi.js.
 */
'use strict';

const Graphiques = {
    /** Valeur actuelle d'une variable CSS de la charte (ex. « --vert »). */
    couleur: function (nom) {
        return getComputedStyle(document.documentElement).getPropertyValue(nom).trim();
    },

    /** Réglages communs : police, couleur du texte et des lignes de la grille. */
    appliquerStyle: function () {
        Chart.defaults.font.family = Graphiques.couleur('--bs-body-font-family');
        Chart.defaults.font.weight = 600;
        Chart.defaults.color = Graphiques.couleur('--texte-doux');
        Chart.defaults.borderColor = Graphiques.couleur('--bordure');
    },

    /** Animation des graphiques : barres qui montent l'une après l'autre (rien si mouvement réduit). */
    animation: function () {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return false;
        }
        return {
            duration: 900,
            easing: 'easeOutQuart',
            delay: function (contexte) {
                return contexte.type === 'data' && contexte.mode === 'default' ? contexte.dataIndex * 120 : 0;
            }
        };
    },

    /** Dégradé vertical pour les barres (du vert profond en bas au vert vif en haut). */
    degradeBarre: function (contexte) {
        const zone = contexte.chart.chartArea;
        if (!zone) {
            return Graphiques.couleur('--vert');   // premier dessin : la zone n'est pas encore mesurée
        }
        const degrade = contexte.chart.ctx.createLinearGradient(0, zone.bottom, 0, zone.top);
        degrade.addColorStop(0, Graphiques.couleur('--vert-profond'));
        degrade.addColorStop(1, Graphiques.couleur('--vert-vif'));
        return degrade;
    },

    /**
     * Dessine avec la fonction « creer » (qui renvoie les graphiques créés), puis redessine
     * à chaque changement de thème (événement envoyé par theme.js) avec les nouvelles couleurs.
     */
    dessinerEtSuivreTheme: function (creer) {
        Graphiques.appliquerStyle();
        let graphiques = creer();
        document.addEventListener('nutrition:theme', function () {
            graphiques.forEach(function (g) { g.destroy(); });
            Graphiques.appliquerStyle();
            graphiques = creer();
        });
    }
};
