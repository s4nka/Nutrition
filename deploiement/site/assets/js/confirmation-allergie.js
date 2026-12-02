/*
 * Nutrition — confirmation d'une recette qui contient un allergène du patient (phase 8D, RG27).
 *
 * Quand le serveur répond 409 { confirmation_requise: true, erreur, recette, conflits[] } à un ajout,
 * la page appelle confirmerAllergie(reponse, siConfirme, siAnnule) : la fenêtre ROUGE #modalAllergie
 * (app/Views/partials/modal_allergie.php) nomme le plat, l'aliment et l'allergie. « Ajouter quand
 * même » appelle siConfirme (qui renvoie la demande avec confirmer_allergie=1) ; sinon siAnnule.
 * Utilisée par l'éditeur de programme et par la page « Rechercher un repas ».
 */
'use strict';

function confirmerAllergie(reponse, siConfirme, siAnnule) {
    const fenetre = document.getElementById('modalAllergie');
    if (!fenetre || typeof bootstrap === 'undefined') {
        return;
    }
    document.getElementById('modalAllergieMessage').textContent = reponse.erreur;
    const liste = document.getElementById('modalAllergieListe');
    liste.replaceChildren();
    const textes = [];
    (reponse.conflits || []).forEach(function (c) {
        if (textes.indexOf(c.texte) === -1) {
            textes.push(c.texte);
        }
    });
    textes.forEach(function (texte) {
        const li = document.createElement('li');
        li.textContent = texte;
        liste.appendChild(li);
    });
    const bouton = document.getElementById('modalAllergieConfirmer');
    let confirme = false;
    const modal = bootstrap.Modal.getOrCreateInstance(fenetre);

    function surClic() {
        confirme = true;
        modal.hide();
    }
    function surFermeture() {
        bouton.removeEventListener('click', surClic);
        fenetre.removeEventListener('hidden.bs.modal', surFermeture);
        if (confirme) {
            siConfirme();
        } else if (siAnnule) {
            siAnnule();
        }
    }
    bouton.addEventListener('click', surClic);
    fenetre.addEventListener('hidden.bs.modal', surFermeture);
    modal.show();
}

/**
 * Badge « Contient : … — allergie de Lina » (classe selon le niveau le plus grave).
 * Un seul badge par recette : les textes des conflits sont réunis, le premier est affiché
 * en entier et les autres en info-bulle.
 */
function badgeConflits(conflits, niveau) {
    const badge = document.createElement('span');
    badge.className = 'badge badge-conflit badge-conflit-' + niveau;
    const icone = document.createElement('i');
    icone.className = 'bi ' + (niveau === 'allergie' ? 'bi-exclamation-octagon-fill' : 'bi-exclamation-triangle-fill');
    icone.setAttribute('aria-hidden', 'true');
    badge.appendChild(icone);
    const textes = [];
    conflits.forEach(function (c) {
        if (textes.indexOf(c.texte) === -1) {
            textes.push(c.texte);
        }
    });
    badge.appendChild(document.createTextNode(' ' + textes[0] + (textes.length > 1 ? ' (+' + (textes.length - 1) + ')' : '')));
    badge.title = textes.join('\n');
    return badge;
}
