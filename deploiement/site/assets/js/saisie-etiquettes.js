/*
 * Nutrition — saisie des allergies et exclusions par ÉTIQUETTES (phase 8D).
 * JavaScript sans bibliothèque, réutilisable : patient (dossier), inscription en ligne, « Mon compte ».
 *
 * Fonctionnement :
 * - on tape au moins 2 lettres : après 200 ms sans frappe, le serveur propose au plus
 *   10 suggestions (familles d'allergènes d'abord, puis aliments) ;
 * - choisir une suggestion la transforme en ÉTIQUETTE (niveau « allergie » par défaut) ;
 * - un clic sur l'étiquette ouvre une petite fenêtre pour changer le niveau et ajouter une précision ;
 * - ✕ retire l'étiquette (bandeau « Annuler » pendant 5 secondes).
 * Rien n'est enregistré avant l'envoi du formulaire : le composant écrit des champs cachés
 * exclusions[n][type|id|niveau|precision], vérifiés par le serveur comme toute saisie.
 *
 * Accessibilité : champ « combobox » relié à une liste « listbox » (aria-activedescendant) ;
 * ↑ ↓ pour se déplacer, Entrée pour choisir, Échap pour fermer, Retour arrière dans le champ
 * vide pour retirer la dernière étiquette.
 *
 * Balisage attendu (voir app/Views/partials/saisie_etiquettes.php) :
 * <div data-saisie-etiquettes data-nom="exclusions" data-url="…" data-etiquettes='[…]'> … <input> … </div>
 * Tous les textes sont affichés avec textContent (jamais innerHTML) : un nom ne peut pas injecter de HTML.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-saisie-etiquettes]').forEach(function (conteneur) {
        initialiserSaisieEtiquettes(conteneur);
    });
});

function initialiserSaisieEtiquettes(conteneur) {
    const NIVEAUX = { allergie: 'Allergie', intolerance: 'Intolérance', aversion: 'Aversion' };
    const DELAI = 200;          // ms sans frappe avant d'interroger le serveur
    const MINIMUM = 2;          // lettres minimum
    const DUREE_ANNULER = 5000; // ms pendant lesquelles « Annuler » reste proposé

    const nomChamp = conteneur.dataset.nom || 'exclusions';
    const adresse = conteneur.dataset.url;
    const champ = conteneur.querySelector('input[type="text"]');
    const zoneCaches = conteneur.querySelector('.saisie-etiquettes-caches');
    let etiquettes = [];
    try {
        etiquettes = JSON.parse(conteneur.dataset.etiquettes || '[]');
    } catch (e) {
        etiquettes = [];
    }

    // ---- Construction des éléments ----
    const idBase = champ.id;
    const cadre = etqElement('div', 'saisie-etiquettes-cadre');
    const liste = etqElement('ul', 'saisie-etiquettes-liste list-unstyled');
    liste.setAttribute('aria-label', 'Éléments choisis');
    champ.parentNode.insertBefore(cadre, champ);
    cadre.appendChild(liste);
    cadre.appendChild(champ);
    cadre.addEventListener('click', function (evenement) {
        if (evenement.target === cadre || evenement.target === liste) {
            champ.focus();
        }
    });

    const suggestions = etqElement('ul', 'saisie-etiquettes-suggestions list-unstyled');
    suggestions.id = idBase + '-suggestions';
    suggestions.setAttribute('role', 'listbox');
    suggestions.setAttribute('aria-label', 'Suggestions');
    suggestions.hidden = true;
    cadre.after(suggestions);

    champ.setAttribute('role', 'combobox');
    champ.setAttribute('aria-autocomplete', 'list');
    champ.setAttribute('aria-expanded', 'false');
    champ.setAttribute('aria-controls', suggestions.id);
    champ.setAttribute('autocomplete', 'off');

    const annonce = etqElement('div', 'visually-hidden');
    annonce.setAttribute('aria-live', 'polite');
    conteneur.appendChild(annonce);

    const bandeau = etqElement('div', 'saisie-etiquettes-bandeau');
    bandeau.setAttribute('role', 'status');
    bandeau.hidden = true;
    conteneur.appendChild(bandeau);

    const fenetre = construireFenetre();
    conteneur.appendChild(fenetre.racine);

    let resultats = [];
    let indexActif = -1;
    let minuterie = null;
    let requeteEnCours = null;
    let minuterieBandeau = null;

    afficherEtiquettes();

    // ---- Saisie et suggestions ----
    champ.addEventListener('input', function () {
        clearTimeout(minuterie);
        const texte = champ.value.trim();
        if (texte.length < MINIMUM) {
            fermerSuggestions();
            return;
        }
        minuterie = setTimeout(function () { chercher(texte); }, DELAI);
    });

    champ.addEventListener('keydown', function (evenement) {
        const ouverte = !suggestions.hidden && resultats.length > 0;
        if (evenement.key === 'ArrowDown' && ouverte) {
            evenement.preventDefault();
            activer(indexActif + 1 >= resultats.length ? 0 : indexActif + 1);
        } else if (evenement.key === 'ArrowUp' && ouverte) {
            evenement.preventDefault();
            activer(indexActif <= 0 ? resultats.length - 1 : indexActif - 1);
        } else if (evenement.key === 'Enter') {
            // Entrée ne doit jamais envoyer le formulaire depuis ce champ.
            if (ouverte || champ.value.trim() !== '') {
                evenement.preventDefault();
            }
            if (ouverte && indexActif >= 0) {
                choisir(resultats[indexActif]);
            } else if (ouverte && resultats.length === 1) {
                choisir(resultats[0]);
            }
        } else if (evenement.key === 'Escape') {
            if (!suggestions.hidden) {
                evenement.preventDefault();
                fermerSuggestions();
            }
        } else if (evenement.key === 'Backspace' && champ.value === '') {
            // Retour arrière dans le champ vide : retire la dernière étiquette modifiable.
            for (let i = etiquettes.length - 1; i >= 0; i--) {
                if (!etiquettes[i].verrouillee) {
                    evenement.preventDefault();
                    retirer(i);
                    break;
                }
            }
        }
    });

    champ.addEventListener('blur', function () {
        // Petit délai : un clic sur une suggestion doit être traité avant la fermeture.
        setTimeout(fermerSuggestions, 150);
    });

    function chercher(texte) {
        if (requeteEnCours) {
            requeteEnCours.abort();
        }
        requeteEnCours = new AbortController();
        const parametres = new URLSearchParams();
        parametres.set('q', texte);
        etiquettes.forEach(function (e) { parametres.append('exclus[]', e.type + '-' + e.id); });
        const separateur = adresse.indexOf('?') === -1 ? '?' : '&';
        fetch(adresse + separateur + parametres.toString(), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin',
            signal: requeteEnCours.signal
        })
            .then(function (reponse) { return reponse.ok ? reponse.json() : { suggestions: [] }; })
            .then(function (json) {
                if (champ.value.trim() === texte) {
                    afficherSuggestions(json.suggestions || []);
                }
            })
            .catch(function () { /* requête annulée ou serveur injoignable : rien à afficher */ });
    }

    function afficherSuggestions(liste) {
        resultats = liste;
        indexActif = -1;
        suggestions.replaceChildren();
        if (liste.length === 0) {
            const vide = etqElement('li', 'saisie-etiquettes-vide', 'Aucune suggestion pour « ' + champ.value.trim() + ' ».');
            vide.setAttribute('role', 'option');
            vide.setAttribute('aria-disabled', 'true');
            suggestions.appendChild(vide);
        }
        liste.forEach(function (resultat, index) {
            const option = etqElement('li', 'saisie-etiquettes-option');
            option.id = idBase + '-option-' + index;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.appendChild(etqIcone(resultat.type));
            option.appendChild(etqElement('span', 'saisie-etiquettes-option-nom', resultat.nom));
            const estMajeur = resultat.badge === 'Allergène majeur';
            option.appendChild(etqElement('span', 'badge ' + (resultat.type === 'allergene'
                ? (estMajeur ? 'badge-allergene-majeur' : 'badge-allergene-famille') : 'badge-allergene-aliment'), resultat.badge));
            // mousedown : on garde le focus dans le champ (sinon « blur » fermerait la liste).
            option.addEventListener('mousedown', function (evenement) { evenement.preventDefault(); });
            option.addEventListener('click', function () { choisir(resultat); });
            suggestions.appendChild(option);
        });
        suggestions.hidden = false;
        champ.setAttribute('aria-expanded', 'true');
        annoncer(liste.length === 0 ? 'Aucune suggestion.' : liste.length + ' suggestion' + (liste.length > 1 ? 's' : '') + '.');
    }

    function activer(index) {
        const options = suggestions.querySelectorAll('.saisie-etiquettes-option');
        options.forEach(function (o) { o.setAttribute('aria-selected', 'false'); o.classList.remove('active'); });
        indexActif = index;
        const option = options[index];
        if (option) {
            option.setAttribute('aria-selected', 'true');
            option.classList.add('active');
            champ.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        }
    }

    function fermerSuggestions() {
        suggestions.hidden = true;
        suggestions.replaceChildren();
        resultats = [];
        indexActif = -1;
        champ.setAttribute('aria-expanded', 'false');
        champ.removeAttribute('aria-activedescendant');
    }

    function choisir(resultat) {
        const dejaLa = etiquettes.some(function (e) { return e.type === resultat.type && e.id === resultat.id; });
        if (!dejaLa) {
            etiquettes.push({
                type: resultat.type, id: resultat.id, nom: resultat.nom, badge: resultat.badge,
                niveau: 'allergie', precision: '', verrouillee: false
            });
            afficherEtiquettes();
            annoncer(resultat.nom + ' ajouté : allergie. Cliquez sur l\'étiquette pour changer le niveau.');
        }
        champ.value = '';
        fermerSuggestions();
        champ.focus();
    }

    // ---- Étiquettes ----
    function afficherEtiquettes() {
        liste.replaceChildren();
        etiquettes.forEach(function (etiquette, index) {
            const item = etqElement('li', 'etiquette etiquette-' + etiquette.niveau + (etiquette.verrouillee ? ' etiquette-verrouillee' : ''));
            const corps = etqElement('button', 'etiquette-corps');
            corps.type = 'button';
            corps.appendChild(etqIcone(etiquette.type));
            corps.appendChild(etqElement('span', 'etiquette-nom', etiquette.nom));
            corps.appendChild(etqElement('span', 'etiquette-niveau', NIVEAUX[etiquette.niveau] || etiquette.niveau));
            if (etiquette.precision) {
                corps.title = etiquette.precision;
            }
            const genre = etiquette.type === 'allergene' ? 'famille' : 'aliment';
            if (etiquette.verrouillee) {
                const cadenas = etqElement('i', 'bi bi-lock-fill ms-1');
                cadenas.setAttribute('aria-hidden', 'true');
                corps.appendChild(cadenas);
                corps.setAttribute('aria-label', etiquette.nom + ', ' + genre + ', ' + NIVEAUX[etiquette.niveau]
                    + '. Déclarée par votre nutritionniste : parlez-en avec lui pour la modifier.');
                corps.title = 'Déclarée par votre nutritionniste : parlez-en avec lui pour la modifier.';
                corps.addEventListener('click', function () {
                    annoncer('Cette exclusion a été déclarée par votre nutritionniste : parlez-en avec lui pour la modifier.');
                    afficherBandeau('Déclarée par votre nutritionniste : parlez-en avec lui pour la modifier.', null);
                });
            } else {
                corps.setAttribute('aria-haspopup', 'dialog');
                corps.setAttribute('aria-label', etiquette.nom + ', ' + genre + ', ' + NIVEAUX[etiquette.niveau]
                    + (etiquette.precision ? ' (' + etiquette.precision + ')' : '') + '. Modifier le niveau ou la précision');
                corps.addEventListener('click', function () { fenetre.ouvrir(index, corps); });
            }
            item.appendChild(corps);
            if (!etiquette.verrouillee) {
                const retirerBouton = etqElement('button', 'etiquette-retirer');
                retirerBouton.type = 'button';
                retirerBouton.setAttribute('aria-label', 'Retirer ' + etiquette.nom);
                retirerBouton.title = 'Retirer';
                const croix = etqElement('i', 'bi bi-x-lg');
                croix.setAttribute('aria-hidden', 'true');
                retirerBouton.appendChild(croix);
                retirerBouton.addEventListener('click', function () { retirer(index); });
                item.appendChild(retirerBouton);
            }
            liste.appendChild(item);
        });
        champ.placeholder = etiquettes.length === 0
            ? (champ.dataset.placeholderVide || 'Tapez au moins 2 lettres : arachide, lait, navet…')
            : 'Ajouter…';
        ecrireChampsCaches();
    }

    function retirer(index) {
        const retiree = etiquettes.splice(index, 1)[0];
        afficherEtiquettes();
        champ.focus();
        annoncer(retiree.nom + ' retiré.');
        afficherBandeau('« ' + retiree.nom + ' » retiré.', function () {
            etiquettes.splice(Math.min(index, etiquettes.length), 0, retiree);
            afficherEtiquettes();
            annoncer(retiree.nom + ' rétabli.');
        });
    }

    /** Bandeau « … retiré. [Annuler] » pendant 5 secondes (ou simple message si annulation = null). */
    function afficherBandeau(message, annulation) {
        clearTimeout(minuterieBandeau);
        bandeau.replaceChildren(etqElement('span', '', message));
        if (annulation) {
            const bouton = etqElement('button', 'btn btn-link btn-sm p-0 ms-2 align-baseline', 'Annuler');
            bouton.type = 'button';
            bouton.addEventListener('click', function () {
                bandeau.hidden = true;
                annulation();
            });
            bandeau.appendChild(bouton);
        }
        bandeau.hidden = false;
        minuterieBandeau = setTimeout(function () { bandeau.hidden = true; }, DUREE_ANNULER);
    }

    /** Champs cachés envoyés avec le formulaire (seule source de vérité pour le serveur). */
    function ecrireChampsCaches() {
        zoneCaches.replaceChildren();
        zoneCaches.appendChild(etqCache(nomChamp + '_envoyees', '1'));
        etiquettes.forEach(function (e, i) {
            if (e.verrouillee) {
                return; // le serveur conserve de lui-même les exclusions du nutritionniste
            }
            const prefixe = nomChamp + '[' + i + ']';
            zoneCaches.appendChild(etqCache(prefixe + '[type]', e.type));
            zoneCaches.appendChild(etqCache(prefixe + '[id]', String(e.id)));
            zoneCaches.appendChild(etqCache(prefixe + '[niveau]', e.niveau));
            zoneCaches.appendChild(etqCache(prefixe + '[precision]', e.precision || ''));
        });
    }

    // ---- Petite fenêtre « niveau et précision » ----
    function construireFenetre() {
        const racine = etqElement('div', 'etiquette-fenetre shadow');
        racine.setAttribute('role', 'dialog');
        racine.setAttribute('aria-modal', 'false');
        racine.id = idBase + '-fenetre';
        racine.hidden = true;
        const titre = etqElement('p', 'etiquette-fenetre-titre fw-semibold mb-2');
        titre.id = racine.id + '-titre';
        racine.setAttribute('aria-labelledby', titre.id);
        racine.appendChild(titre);

        const groupe = etqElement('div', 'etiquette-fenetre-niveaux');
        groupe.setAttribute('role', 'radiogroup');
        groupe.setAttribute('aria-label', 'Niveau');
        const radios = {};
        Object.keys(NIVEAUX).forEach(function (code) {
            const id = racine.id + '-' + code;
            const radio = etqElement('input', 'btn-check');
            radio.type = 'radio';
            radio.name = racine.id + '-niveau';
            radio.id = id;
            radio.value = code;
            const libelle = etqElement('label', 'btn etiquette-choix etiquette-choix-' + code, NIVEAUX[code]);
            libelle.htmlFor = id;
            groupe.appendChild(radio);
            groupe.appendChild(libelle);
            radios[code] = radio;
        });
        racine.appendChild(groupe);

        const idPrecision = racine.id + '-precision';
        const libellePrecision = etqElement('label', 'form-label small mt-2 mb-1', 'Précision (facultatif)');
        libellePrecision.htmlFor = idPrecision;
        const precision = etqElement('input', 'form-control form-control-sm');
        precision.type = 'text';
        precision.id = idPrecision;
        precision.maxLength = 150;
        precision.placeholder = 'Ex. : réaction sévère';
        racine.appendChild(libellePrecision);
        racine.appendChild(precision);

        const pied = etqElement('div', 'd-flex justify-content-end mt-2');
        const fermer = etqElement('button', 'btn btn-sm btn-primary', 'Valider');
        fermer.type = 'button';
        pied.appendChild(fermer);
        racine.appendChild(pied);

        let indexOuvert = -1;
        let declencheur = null;

        function ouvrir(index, bouton) {
            indexOuvert = index;
            declencheur = bouton;
            const etiquette = etiquettes[index];
            titre.textContent = etiquette.nom;
            radios[etiquette.niveau].checked = true;
            precision.value = etiquette.precision || '';
            // Placée sous l'étiquette, sans dépasser du composant (téléphone).
            racine.hidden = false;
            const zone = conteneur.getBoundingClientRect();
            const cible = bouton.getBoundingClientRect();
            const largeur = racine.offsetWidth;
            const gauche = Math.max(0, Math.min(cible.left - zone.left, zone.width - largeur));
            racine.style.left = gauche + 'px';
            racine.style.top = (cible.bottom - zone.top + 6) + 'px';
            radios[etiquette.niveau].focus();
        }

        function valider() {
            if (indexOuvert < 0 || !etiquettes[indexOuvert]) {
                fermerFenetre();
                return;
            }
            const choisi = Object.keys(radios).find(function (code) { return radios[code].checked; }) || 'allergie';
            etiquettes[indexOuvert].niveau = choisi;
            etiquettes[indexOuvert].precision = precision.value.trim().slice(0, 150);
            const nom = etiquettes[indexOuvert].nom;
            const index = indexOuvert;
            fermerFenetre();
            afficherEtiquettes();
            annoncer(nom + ' : ' + NIVEAUX[choisi] + '.');
            const nouveauBouton = liste.querySelectorAll('.etiquette-corps')[index];
            if (nouveauBouton) {
                nouveauBouton.focus();
            }
        }

        function fermerFenetre() {
            racine.hidden = true;
            indexOuvert = -1;
        }

        // Le niveau change dès qu'on le choisit (pas besoin de « Valider » pour cela).
        Object.keys(radios).forEach(function (code) {
            radios[code].addEventListener('change', function () {
                if (indexOuvert >= 0 && etiquettes[indexOuvert]) {
                    etiquettes[indexOuvert].niveau = code;
                }
            });
        });
        fermer.addEventListener('click', valider);
        precision.addEventListener('keydown', function (evenement) {
            if (evenement.key === 'Enter') {
                evenement.preventDefault();
                valider();
            }
        });
        racine.addEventListener('keydown', function (evenement) {
            if (evenement.key === 'Escape') {
                evenement.preventDefault();
                evenement.stopPropagation();
                valider();
            }
        });
        // Clic ailleurs : on enregistre ce qui a été choisi et on ferme.
        document.addEventListener('mousedown', function (evenement) {
            if (!racine.hidden && !racine.contains(evenement.target) && evenement.target !== declencheur
                && !(declencheur && declencheur.contains(evenement.target))) {
                valider();
            }
        });

        return { racine: racine, ouvrir: ouvrir };
    }

    // ---- Petites aides ----
    function annoncer(texte) {
        annonce.textContent = '';
        setTimeout(function () { annonce.textContent = texte; }, 50);
    }
}

function etqElement(balise, classes, texte) {
    const el = document.createElement(balise);
    if (classes) {
        el.className = classes;
    }
    if (texte !== undefined) {
        el.textContent = texte;
    }
    return el;
}

function etqIcone(type) {
    const i = etqElement('i', 'bi ' + (type === 'allergene' ? 'bi-collection-fill' : 'bi-basket2-fill') + ' etiquette-icone');
    i.setAttribute('aria-hidden', 'true');
    i.title = type === 'allergene' ? 'Famille d\'aliments' : 'Aliment';
    return i;
}

function etqCache(nom, valeur) {
    const champ = etqElement('input');
    champ.type = 'hidden';
    champ.name = nom;
    champ.value = valeur;
    return champ;
}
