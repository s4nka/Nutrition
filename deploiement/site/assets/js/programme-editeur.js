/*
 * Éditeur de programme (JavaScript sans bibliothèque, Bootstrap pour les fenêtres).
 *
 * 1. Dessin de la grille d'une semaine à partir des données JSON envoyées par le serveur
 *    (7 jours × 4 types de repas + totaux du jour avec barres de progression).
 *    Sur grand écran : une vraie grille ; sur écran étroit : une carte par jour (CSS).
 * 2. Navigation entre les semaines sans recharger la page (programmes/semaine-json).
 * 3. Modifications : ajout d'une recette, portions et remarque, retrait, copie d'un jour
 *    ou d'une semaine, vider un jour. Chaque appel envoie le jeton CSRF dans l'en-tête
 *    X-CSRF-Token ; le serveur répond avec un message (toast) et la semaine mise à jour.
 *
 * RG17 : un repas déjà suivi par le patient est « verrouillé » : il s'affiche avec un
 * cadenas et la couleur de son statut, sans menu (ni portions, ni remarque, ni retrait).
 * Le serveur le refuse de toute façon (erreur 422) : ce n'est qu'une aide visuelle.
 *
 * AUCUN calcul nutritionnel ici : les totaux, les pourcentages et les couleurs sont
 * calculés par le serveur (Programme, ApportsNutritionnels) ; ce fichier ne fait qu'afficher.
 * Les textes venant de la base (noms de recettes, remarques) sont insérés avec
 * textContent, jamais avec innerHTML : aucune injection de code possible.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const grille = document.getElementById('grilleProgramme');
    if (!grille) {
        return;
    }
    const urls = grille.dataset;
    const jeton = grille.dataset.jeton;
    let semaine = JSON.parse(document.getElementById('donneesSemaine').textContent);

    // Contexte de la fenêtre ouverte (case, repas ou jour concerné).
    let caseCourante = null;
    let repasCourant = null;
    let jourCourant = null;

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /** Crée un élément avec des classes CSS et, éventuellement, un texte (textContent). */
    function element(balise, classes, texte) {
        const el = document.createElement(balise);
        if (classes) {
            el.className = classes;
        }
        if (texte !== undefined && texte !== null) {
            el.textContent = texte;
        }
        return el;
    }

    /** Icône Bootstrap Icons décorative. */
    function icone(nom) {
        const i = element('i', 'bi bi-' + nom);
        i.setAttribute('aria-hidden', 'true');
        return i;
    }

    /** Affiche un message en bas de l'écran (succes, avertissement ou erreur). */
    function afficherToast(message, type) {
        const couleurs = { succes: 'text-bg-success', avertissement: 'text-bg-warning', erreur: 'text-bg-danger' };
        const toast = element('div', 'toast align-items-center border-0 ' + (couleurs[type] || couleurs.succes));
        toast.setAttribute('role', type === 'erreur' ? 'alert' : 'status');
        const ligne = element('div', 'd-flex');
        ligne.appendChild(element('div', 'toast-body', message));
        const fermer = element('button', 'btn-close me-2 m-auto' + (type === 'avertissement' ? '' : ' btn-close-white'));
        fermer.type = 'button';
        fermer.setAttribute('data-bs-dismiss', 'toast');
        fermer.setAttribute('aria-label', 'Fermer');
        ligne.appendChild(fermer);
        toast.appendChild(ligne);
        document.getElementById('zoneToasts').appendChild(toast);
        const delai = type === 'erreur' ? 8000 : 5000;
        toast.style.setProperty('--duree-toast', delai + 'ms');   // barre de temps restant (app.css)
        const instance = new bootstrap.Toast(toast, { delay: delai });
        toast.addEventListener('hidden.bs.toast', function () { toast.remove(); });
        instance.show();
    }

    /**
     * Appel au serveur. GET : lecture ; POST : modification (jeton CSRF dans l'en-tête).
     * Renvoie la réponse JSON, ou null après avoir affiché l'erreur dans un toast.
     */
    async function appeler(url, donnees) {
        const options = { headers: { 'Accept': 'application/json' } };
        if (donnees) {
            options.method = 'POST';
            options.headers['X-CSRF-Token'] = jeton;
            options.body = donnees;
        }
        try {
            const reponse = await fetch(url, options);
            const json = await reponse.json();
            // Phase 8D (RG27) : recette avec un allergène du patient → confirmation demandée (409).
            if (reponse.status === 409 && json.confirmation_requise) {
                return json;
            }
            if (!reponse.ok) {
                afficherToast(json.erreur || 'L\'action n\'a pas pu être effectuée.', 'erreur');
                return null;
            }
            return json;
        } catch (e) {
            afficherToast('Le serveur ne répond pas. Vérifiez la connexion puis réessayez.', 'erreur');
            return null;
        }
    }

    /**
     * État « en cours » d'un bouton : désactivé, avec un indicateur de chargement
     * (évite aussi un double clic qui enverrait deux fois la même modification).
     */
    function occuper(bouton, actif) {
        if (!bouton) {
            return;
        }
        bouton.disabled = actif;
        const ancien = bouton.querySelector('.spinner-border');
        if (actif && !ancien) {
            const indicateur = element('span', 'spinner-border spinner-border-sm me-1');
            indicateur.setAttribute('aria-hidden', 'true');
            bouton.prepend(indicateur);
        } else if (!actif && ancien) {
            ancien.remove();
        }
    }

    /** La grille est grisée et ne réagit plus pendant un appel au serveur. */
    function grilleOccupee(actif) {
        grille.classList.toggle('grille-occupee', actif);
        grille.setAttribute('aria-busy', actif ? 'true' : 'false');
    }

    /**
     * Envoie une modification, puis affiche le message et la semaine mise à jour.
     * bouton (facultatif) : bouton qui a déclenché l'envoi, mis « en cours » pendant l'appel.
     */
    async function modifier(url, champs, bouton) {
        const donnees = new FormData();
        Object.keys(champs).forEach(function (nom) {
            const valeur = champs[nom];
            if (Array.isArray(valeur)) {
                valeur.forEach(function (v) { donnees.append(nom + '[]', v); });
            } else {
                donnees.append(nom, valeur);
            }
        });
        donnees.append('semaine', semaine.numero);   // la réponse contient la semaine affichée
        occuper(bouton, true);
        grilleOccupee(true);
        const reponse = await appeler(url, donnees);
        occuper(bouton, false);
        grilleOccupee(false);
        if (reponse && reponse.confirmation_requise) {
            return reponse;   // rien n'a été ajouté : l'appelant demande la confirmation
        }
        if (reponse) {
            semaine = reponse.semaine;
            dessiner();
            afficherToast(reponse.message, reponse.type);
        }
        return reponse;
    }

    // ------------------------------------------------------------------
    // 1. Dessin de la grille
    // ------------------------------------------------------------------

    /*
     * Phase 8E : avant de redessiner, on note les repas affichés (identifiant → contenu) et la largeur
     * des barres de totaux. Après le dessin, les repas nouveaux ou modifiés « clignotent » doucement
     * et les barres glissent de leur ancienne valeur à la nouvelle (transform: scaleX).
     */
    let repasAffiches = null;   // null = premier dessin : rien ne clignote
    let barresAffichees = {};

    function noterEtatAffiche() {
        repasAffiches = {};
        grille.querySelectorAll('[data-repas-id]').forEach(function (li) {
            repasAffiches[li.dataset.repasId] = li.dataset.signature;
        });
        barresAffichees = {};
        grille.querySelectorAll('[data-barre]').forEach(function (barre) {
            barresAffichees[barre.dataset.barre] = barre.dataset.valeur;
        });
    }

    function dessiner() {
        const premierDessin = grille.childElementCount === 0;
        if (!premierDessin) {
            noterEtatAffiche();
        }
        grille.replaceChildren();
        grille.classList.toggle('lecture-seule', !semaine.modifiable);

        // Colonne des libellés (grand écran uniquement).
        grille.appendChild(element('div', 'grille-coin rangee-1'));
        semaine.types.forEach(function (type, i) {
            grille.appendChild(element('div', 'grille-type rangee-' + (i + 2), type.libelle));
        });
        grille.appendChild(element('div', 'grille-type grille-type-totaux rangee-6', 'Totaux du jour'));

        semaine.jours.forEach(function (jour, j) {
            grille.appendChild(dessinerJour(jour, j + 1));
        });
        mettreAJourNavigation();
        animerChangements();
    }

    /** Repas nouveaux ou modifiés : petit éclat ; barres de totaux : de l'ancienne à la nouvelle valeur. */
    function animerChangements() {
        if (repasAffiches !== null) {
            grille.querySelectorAll('[data-repas-id]').forEach(function (li) {
                if (repasAffiches[li.dataset.repasId] !== li.dataset.signature) {
                    li.classList.add('repas-eclat');
                }
            });
        }
        const barres = grille.querySelectorAll('[data-barre]');
        barres.forEach(function (barre) {
            const ancienne = barresAffichees[barre.dataset.barre];
            barre.style.setProperty('--valeur', ancienne !== undefined ? ancienne : '0');
        });
        // Deux images plus tard, la transition CSS fait glisser chaque barre vers sa valeur.
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                barres.forEach(function (barre) { barre.style.setProperty('--valeur', barre.dataset.valeur); });
            });
        });
    }

    /** Un jour : en-tête, 4 cases et totaux. Sur grand écran, chaque partie est placée dans la grille. */
    function dessinerJour(jour, colonne) {
        const section = element('section', 'jour' + (jour.dans_programme ? '' : ' hors-programme') + (jour.aujourdhui ? ' aujourdhui' : ''));
        section.setAttribute('aria-label', jour.libelle);
        const col = ' colonne-' + colonne;

        // En-tête : jour, date, menu du jour.
        const entete = element('header', 'jour-entete rangee-1' + col);
        const titre = element('div', 'jour-titre');
        titre.appendChild(element('span', 'jour-nom', jour.jour));
        titre.appendChild(element('span', 'jour-date', jour.date_courte));
        if (jour.aujourdhui) {
            titre.appendChild(element('span', 'badge badge-aujourdhui', 'Aujourd\'hui'));
        }
        entete.appendChild(titre);
        if (jour.dans_programme && semaine.modifiable) {
            entete.appendChild(menuJour(jour));
        }
        section.appendChild(entete);

        // Les 4 cases (types de repas).
        semaine.types.forEach(function (type, i) {
            const cellule = element('div', 'case rangee-' + (i + 2) + col);
            cellule.appendChild(element('div', 'case-type', type.libelle));   // visible sur écran étroit
            const repas = jour.repas[type.code] || [];
            if (repas.length > 0) {
                const liste = element('ul', 'case-repas');
                repas.forEach(function (r) { liste.appendChild(dessinerRepas(r, jour, type)); });
                cellule.appendChild(liste);
            }
            if (jour.dans_programme && semaine.modifiable) {
                const ajouter = element('button', 'btn btn-ajouter-repas');
                ajouter.type = 'button';
                ajouter.appendChild(icone('plus-lg'));
                ajouter.appendChild(element('span', 'visually-hidden', 'Ajouter une recette : ' + type.libelle.toLowerCase() + ' du ' + jour.libelle));
                ajouter.addEventListener('click', function () { ouvrirAjout(jour, type); });
                cellule.appendChild(ajouter);
            } else if (!jour.dans_programme && i === 0) {
                cellule.appendChild(element('p', 'case-hors-programme', 'Hors programme'));
            }
            section.appendChild(cellule);
        });

        section.appendChild(dessinerTotaux(jour, col));
        return section;
    }

    /** Une recette dans une case : nom (lien vers la fiche), portions, énergie, remarque, menu. */
    function dessinerRepas(r, jour, type) {
        const li = element('li', 'repas' + (r.verrouille ? ' repas-verrouille repas-suivi-' + r.suivi : '') + (r.avis ? ' repas-avis' : '')
            + (r.conflit_niveau ? ' repas-conflit repas-conflit-' + r.conflit_niveau : ''));
        // Phase 8E : repère du repas et « signature » de son contenu, pour repérer ce qui a changé.
        li.dataset.repasId = String(r.id);
        li.dataset.signature = [r.nom, r.portions_texte, r.remarque || '', r.suivi || '', r.avis || ''].join('|');
        const texte = element('div', 'repas-texte');
        const lien = element('a', 'repas-nom', r.nom);
        lien.href = r.url;
        lien.title = r.nom;
        texte.appendChild(lien);
        texte.appendChild(element('span', 'repas-detail', r.portions_texte + ' · ' + r.energie));
        if (r.remarque) {
            const remarque = element('span', 'repas-remarque');
            remarque.appendChild(icone('chat-left-text'));
            remarque.appendChild(document.createTextNode(' ' + r.remarque));
            texte.appendChild(remarque);
        }
        if (r.avis) {
            // Phase 8C : plat signalé par le patient (« Ce plat ne me convient pas »), raison en info-bulle.
            const avis = element('span', 'repas-avis-texte');
            avis.title = 'Signalé par le patient : ' + r.avis;
            avis.appendChild(icone('hand-thumbs-down-fill'));
            avis.appendChild(document.createTextNode(' ' + r.avis));
            texte.appendChild(avis);
        }
        if (r.conflit_niveau) {
            // Phase 8D (RG27) : « Contient : arachide — allergie de Lina ».
            texte.appendChild(badgeConflits(r.conflits, r.conflit_niveau));
        }
        li.appendChild(texte);

        if (r.verrouille) {
            // RG17 : repas déjà suivi → cadenas et statut, aucune action possible.
            const verrou = element('span', 'repas-verrou');
            verrou.title = 'Suivi par le patient : ' + r.suivi_libelle + ' — repas verrouillé';
            verrou.appendChild(icone('lock-fill'));
            verrou.appendChild(element('span', 'visually-hidden', 'Suivi par le patient : ' + r.suivi_libelle + ', repas verrouillé'));
            li.appendChild(verrou);
            texte.appendChild(element('span', 'repas-statut', r.suivi_libelle));
        } else if (semaine.modifiable) {
            const menu = element('div', 'dropdown');
            const bouton = element('button', 'btn btn-menu-repas');
            bouton.type = 'button';
            bouton.setAttribute('data-bs-toggle', 'dropdown');
            bouton.setAttribute('aria-expanded', 'false');
            bouton.appendChild(icone('three-dots-vertical'));
            bouton.appendChild(element('span', 'visually-hidden', 'Actions pour ' + r.nom));
            menu.appendChild(bouton);
            const liste = element('ul', 'dropdown-menu dropdown-menu-end');
            liste.appendChild(entreeMenu('123', 'Modifier les portions', function () { ouvrirRepas(r, jour, type, 'repasPortions'); }));
            liste.appendChild(entreeMenu('chat-left-text', r.remarque ? 'Modifier la remarque' : 'Ajouter une remarque', function () { ouvrirRepas(r, jour, type, 'repasRemarque'); }));
            liste.appendChild(entreeMenu('x-circle', 'Retirer', function () { retirerRepas(r, jour, type); }, true));
            menu.appendChild(liste);
            li.appendChild(menu);
        }
        return li;
    }

    function entreeMenu(nomIcone, libelle, action, danger) {
        const li = element('li');
        const bouton = element('button', 'dropdown-item' + (danger ? ' text-danger' : ''));
        bouton.type = 'button';
        bouton.appendChild(icone(nomIcone));
        bouton.appendChild(document.createTextNode(' ' + libelle));
        bouton.addEventListener('click', action);
        li.appendChild(bouton);
        return li;
    }

    /** Menu d'un jour : copier vers…, vider. */
    function menuJour(jour) {
        const menu = element('div', 'dropdown');
        const bouton = element('button', 'btn btn-menu-repas');
        bouton.type = 'button';
        bouton.setAttribute('data-bs-toggle', 'dropdown');
        bouton.setAttribute('aria-expanded', 'false');
        bouton.appendChild(icone('three-dots'));
        bouton.appendChild(element('span', 'visually-hidden', 'Actions pour le ' + jour.libelle));
        menu.appendChild(bouton);
        const liste = element('ul', 'dropdown-menu dropdown-menu-end');
        const copier = entreeMenu('copy', 'Copier ce jour vers…', function () { ouvrirCopieJour(jour); });
        const vider = entreeMenu('eraser', 'Vider ce jour', function () { viderJour(jour); }, true);
        if (jour.nb_repas === 0) {
            copier.querySelector('button').disabled = true;
        }
        if (jour.nb_repas_modifiables === 0) {
            vider.querySelector('button').disabled = true;   // RG17 : il ne reste que des repas suivis
        }
        liste.appendChild(copier);
        liste.appendChild(vider);
        menu.appendChild(liste);
        return menu;
    }

    /** Totaux du jour : une barre par objectif, colorée selon l'écart (vert / orange / rouge). */
    function dessinerTotaux(jour, col) {
        const zone = element('div', 'jour-totaux rangee-6' + col);
        if (!jour.dans_programme) {
            return zone;
        }
        if (jour.nb_repas === 0) {
            zone.appendChild(element('p', 'totaux-vide', 'Aucun repas planifié'));
            return zone;
        }
        jour.totaux.forEach(function (t) {
            const bloc = element('div', 'total total-' + t.niveau);
            bloc.title = t.infobulle;   // valeurs exactes au survol
            const ligne = element('div', 'total-ligne');
            ligne.appendChild(element('span', 'total-nom', t.nom + (t.complet ? '' : ' *')));
            ligne.appendChild(element('span', 'total-valeur', t.valeur));   // la cible et le % sont dans l'info-bulle
            bloc.appendChild(ligne);
            if (t.pourcentage !== null) {
                const barre = element('div', 'progress');
                barre.setAttribute('role', 'progressbar');
                barre.setAttribute('aria-label', t.infobulle);
                barre.setAttribute('aria-valuenow', String(t.pourcentage));
                barre.setAttribute('aria-valuemin', '0');
                barre.setAttribute('aria-valuemax', '100');
                // Phase 8E : largeur par transform: scaleX (voir animerChangements()).
                const remplissage = element('div', 'progress-bar barre-anim barre-transition');
                remplissage.dataset.barre = jour.date + '-' + t.nom;
                remplissage.dataset.valeur = String(t.largeur / 100);
                barre.appendChild(remplissage);
                bloc.appendChild(barre);
            }
            zone.appendChild(bloc);
        });
        if (jour.totaux.some(function (t) { return !t.complet; })) {
            zone.appendChild(element('p', 'totaux-note', '* Estimation incomplète'));
        }
        return zone;
    }

    // ------------------------------------------------------------------
    // 2. Navigation entre les semaines
    // ------------------------------------------------------------------

    const choixSemaine = document.getElementById('choixSemaine');
    const precedente = document.getElementById('semainePrecedente');
    const suivante = document.getElementById('semaineSuivante');

    function mettreAJourNavigation() {
        choixSemaine.value = String(semaine.numero);
        precedente.disabled = semaine.numero <= 1;
        suivante.disabled = semaine.numero >= semaine.nb_semaines;
    }

    async function allerSemaine(numero) {
        grilleOccupee(true);
        precedente.disabled = true;
        suivante.disabled = true;
        const reponse = await appeler(urls.urlSemaine + '&semaine=' + encodeURIComponent(numero));
        grilleOccupee(false);
        mettreAJourNavigation();   // boutons réactivés (ou semaine inchangée si l'appel a échoué)
        if (reponse) {
            semaine = reponse.semaine;
            dessiner();
            // L'adresse de la page garde la semaine affichée (actualiser la page y revient).
            const adresse = new URL(window.location.href);
            adresse.searchParams.set('semaine', semaine.numero);
            history.replaceState(null, '', adresse);
        }
    }

    precedente.addEventListener('click', function () { allerSemaine(semaine.numero - 1); });
    suivante.addEventListener('click', function () { allerSemaine(semaine.numero + 1); });
    choixSemaine.addEventListener('change', function () { allerSemaine(parseInt(choixSemaine.value, 10)); });

    // ------------------------------------------------------------------
    // 3. Ajout d'une recette (fenêtre de recherche)
    // ------------------------------------------------------------------

    const modalAjout = document.getElementById('modalAjout');
    const resultats = document.getElementById('resultatsRecettes');
    // Tous les champs de la recherche portent data-critere="nom du paramètre" (q, categorie,
    // energie_max…) : les critères sont ceux de la page « Rechercher un repas » (§3.4).
    const champsRecherche = modalAjout ? Array.from(modalAjout.querySelectorAll('[data-critere]')) : [];
    let minuterieRecherche = null;
    let numeroRecherche = 0;   // pour ignorer les réponses arrivées dans le désordre

    function ouvrirAjout(jour, type) {
        caseCourante = { date: jour.date, type: type.code };
        document.getElementById('ajoutContexte').textContent = type.libelle + ' — ' + jour.libelle;
        bootstrap.Modal.getOrCreateInstance(modalAjout).show();
        chercherRecettes();
    }

    if (modalAjout) {
        modalAjout.addEventListener('shown.bs.modal', function () { champsRecherche[0].focus(); });
        document.getElementById('formRechercheRecettes').addEventListener('submit', function (e) { e.preventDefault(); chercherRecettes(); });
        champsRecherche.forEach(function (champ) {
            champ.addEventListener(champ.tagName === 'SELECT' ? 'change' : 'input', function () {
                clearTimeout(minuterieRecherche);
                minuterieRecherche = setTimeout(chercherRecettes, 300);
            });
        });
    }

    async function chercherRecettes() {
        const parametres = new URLSearchParams();
        champsRecherche.forEach(function (champ) {
            // Case « Exclure les recettes contenant les exclusions de ce patient » (phase 8D).
            parametres.append(champ.dataset.critere, champ.type === 'checkbox' ? (champ.checked ? '1' : '0') : champ.value);
        });
        const numero = ++numeroRecherche;
        // Phase 8E : pendant la recherche, 4 lignes « squelette » scintillantes (texte lu : « Recherche… »).
        const attente = element('div', '');
        attente.appendChild(element('p', 'visually-hidden', 'Recherche…'));
        for (let i = 0; i < 4; i++) {
            const ligne = element('div', 'ligne-squelette');
            ligne.setAttribute('aria-hidden', 'true');
            ligne.appendChild(element('span', 'squelette'));
            ligne.appendChild(element('span', 'squelette'));
            attente.appendChild(ligne);
        }
        resultats.replaceChildren(attente);
        const reponse = await appeler(urls.urlRecettes + '&' + parametres.toString());
        if (numero !== numeroRecherche) {
            return;   // une recherche plus récente est en cours
        }
        resultats.replaceChildren();
        if (!reponse) {
            // Le message d'erreur est déjà affiché dans un toast ; on l'indique aussi ici.
            resultats.appendChild(element('p', 'text-danger small', 'La recherche n\'a pas abouti. Corrigez les critères ou réessayez.'));
            return;
        }
        if (reponse.recettes.length === 0) {
            resultats.appendChild(element('p', 'text-body-secondary', 'Aucune recette ne correspond à ces critères.'));
            return;
        }
        reponse.recettes.forEach(function (r) { resultats.appendChild(ligneRecette(r)); });
        if (reponse.plus) {
            resultats.appendChild(element('p', 'small text-body-secondary mt-2 mb-0', 'D\'autres recettes correspondent : précisez la recherche.'));
        }
    }

    function ligneRecette(r) {
        const ligne = element('div', 'recette-ajout');
        const texte = element('div', 'recette-ajout-texte');
        texte.appendChild(element('div', 'fw-semibold', r.nom));
        const v = r.valeurs;
        texte.appendChild(element('div', 'small text-body-secondary',
            r.categorie + ' · ' + v.energie + (r.incomplet ? ' *' : '') + ' · P ' + v.proteines + ' · G ' + v.glucides + ' · L ' + v.lipides));
        if (r.refus) {
            // Phase 8C : recette déjà signalée par ce patient dans une réponse précédente.
            const badge = element('span', 'badge badge-deja-refuse');
            badge.appendChild(icone('exclamation-triangle-fill'));
            badge.appendChild(document.createTextNode(' Déjà refusé par le patient : ' + r.refus));
            texte.appendChild(badge);
        }
        if (r.conflit_niveau) {
            // Phase 8D (RG27) : la recette contient une exclusion du patient.
            texte.appendChild(badgeConflits(r.conflits, r.conflit_niveau));
        }
        ligne.appendChild(texte);
        const bouton = element('button', 'btn btn-' + (r.conflit_niveau === 'allergie' ? 'outline-danger' : 'primary') + ' btn-sm');
        bouton.type = 'button';
        bouton.appendChild(icone('plus-lg'));
        bouton.appendChild(document.createTextNode(' Ajouter'));
        bouton.setAttribute('aria-label', 'Ajouter « ' + r.nom + ' »');
        bouton.addEventListener('click', async function () {
            const champs = {
                date: caseCourante.date,
                type: caseCourante.type,
                recette_id: r.id,
                nb_portions: document.getElementById('ajoutPortions').value
            };
            const reponse = await modifier(urls.urlAjouter, champs, bouton);
            if (reponse && reponse.confirmation_requise) {
                // RG27 : allergie → fenêtre rouge ; l'ajout n'est refait qu'après « Ajouter quand même ».
                const fenetreAjout = bootstrap.Modal.getOrCreateInstance(modalAjout);
                fenetreAjout.hide();
                confirmerAllergie(reponse, function () {
                    champs.confirmer_allergie = '1';
                    modifier(urls.urlAjouter, champs, null);
                }, function () {
                    fenetreAjout.show();
                });
                return;
            }
            if (reponse) {
                bootstrap.Modal.getOrCreateInstance(modalAjout).hide();
            }
        });
        ligne.appendChild(bouton);
        return ligne;
    }

    // ------------------------------------------------------------------
    // 4. Portions, remarque, retrait d'un repas
    // ------------------------------------------------------------------

    const modalRepas = document.getElementById('modalRepas');

    function ouvrirRepas(r, jour, type, champAFocaliser) {
        repasCourant = r;
        document.getElementById('modalRepasTitre').textContent = r.nom;
        document.getElementById('repasContexte').textContent = type.libelle + ' — ' + jour.libelle;
        document.getElementById('repasPortions').value = String(r.portions);
        document.getElementById('repasRemarque').value = r.remarque || '';
        modalRepas.dataset.focus = champAFocaliser;
        bootstrap.Modal.getOrCreateInstance(modalRepas).show();
    }

    if (modalRepas) {
        modalRepas.addEventListener('shown.bs.modal', function () { document.getElementById(modalRepas.dataset.focus).focus(); });
        document.getElementById('formRepas').addEventListener('submit', async function (e) {
            e.preventDefault();
            const reponse = await modifier(urls.urlModifierRepas + '&repas=' + encodeURIComponent(repasCourant.id), {
                nb_portions: document.getElementById('repasPortions').value,
                remarque: document.getElementById('repasRemarque').value
            }, e.submitter);
            if (reponse) {
                bootstrap.Modal.getOrCreateInstance(modalRepas).hide();
            }
        });
    }

    function retirerRepas(r, jour, type) {
        confirmer('Retirer « ' + r.nom + ' » du ' + type.libelle.toLowerCase() + ' du ' + jour.libelle + ' ?', 'Retirer', function () {
            // Phase 8E : le repas s'efface en fondu pendant l'appel au serveur.
            const li = grille.querySelector('[data-repas-id="' + r.id + '"]');
            if (li) {
                li.classList.add('repas-sortant');
            }
            modifier(urls.urlRetirerRepas + '&repas=' + encodeURIComponent(r.id), {});
        });
    }

    // ------------------------------------------------------------------
    // 5. Copier ou vider un jour, copier une semaine
    // ------------------------------------------------------------------

    const modalCopieJour = document.getElementById('modalCopieJour');

    function ouvrirCopieJour(jour) {
        jourCourant = jour;
        document.getElementById('copieJourContexte').textContent = 'Depuis le ' + jour.libelle + ' (' + jour.nb_repas + ' repas)';
        modalCopieJour.querySelectorAll('input[name="cibles[]"]').forEach(function (caseACocher) {
            caseACocher.checked = false;
            caseACocher.disabled = caseACocher.value === jour.date;   // on ne copie pas un jour sur lui-même
        });
        bootstrap.Modal.getOrCreateInstance(modalCopieJour).show();
    }

    if (modalCopieJour) {
        document.getElementById('formCopieJour').addEventListener('submit', async function (e) {
            e.preventDefault();
            const cibles = Array.from(modalCopieJour.querySelectorAll('input[name="cibles[]"]:checked')).map(function (c) { return c.value; });
            if (cibles.length === 0) {
                afficherToast('Choisissez au moins une date cible.', 'avertissement');
                return;
            }
            const reponse = await modifier(urls.urlCopierJour, {
                source: jourCourant.date,
                cibles: cibles,
                mode: modalCopieJour.querySelector('input[name="mode"]:checked').value
            }, e.submitter);
            if (reponse) {
                bootstrap.Modal.getOrCreateInstance(modalCopieJour).hide();
            }
        });
    }

    function viderJour(jour) {
        const conserves = jour.nb_repas - jour.nb_repas_modifiables;
        confirmer('Vider le ' + jour.libelle + ' ? ' + jour.nb_repas_modifiables + ' repas seront retirés.'
            + (conserves > 0 ? ' Les ' + conserves + ' repas déjà suivis par le patient seront conservés.' : ''), 'Vider ce jour', function () {
            modifier(urls.urlViderJour, { date: jour.date });
        });
    }

    const modalCopieSemaine = document.getElementById('modalCopieSemaine');
    const boutonCopieSemaine = document.getElementById('ouvrirCopieSemaine');

    if (boutonCopieSemaine) {
        boutonCopieSemaine.addEventListener('click', function () {
            document.getElementById('copieSemaineContexte').textContent = 'Depuis la ' + semaine.libelle.replace('Semaine', 'semaine');
            const cible = document.getElementById('semaineCible');
            Array.from(cible.options).forEach(function (option) {
                option.disabled = parseInt(option.value, 10) === semaine.numero;
            });
            // Par défaut : la semaine suivante (ou la précédente pour la dernière semaine).
            cible.value = String(semaine.numero < semaine.nb_semaines ? semaine.numero + 1 : semaine.numero - 1);
            bootstrap.Modal.getOrCreateInstance(modalCopieSemaine).show();
        });
        document.getElementById('formCopieSemaine').addEventListener('submit', async function (e) {
            e.preventDefault();
            const reponse = await modifier(urls.urlCopierSemaine, {
                semaine_source: semaine.numero,
                semaine_cible: document.getElementById('semaineCible').value,
                mode: modalCopieSemaine.querySelector('input[name="mode"]:checked').value
            }, e.submitter);
            if (reponse) {
                bootstrap.Modal.getOrCreateInstance(modalCopieSemaine).hide();
            }
        });
    }

    // ------------------------------------------------------------------
    // Fenêtre de confirmation commune (partials/modal_confirmation.php)
    // ------------------------------------------------------------------

    const fenetreConfirmation = document.getElementById('modalConfirmation');
    const boutonConfirmer = document.getElementById('modalConfirmationValider');
    let actionConfirmee = null;

    function confirmer(message, libelleBouton, action) {
        document.getElementById('modalConfirmationMessage').textContent = message;
        boutonConfirmer.textContent = libelleBouton;
        boutonConfirmer.className = 'btn btn-danger';
        actionConfirmee = action;
        bootstrap.Modal.getOrCreateInstance(fenetreConfirmation).show();
    }

    // Fenêtre fermée sans confirmer : l'action est abandonnée.
    fenetreConfirmation.addEventListener('hidden.bs.modal', function () { actionConfirmee = null; });

    boutonConfirmer.addEventListener('click', function () {
        if (actionConfirmee) {
            const action = actionConfirmee;
            actionConfirmee = null;
            bootstrap.Modal.getOrCreateInstance(fenetreConfirmation).hide();
            action();
        }
    });

    dessiner();
});
