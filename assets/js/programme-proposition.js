/*
 * Nutrition — « Proposer au patient » avec le résumé des exclusions (phase 8D, RG27).
 *
 * Au clic, la page demande au serveur (programmes/conflits-json) les repas planifiés qui
 * contiennent un aliment exclu par le patient, puis affiche la fenêtre de proposition :
 * - aucun conflit : simple confirmation ;
 * - des conflits : tableau date / repas / plat / aliment exclu ;
 * - au moins une ALLERGIE : fenêtre rouge, et la case « J'ai vérifié ces repas » doit être
 *   cochée (le serveur le vérifie aussi : champ confirmer_conflits).
 * Sans JavaScript, le formulaire part directement et le serveur applique la même règle.
 */
'use strict';

document.addEventListener('DOMContentLoaded', function () {
    const formulaire = document.getElementById('formProposer');
    const fenetre = document.getElementById('modalProposition');
    if (!formulaire || !fenetre || typeof bootstrap === 'undefined') {
        return;
    }
    const modal = bootstrap.Modal.getOrCreateInstance(fenetre);
    const valider = document.getElementById('propositionValider');
    const caseVerifie = document.getElementById('propositionVerifie');
    const zoneVerification = document.getElementById('propositionVerification');
    const zoneConflits = document.getElementById('propositionConflits');
    const lignes = document.getElementById('propositionConflitsLignes');
    const confirmerConflits = document.getElementById('confirmerConflits');
    const NIVEAUX = { allergie: 'allergie', intolerance: 'intolérance', aversion: 'aversion' };
    let envoiConfirme = false;

    formulaire.addEventListener('submit', async function (evenement) {
        if (envoiConfirme) {
            return;
        }
        evenement.preventDefault();
        let donnees = { repas: [], allergie: false, patient: '' };
        try {
            const reponse = await fetch(formulaire.dataset.urlConflits, { headers: { 'Accept': 'application/json' } });
            if (reponse.ok) {
                donnees = await reponse.json();
            }
        } catch (e) {
            // Serveur injoignable : on propose quand même la confirmation simple ; le serveur revérifie.
        }
        preparer(donnees);
        modal.show();
    });

    function preparer(donnees) {
        document.getElementById('propositionMessage').textContent = formulaire.dataset.message;
        valider.textContent = formulaire.dataset.bouton;
        lignes.replaceChildren();
        fenetre.classList.toggle('modal-allergie', donnees.allergie);
        if (donnees.repas.length === 0) {
            zoneConflits.hidden = true;
            valider.className = 'btn btn-primary';
            valider.disabled = false;
            confirmerConflits.value = '0';
            return;
        }
        document.getElementById('propositionConflitsTitre').textContent = donnees.repas.length + ' repas '
            + (donnees.repas.length > 1 ? 'contiennent' : 'contient') + ' une exclusion de ' + donnees.patient + ' :';
        donnees.repas.forEach(function (r) {
            const tr = document.createElement('tr');
            [r.date, r.repas, r.plat].forEach(function (texte) {
                const td = document.createElement('td');
                td.textContent = texte;
                tr.appendChild(td);
            });
            const td = document.createElement('td');
            const vus = [];
            r.conflits.forEach(function (c) {
                const cle = c.aliment + c.niveau;
                if (vus.indexOf(cle) !== -1) {
                    return;
                }
                vus.push(cle);
                const ligne = document.createElement('div');
                const badge = document.createElement('span');
                badge.className = 'badge badge-conflit badge-conflit-' + c.niveau + ' me-1';
                badge.textContent = NIVEAUX[c.niveau] || c.niveau;
                ligne.appendChild(badge);
                ligne.appendChild(document.createTextNode(c.aliment + (c.exclusion !== c.aliment ? ' (' + c.exclusion + ')' : '')));
                td.appendChild(ligne);
            });
            tr.appendChild(td);
            lignes.appendChild(tr);
        });
        zoneConflits.hidden = false;
        zoneVerification.hidden = !donnees.allergie;
        caseVerifie.checked = false;
        valider.className = 'btn ' + (donnees.allergie ? 'btn-danger' : 'btn-primary');
        valider.disabled = donnees.allergie;
        confirmerConflits.value = '0';
    }

    caseVerifie.addEventListener('change', function () {
        valider.disabled = !caseVerifie.checked;
    });

    valider.addEventListener('click', function () {
        confirmerConflits.value = zoneVerification.hidden ? '0' : (caseVerifie.checked ? '1' : '0');
        envoiConfirme = true;
        valider.disabled = true;
        formulaire.requestSubmit();
    });
});
