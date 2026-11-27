/*
 * Nutrition — animations communes (phase 8E), JavaScript sans bibliothèque.
 *
 * 1. Apparition au défilement : un élément [data-reveler] situé sous l'écran au chargement
 *    est masqué, puis apparaît en glissant quand il entre dans l'écran (IntersectionObserver).
 *    Dans une grille (.row), ce sont les cartes qui apparaissent l'une après l'autre (variable CSS --i).
 * 2. Compteurs animés : [data-compteur] et .indicateur-valeur comptent de 0 jusqu'à leur valeur
 *    quand ils deviennent visibles. La vraie valeur est écrite par le serveur : sans JavaScript,
 *    ou à la fin de l'animation, c'est exactement ce texte qui est affiché.
 * 3. Cartes qui s'inclinent légèrement sous la souris : [data-inclinable].
 * 4. Barre du haut qui se resserre au défilement : [data-barre-retractable].
 *
 * Mouvement réduit (prefers-reduced-motion: reduce, réglage du système) : rien de tout cela
 * n'est lancé ; le contenu est affiché directement.
 * Seules les propriétés transform et opacity sont animées (fluide sur un petit téléphone).
 */
'use strict';

/** Vrai si l'utilisateur a demandé au système de réduire les animations. */
function mouvementReduit() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

document.addEventListener('DOMContentLoaded', function () {
    if (mouvementReduit()) {
        return;
    }
    initialiserApparitions();
    initialiserCompteurs();
    initialiserInclinaison();
    initialiserBarreRetractable();
    initialiserOndes();
    initialiserIndicateurOnglets();
    initialiserLumieres();
});

/*
 * 7. Phase 8F : lumière qui suit la souris sur certaines cartes ([data-lumiere], indicateurs et
 *    raccourcis des tableaux de bord). La position est donnée au CSS par --x et --y (ordinateur seulement).
 */
function initialiserLumieres() {
    if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        return;
    }
    document.querySelectorAll('[data-lumiere], .carte-indicateur, .carte-raccourci').forEach(function (carte) {
        let demande = null;
        carte.addEventListener('pointermove', function (evenement) {
            if (demande !== null) {
                return;
            }
            demande = requestAnimationFrame(function () {
                demande = null;
                const cadre = carte.getBoundingClientRect();
                carte.style.setProperty('--x', (evenement.clientX - cadre.left) + 'px');
                carte.style.setProperty('--y', (evenement.clientY - cadre.top) + 'px');
            });
        });
    });
}

/*
 * 5. Onde au clic sur les boutons principaux : un rond blanc translucide grandit depuis le point
 *    touché puis disparaît (transform + opacity), et est retiré de la page à la fin.
 */
function initialiserOndes() {
    document.addEventListener('pointerdown', function (evenement) {
        const bouton = evenement.target.closest('.btn-primary, .btn-accent, .btn-success, .btn-danger');
        if (!bouton || bouton.disabled || bouton.classList.contains('btn-lueur')) {
            return;
        }
        const cadre = bouton.getBoundingClientRect();
        const onde = document.createElement('span');
        onde.className = 'onde';
        onde.setAttribute('aria-hidden', 'true');
        onde.style.left = (evenement.clientX - cadre.left) + 'px';
        onde.style.top = (evenement.clientY - cadre.top) + 'px';
        // Assez grand pour couvrir tout le bouton (le rond fait 20 px au départ).
        onde.style.setProperty('--echelle-onde', String(Math.ceil(Math.max(cadre.width, cadre.height) / 8)));
        bouton.appendChild(onde);
        onde.addEventListener('animationend', function () { onde.remove(); });
    });
}

/*
 * 6. Onglets (.onglets-anim) : chaque onglet est une page ; l'indicateur part de la position de
 *    l'onglet de la page précédente (mémorisée dans sessionStorage) et glisse vers l'onglet actif.
 */
function initialiserIndicateurOnglets() {
    document.querySelectorAll('.onglets-anim').forEach(function (liste) {
        const actif = liste.querySelector('.nav-link.active');
        if (!actif) {
            return;
        }
        const indicateur = document.createElement('span');
        indicateur.className = 'indicateur-onglet';
        indicateur.setAttribute('aria-hidden', 'true');
        liste.appendChild(indicateur);
        liste.classList.add('indicateur-pret');

        function position(lien) {
            const base = liste.getBoundingClientRect();
            const cadre = lien.getBoundingClientRect();
            // L'indicateur mesure 100 px : on le déplace et on l'étire à la largeur de l'onglet.
            return 'translateX(' + (cadre.left - base.left) + 'px) scaleX(' + (cadre.width / 100) + ')';
        }

        let precedent = null;
        try {
            precedent = window.sessionStorage.getItem('nutrition-onglet-' + liste.dataset.groupe);
            window.sessionStorage.setItem('nutrition-onglet-' + liste.dataset.groupe, actif.getAttribute('href'));
        } catch (e) {
            precedent = null;
        }
        const lienPrecedent = precedent ? liste.querySelector('.nav-link[href="' + CSS.escape(precedent) + '"]') : null;
        indicateur.style.transition = 'none';
        indicateur.style.transform = position(lienPrecedent || actif);
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                indicateur.style.transition = '';
                indicateur.style.transform = position(actif);
            });
        });
        window.addEventListener('resize', function () {
            indicateur.style.transform = position(actif);
        });
    });
}

