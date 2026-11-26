<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Affectation;
use App\Models\Demande;
use App\Models\Nutritionniste;
use App\Models\NutritionnisteChef;
use App\Models\Patient;
use App\Models\PatientExclusion;
use App\Models\Programme;
use App\Models\SuiviRepas;
use App\Models\Utilisateur;

/**
 * Dossiers patients (nutritionnistes et chef).
 *
 * Contrôles d'accès, en plus du rôle vérifié par le routeur :
 * - la liste vient de Nutritionniste::getPatients(), qui ne renvoie à un
 *   nutritionniste que SES patients (le chef les voit tous) ;
 * - chaque action sur un dossier passe par trouverPatient(), qui renvoie 403
 *   si le patient est suivi par un autre nutritionniste (RG15).
 */
final class PatientController extends Controller
{
    /** Clé de session du mot de passe à afficher une seule fois. */
    private const CLE_IDENTIFIANTS = 'identifiants_patient';

    /** Filtre d'état de la liste : valeur de l'URL => valeur pour le modèle (par défaut : comptes actifs). */
    private const ETATS = ['actif' => true, 'inactif' => false, 'tous' => null];

    /** « Mes patients » (ou « Tous les patients » pour le chef). */
    public function liste(): void
    {
        $utilisateur = $this->nutritionniste();
        $estChef = $utilisateur instanceof NutritionnisteChef;
        $recherche = trim((string) ($_GET['q'] ?? ''));
        $etat = (string) ($_GET['etat'] ?? 'actif');
        if (!array_key_exists($etat, self::ETATS)) {
            $etat = 'actif';
        }
        // Filtre du chef : un nutritionniste, ou « aucun » = en attente d'affectation (inscriptions en ligne, RG22).
        // Un nutritionniste n'a pas ce filtre : getPatients() impose son propre identifiant.
        $filtre = null;
        if ($estChef && ($_GET['nutritionniste'] ?? '') === 'aucun') {
            $filtre = Patient::SANS_NUTRITIONNISTE;
        } elseif ($estChef) {
            $filtre = filter_var($_GET['nutritionniste'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        }

        $total = $utilisateur->compterPatients($recherche, self::ETATS[$etat], $filtre);
        $nbPages = max(1, (int) ceil($total / ELEMENTS_PAR_PAGE));
        $page = min($this->pageDepuisUrl(), $nbPages);

        $patients = $utilisateur->getPatients($recherche, self::ETATS[$etat], $page, $filtre);
        $this->render('patients/liste', [
            'titre' => $estChef ? 'Tous les patients' : 'Mes patients',
            'estChef' => $estChef,
            'patients' => $patients,
            // Programme actif de chaque patient de la page, en une seule requête.
            'programmesActifs' => Programme::actifsParPatient(array_map(fn (Patient $p) => $p->getId(), $patients)),
            // Date du dernier suivi saisi par chaque patient de la page, en une seule requête.
            'derniersSuivis' => SuiviRepas::derniersParPatient(array_map(fn (Patient $p) => $p->getId(), $patients)),
            // Phase 8D : patients de la page qui ont des allergies ou exclusions, en une seule requête.
            'patientsAvecExclusions' => PatientExclusion::patientsAvecExclusions(array_map(fn (Patient $p) => $p->getId(), $patients)),
            'nutritionnistes' => $estChef ? Nutritionniste::trouverActifs() : [],
            'recherche' => $recherche,
            'etat' => $etat,
            'filtreNutritionniste' => $filtre,
            'total' => $total,
            'pagination' => [
                'page' => $page,
                'nbPages' => $nbPages,
                'route' => 'patients/liste',
                'parametres' => array_filter(['q' => $recherche, 'etat' => $etat === 'actif' ? null : $etat,
                    'nutritionniste' => $filtre === Patient::SANS_NUTRITIONNISTE ? 'aucun' : $filtre]),
            ],
        ]);
    }

    /** Dossier d'un patient. */
    public function voir(): void
    {
        $patient = $this->trouverPatient();
        $utilisateur = $this->nutritionniste();
        // Programmes du patient rangés par statut (une seule requête).
        $programmeActif = null;
        $brouillons = [];
        $historique = [];
        foreach ($patient->getProgrammes() as $programme) {
            if ($programme->getStatut() === Programme::STATUT_ACTIF) {
                $programmeActif = $programme;
            } elseif (!$programme->estAccepte()) {
                // Brouillon, proposé au patient ou à revoir (phase 8C) : « En préparation ».
                $brouillons[] = $programme;
            } else {
                $historique[] = $programme;
            }
        }
        $this->render('patients/voir', [
            'titre' => $patient->getNomComplet(),
            'patient' => $patient,
            'programmeActif' => $programmeActif,
            'tauxActif' => $programmeActif?->calculerTauxAdhesion(),
            'brouillons' => $brouillons,
            'historique' => $historique,
            'tauxHistorique' => array_combine(
                array_map(fn (Programme $h) => $h->getId(), $historique),
                array_map(fn (Programme $h) => $h->calculerTauxAdhesion(), $historique)
            ),
            'referent' => $patient->getNutritionniste(),
            // Phase 8C : « Plats refusés par le patient » (ses signalements, toutes propositions confondues).
            'platsRefuses' => $patient->getPlatsRefuses(),
            'estChef' => $utilisateur instanceof NutritionnisteChef,
            'nutritionnistes' => $utilisateur instanceof NutritionnisteChef ? Nutritionniste::trouverActifs() : [],
            // Historique des nutritionnistes : visible par le chef et le nutritionniste actuel.
            // La vue n'affiche la note interne et le lien vers la demande qu'au chef (RG18).
            'affectations' => $patient->getHistoriqueAffectations(),
            // RG18 : les demandes du patient ne sont JAMAIS chargées pour un nutritionniste.
            'demandesPatient' => $utilisateur instanceof NutritionnisteChef ? $patient->getDemandes() : [],
            'changementEnAttente' => $utilisateur instanceof NutritionnisteChef
                ? Demande::trouverChangementEnAttente($patient->getId()) : null,
            // RG22 : inscription en ligne (seul le chef voit un patient sans nutritionniste).
            'inscription' => $utilisateur instanceof NutritionnisteChef ? $patient->getDemandeInscription() : null,
        ]);
    }

    public function creer(): void
    {
        $this->afficherFormulaire(null, ['referent_id' => (string) $this->nutritionniste()->getId()], [], []);
    }

    /** Crée le patient (POST) puis affiche ses identifiants une seule fois. */
    public function enregistrer(): void
    {
        $this->requirePost();
        $utilisateur = $this->nutritionniste();
        $donnees = $this->lireFormulaire();
        $donnees['mot_de_passe'] = (string) ($_POST['mot_de_passe'] ?? '');
        $donnees['referent_id'] = trim((string) ($_POST['referent_id'] ?? ''));

        $validation = $this->valider($donnees, null)
            ->obligatoire('mot_de_passe', 'Le mot de passe provisoire')->motDePasse('mot_de_passe');
        [$exclusions, $erreursExclusions] = $this->lireExclusions();
        if ($erreursExclusions !== []) {
            $validation->ajouterErreur('exclusions', implode(' ', $erreursExclusions));
        }
        $referent = null;
        if ($utilisateur instanceof NutritionnisteChef) {
            $referent = $this->trouverReferentActif($donnees['referent_id']);
            if ($referent === null) {
                $validation->ajouterErreur('referent_id', 'Choisissez un nutritionniste actif.');
            }
        }
        if (!$validation->estValide()) {
            unset($donnees['mot_de_passe']);   // jamais réaffiché
            $this->afficherFormulaire(null, $donnees, $validation->getErreurs(), $this->etiquettes($exclusions ?? []));
            return;
        }

        $patient = $utilisateur->creerPatient($this->donneesModele($donnees), $donnees['mot_de_passe'], $referent, $exclusions);
        $_SESSION[self::CLE_IDENTIFIANTS] = ['id' => $patient->getId(), 'mot_de_passe' => $donnees['mot_de_passe'], 'creation' => true];
        $this->redirect('patients/identifiants', ['id' => $patient->getId()]);
    }

    /**
     * Identifiants à remettre au patient (après création ou réinitialisation).
     * Le mot de passe est lu dans la session puis effacé : il n'est affiché qu'UNE fois.
     */
    public function identifiants(): void
    {
        $patient = $this->trouverPatient();
        $identifiants = $_SESSION[self::CLE_IDENTIFIANTS] ?? null;
        unset($_SESSION[self::CLE_IDENTIFIANTS]);
        if ($identifiants === null || $identifiants['id'] !== $patient->getId()) {
            Flash::info('Le mot de passe provisoire n\'est affiché qu\'une seule fois. Réinitialisez-le si nécessaire.');
            $this->redirect('patients/voir', ['id' => $patient->getId()]);
        }
        header('Cache-Control: no-store');   // la page ne doit pas être gardée en cache
        $this->render('patients/identifiants', [
            'titre' => 'Identifiants de ' . $patient->getNomComplet(),
            'patient' => $patient,
            'motDePasse' => $identifiants['mot_de_passe'],
            'creation' => $identifiants['creation'],
            'adresse' => 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . BASE_URL,
        ]);
    }

    public function modifier(): void
    {
        $patient = $this->trouverPatient();
        $this->afficherFormulaire($patient, [
            'nom' => $patient->getNom(),
            'prenom' => $patient->getPrenom(),
            'email' => $patient->getEmail(),
            'sexe' => $patient->getSexe(),
            'date_naissance' => (string) $patient->getDateNaissance(),
            'telephone' => (string) $patient->getTelephone(),
            'taille_cm' => $patient->getTailleCm() === null ? '' : str_replace('.', ',', (string) $patient->getTailleCm()),
            'poids_kg' => $patient->getPoidsKg() === null ? '' : str_replace('.', ',', (string) $patient->getPoidsKg()),
            'niveau_activite' => (string) $patient->getNiveauActivite(),
            'objectif' => (string) $patient->getObjectif(),
            'allergies' => (string) $patient->getAllergies(),
            'notes' => (string) $patient->getNotes(),
        ], [], $this->etiquettes($patient->getExclusions()));
    }

    /** Enregistre les modifications du dossier (POST). */
    public function mettreAJour(): void
    {
        $this->requirePost();
        $patient = $this->trouverPatient();
        $donnees = $this->lireFormulaire();
        $validation = $this->valider($donnees, $patient->getId());
        [$exclusions, $erreursExclusions] = $this->lireExclusions();
        if ($erreursExclusions !== []) {
            $validation->ajouterErreur('exclusions', implode(' ', $erreursExclusions));
        }
        if (!$validation->estValide()) {
            $this->afficherFormulaire($patient, $donnees, $validation->getErreurs(),
                $this->etiquettes($exclusions ?? $patient->getExclusions()));
            return;
        }
        $patient->modifierInformations($this->donneesModele($donnees));
        if ($exclusions !== null) {
            // Phase 8D : écrites dans la même transaction que le dossier (Patient::modifier()).
            $patient->definirExclusions($exclusions, $this->nutritionniste());
        }
        $patient->modifier();
        Flash::succes('Le dossier de ' . $patient->getNomComplet() . ' a été enregistré.');
        $this->redirect('patients/voir', ['id' => $patient->getId()]);
    }

    /** Désactive le compte (POST) : connexion impossible, dossier conservé (RG06). */
    public function desactiver(): void
    {
        $this->requirePost();
        $patient = $this->trouverPatient();
        $patient->desactiver();
        Flash::succes('Le compte de ' . $patient->getNomComplet() . ' est désactivé. Son dossier est conservé.');
        $this->redirect('patients/voir', ['id' => $patient->getId()]);
    }

    /** Réactive le compte (POST). */
    public function reactiver(): void
    {
        $this->requirePost();
        $patient = $this->trouverPatient();
        $patient->reactiver();
        Flash::succes('Le compte de ' . $patient->getNomComplet() . ' est de nouveau actif.');
        $this->redirect('patients/voir', ['id' => $patient->getId()]);
    }

    /** Génère un nouveau mot de passe provisoire (POST) et l'affiche une seule fois. */
    public function reinitialiserMotDePasse(): void
    {
        $this->requirePost();
        $patient = $this->trouverPatient();
        $motDePasse = $patient->reinitialiserMotDePasse();
        $_SESSION[self::CLE_IDENTIFIANTS] = ['id' => $patient->getId(), 'mot_de_passe' => $motDePasse, 'creation' => false];
        $this->redirect('patients/identifiants', ['id' => $patient->getId()]);
    }

    /** Réaffecte le patient à un autre nutritionniste (POST, chef uniquement : vérifié par le routeur). */
    public function reaffecter(): void
    {
        $this->requirePost();
        $patient = $this->trouverPatient();
        $chef = $this->nutritionniste();
        $nouveau = $this->trouverReferentActif(trim((string) ($_POST['nutritionniste_id'] ?? '')));
        if (!$chef instanceof NutritionnisteChef || $nouveau === null) {
            Flash::erreur('Choisissez un nutritionniste actif.');
            $this->redirect('patients/voir', ['id' => $patient->getId()]);
        }
        // Note interne facultative (visible par le chef seulement, RG18).
        $note = trim((string) ($_POST['note'] ?? ''));
        if (mb_strlen($note) > Affectation::NOTE_LONGUEUR_MAX) {
            Flash::erreur('La note interne ne doit pas dépasser ' . Affectation::NOTE_LONGUEUR_MAX . ' caractères.');
            $this->redirect('patients/voir', ['id' => $patient->getId()]);
        }
        try {
            $chef->reaffecterPatient($patient, $nouveau, $note);
            Flash::succes($patient->getNomComplet() . ' est maintenant suivi(e) par ' . $nouveau->getNomComplet() . '.');
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
        }
        $this->redirect('patients/voir', ['id' => $patient->getId()]);
    }

    /**
     * Mot de passe provisoire proposé par le bouton « Générer » du formulaire (GET, JSON).
     * Un seul générateur pour toute l'application : Utilisateur::genererMotDePasse().
     */
    public function motDePasseJson(): void
    {
        header('Cache-Control: no-store');
        $this->json(['mot_de_passe' => Utilisateur::genererMotDePasse()]);
    }

    // ------------------------------------------------------------------
    // Outils internes
    // ------------------------------------------------------------------

    /** Utilisateur connecté (nutritionniste ou chef : le routeur l'a vérifié). */
    private function nutritionniste(): Nutritionniste
    {
        $utilisateur = $this->getUtilisateur();
        if (!$utilisateur instanceof Nutritionniste) {
            $this->afficherErreur(403);
        }
        return $utilisateur;
    }

    /**
     * Charge le patient de l'URL et vérifie que l'utilisateur connecté le suit
     * (ou est le chef). Sinon : 404 s'il n'existe pas, 403 s'il appartient à un autre.
     */
    private function trouverPatient(): Patient
    {
        $patient = Utilisateur::trouverParId($this->idDepuisUrl());
        if (!$patient instanceof Patient) {
            $this->afficherErreur(404);
        }
        if (!$this->nutritionniste()->peutGererPatient($patient)) {
            $this->afficherErreur(403, 'Ce patient est suivi par un autre nutritionniste : vous n\'avez pas accès à son dossier.');
        }
        return $patient;
    }

    /** Nutritionniste actif (ou chef) correspondant à l'identifiant donné, sinon null. */
    private function trouverReferentActif(string $id): ?Nutritionniste
    {
        $referent = ctype_digit($id) ? Utilisateur::trouverParId((int) $id) : null;
        return ($referent instanceof Nutritionniste && $referent->estActif()) ? $referent : null;
    }

    /** Champs texte du formulaire (le mot de passe est lu à part). */
    private function lireFormulaire(): array
    {
        $donnees = [];
        foreach (['nom', 'prenom', 'email', 'sexe', 'date_naissance', 'telephone', 'taille_cm', 'poids_kg',
            'niveau_activite', 'objectif', 'allergies', 'notes'] as $champ) {
            $donnees[$champ] = trim((string) ($_POST[$champ] ?? ''));
        }
        return $donnees;
    }

    /** Règles de validation communes à la création et à la modification. */
    private function valider(array $donnees, ?int $id): Validator
    {
        $v = (new Validator($donnees))
            ->obligatoire('nom', 'Le nom')->longueurMax('nom', 100)
            ->obligatoire('prenom', 'Le prénom')->longueurMax('prenom', 100)
            ->obligatoire('email', 'L\'e-mail')->email('email')->longueurMax('email', 190)
            ->unique('email', 'utilisateur', 'email', 'Cette adresse e-mail est déjà utilisée par un autre compte.', $id)
            ->obligatoire('sexe', 'Le sexe')->dansListe('sexe', array_keys(Patient::SEXES))
            ->obligatoire('date_naissance', 'La date de naissance')->date('date_naissance')
            ->telephone('telephone')
            ->entre('taille_cm', 50, 250)
            ->entre('poids_kg', 2, 400)
            ->dansListe('niveau_activite', array_keys(Patient::NIVEAUX_ACTIVITE))
            ->dansListe('objectif', array_keys(Patient::OBJECTIFS))
            ->longueurMax('allergies', 2000)
            ->longueurMax('notes', 5000);

        // Date de naissance dans le passé, âge entre 1 et 120 ans.
        $naissance = Validator::lireDate($donnees['date_naissance']);
        if ($naissance !== null) {
            if ($naissance >= new \DateTimeImmutable('today')) {
                $v->ajouterErreur('date_naissance', 'La date de naissance doit être dans le passé.');
            } else {
                $age = $naissance->diff(new \DateTimeImmutable('today'))->y;
                if ($age < 1 || $age > 120) {
                    $v->ajouterErreur('date_naissance', 'L\'âge doit être compris entre 1 et 120 ans.');
                }
            }
        }
        return $v;
    }

    /** Données validées converties pour le modèle (nombres avec virgule → décimaux, champs vides → null). */
    private function donneesModele(array $donnees): array
    {
        $donnees['taille_cm'] = $donnees['taille_cm'] === '' ? null : Validator::normaliserNombre($donnees['taille_cm']);
        $donnees['poids_kg'] = $donnees['poids_kg'] === '' ? null : Validator::normaliserNombre($donnees['poids_kg']);
        return $donnees;
    }

    /**
     * Phase 8D : allergies et exclusions envoyées par la saisie par étiquettes.
     * Null si le formulaire ne contenait pas le composant (rien n'est alors modifié).
     * @return array{0: PatientExclusion[]|null, 1: string[]}
     */
    private function lireExclusions(): array
    {
        if (($_POST['exclusions_envoyees'] ?? '') !== '1') {
            return [null, []];
        }
        return PatientExclusion::depuisSaisie($_POST['exclusions'] ?? []);
    }

    /** @param PatientExclusion[] $exclusions @return array[] données des étiquettes pour la vue */
    private function etiquettes(array $exclusions): array
    {
        return array_map(fn (PatientExclusion $e) => $e->versEtiquette(), $exclusions);
    }

    private function afficherFormulaire(?Patient $patient, array $valeurs, array $erreurs, array $etiquettes): void
    {
        $utilisateur = $this->nutritionniste();
        $this->render('patients/formulaire', [
            'etiquettes' => $etiquettes,
            'titre' => $patient === null ? 'Nouveau patient' : 'Modifier le dossier de ' . $patient->getNomComplet(),
            'patient' => $patient,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'nutritionnistes' => $patient === null && $utilisateur instanceof NutritionnisteChef ? Nutritionniste::trouverActifs() : [],
        ]);
    }
}
