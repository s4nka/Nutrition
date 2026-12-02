/*
 * Tableau de bord du chef : diagramme en barres de l'adhérence moyenne par nutritionniste
 * (Chart.js, bibliothèque locale assets/vendor/chartjs). Les pourcentages sont calculés
 * par le serveur (TableauDeBord, RG13) et placés dans la page au format JSON
 * (#donneesTableauDeBord) : ce fichier ne fait que dessiner.
 * Phase 8E : couleurs de la charte, barres en dégradé qui montent l'une après l'autre,
 * nouveau dessin quand on passe en mode sombre (outils communs : graphiques.js).
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const source = document.getElementById('donneesTableauDeBord');
    const zone = document.getElementById('graphiqueAdhesion');
    if (!source || !zone || typeof Chart === 'undefined' || typeof Graphiques === 'undefined') {
        return;
    }
    const donnees = JSON.parse(source.textContent);

    Graphiques.dessinerEtSuivreTheme(function () {
        return [new Chart(zone, {
            type: 'bar',
            data: {
                labels: donnees.noms,
                datasets: [{
                    label: 'Adhérence moyenne',
                    data: donnees.taux,   // null = aucun programme actif à mesurer : pas de barre
                    backgroundColor: Graphiques.degradeBarre,
                    hoverBackgroundColor: Graphiques.couleur('--ambre'),
                    borderRadius: 10,
                    borderSkipped: false,
                    maxBarThickness: 48
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: Graphiques.animation(),
                scales: {
                    x: { grid: { display: false } },
                    y: {
                        min: 0,
                        max: 100,
                        border: { display: false },
                        ticks: { callback: function (v) { return v + ' %'; } }
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (contexte) {
                                return contexte.raw === null ? 'Aucun programme actif à mesurer' : String(contexte.raw).replace('.', ',') + ' %';
                            }
                        }
                    }
                }
            }
        })];
    });
});
