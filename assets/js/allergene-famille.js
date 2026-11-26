/*
 * Nutrition — fiche d'une famille d'allergènes (chef, phase 8D).
 *
 * 1. « Ajouter un aliment » : auto-complétion sur aliments/recherche-json (2 lettres,
 *    clavier ↑ ↓ Entrée Échap) ; le bouton « Ajouter » s'active quand un aliment est choisi.
 * 2. « Proposer des aliments par mot-clé » : aperçu (GET JSON, rien n'est enregistré) sous
 *    forme de cases à cocher ; le formulaire POST « Ajouter les aliments cochés » fait l'ajout.
 * Les noms sont affichés avec textContent (jamais innerHTML).
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    initialiserAjoutAliment();
    initialiserApercu();
});

function initialiserAjoutAliment() {
    const champ = document.getElementById('rechercheAliment');
    if (!champ) {
        return;
    }
    const liste = document.getElementById('suggestionsAliment');
    const cache = document.getElementById('alimentChoisi');
    const bouton = document.getElementById('boutonAjoutAliment');
    let minuterie = null;
    let options = [];
    let actif = -1;

    champ.addEventListener('input', function () {
        cache.value = '';
        bouton.disabled = true;
        clearTimeout(minuterie);
        const texte = champ.value.trim();
        if (texte.length < 2) {
            fermer();
            return;
        }
        minuterie = setTimeout(function () {
            fetch(champ.dataset.url + '&q=' + encodeURIComponent(texte), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (resultats) { afficher(Array.isArray(resultats) ? resultats : (resultats.resultats || [])); })
                .catch(function () { fermer(); });
        }, 200);
    });

    function afficher(resultats) {
        liste.replaceChildren();
        options = resultats;
        actif = -1;
        if (resultats.length === 0) {
            const vide = document.createElement('li');
            vide.className = 'list-group-item small text-body-secondary';
            vide.textContent = 'Aucun aliment trouvé.';
            liste.appendChild(vide);
        }
        resultats.forEach(function (aliment, i) {
            const li = document.createElement('li');
            li.className = 'list-group-item list-group-item-action';
            li.id = 'suggestionAliment' + i;
            li.setAttribute('role', 'option');
            li.textContent = aliment.nom;
            li.addEventListener('mousedown', function (e) { e.preventDefault(); });
            li.addEventListener('click', function () { choisir(i); });
            liste.appendChild(li);
        });
        liste.hidden = false;
        champ.setAttribute('aria-expanded', 'true');
    }

    function choisir(i) {
        const aliment = options[i];
        if (!aliment) {
            return;
        }
        champ.value = aliment.nom;
        cache.value = String(aliment.id);
        bouton.disabled = false;
        fermer();
        bouton.focus();
    }

    function activer(i) {
        liste.querySelectorAll('[role="option"]').forEach(function (o, j) {
            o.classList.toggle('active', i === j);
            o.setAttribute('aria-selected', i === j ? 'true' : 'false');
        });
        actif = i;
        champ.setAttribute('aria-activedescendant', 'suggestionAliment' + i);
    }

    function fermer() {
        liste.hidden = true;
        liste.replaceChildren();
        champ.setAttribute('aria-expanded', 'false');
        champ.removeAttribute('aria-activedescendant');
    }

    champ.addEventListener('keydown', function (e) {
        if (liste.hidden || options.length === 0) {
            if (e.key === 'Enter' && cache.value === '') {
                e.preventDefault();
            }
            return;
        }
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            activer(actif + 1 >= options.length ? 0 : actif + 1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            activer(actif <= 0 ? options.length - 1 : actif - 1);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            choisir(actif >= 0 ? actif : 0);
        } else if (e.key === 'Escape') {
            fermer();
        }
    });
    champ.addEventListener('blur', function () { setTimeout(fermer, 150); });
}

function initialiserApercu() {
    const champ = document.getElementById('motsCles');
    if (!champ) {
        return;
    }
    const bouton = document.getElementById('boutonApercu');
    const formulaire = document.getElementById('formulaireApercu');
    const zone = document.getElementById('listeApercu');
    const resume = document.getElementById('resumeApercu');
    const vide = document.getElementById('apercuVide');
    const toutCocher = document.getElementById('toutCocher');

    function lancer() {
        const mots = champ.value.trim();
        if (mots.length < 2) {
            formulaire.hidden = true;
            vide.hidden = false;
            vide.textContent = 'Saisissez au moins un mot de 2 lettres.';
            return;
        }
        bouton.disabled = true;
        fetch(champ.dataset.url + '&mots=' + encodeURIComponent(mots), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                const aliments = json.aliments || [];
                zone.replaceChildren();
                if (aliments.length === 0) {
                    formulaire.hidden = true;
                    vide.hidden = false;
                    vide.textContent = 'Aucun nouvel aliment ne contient « ' + mots + ' ».';
                    return;
                }
                vide.hidden = true;
                aliments.forEach(function (aliment) {
                    const ligne = document.createElement('div');
                    ligne.className = 'form-check';
                    const caseACocher = document.createElement('input');
                    caseACocher.className = 'form-check-input';
                    caseACocher.type = 'checkbox';
                    caseACocher.name = 'aliments[]';
                    caseACocher.value = String(aliment.id);
                    caseACocher.id = 'apercu' + aliment.id;
                    caseACocher.checked = true;
                    const libelle = document.createElement('label');
                    libelle.className = 'form-check-label';
                    libelle.htmlFor = caseACocher.id;
                    libelle.textContent = aliment.nom;
                    const categorie = document.createElement('span');
                    categorie.className = 'small text-body-secondary ms-1';
                    categorie.textContent = '(' + aliment.categorie + ')';
                    libelle.appendChild(categorie);
                    ligne.appendChild(caseACocher);
                    ligne.appendChild(libelle);
                    zone.appendChild(ligne);
                });
                toutCocher.checked = true;
                resume.textContent = aliments.length + ' aliment' + (aliments.length > 1 ? 's trouvés' : ' trouvé')
                    + (json.limite_atteinte ? ' (affichage limité : précisez les mots-clés)' : '') + '. Décochez ceux qui ne conviennent pas.';
                formulaire.hidden = false;
            })
            .catch(function () {
                vide.hidden = false;
                vide.textContent = 'Le serveur ne répond pas. Réessayez.';
            })
            .finally(function () { bouton.disabled = false; });
    }

    bouton.addEventListener('click', lancer);
    champ.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            lancer();
        }
    });
    toutCocher.addEventListener('change', function () {
        zone.querySelectorAll('input[type="checkbox"]').forEach(function (c) { c.checked = toutCocher.checked; });
    });
}
