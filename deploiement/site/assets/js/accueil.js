/*
 * Page d'accueil interactive (phase 8F), JavaScript sans bibliothèque.
 *
 * 1. Démonstration « Composez votre assiette » : les plats et leurs apports PAR PORTION viennent du
 *    serveur (GET accueil/plats-json, calculés par Recette / ApportsNutritionnels). Ici, on ne fait que
 *    multiplier par le nombre de portions choisi et afficher (compteurs animés, anneau des macronutriments).
 * 2. Fin du titre qui change (couscous… chorba… rechta…), décorative (aria-hidden).
 * 3. Lumière qui suit la souris sur la démonstration et les cartes (ordinateur seulement).
 * 4. « Du plat aux chiffres » : sur grand écran, la section reste fixe pendant le défilement
 *    et avance de l'étape 1 à l'étape 4. Sinon (téléphone, mouvement réduit, sans JavaScript),
 *    les 4 étapes sont simplement les unes sous les autres.
 * 5. Animations des miniatures (grille « bento », téléphone, ordinateur) lancées quand elles deviennent visibles.
 *
 * Mouvement réduit : pas de défilement fixe, pas de mot qui change, valeurs affichées sans animation.
 * Les textes venant du serveur sont insérés avec textContent (jamais innerHTML).
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    initialiserDemo(reduit);
    initialiserMotTournant(reduit);
    initialiserLumieres(reduit);
    initialiserHistoire(reduit);
    initialiserAnimationsEnVue(reduit);
});

/* ---------- Nombres au format français ---------- */
const formatEntier = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });
const formatDecimal = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

/** « 1 portion », « 1,5 portion », « 2 portions » (comme Format::portions en PHP). */
function texteRepas(portions) {
    const nombre = Number.isInteger(portions) ? formatEntier.format(portions) : formatDecimal.format(portions);
    return nombre + ' portion' + (portions >= 2 ? 's' : '');
}

/* ---------- 1. Démonstration « Composez votre assiette » ---------- */
function initialiserDemo(reduit) {
    const carte = document.querySelector('[data-demo]');
    if (!carte) {
        return;
    }
    const curseur = carte.querySelector('[data-demo-portions]');
    const liste = carte.querySelector('[data-autre-plat]');
    const puces = Array.from(carte.querySelectorAll('[data-plat]'));
    const image = carte.querySelector('[data-demo-image]');
    const affiches = {};   // valeurs actuellement affichées (pour animer de l'ancienne à la nouvelle)
    let plats = {};
    let platCourant = null;

    carte.querySelectorAll('[data-demo-valeur]').forEach(function (zone) {
        affiches[zone.dataset.demoValeur] = null;
    });

    fetch(carte.dataset.url, { headers: { 'Accept': 'application/json' } })
        .then(function (reponse) { return reponse.ok ? reponse.json() : { plats: [] }; })
        .then(function (json) {
            (json.plats || []).forEach(function (p) { plats[p.id] = p; });
            platCourant = plats[carte.dataset.depart] || null;
            if (platCourant) {
                Object.keys(affiches).forEach(function (code) {
                    affiches[code] = platCourant.valeurs[code];
                });
            }
        })
        .catch(function () { /* sans réseau, la valeur écrite par le serveur reste affichée */ });

    function choisir(id) {
        const plat = plats[id];
        if (!plat) {
            return;
        }
        platCourant = plat;
        puces.forEach(function (puce) {
            const actif = puce.dataset.plat === String(id);
            puce.classList.toggle('active', actif);
            puce.setAttribute('aria-checked', actif ? 'true' : 'false');
            puce.tabIndex = actif ? 0 : -1;
        });
        if (!puces.some(function (p) { return p.dataset.plat === String(id); })) {
            puces.forEach(function (p, i) { p.tabIndex = i === 0 ? 0 : -1; });
        }
        // Illustration : courte disparition, changement, réapparition (classe CSS).
        image.classList.remove('demo-illustration-change');
        void image.offsetWidth;
        image.src = carte.dataset.dossierIllustrations + plat.illustration + '.svg';
        image.classList.add('demo-illustration-change');
        carte.querySelector('[data-demo-nom]').textContent = plat.nom;
        carte.querySelector('[data-demo-categorie]').textContent = plat.categorie;
        carte.querySelector('[data-demo-portions-recette]').textContent = String(plat.portions_recette);
        carte.querySelector('[data-demo-incomplet]').classList.toggle('d-none', !plat.incomplet);
        mettreAJour();
    }

    /** Valeurs du plat × portions choisies, puis affichage. */
    function mettreAJour() {
        if (!platCourant) {
            return;
        }
        const portions = parseFloat(curseur.value);
        carte.querySelector('[data-demo-portions-texte]').textContent = texteRepas(portions);
        Object.keys(affiches).forEach(function (code) {
            const parPortion = platCourant.valeurs[code];
            const cible = parPortion === null ? null : parPortion * portions;
            const zone = carte.querySelector('[data-demo-valeur="' + code + '"]');
            animerValeur(zone, affiches[code], cible, code === 'energie' ? formatEntier : formatDecimal, reduit);
            affiches[code] = cible;
        });
        const energie = platCourant.valeurs.energie;
        carte.querySelector('[data-demo-texte="energie"]').textContent =
            energie === null ? 'Donnée non disponible' : formatEntier.format(energie * portions) + ' kcal';
        // Anneau : la répartition (en % des kcal) ne dépend pas du nombre de portions.
        const r = platCourant.repartition || { proteines: 0, glucides: 0, lipides: 0 };
        const decalages = { proteines: 0, glucides: -r.proteines, lipides: -(r.proteines + r.glucides) };
        Object.keys(decalages).forEach(function (code) {
            const part = carte.querySelector('[data-part="' + code + '"]');
            part.style.strokeDasharray = r[code] + ' 100';
            part.style.strokeDashoffset = String(decalages[code]);
            carte.querySelector('[data-demo-part="' + code + '"]').textContent =
                platCourant.repartition ? formatEntier.format(r[code]) + ' % des kcal' : '';
        });
    }

    puces.forEach(function (puce, index) {
        puce.tabIndex = puce.classList.contains('active') ? 0 : -1;
        puce.addEventListener('click', function () {
            liste.value = '';
            choisir(puce.dataset.plat);
        });
        // Groupe de boutons radio : les flèches passent d'un plat à l'autre.
        puce.addEventListener('keydown', function (evenement) {
            const sens = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[evenement.key];
            if (!sens) {
                return;
            }
            evenement.preventDefault();
            const suivante = puces[(index + sens + puces.length) % puces.length];
            suivante.focus();
            suivante.click();
        });
    });
    liste.addEventListener('change', function () {
        if (liste.value !== '') {
            choisir(liste.value);
        }
    });
    curseur.addEventListener('input', mettreAJour);
}

