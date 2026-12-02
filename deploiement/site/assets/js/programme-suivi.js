/*
 * Onglet « Suivi » d'un programme : les deux graphiques Chart.js (bibliothèque locale,
 * assets/vendor/chartjs). Les chiffres sont calculés par le serveur (Programme,
 * RG13) et placés dans la page au format JSON (#donneesSuivi) : ce fichier ne fait que dessiner.
 * Phase 8E : couleurs de la charte (clair et sombre), animation adoucie (outils communs : graphiques.js).
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const source = document.getElementById('donneesSuivi');
    if (!source || typeof Chart === 'undefined' || typeof Graphiques === 'undefined') {
        return;
    }
    const donnees = JSON.parse(source.textContent);
    const repartition = document.getElementById('graphiqueRepartition');
    const semaines = document.getElementById('graphiqueSemaines');

    Graphiques.dessinerEtSuivreTheme(function () {
        const graphiques = [];
        const couleur = Graphiques.couleur;

        // 1. Anneau : répartition des repas prévus jusqu'à aujourd'hui.
        if (repartition) {
            graphiques.push(new Chart(repartition, {
                type: 'doughnut',
                data: {
                    labels: ['Réalisés', 'Partiellement', 'Non réalisés', 'Sans suivi'],
                    datasets: [{
                        data: donnees.repartition,
                        backgroundColor: [couleur('--suivi-realise'), couleur('--suivi-partiel'), couleur('--suivi-non-realise'), couleur('--suivi-sans')],
                        borderWidth: 3,
                        borderColor: couleur('--surface'),   // séparation des parts, couleur de la carte
                        hoverOffset: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '64%',
                    animation: Graphiques.animation() === false ? false : { animateRotate: true, duration: 900, easing: 'easeOutQuart' },
                    plugins: { legend: { display: false } }   // légende écrite dans la page
                }
            }));
        }

        // 2. Barres : taux d'adhésion de chaque semaine commencée (en %).
        if (semaines) {
            graphiques.push(new Chart(semaines, {
                type: 'bar',
                data: {
                    labels: donnees.semaines,
                    datasets: [{
                        label: 'Taux d\'adhésion',
                        data: donnees.taux,   // null = semaine pas encore commencée : pas de barre
                        backgroundColor: Graphiques.degradeBarre,
                        hoverBackgroundColor: couleur('--ambre'),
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
                                    return contexte.raw === null ? 'Pas encore de repas' : String(contexte.raw).replace('.', ',') + ' %';
                                }
                            }
                        }
                    }
                }
            }));
        }
        return graphiques;
    });
});
