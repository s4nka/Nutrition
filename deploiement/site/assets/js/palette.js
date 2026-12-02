/*
 * Palette de commandes de l'équipe (phase 8F) : Ctrl+K (Cmd+K sur Mac) ou le bouton « Rechercher »
 * de la barre du haut.
 *
 * - Pages du menu : filtrées tout de suite dans le navigateur (liste écrite par le gabarit, selon le rôle).
 * - Patients, recettes, aliments : GET recherche/palette-json?q=… (2 caractères au moins, 200 ms après
 *   la dernière touche, la requête précédente est annulée). Le serveur ne renvoie que les patients que
 *   l'utilisateur a le droit de voir (RG15). Pendant le chargement : lignes « squelette ».
 * - Clavier : ↑ ↓ pour choisir, Entrée pour ouvrir, Échap pour fermer. Combobox / listbox ARIA
 *   (aria-activedescendant) ; le focus revient au bouton d'origine à la fermeture.
 * Textes insérés avec textContent uniquement.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const config = document.getElementById('configEquipe');
    if (!config) {
        return;
    }
    let pages = [];
    try {
        pages = JSON.parse(config.dataset.pages || '[]');
    } catch (e) {
        pages = [];
    }
    const GROUPES = { pages: 'Pages', patients: 'Patients', recettes: 'Recettes', aliments: 'Aliments' };
    const ICONES = { patients: 'person-vcard', recettes: 'journal-text', aliments: 'basket' };

    let resultats = [];          // options affichées : { libelle, detail, url, icone }
    let indiceActif = -1;
    let requete = null;
    let minuterie = null;
    let focusAvant = null;

    // --- Construction de la fenêtre ---
    const fond = document.createElement('div');
    fond.className = 'palette-fond';
    fond.hidden = true;
    const fenetre = document.createElement('div');
    fenetre.className = 'palette';
    fenetre.setAttribute('role', 'dialog');
    fenetre.setAttribute('aria-modal', 'true');
    fenetre.setAttribute('aria-label', 'Rechercher dans l\'application');

    const zoneChamp = document.createElement('div');
    zoneChamp.className = 'palette-champ';
    const loupe = document.createElement('i');
    loupe.className = 'bi bi-search';
    loupe.setAttribute('aria-hidden', 'true');
    const champ = document.createElement('input');
    champ.type = 'text';
    champ.className = 'form-control';
    champ.placeholder = 'Patient, recette, aliment ou page…';
    champ.setAttribute('role', 'combobox');
    champ.setAttribute('aria-label', 'Rechercher un patient, une recette, un aliment ou une page');
    champ.setAttribute('aria-controls', 'paletteListe');
    champ.setAttribute('aria-expanded', 'true');
    champ.setAttribute('aria-autocomplete', 'list');
    champ.autocomplete = 'off';
    zoneChamp.append(loupe, champ);

    const liste = document.createElement('ul');
    liste.className = 'palette-liste';
    liste.id = 'paletteListe';
    liste.setAttribute('role', 'listbox');
    liste.setAttribute('aria-label', 'Résultats');

    const etat = document.createElement('p');
    etat.className = 'visually-hidden';
    etat.setAttribute('aria-live', 'polite');

    const aide = document.createElement('p');
    aide.className = 'palette-aide';
    aide.textContent = '↑ ↓ pour choisir · Entrée pour ouvrir · Échap pour fermer';

    fenetre.append(zoneChamp, liste, etat, aide);
    fond.appendChild(fenetre);
    document.body.appendChild(fond);

    // --- Ouverture / fermeture ---
    function ouvrir() {
        if (!fond.hidden) {
            return;
        }
        focusAvant = document.activeElement;
        fond.hidden = false;
        document.body.classList.add('palette-ouverte');
        champ.value = '';
        afficher([], false);
        champ.focus();
    }

    function fermer() {
        fond.hidden = true;
        document.body.classList.remove('palette-ouverte');
        if (requete) {
            requete.abort();
        }
        if (focusAvant && typeof focusAvant.focus === 'function') {
            focusAvant.focus();
        }
    }

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
            e.preventDefault();
            if (fond.hidden) {
                ouvrir();
            } else {
                fermer();
            }
        }
    });
    document.querySelectorAll('[data-ouvrir-palette]').forEach(function (b) { b.addEventListener('click', ouvrir); });
    fond.addEventListener('mousedown', function (e) {
        if (e.target === fond) {
            fermer();
        }
    });

    // --- Recherche ---
    /** Minuscules sans accents, pour comparer « Programmes » et « programmes », « Aliments » et « aliment ». */
    function simplifier(texte) {
        return texte.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }

    function pagesCorrespondantes(texte) {
        const t = simplifier(texte.trim());
        return pages.filter(function (p) { return t === '' || simplifier(p.libelle).indexOf(t) !== -1; })
            .map(function (p) { return { groupe: 'pages', libelle: p.libelle, detail: 'Page', url: p.url, icone: p.icone }; });
    }

    champ.addEventListener('input', function () {
        const texte = champ.value.trim();
        clearTimeout(minuterie);
        if (requete) {
            requete.abort();
        }
        if (texte.length < 2) {
            afficher([], false);
            return;
        }
        afficher([], true);   // squelettes pendant la recherche
        minuterie = setTimeout(function () {
            requete = new AbortController();
            fetch(config.dataset.urlPalette + '&q=' + encodeURIComponent(texte), {
                headers: { 'Accept': 'application/json' },
                signal: requete.signal
            })
                .then(function (r) { return r.ok ? r.json() : {}; })
                .then(function (json) {
                    if (champ.value.trim() !== texte) {
                        return;
                    }
                    const serveur = [];
                    ['patients', 'recettes', 'aliments'].forEach(function (groupe) {
                        (json[groupe] || []).forEach(function (r) {
                            serveur.push({ groupe: groupe, libelle: r.libelle, detail: r.detail, url: r.url, icone: ICONES[groupe] });
                        });
                    });
                    afficher(serveur, false);
                })
                .catch(function (e) {
                    if (e.name !== 'AbortError') {
                        afficher([], false);
                    }
                });
        }, 200);
    });

    /** Affiche les pages correspondantes puis les résultats du serveur, groupés. */
    function afficher(depuisServeur, chargement) {
        resultats = pagesCorrespondantes(champ.value).concat(depuisServeur);
        liste.replaceChildren();
        let groupeCourant = null;
        resultats.forEach(function (r, i) {
            if (r.groupe !== groupeCourant) {
                groupeCourant = r.groupe;
                const titre = document.createElement('li');
                titre.className = 'palette-groupe';
                titre.setAttribute('role', 'presentation');
                titre.textContent = GROUPES[r.groupe];
                liste.appendChild(titre);
            }
            const option = document.createElement('li');
            option.className = 'palette-option';
            option.id = 'paletteOption' + i;
            option.setAttribute('role', 'option');
            const icone = document.createElement('i');
            icone.className = 'bi bi-' + r.icone;
            icone.setAttribute('aria-hidden', 'true');
            const libelle = document.createElement('span');
            libelle.className = 'palette-libelle';
            libelle.textContent = r.libelle;
            const detail = document.createElement('span');
            detail.className = 'palette-detail';
            detail.textContent = r.detail;
            option.append(icone, libelle, detail);
            option.addEventListener('mousemove', function () { activer(i); });
            option.addEventListener('click', function () { aller(i); });
            liste.appendChild(option);
        });
        if (chargement) {
            for (let i = 0; i < 3; i++) {
                const ligne = document.createElement('li');
                ligne.className = 'ligne-squelette';
                ligne.setAttribute('role', 'presentation');
                ligne.setAttribute('aria-hidden', 'true');
                ligne.append(document.createElement('span'), document.createElement('span'));
                ligne.children[0].className = 'squelette';
                ligne.children[1].className = 'squelette';
                liste.appendChild(ligne);
            }
            etat.textContent = 'Recherche…';
        } else if (resultats.length === 0) {
            const vide = document.createElement('li');
            vide.className = 'palette-vide';
            vide.setAttribute('role', 'presentation');
            vide.textContent = champ.value.trim().length < 2 ? 'Tapez au moins 2 lettres.' : 'Aucun résultat pour « ' + champ.value.trim() + ' ».';
            liste.appendChild(vide);
            etat.textContent = vide.textContent;
        } else {
            etat.textContent = resultats.length + (resultats.length > 1 ? ' résultats' : ' résultat');
        }
        activer(resultats.length > 0 ? 0 : -1);
    }

    function activer(i) {
        indiceActif = i;
        liste.querySelectorAll('.palette-option').forEach(function (o) {
            const actif = o.id === 'paletteOption' + i;
            o.classList.toggle('active', actif);
            o.setAttribute('aria-selected', actif ? 'true' : 'false');
            if (actif) {
                o.scrollIntoView({ block: 'nearest' });
            }
        });
        if (i >= 0) {
            champ.setAttribute('aria-activedescendant', 'paletteOption' + i);
        } else {
            champ.removeAttribute('aria-activedescendant');
        }
    }

    function aller(i) {
        if (resultats[i]) {
            window.location.href = resultats[i].url;
        }
    }

    champ.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (resultats.length > 0) {
                const sens = e.key === 'ArrowDown' ? 1 : -1;
                activer((indiceActif + sens + resultats.length) % resultats.length);
            }
        } else if (e.key === 'Enter') {
            e.preventDefault();
            aller(indiceActif);
        } else if (e.key === 'Escape') {
            e.preventDefault();
            fermer();
        } else if (e.key === 'Tab') {
            e.preventDefault();   // la fenêtre est modale : le focus reste dans le champ
        }
    });
});
