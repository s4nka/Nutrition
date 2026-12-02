/*
 * Aperçu d'une recette au survol ou au focus de son nom (phase 8F), espace équipe.
 *
 * Tout lien vers une fiche recette (route=recettes/voir), dans les listes, la grille des programmes
 * ou les résultats de recherche, montre après 300 ms une petite carte : illustration, catégorie,
 * énergie par portion et anneau des macronutriments. Les valeurs viennent du serveur
 * (GET recettes/apercu-json, Vitrine::resume) : aucun calcul ici.
 *
 * - Une seule requête par recette (les réponses sont gardées en mémoire), et aucune requête si la
 *   souris ne fait que passer (délai de 300 ms annulé dès qu'elle sort du lien).
 * - Clavier : l'aperçu s'ouvre aussi au focus (Tab) et se ferme avec Échap ; le lien est relié à la
 *   carte par aria-describedby (les lecteurs d'écran annoncent le résumé).
 * - Délégation d'événements : marche aussi pour les liens ajoutés après coup (grille redessinée).
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const config = document.getElementById('configEquipe');
    if (!config) {
        return;
    }
    const memoire = new Map();   // id de la recette → promesse de la réponse
    const entier = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });
    const decimal = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    let lienCourant = null;
    let minuterieOuverture = null;
    let minuterieFermeture = null;

    const carte = document.createElement('div');
    carte.className = 'apercu-recette';
    carte.id = 'apercuRecette';
    carte.setAttribute('role', 'tooltip');
    carte.hidden = true;
    document.body.appendChild(carte);

    /** Le lien mène-t-il à une fiche recette (et n'est-il pas un bouton ni un élément du fil d'Ariane) ? */
    function lienRecette(cible) {
        const lien = cible.closest ? cible.closest('a[href*="route=recettes/voir"]') : null;
        // Les cartes de la liste des recettes (lien étiré sur toute la carte) affichent déjà ces valeurs.
        if (!lien || lien.classList.contains('btn') || lien.classList.contains('stretched-link')
            || lien.closest('.breadcrumb, .apercu-recette, .palette')) {
            return null;
        }
        const id = new URL(lien.href, window.location.href).searchParams.get('id');
        return id && /^\d+$/.test(id) ? lien : null;
    }

    function charger(id) {
        if (!memoire.has(id)) {
            memoire.set(id, fetch(config.dataset.urlApercu + '&id=' + encodeURIComponent(id), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (json) { return json ? json.recette : null; })
                .catch(function () { memoire.delete(id); return null; }));
        }
        return memoire.get(id);
    }

    function element(balise, classe, texte) {
        const el = document.createElement(balise);
        if (classe) {
            el.className = classe;
        }
        if (texte !== undefined) {
            el.textContent = texte;
        }
        return el;
    }

    /** Construit la carte (textContent uniquement) puis la place sous le lien (ou au-dessus). */
    function remplir(recette, lien) {
        carte.replaceChildren();
        const entete = element('div', 'apercu-recette-entete');
        const image = element('img');
        image.src = config.dataset.dossierIllustrations + recette.illustration + '.svg';
        image.alt = '';
        image.width = 52;
        image.height = 52;
        const titres = element('div');
        titres.append(element('p', 'apercu-recette-nom', recette.nom), element('p', 'apercu-recette-categorie', recette.categorie));
        entete.append(image, titres);

        const corps = element('div', 'apercu-recette-corps');
        const anneau = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        anneau.setAttribute('viewBox', '0 0 100 100');
        anneau.setAttribute('class', 'apercu-recette-anneau');
        anneau.setAttribute('aria-hidden', 'true');
        const r = recette.repartition || { proteines: 0, glucides: 0, lipides: 0 };
        [['fond', 100, 0], ['proteines', r.proteines, 0], ['glucides', r.glucides, -r.proteines], ['lipides', r.lipides, -(r.proteines + r.glucides)]]
            .forEach(function (part) {
                const cercle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                cercle.setAttribute('cx', '50');
                cercle.setAttribute('cy', '50');
                cercle.setAttribute('r', '38');
                cercle.setAttribute('pathLength', '100');
                cercle.setAttribute('class', 'part-' + part[0]);
                cercle.style.strokeDasharray = part[1] + ' 100';
                cercle.style.strokeDashoffset = String(part[2]);
                anneau.appendChild(cercle);
            });
        const v = recette.valeurs;
        const energie = element('p', 'apercu-recette-energie');
        energie.append(element('strong', '', v.energie === null ? '—' : entier.format(v.energie)), document.createTextNode(' kcal par portion'));
        const macros = element('ul', 'apercu-recette-macros');
        [['proteines', 'Prot.'], ['glucides', 'Gluc.'], ['lipides', 'Lip.']].forEach(function (m) {
            const li = element('li', 'macro-' + m[0]);
            li.append(element('span', 'point-macro'), document.createTextNode(m[1] + ' ' + (v[m[0]] === null ? '—' : decimal.format(v[m[0]]) + ' g')));
            macros.appendChild(li);
        });
        const texte = element('div');
        texte.append(energie, macros);
        corps.append(anneau, texte);
        carte.append(entete, corps);
        if (recette.incomplet) {
            carte.appendChild(element('p', 'apercu-recette-note', 'Estimation incomplète'));
        }

        carte.hidden = false;
        const cadre = lien.getBoundingClientRect();
        const largeur = carte.offsetWidth;
        const hauteur = carte.offsetHeight;
        let haut = cadre.bottom + 8;
        if (haut + hauteur > window.innerHeight - 8) {
            haut = cadre.top - hauteur - 8;
        }
        const gauche = Math.min(Math.max(8, cadre.left), window.innerWidth - largeur - 8);
        carte.style.transform = 'translate(' + Math.round(gauche) + 'px, ' + Math.round(Math.max(8, haut)) + 'px)';
        carte.classList.remove('apercu-recette-visible');
        void carte.offsetWidth;
        carte.classList.add('apercu-recette-visible');
        lien.setAttribute('aria-describedby', carte.id);
    }

    function ouvrirBientot(lien) {
        clearTimeout(minuterieFermeture);
        if (lien === lienCourant && !carte.hidden) {
            return;
        }
        clearTimeout(minuterieOuverture);
        minuterieOuverture = setTimeout(function () {
            lienCourant = lien;
            const id = new URL(lien.href, window.location.href).searchParams.get('id');
            charger(id).then(function (recette) {
                if (recette && lienCourant === lien) {
                    remplir(recette, lien);
                }
            });
        }, 300);
    }

    function fermer() {
        clearTimeout(minuterieOuverture);
        carte.hidden = true;
        carte.classList.remove('apercu-recette-visible');
        if (lienCourant) {
            lienCourant.removeAttribute('aria-describedby');
        }
        lienCourant = null;
    }

    function fermerBientot() {
        clearTimeout(minuterieOuverture);
        clearTimeout(minuterieFermeture);
        minuterieFermeture = setTimeout(fermer, 150);
    }

    document.addEventListener('mouseover', function (e) {
        const lien = lienRecette(e.target);
        if (lien) {
            ouvrirBientot(lien);
        }
    });
    document.addEventListener('mouseout', function (e) {
        if (lienRecette(e.target) && !(e.relatedTarget && lienRecette(e.relatedTarget) === lienRecette(e.target))) {
            fermerBientot();
        }
    });
    document.addEventListener('focusin', function (e) {
        const lien = lienRecette(e.target);
        if (lien) {
            ouvrirBientot(lien);
        } else if (!carte.hidden) {
            fermer();
        }
    });
    document.addEventListener('focusout', function (e) {
        if (lienRecette(e.target)) {
            fermerBientot();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !carte.hidden) {
            fermer();
        }
    });
    window.addEventListener('scroll', function () { if (!carte.hidden) { fermer(); } }, { passive: true });
});
