<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Models\Demande;
use App\Models\Nutritionniste;
use App\Models\NutritionnisteChef;
use App\Models\Patient;
use App\Models\Utilisateur;

/**
 * Demandes des patients au nutritionniste chef (phase 8A).
 *
 * Contrôle d'accès (RG18 : une demande est confidentielle) :
 * - les routes « patient/… » sont réservées au rôle patient (routeur), et le patient
 *   ne reçoit que SES demandes (Patient::getDemandes()) ;
 * - les routes « demandes/… » sont réservées au chef (routeur) ;
 * - un nutritionniste n'a accès à aucune de ces routes, même pour ses patients.
 * Toute action qui modifie des données passe par POST avec un jeton CSRF.
 */
final class DemandeController extends Controller
{
    // ------------------------------------------------------------------
    // Espace patient
    // ------------------------------------------------------------------

    /** « Mes demandes » : les demandes du patient connecté, avec le statut et la réponse du chef. */
    public function mesDemandes(): void
    {
        $patient = $this->patient();
        $this->render('patient/demandes', [
            'titre' => 'Mes demandes',
            'demandes' => $patient->getDemandes(),
            'changementEnAttente' => Demande::trouverChangementEnAttente($patient->getId()) !== null,
            // RG22 : sans nutritionniste, le patient consulte ses demandes mais n'en écrit pas.
            'peutEcrire' => !$patient->estEnAttenteAffectation(),
        ]);
    }

    /** Formulaire « Nouvelle demande » (le type peut être présélectionné par ?type=…). */
    public function nouvelle(): void
    {
        $patient = $this->patientQuiPeutEcrire();
        $type = (string) ($_GET['type'] ?? '');
        $this->afficherFormulaire($patient, [
            'type' => in_array($type, Demande::TYPES_PATIENT, true) ? $type : '',
            'motif' => '',
            'nutritionniste_souhaite_id' => '',
        ], []);
    }

    /** Enregistre la demande du patient (POST), ou réaffiche le formulaire avec les erreurs. */
    public function envoyer(): void
    {
        $this->requirePost();
        $patient = $this->patientQuiPeutEcrire();
        $valeurs = [
            'type' => trim((string) ($_POST['type'] ?? '')),
            'motif' => trim((string) ($_POST['motif'] ?? '')),
            'nutritionniste_souhaite_id' => trim((string) ($_POST['nutritionniste_souhaite_id'] ?? '')),
        ];
        // « Sans préférence » = champ vide. Un identifiant non numérique est traité comme un choix invalide.
        $souhaiteId = null;
        $erreurs = [];
        if ($valeurs['nutritionniste_souhaite_id'] !== '') {
            if (ctype_digit($valeurs['nutritionniste_souhaite_id'])) {
                $souhaiteId = (int) $valeurs['nutritionniste_souhaite_id'];
            } elseif ($valeurs['type'] === Demande::TYPE_CHANGEMENT) {
                $erreurs['nutritionniste_souhaite_id'] = 'Choisissez un nutritionniste de la liste.';
            }
        }
        $erreurs += Demande::valider($patient, $valeurs['type'], $valeurs['motif'], $souhaiteId);
        if ($erreurs !== []) {
            http_response_code(422);
            $this->afficherFormulaire($patient, $valeurs, $erreurs);
            return;
        }
        try {
            Demande::creer($patient, $valeurs['type'], $valeurs['motif'], $souhaiteId);
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
            $this->redirect('patient/demandes');
        }
        Flash::succes('Votre demande a bien été envoyée au nutritionniste responsable. Sa réponse apparaîtra sur cette page.');
        $this->redirect('patient/demandes');
    }

    // ------------------------------------------------------------------
    // Nutritionniste chef
    // ------------------------------------------------------------------

    /** Liste des demandes (filtres : statut, type ; en attente d'abord, la plus ancienne en premier). */
    public function liste(): void
    {
        $statut = (string) ($_GET['statut'] ?? '');
        $statut = array_key_exists($statut, Demande::STATUTS) ? $statut : '';
        $type = (string) ($_GET['type'] ?? '');
        $type = array_key_exists($type, Demande::TYPES) ? $type : '';

        $total = Demande::compterRecherche($statut ?: null, $type ?: null);
        $nbPages = max(1, (int) ceil($total / ELEMENTS_PAR_PAGE));
        $page = min($this->pageDepuisUrl(), $nbPages);

        $this->render('demandes/liste', [
            'titre' => 'Demandes des patients',
            'demandes' => Demande::rechercher($statut ?: null, $type ?: null, $page),
            'statut' => $statut,
            'type' => $type,
            'total' => $total,
            'pagination' => [
                'page' => $page,
                'nbPages' => $nbPages,
                'route' => 'demandes/liste',
                'parametres' => array_filter(['statut' => $statut, 'type' => $type]),
            ],
        ]);
    }

