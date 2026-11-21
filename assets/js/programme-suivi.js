/*
 * Onglet « Suivi » d'un programme : les deux graphiques Chart.js (bibliothèque locale,
 * assets/vendor/chartjs). Les chiffres sont calculés par le serveur (Programme,
 * RG13) et placés dans la page au format JSON (#donneesSuivi) : ce fichier ne fait que dessiner.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const source = document.getElementById('donneesSuivi');
    if (!source || typeof Chart === 'undefined') {
        return;
    }
    const donnees = JSON.parse(source.textContent);
    const styles = getComputedStyle(document.documentElement);
    const couleur = function (nom) { return styles.getPropertyValue(nom).trim(); };

    Chart.defaults.font.family = styles.getPropertyValue('--bs-body-font-family');
    Chart.defaults.color = couleur('--texte-doux');

    // 1. Anneau : répartition des repas prévus jusqu'à aujourd'hui.
    const repartition = document.getElementById('graphiqueRepartition');
    if (repartition) {
        new Chart(repartition, {
            type: 'doughnut',
            data: {
                labels: ['Réalisés', 'Partiellement', 'Non réalisés', 'Sans suivi'],
                datasets: [{
                    data: donnees.repartition,
                    backgroundColor: [couleur('--suivi-realise'), couleur('--suivi-partiel'), couleur('--suivi-non-realise'), couleur('--suivi-sans')],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: { legend: { display: false } }   // légende écrite dans la page
            }
        });
    }

    // 2. Barres : taux d'adhésion de chaque semaine commencée (en %).
    const semaines = document.getElementById('graphiqueSemaines');
    if (semaines) {
        new Chart(semaines, {
            type: 'bar',
            data: {
                labels: donnees.semaines,
                datasets: [{
                    label: 'Taux d\'adhésion',
                    data: donnees.taux,   // null = semaine pas encore commencée : pas de barre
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
                                return contexte.raw === null ? 'Pas encore de repas' : String(contexte.raw).replace('.', ',') + ' %';
                            }
                        }
                    }
                }
            }
        });
    }
});