/**
 * Fait passer le nombre affiché de « depart » à « cible » en 450 ms (ou directement si mouvement réduit).
 * Null = valeur inconnue : « — ».
 */
function animerValeur(zone, depart, cible, format, reduit) {
    if (zone.animation) {
        cancelAnimationFrame(zone.animation);
    }
    if (cible === null) {
        zone.textContent = '—';
        return;
    }
    if (reduit || depart === null) {
        zone.textContent = format.format(cible);
        return;
    }
    const debut = performance.now();
    function etape(instant) {
        const avancement = Math.min(1, (instant - debut) / 450);
        const adouci = 1 - Math.pow(1 - avancement, 3);
        zone.textContent = format.format(depart + (cible - depart) * adouci);
        if (avancement < 1) {
            zone.animation = requestAnimationFrame(etape);
        }
    }
    zone.animation = requestAnimationFrame(etape);
}

/* ---------- 2. Fin du titre qui change ---------- */
function initialiserMotTournant(reduit) {
    const zone = document.querySelector('.mot-tournant');
    if (!zone || reduit) {
        return;
    }
    const mots = zone.dataset.mots.split('|').filter(Boolean);
    const texte = zone.querySelector('.mot-tournant-texte');
    let indice = 0;
    if (mots.length < 2) {
        return;
    }
    setInterval(function () {
        if (document.hidden) {
            return;
        }
        texte.classList.add('mot-sortie');
        setTimeout(function () {
            indice = (indice + 1) % mots.length;
            texte.textContent = mots[indice];
            texte.classList.remove('mot-sortie');
            texte.classList.add('mot-entree');
            requestAnimationFrame(function () {
                requestAnimationFrame(function () { texte.classList.remove('mot-entree'); });
            });
        }, 300);
    }, 2600);
}

/* ---------- 3. Lumière qui suit la souris ---------- */
function initialiserLumieres(reduit) {
    if (reduit || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        return;
    }
    document.querySelectorAll('[data-demo]').forEach(function (carte) {   // les autres cartes : animations.js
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

/* ---------- 4. « Du plat aux chiffres » ---------- */
function initialiserHistoire(reduit) {
    const section = document.querySelector('[data-histoire]');
    const grandEcran = window.matchMedia('(min-width: 992px)');
    if (!section || reduit || !grandEcran.matches) {
        return;   // les 4 étapes restent les unes sous les autres
    }
    const piste = section.querySelector('.histoire-piste');
    const compteurs = section.querySelectorAll('[data-etape="4"] [data-compteur]');
    let etapeCourante = 0;
    let enAttente = false;
    section.classList.add('histoire-active');

    function mettreAJour() {
        enAttente = false;
        const cadre = piste.getBoundingClientRect();
        const parcours = cadre.height - window.innerHeight;
        const avancement = parcours > 0 ? Math.min(1, Math.max(0, -cadre.top / parcours)) : 0;
        const etape = Math.min(4, 1 + Math.floor(avancement * 4));
        if (etape !== etapeCourante) {
            etapeCourante = etape;
            section.dataset.etapeActive = String(etape);
            if (etape === 4 && typeof animerCompteur === 'function') {
                compteurs.forEach(function (c) { animerCompteur(c); });   // animations.js
            }
        }
    }
    window.addEventListener('scroll', function () {
        if (!enAttente) {
            enAttente = true;
            requestAnimationFrame(mettreAJour);
        }
    }, { passive: true });
    // Écran redimensionné sous 992 px : on revient à la liste simple.
    grandEcran.addEventListener('change', function () {
        section.classList.toggle('histoire-active', grandEcran.matches);
    });
    mettreAJour();
}

/* ---------- 5. Miniatures animées quand elles deviennent visibles ---------- */
function initialiserAnimationsEnVue(reduit) {
    const elements = document.querySelectorAll('[data-anime-en-vue]');
    if (reduit || !('IntersectionObserver' in window)) {
        elements.forEach(function (el) { el.classList.add('en-vue'); });   // état final directement
        return;
    }
    const observateur = new IntersectionObserver(function (entrees) {
        entrees.forEach(function (entree) {
            if (entree.isIntersecting) {
                entree.target.classList.add('en-vue');
                observateur.unobserve(entree.target);
            }
        });
    }, { threshold: 0.35 });
    elements.forEach(function (el) { observateur.observe(el); });
}