/* 1. Apparition au défilement */
function initialiserApparitions() {
    const elements = document.querySelectorAll('[data-reveler]');
    if (elements.length === 0 || !('IntersectionObserver' in window)) {
        return;
    }
    const observateur = new IntersectionObserver(function (entrees) {
        entrees.forEach(function (entree) {
            if (entree.isIntersecting) {
                entree.target.classList.add('revele');
                observateur.unobserve(entree.target);
            }
        });
    }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });

    elements.forEach(function (element) {
        // Ce qui est déjà visible au chargement ne clignote pas : on ne masque que le reste.
        if (element.getBoundingClientRect().top > window.innerHeight * 0.92) {
            element.classList.add('a-reveler');
            observateur.observe(element);
        }
    });
}

/* 2. Compteurs animés */
function initialiserCompteurs() {
    const compteurs = document.querySelectorAll('[data-compteur], .indicateur-valeur');
    if (compteurs.length === 0 || !('IntersectionObserver' in window)) {
        return;
    }
    const observateur = new IntersectionObserver(function (entrees) {
        entrees.forEach(function (entree) {
            if (entree.isIntersecting) {
                observateur.unobserve(entree.target);
                animerCompteur(entree.target);
            }
        });
    }, { threshold: 0.4 });
    compteurs.forEach(function (compteur) { observateur.observe(compteur); });
}

/**
 * Fait défiler le nombre d'un élément de 0 à sa valeur en 900 ms (départ rapide, arrivée douce).
 * Le texte doit être un nombre au format français, éventuellement suivi d'une unité
 * (« 3 492 », « 87 % ») ; sinon (« — », texte, lien…) l'élément est laissé tel quel.
 */
function animerCompteur(element) {
    if (element.children.length > 0) {
        return;   // contient une balise (ex. « — » avec info-bulle) : rien à animer
    }
    const texteFinal = element.textContent.trim();
    // Nombre au format français : chiffres groupés par 3 (espaces), virgule décimale, puis l'unité (« 3 492 », « 68 % »).
    const morceaux = texteFinal.match(/^(\d+(?:[\s\u00A0\u202F]\d{3})*)(,(\d+))?(.*)$/);
    if (!morceaux) {
        return;
    }
    const decimales = morceaux[3] ? morceaux[3].length : 0;
    const cible = parseFloat(morceaux[1].replace(/[\s\u00A0\u202F]/g, '') + (morceaux[3] ? '.' + morceaux[3] : ''));
    const suffixe = morceaux[4];
    if (!isFinite(cible) || cible === 0) {
        return;
    }
    const format = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: decimales, maximumFractionDigits: decimales });
    const duree = 900;
    let debut = null;

    function etape(instant) {
        if (debut === null) {
            debut = instant;
        }
        const avancement = Math.min(1, (instant - debut) / duree);
        const adouci = 1 - Math.pow(1 - avancement, 3);   // courbe « ease-out » cubique
        if (avancement < 1) {
            element.textContent = format.format(cible * adouci) + suffixe;
            requestAnimationFrame(etape);
        } else {
            element.textContent = texteFinal;   // toujours la valeur exacte écrite par le serveur
        }
    }
    requestAnimationFrame(etape);
}

/* 3. Cartes inclinables (souris seulement : sur un écran tactile, rien ne bouge) */
function initialiserInclinaison() {
    if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        return;
    }
    document.querySelectorAll('[data-inclinable]').forEach(function (carte) {
        let demande = null;
        carte.addEventListener('pointermove', function (evenement) {
            if (demande !== null) {
                return;   // une mise à jour par image affichée suffit
            }
            demande = requestAnimationFrame(function () {
                demande = null;
                const cadre = carte.getBoundingClientRect();
                const x = (evenement.clientX - cadre.left) / cadre.width - 0.5;    // de -0,5 à 0,5
                const y = (evenement.clientY - cadre.top) / cadre.height - 0.5;
                carte.style.transform = 'perspective(800px) rotateX(' + (-y * 6).toFixed(2) + 'deg) rotateY('
                    + (x * 6).toFixed(2) + 'deg) translateY(-4px)';
            });
        });
        carte.addEventListener('pointerleave', function () {
            if (demande !== null) {
                cancelAnimationFrame(demande);
                demande = null;
            }
            carte.style.transform = '';
        });
    });
}

/* 4. Barre du haut qui se resserre (pages publiques) */
function initialiserBarreRetractable() {
    const barre = document.querySelector('[data-barre-retractable]');
    if (!barre) {
        return;
    }
    let enAttente = false;
    function mettreAJour() {
        enAttente = false;
        barre.classList.toggle('est-compacte', window.scrollY > 16);
    }
    window.addEventListener('scroll', function () {
        if (!enAttente) {
            enAttente = true;
            requestAnimationFrame(mettreAJour);
        }
    }, { passive: true });
    mettreAJour();
}
