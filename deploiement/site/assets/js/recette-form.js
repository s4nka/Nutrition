/*
 * Formulaire de recette (JavaScript sans bibliothèque).
 *
 * 1. Lignes d'ingrédients : ajout (modèle <template>) et retrait.
 * 2. Auto-complétion des aliments : appel à aliments/recherche-json (2 lettres minimum),
 *    liste de suggestions utilisable au clavier (flèches, Entrée, Échap).
 *    Le choix d'un aliment remplit son identifiant (champ caché) et son unité (g ou ml).
 * 3. Totaux en direct : 400 ms après la dernière modification, le formulaire est envoyé
 *    à recettes/calcul-json (jeton CSRF dans l'en-tête). Le CALCUL EST FAIT PAR LE SERVEUR
 *    avec les mêmes classes PHP que la fiche recette ; ce fichier ne fait qu'afficher.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const formulaire = document.getElementById('formulaireRecette');
    if (!formulaire) {
        return;
    }
    const conteneur = document.getElementById('lignesIngredients');
    const modele = document.getElementById('modeleLigneIngredient');
    const urlRecherche = formulaire.dataset.urlRecherche;
    const urlCalcul = formulaire.dataset.urlCalcul;
    const jeton = formulaire.querySelector('input[name="csrf_jeton"]').value;
    let prochainIndex = parseInt(conteneur.dataset.prochainIndex, 10);

    // ------------------------------------------------------------------
    // 1. Ajout et retrait de lignes
    // ------------------------------------------------------------------

    document.getElementById('ajouterIngredient').addEventListener('click', function () {
        const ligne = ajouterLigne();
        ligne.querySelector('[data-recherche-aliment]').focus();
    });

    function ajouterLigne() {
        // Chaque ligne a un numéro unique : ingredients[7][aliment_id], ingredients[7][quantite]…
        const html = modele.innerHTML.replaceAll('__INDEX__', String(prochainIndex));
        prochainIndex++;
        conteneur.insertAdjacentHTML('beforeend', html);
        return conteneur.lastElementChild;
    }

    conteneur.addEventListener('click', function (evenement) {
        const bouton = evenement.target.closest('[data-retirer]');
        if (!bouton) {
            return;
        }
        bouton.closest('[data-ligne]').remove();
        if (!conteneur.querySelector('[data-ligne]')) {
            ajouterLigne();   // on garde toujours au moins une ligne
        }
        programmerCalcul();
    });

    // ------------------------------------------------------------------
    // 2. Auto-complétion
    // ------------------------------------------------------------------

    let minuterieRecherche = null;
    let numeroRequete = 0;   // pour ignorer les réponses arrivées dans le désordre

    conteneur.addEventListener('input', function (evenement) {
        const champ = evenement.target;
        if (champ.matches('[data-recherche-aliment]')) {
            // Le texte a changé : l'aliment choisi auparavant ne correspond plus.
            const ligne = champ.closest('[data-ligne]');
            ligne.querySelector('[data-aliment-id]').value = '';
            clearTimeout(minuterieRecherche);
            minuterieRecherche = setTimeout(function () { chercher(champ); }, 250);
            programmerCalcul();
        } else if (champ.matches('[data-quantite]')) {
            programmerCalcul();
        }
    });

    function chercher(champ) {
        const texte = champ.value.trim();
        const liste = listeDe(champ);
        if (texte.length < 2) {
            fermer(champ);
            return;
        }
        const numero = ++numeroRequete;
        fetch(urlRecherche + '&q=' + encodeURIComponent(texte), { headers: { 'Accept': 'application/json' } })
            .then(function (reponse) {
                if (!reponse.ok) {
                    throw new Error('HTTP ' + reponse.status);
                }
                return reponse.json();
            })
            .then(function (donnees) {
                if (numero !== numeroRequete) {
                    return;   // une recherche plus récente est en cours
                }
                afficherSuggestions(champ, donnees.resultats);
            })
            .catch(function () {
                liste.innerHTML = '';
                ajouterMessage(liste, 'La recherche a échoué. Vérifiez votre connexion et réessayez.');
                ouvrir(champ);
            });
    }

    function afficherSuggestions(champ, resultats) {
        const liste = listeDe(champ);
        liste.innerHTML = '';
        if (resultats.length === 0) {
            ajouterMessage(liste, 'Aucun aliment trouvé.');
        }
        resultats.forEach(function (aliment, position) {
            const element = document.createElement('li');
            element.id = liste.id + '_' + position;
            element.setAttribute('role', 'option');
            element.dataset.id = aliment.id;
            element.dataset.nom = aliment.nom;
            element.dataset.unite = aliment.unite;
            const nom = document.createElement('span');
            nom.className = 'suggestion-nom';
            nom.textContent = aliment.nom;          // textContent : aucun HTML injecté
            const detail = document.createElement('span');
            detail.className = 'suggestion-detail';
            detail.textContent = aliment.categorie + ' · ' + aliment.energie_texte;
            element.append(nom, detail);
            liste.appendChild(element);
        });
        ouvrir(champ);
    }

    function ajouterMessage(liste, texte) {
        const element = document.createElement('li');
        element.className = 'suggestion-message';
        element.textContent = texte;
        liste.appendChild(element);
    }

    // Clavier : flèches pour parcourir, Entrée pour choisir, Échap pour fermer.
    conteneur.addEventListener('keydown', function (evenement) {
        const champ = evenement.target;
        if (!champ.matches('[data-recherche-aliment]')) {
            return;
        }
        const liste = listeDe(champ);
        const options = Array.from(liste.querySelectorAll('[role="option"]'));
        const actuelle = liste.querySelector('[aria-selected="true"]');
        let position = options.indexOf(actuelle);

        if (evenement.key === 'ArrowDown' || evenement.key === 'ArrowUp') {
            if (liste.hidden || options.length === 0) {
                return;
            }
            evenement.preventDefault();
            position = evenement.key === 'ArrowDown'
                ? (position + 1) % options.length
                : (position - 1 + options.length) % options.length;
            activer(champ, options[position]);
        } else if (evenement.key === 'Enter') {
            if (!liste.hidden && actuelle) {
                evenement.preventDefault();   // ne pas envoyer le formulaire
                choisir(champ, actuelle);
            }
        } else if (evenement.key === 'Escape') {
            fermer(champ);
        }
    });

    // Souris : « mousedown » plutôt que « click » pour agir avant que le champ perde le focus.
    conteneur.addEventListener('mousedown', function (evenement) {
        const option = evenement.target.closest('[role="option"]');
        if (option) {
            evenement.preventDefault();
            const champ = option.closest('[data-ligne]').querySelector('[data-recherche-aliment]');
            choisir(champ, option);
        }
    });

    conteneur.addEventListener('focusout', function (evenement) {
        if (evenement.target.matches('[data-recherche-aliment]')) {
            fermer(evenement.target);
        }
    });

    function activer(champ, option) {
        listeDe(champ).querySelectorAll('[aria-selected]').forEach(function (o) { o.removeAttribute('aria-selected'); });
        option.setAttribute('aria-selected', 'true');
        option.scrollIntoView({ block: 'nearest' });
        champ.setAttribute('aria-activedescendant', option.id);
    }

    function choisir(champ, option) {
        const ligne = champ.closest('[data-ligne]');
        champ.value = option.dataset.nom;
        champ.classList.remove('is-invalid');
        ligne.querySelector('[data-aliment-id]').value = option.dataset.id;
        ligne.querySelector('[data-unite]').textContent = option.dataset.unite;
        fermer(champ);
        ligne.querySelector('[data-quantite]').focus();
        programmerCalcul();
    }

    function ouvrir(champ) {
        listeDe(champ).hidden = false;
        champ.setAttribute('aria-expanded', 'true');
    }

    function fermer(champ) {
        listeDe(champ).hidden = true;
        champ.setAttribute('aria-expanded', 'false');
        champ.removeAttribute('aria-activedescendant');
    }

    function listeDe(champ) {
        return champ.closest('[data-ligne]').querySelector('.liste-suggestions');
    }

    // ------------------------------------------------------------------
    // 3. Totaux en direct (calculés par le serveur)
    // ------------------------------------------------------------------

    const resume = document.getElementById('resumeTotaux');
    const tableau = document.getElementById('tableauTotaux');
    const zoneIncomplets = document.getElementById('incompletsTotaux');
    let minuterieCalcul = null;
    let numeroCalcul = 0;

    document.getElementById('nb_portions').addEventListener('input', programmerCalcul);

    function programmerCalcul() {
        clearTimeout(minuterieCalcul);
        minuterieCalcul = setTimeout(calculer, 400);
    }

    function calculer() {
        const numero = ++numeroCalcul;
        // Pendant le calcul, l'ancien tableau est grisé (il n'est plus à jour).
        tableau.classList.add('opacity-50');
        tableau.setAttribute('aria-busy', 'true');
        fetch(urlCalcul, {
            method: 'POST',
            headers: { 'X-CSRF-Token': jeton, 'Accept': 'application/json' },
            body: new FormData(formulaire),
        })
            .then(function (reponse) {
                if (!reponse.ok) {
                    throw new Error('HTTP ' + reponse.status);
                }
                return reponse.json();
            })
            .then(function (donnees) {
                if (numero === numeroCalcul) {
                    afficherTotaux(donnees);
                }
            })
            .catch(function () {
                resume.textContent = 'Le calcul a échoué (session expirée ou serveur arrêté). Rechargez la page.';
            })
            .finally(function () {
                if (numero === numeroCalcul) {
                    tableau.classList.remove('opacity-50');
                    tableau.setAttribute('aria-busy', 'false');
                }
            });
    }

    function afficherTotaux(donnees) {
        if (donnees.nb_ingredients === 0) {
            resume.textContent = 'Ajoutez des ingrédients (aliment + quantité) pour voir les apports.';
            tableau.hidden = true;
            zoneIncomplets.hidden = true;
            return;
        }
        resume.textContent = donnees.nb_ingredients + ' ingrédient' + (donnees.nb_ingredients > 1 ? 's' : '')
            + ' · ' + donnees.nb_portions + ' portion' + (donnees.nb_portions > 1 ? 's' : '');
        const corps = tableau.querySelector('tbody');
        corps.innerHTML = '';
        donnees.nutriments.forEach(function (n) {
            const ligne = corps.insertRow();
            const nom = ligne.insertCell();
            nom.textContent = n.nom + (n.complet ? '' : ' *');
            const total = ligne.insertCell();
            total.className = 'text-end';
            total.textContent = n.total;
            const portion = ligne.insertCell();
            portion.className = 'text-end fw-semibold';
            portion.textContent = n.portion;
        });
        tableau.hidden = false;

        zoneIncomplets.innerHTML = '';
        if (donnees.incomplets.length > 0) {
            const titre = document.createElement('strong');
            titre.textContent = '* Estimation incomplète (valeurs inconnues) :';
            zoneIncomplets.appendChild(titre);
            donnees.incomplets.forEach(function (texte) {
                const ligne = document.createElement('div');
                ligne.textContent = texte;
                zoneIncomplets.appendChild(ligne);
            });
        }
        zoneIncomplets.hidden = donnees.incomplets.length === 0;
    }

    // Premier calcul (modification d'une recette, ou formulaire réaffiché après une erreur).
    calculer();
});
