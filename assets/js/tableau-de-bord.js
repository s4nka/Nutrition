/*
 * Tableau de bord du chef : diagramme en barres de l'adhérence moyenne par nutritionniste
 * (Chart.js, bibliothèque locale assets/vendor/chartjs). Les pourcentages sont calculés
 * par le serveur (TableauDeBord, RG13) et placés dans la page au format JSON
 * (#donneesTableauDeBord) : ce fichier ne fait que dessiner.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const source = document.getElementById('donneesTableauDeBord');
    const zone = document.getElementById('graphiqueAdhesion');
    if (!source || !zone || typeof Chart === 'undefined') {
        return;
    }
    const donnees = JSON.parse(source.textContent);
    const styles = getComputedStyle(document.documentElement);
    const couleur = function (nom) { return styles.getPropertyValue(nom).trim(); };

    Chart.defaults.font.family = styles.getPropertyValue('--bs-body-font-family');
    Chart.defaults.color = couleur('--texte-doux');

    new Chart(zone, {
        type: 'bar',
        data: {
            labels: donnees.noms,
            datasets: [{
                label: 'Adhérence moyenne',
                data: donnees.taux,   // null = aucun programme actif à mesurer : pas de barre
                backgroundColor: couleur('--vert'),
                borderRadius: 6,
                maxBarThickness: 48
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    min: 0,
                    max: 100,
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
    });
});
