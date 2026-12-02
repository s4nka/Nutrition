/*
 * Petite célébration quand la journée du patient est complète (phase 8E) :
 * une gerbe de confettis dessinée sur un <canvas> (JavaScript sans bibliothèque), moins d'une seconde.
 *
 * - Le canvas est décoratif (aria-hidden) et ne capte aucun clic (pointer-events: none) :
 *   rien ne bloque l'utilisateur. Le message « Journée complète, bravo ! » est, lui, un vrai texte
 *   (zone aria-live de la carte « Ma journée »).
 * - Mouvement réduit demandé par le système : pas de confettis, seulement le message.
 * - Les couleurs sont celles de la charte (vert, safran, couleurs des types de repas).
 */
'use strict';

/**
 * Lance la gerbe de confettis depuis le haut de l'élément « origine » (la carte « Ma journée »).
 */
function lancerCelebration(origine) {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }
    const canvas = document.createElement('canvas');
    canvas.className = 'canvas-confettis';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.appendChild(canvas);

    const ratio = window.devicePixelRatio || 1;
    canvas.width = window.innerWidth * ratio;
    canvas.height = window.innerHeight * ratio;
    const contexte = canvas.getContext('2d');
    contexte.scale(ratio, ratio);

    const couleurs = ['#2E7D5B', '#3FA273', '#E8A33D', '#F6C66B', '#2A9D8F', '#E07A5F', '#6C7BD0'];
    const cadre = origine.getBoundingClientRect();
    const departX = cadre.left + cadre.width / 2;
    const departY = cadre.top + 40;
    const confettis = [];
    for (let i = 0; i < 90; i++) {
        const angle = -Math.PI / 2 + (Math.random() - 0.5) * Math.PI * 0.9;   // vers le haut, en éventail
        const vitesse = 6 + Math.random() * 7;
        confettis.push({
            x: departX,
            y: departY,
            vx: Math.cos(angle) * vitesse,
            vy: Math.sin(angle) * vitesse,
            taille: 5 + Math.random() * 5,
            rotation: Math.random() * Math.PI,
            vitesseRotation: (Math.random() - 0.5) * 0.4,
            couleur: couleurs[i % couleurs.length],
            rond: Math.random() < 0.3
        });
    }

    const duree = 950;   // millisecondes, fondu compris
    let debut = null;

    function dessiner(instant) {
        if (debut === null) {
            debut = instant;
        }
        const ecoule = instant - debut;
        contexte.clearRect(0, 0, window.innerWidth, window.innerHeight);
        // Les confettis s'effacent pendant le dernier tiers.
        contexte.globalAlpha = Math.max(0, Math.min(1, (duree - ecoule) / (duree / 3)));
        confettis.forEach(function (c) {
            c.vy += 0.35;          // gravité
            c.vx *= 0.985;         // frottement de l'air
            c.x += c.vx;
            c.y += c.vy;
            c.rotation += c.vitesseRotation;
            contexte.save();
            contexte.translate(c.x, c.y);
            contexte.rotate(c.rotation);
            contexte.fillStyle = c.couleur;
            if (c.rond) {
                contexte.beginPath();
                contexte.arc(0, 0, c.taille / 2, 0, Math.PI * 2);
                contexte.fill();
            } else {
                contexte.fillRect(-c.taille / 2, -c.taille / 4, c.taille, c.taille / 2);
            }
            contexte.restore();
        });
        if (ecoule < duree) {
            requestAnimationFrame(dessiner);
        } else {
            canvas.remove();
        }
    }
    requestAnimationFrame(dessiner);
}