    /** Page d'une demande : patient, nutritionniste actuel, motif, demandes précédentes, historique, actions. */
    public function voir(): void
    {
        $demande = $this->trouverDemande();
        $patient = Utilisateur::trouverParId($demande->getPatientId());
        if (!$patient instanceof Patient) {
            $this->afficherErreur(404);
        }
        $referent = $patient->getNutritionniste();
        // Nutritionnistes proposés pour la réaffectation : actifs, sauf celui qui suit déjà le patient.
        $choix = array_values(array_filter(
            Nutritionniste::trouverActifs(),
            fn (Nutritionniste $n) => $n->getId() !== $patient->getNutritionnisteId()
        ));
        // Présélection : le souhait du patient, s'il est toujours possible.
        $preselection = null;
        foreach ($choix as $n) {
            if ($n->getId() === $demande->getNutritionnisteSouhaiteId()) {
                $preselection = $n->getId();
            }
        }
        $this->render('demandes/voir', [
            'titre' => 'Demande de ' . $patient->getNomComplet(),
            'demande' => $demande,
            'patient' => $patient,
            'referent' => $referent,
            'autresDemandes' => array_values(array_filter(
                $patient->getDemandes(),
                fn (Demande $d) => $d->getId() !== $demande->getId()
            )),
            'affectations' => $patient->getHistoriqueAffectations(),
            'choixNutritionnistes' => $choix,
            'preselection' => $preselection,
            'souhaitIndisponible' => $demande->getNutritionnisteSouhaiteId() !== null && $preselection === null,
        ]);
    }

    /** Accepte la demande (POST). Changement de nutritionniste : réaffectation dans la même transaction (RG20). */
    public function accepter(): void
    {
        $this->requirePost();
        $demande = $this->trouverDemande();
        $chef = $this->chef();
        $reponse = trim((string) ($_POST['reponse'] ?? ''));
        $nouveau = null;
        // Changement de nutritionniste ou inscription en ligne : le chef choisit le nutritionniste (RG20, RG22).
        if ($demande->attribueUnNutritionniste()) {
            $id = trim((string) ($_POST['nutritionniste_id'] ?? ''));
            $nouveau = ctype_digit($id) ? Utilisateur::trouverParId((int) $id) : null;
            if (!$nouveau instanceof Nutritionniste) {
                Flash::erreur($demande->estInscription() ? 'Choisissez le nutritionniste qui suivra ce patient.' : 'Choisissez le nouveau nutritionniste du patient.');
                $this->redirect('demandes/voir', ['id' => $demande->getId()]);
            }
        }
        try {
            $chef->accepterDemande($demande, $nouveau, $reponse);
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
            $this->redirect('demandes/voir', ['id' => $demande->getId()]);
        }
        if ($nouveau !== null && $demande->estInscription()) {
            Flash::succes('Inscription validée : ' . $demande->getPatientNom() . ' est maintenant suivi(e) par ' . $nouveau->getNomComplet() . '.');
        } elseif ($nouveau !== null) {
            Flash::succes('Demande acceptée : ' . $demande->getPatientNom() . ' est maintenant suivi(e) par ' . $nouveau->getNomComplet() . '.');
        } else {
            Flash::succes('Demande de ' . $demande->getPatientNom() . ' : « ' . $demande->getLibelleStatut() . ' ».');
        }
        $this->redirect('demandes/voir', ['id' => $demande->getId()]);
    }

    /** Refuse la demande (POST) : une réponse au patient est obligatoire (RG20). */
    public function refuser(): void
    {
        $this->requirePost();
        $demande = $this->trouverDemande();
        try {
            $this->chef()->refuserDemande($demande, trim((string) ($_POST['reponse'] ?? '')));
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
            $this->redirect('demandes/voir', ['id' => $demande->getId()]);
        }
        Flash::succes($demande->estInscription()
            ? 'Inscription de ' . $demande->getPatientNom() . ' refusée. La personne verra votre réponse sur sa page d\'attente ; son compte est conservé.'
            : 'Demande de ' . $demande->getPatientNom() . ' refusée. Le patient verra votre réponse dans « Mes demandes ».');
        $this->redirect('demandes/voir', ['id' => $demande->getId()]);
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    private function afficherFormulaire(Patient $patient, array $valeurs, array $erreurs): void
    {
        $this->render('patient/nouvelle_demande', [
            'titre' => 'Nouvelle demande',
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'referent' => $patient->getNutritionniste(),
            // Nutritionnistes que le patient peut souhaiter : actifs, sauf le sien (RG19).
            'nutritionnistes' => array_values(array_filter(
                Nutritionniste::trouverActifs(),
                fn (Nutritionniste $n) => $n->getId() !== $patient->getNutritionnisteId()
            )),
            'changementEnAttente' => Demande::trouverChangementEnAttente($patient->getId()) !== null,
            'scripts' => ['js/demande-form.js'],
        ]);
    }

    /** Patient connecté (le routeur a déjà vérifié le rôle). */
    private function patient(): Patient
    {
        $utilisateur = $this->getUtilisateur();
        if (!$utilisateur instanceof Patient) {
            $this->afficherErreur(403);
        }
        return $utilisateur;
    }

    /**
     * Patient connecté qui peut écrire une demande. RG22 : tant qu'aucun nutritionniste ne lui
     * est attribué (inscription en ligne en attente ou refusée), il est renvoyé vers sa page d'attente.
     */
    private function patientQuiPeutEcrire(): Patient
    {
        $patient = $this->patient();
        if ($patient->estEnAttenteAffectation()) {
            Flash::info('Vous pourrez écrire une demande quand un nutritionniste vous aura été attribué.');
            $this->redirect('patient/bienvenue');
        }
        return $patient;
    }

    /** Chef connecté (le routeur a déjà vérifié le rôle). */
    private function chef(): NutritionnisteChef
    {
        $utilisateur = $this->getUtilisateur();
        if (!$utilisateur instanceof NutritionnisteChef) {
            $this->afficherErreur(403);
        }
        return $utilisateur;
    }

    /** Demande de l'URL (chef seulement : les routes qui l'appellent lui sont réservées) ; sinon 404. */
    private function trouverDemande(): Demande
    {
        $this->chef();
        $demande = Demande::trouverParId($this->idDepuisUrl());
        if ($demande === null) {
            $this->afficherErreur(404);
        }
        return $demande;
    }
}
