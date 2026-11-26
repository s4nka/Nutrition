<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Format;
use App\Core\Validator;
use App\Models\CategorieRecette;
use App\Models\ConflitExclusion;
use App\Models\Nutriment;
use App\Models\Nutritionniste;
use App\Models\NutritionnisteChef;
use App\Models\Patient;
use App\Models\PatientExclusion;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\RepasProgramme;
use App\Models\Utilisateur;

/**
 * Programmes alimentaires (nutritionnistes et chef) : liste, création,
 * informations, éditeur de grille (pages + points d'accès JSON), proposition au patient.
 *
 * Phase 8C : le nutritionniste PROPOSE le programme (proposer) ou retire sa proposition
 * (retirerProposition). Il ne peut jamais le rendre actif : seul le patient l'accepte
 * (PropositionController, côté patient).
 *
 * Contrôle d'accès (RG15), en plus du rôle vérifié par le routeur : CHAQUE action
 * passe par trouverProgramme() ou trouverRepas(), qui appellent
 * peutGererPatient($programme->getPatient()). C'est donc le nutritionniste ACTUEL
 * du patient qui a accès, jamais l'auteur du programme (programme.nutritionniste_id).
 *
 * Aucun calcul ni SQL ici : tout passe par Programme, RepasProgramme et ApportsNutritionnels.
 * Ce contrôleur ne fait que mettre en forme (textes en français) ce qui part vers la page.
 */
final class ProgrammeController extends Controller
{
    /** Nutriments comparés aux objectifs, dans l'ordre d'affichage. */
    private const CODES_TOTAUX = ['energie', 'proteines', 'glucides', 'lipides'];

    // ------------------------------------------------------------------
    // Liste
    // ------------------------------------------------------------------

    /** Programmes des patients suivis (tous pour le chef), avec filtres statut, patient et recherche. */
    public function liste(): void
    {
        $utilisateur = $this->nutritionniste();
        $recherche = trim((string) ($_GET['q'] ?? ''));
        $statut = (string) ($_GET['statut'] ?? '');
        if (!isset(Programme::STATUTS[$statut])) {
            $statut = '';
        }
        // Filtre « patient » (lien depuis un dossier) : ignoré si le patient n'est pas accessible.
        $patient = null;
        $patientId = filter_var($_GET['patient'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        if ($patientId !== null) {
            $trouve = Utilisateur::trouverParId($patientId);
            $patient = ($trouve instanceof Patient && $utilisateur->peutGererPatient($trouve)) ? $trouve : null;
            $patientId = $patient?->getId();
        }

        $total = $utilisateur->compterProgrammes($recherche, $statut ?: null, $patientId);
        $nbPages = max(1, (int) ceil($total / ELEMENTS_PAR_PAGE));
        $page = min($this->pageDepuisUrl(), $nbPages);

        $this->render('programmes/liste', [
            'titre' => 'Programmes',
            'estChef' => $utilisateur instanceof NutritionnisteChef,
            'programmes' => $utilisateur->getProgrammes($recherche, $statut ?: null, $patientId, $page),
            'recherche' => $recherche,
            'statut' => $statut,
            'patientFiltre' => $patient,
            'total' => $total,
            'pagination' => [
                'page' => $page,
                'nbPages' => $nbPages,
                'route' => 'programmes/liste',
                'parametres' => array_filter(['q' => $recherche, 'statut' => $statut, 'patient' => $patientId]),
            ],
        ]);
    }

    // ------------------------------------------------------------------
    // Création et modification des informations
    // ------------------------------------------------------------------

    /** Formulaire « Nouveau programme » (depuis le dossier du patient : ?patient=…). */
    public function creer(): void
    {
        $patient = $this->trouverPatientDeLUrl();
        // RG22 : pas de programme pour une personne inscrite en ligne sans nutritionniste (seul le chef la voit).
        if ($patient->estEnAttenteAffectation()) {
            Flash::erreur('Ce patient n\'a pas encore de nutritionniste : attribuez-lui d\'abord un nutritionniste, puis créez son programme.');
            $this->redirect('patients/voir', ['id' => $patient->getId()]);
        }
        $aujourdhui = new \DateTimeImmutable('today');
        $this->afficherFormulaire($patient, null, [
            'titre' => '',
            'date_debut' => $aujourdhui->format('Y-m-d'),
            'date_fin' => $aujourdhui->modify('+27 days')->format('Y-m-d'),   // 4 semaines par défaut
            'objectif_energie' => '', 'objectif_proteines' => '', 'objectif_glucides' => '', 'objectif_lipides' => '',
            'remarques' => '',
        ], []);
    }

    /** Crée le programme (POST), en brouillon, puis ouvre l'éditeur. */
    public function enregistrer(): void
    {
        $this->requirePost();
        $patient = $this->trouverPatientDeLUrl();
        $donnees = $this->lireFormulaire();
        $erreurs = $this->valider($donnees);
        if ($erreurs === []) {
            try {
                $programme = $this->nutritionniste()->creerProgramme($patient, $this->donneesModele($donnees));
                Flash::succes('Le programme « ' . $programme->getTitre() . ' » est créé en brouillon. Remplissez la grille, puis proposez-le au patient : il deviendra actif quand le patient l\'aura accepté.');
                $this->redirect('programmes/voir', ['id' => $programme->getId()]);
            } catch (\DomainException $e) {
                $erreurs['general'] = $e->getMessage();
            }
        }
        $this->afficherFormulaire($patient, null, $donnees, $erreurs);
    }

    public function modifier(): void
    {
        $programme = $this->trouverProgramme();
        if (!$programme->estModifiable()) {
            Flash::info($programme->getStatut() === Programme::STATUT_PROPOSE
                ? 'Ce programme est proposé au patient : retirez d\'abord la proposition pour le modifier.'
                : 'Ce programme est terminé : il est conservé tel quel dans l\'historique.');
            $this->redirect('programmes/voir', ['id' => $programme->getId()]);
        }
        $valeurs = [
            'titre' => $programme->getTitre(),
            'date_debut' => $programme->getDateDebut(),
            'date_fin' => $programme->getDateFin(),
            'remarques' => (string) $programme->getRemarques(),
        ];
        foreach (Programme::OBJECTIFS as $code => $colonne) {
            $valeur = $programme->getObjectif($code);
            $valeurs[$colonne] = $valeur === null ? '' : str_replace('.', ',', (string) $valeur);
        }
        $this->afficherFormulaire($programme->getPatient(), $programme, $valeurs, []);
    }

    /** Enregistre les informations (POST). RG08 : refus si des repas sortiraient des nouvelles dates. */
    public function mettreAJour(): void
    {
        $this->requirePost();
        $programme = $this->trouverProgramme();
        $donnees = $this->lireFormulaire();
        $erreurs = $this->valider($donnees);
        if ($erreurs === []) {
            try {
                $programme->modifier($this->donneesModele($donnees));
                Flash::succes('Les informations du programme ont été enregistrées.');
                $this->redirect('programmes/voir', ['id' => $programme->getId()]);
            } catch (\DomainException $e) {
                $erreurs['general'] = $e->getMessage();
            }
        }
        $this->afficherFormulaire($programme->getPatient(), $programme, $donnees, $erreurs);
    }

    // ------------------------------------------------------------------
    // Éditeur (page) et cycle de vie
    // ------------------------------------------------------------------

    /**
     * Éditeur de programme : en-tête, navigation par semaine et grille.
     * La grille est dessinée par assets/js/programme-editeur.js à partir des données
     * JSON de la semaine (les mêmes que celles de semaine-json) : un seul affichage.
     * Un programme terminé s'affiche en lecture seule.
     */
    public function voir(): void
    {
        $programme = $this->trouverProgramme();
        $numero = $this->numeroSemaineDemande($programme);
        $patient = $programme->getPatient();
        $retours = $programme->getRetours();
        $this->render('programmes/voir', [
            'titre' => $programme->getTitre(),
            'programme' => $programme,
            'patient' => $patient,
            'semaines' => $programme->getSemaines(),
            'numero' => $numero,
            'donneesSemaine' => $this->donneesSemaine($programme, $numero),
            // Phase 8C : réponses du patient (historique des tours) et dernière réponse (panneau « Retours du patient »).
            'retours' => $retours,
            'dernierRetour' => $retours === [] ? null : $retours[array_key_last($retours)],
            'raisonNonProposable' => in_array($programme->getStatut(), [Programme::STATUT_BROUILLON, Programme::STATUT_A_REVOIR], true)
                ? $programme->raisonNonProposable() : null,
            'categories' => CategorieRecette::trouverToutes(),
            'choixPortions' => RepasProgramme::choixPortions(),
            'estChef' => $this->nutritionniste() instanceof NutritionnisteChef,
            'scripts' => ['js/confirmation-allergie.js', 'js/programme-editeur.js', 'js/programme-proposition.js'],
        ]);
    }

    /**
     * Onglet « Suivi » d'un programme (RG13) : taux d'adhésion global et par semaine
     * (graphiques Chart.js), calendrier jours × repas coloré par statut, commentaires
     * du patient et repas non réalisés. Même contrôle d'accès que l'éditeur (RG15).
     */
    public function suivi(): void
    {
        $programme = $this->trouverProgramme();
        $aujourdhui = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $stats = $programme->getStatistiquesSuivi();

        // Taux par semaine : seulement pour les semaines commencées (les autres n'ont pas de barre).
        $semaines = [];
        foreach ($programme->getSemaines() as $numero => $semaine) {
            $statsSemaine = $semaine['debut'] <= $aujourdhui ? $programme->getStatistiquesSuivi($numero) : null;
            $semaines[] = [
                'libelle' => 'Semaine ' . $numero,
                'periode' => $semaine['libelle'],
                'taux' => ($statsSemaine === null || $statsSemaine['prevus'] === 0) ? null : round($statsSemaine['taux'] * 100, 1),
                'prevus' => $statsSemaine['prevus'] ?? 0,
            ];
        }

        // Calendrier : tous les repas du programme (une requête), rangés par date puis par type.
        $calendrier = [];
        foreach (RepasProgramme::trouverParProgramme($programme->getId(), $programme->getDateDebut(), $programme->getDateFin()) as $repas) {
            $suivi = $repas->getSuivi();
            if ($suivi !== null) {
                [$classe, $libelle] = [$suivi->getStatut(), $suivi->getLibelleStatut()];
            } elseif ($repas->getDateRepas() < ($programme->getDebutSuivi() ?? '9999-12-31')) {
                // RG24 : avant l'acceptation (ou programme jamais accepté) : non suivi, non compté.
                [$classe, $libelle] = ['avant', 'Avant l\'acceptation : non suivi'];
            } elseif ($repas->getDateRepas() > $aujourdhui) {
                [$classe, $libelle] = ['futur', 'À venir'];
            } else {
                [$classe, $libelle] = ['sans', 'Pas de suivi (compté non réalisé)'];
            }
            $calendrier[$repas->getDateRepas()][$repas->getTypeRepas()][] = [
                'nom' => $repas->getRecette()->getNom(),
                'classe' => $classe,
                'libelle' => $libelle,
                'commentaire' => $suivi?->getCommentaire(),
            ];
        }
        $jours = [];
        for ($d = new \DateTimeImmutable($programme->getDateDebut()); $d->format('Y-m-d') <= $programme->getDateFin(); $d = $d->modify('+1 day')) {
            $jours[] = $d->format('Y-m-d');
        }

        $this->render('programmes/suivi', [
            'titre' => 'Suivi — ' . $programme->getTitre(),
            'programme' => $programme,
            'patient' => $programme->getPatient(),
            'stats' => $stats,
            'semaines' => $semaines,
            'jours' => $jours,
            'calendrier' => $calendrier,
            'aujourdhui' => $aujourdhui,
            'commentaires' => $programme->getCommentaires(),
            'nonRealises' => $programme->getRepasNonRealises(),
            'estChef' => $this->nutritionniste() instanceof NutritionnisteChef,
            // Données des deux graphiques (lues par assets/js/programme-suivi.js).
            'graphiques' => [
                'repartition' => [$stats['realises'], $stats['partiels'], $stats['non_realises'], $stats['sans_suivi']],
                'semaines' => array_map(fn ($s) => $s['libelle'], $semaines),
                'taux' => array_map(fn ($s) => $s['taux'], $semaines),
            ],
            'scripts' => ['vendor/chartjs/chart.umd.min.js', 'js/graphiques.js', 'js/programme-suivi.js'],
        ]);
    }

    /**
     * Propose le programme au patient (POST) : brouillon ou à revoir → proposé (nouveau tour).
     * Le programme ne devient PAS actif : il le deviendra si le patient l'accepte.
     */
    public function proposer(): void
    {
        $this->requirePost();
        $programme = $this->trouverProgramme();
        $nouveauTour = $programme->getStatut() === Programme::STATUT_A_REVOIR;
        // Phase 8D, RG27 : si des repas contiennent un aliment auquel le patient est allergique,
        // la proposition exige la case « J'ai vérifié ces repas » (contrôlée ici, côté serveur).
        $enConflit = $programme->getRepasEnConflit();
        $allergie = array_filter($enConflit, fn (array $r) => ConflitExclusion::contientAllergie($r['conflits'])) !== [];
        if ($allergie && ($_POST['confirmer_conflits'] ?? '') !== '1') {
            Flash::erreur('Des repas contiennent un aliment auquel le patient est allergique : vérifiez-les, puis cochez '
                . '« J\'ai vérifié ces repas » dans la fenêtre de proposition.');
            $this->redirect('programmes/voir', ['id' => $programme->getId()]);
        }
        try {
            $programme->proposer();
            Flash::succes('Le programme « ' . $programme->getTitre() . ' » est ' . ($nouveauTour ? 'de nouveau ' : '') . 'proposé à '
                . $programme->getPatientNom() . '. Il deviendra actif quand le patient l\'aura accepté ; en attendant, il est en lecture seule.');
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
        }
        $this->redirect('programmes/voir', ['id' => $programme->getId()]);
    }

    /** Retire la proposition (POST) : proposé → brouillon. Le patient ne la voit plus. */
    public function retirerProposition(): void
    {
        $this->requirePost();
        $programme = $this->trouverProgramme();
        try {
            $programme->retirerProposition();
            Flash::succes('La proposition est retirée : « ' . $programme->getTitre() . ' » est redevenu un brouillon, que vous pouvez modifier. Le patient ne le voit plus.');
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
        }
        $this->redirect('programmes/voir', ['id' => $programme->getId()]);
    }

    /** Termine un programme actif avant sa date de fin (POST). */
    public function terminer(): void
    {
        $this->requirePost();
        $programme = $this->trouverProgramme();
        try {
            $programme->terminer();
            Flash::succes('Le programme « ' . $programme->getTitre() . ' » est terminé. Il reste consultable dans l\'historique.');
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
        }
        $this->redirect('programmes/voir', ['id' => $programme->getId()]);
    }

    /** Supprime un programme jamais accepté (POST, RG11). */
    public function supprimer(): void
    {
        $this->requirePost();
        $programme = $this->trouverProgramme();
        try {
            $programme->supprimer();
            Flash::succes('Le programme « ' . $programme->getTitre() . ' » a été supprimé.');
            $this->redirect('patients/voir', ['id' => $programme->getPatientId()]);
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
            $this->redirect('programmes/voir', ['id' => $programme->getId()]);
        }
    }

    // ------------------------------------------------------------------
    // Points d'accès JSON de l'éditeur (fetch, jeton CSRF dans l'en-tête X-CSRF-Token)
    // ------------------------------------------------------------------

    /** Données d'une semaine (GET) : navigation sans recharger la page. */
    public function semaineJson(): void
    {
        $programme = $this->trouverProgramme(true);
        $this->json(['semaine' => $this->donneesSemaine($programme, $this->numeroSemaineDemande($programme))]);
    }

    /**
     * Recettes proposées dans la fenêtre « Ajouter une recette » (GET) : nom, catégorie et
     * critères PAR PORTION du §3.4. Même méthode que la page « Rechercher un repas »
     * (Recette::rechercherParCriteres()) : une seule requête agrégée.
     */
    public function recettesJson(): void
    {
        $programme = $this->trouverProgramme(true);
        // Phase 8C : recettes que ce patient a déjà signalées (badge « Déjà refusé par le patient : … »).
        $refusees = $programme->getPatient()->getRecettesRefusees();
        $lecture = Recette::normaliserCriteres($_GET);
        if ($lecture['erreurs'] !== []) {
            $this->erreurJson('Les critères doivent être des nombres positifs (ex. : 12,5), et l\'énergie minimale ne doit pas dépasser l\'énergie maximale.');
        }
        // Phase 8D : « Exclure les recettes contenant les exclusions de ce patient » (case cochée par défaut).
        // Le patient est celui du programme, dont l'accès vient d'être vérifié (RG15, RG28).
        if (($_GET['exclure'] ?? '0') === '1') {
            $lecture['criteres']['exclure_patient_id'] = $programme->getPatientId();
        }
        $limite = 30;
        // Une recette de plus que la limite : elle indique seulement qu'il en reste d'autres.
        $recettes = Recette::rechercherParCriteres($lecture['criteres'], 'nom', 1, $limite + 1);
        // Phase 8D (RG27) : aliments exclus contenus dans ces recettes, en une requête.
        $conflits = PatientExclusion::conflitsDuPatient($programme->getPatientId(), array_column(array_slice($recettes, 0, $limite), 'id'));

        $unites = $this->unites();
        $resultats = [];
        foreach (array_slice($recettes, 0, $limite) as $recette) {
            $valeurs = [];
            foreach (self::CODES_TOTAUX as $code) {
                $valeurs[$code] = Format::valeur($recette['valeurs'][$code], $unites[$code]);
            }
            $resultats[] = [
                'id' => $recette['id'],
                'nom' => $recette['nom'],
                'categorie' => $recette['categorie'],
                'valeurs' => $valeurs,
                'incomplet' => in_array('energie', $recette['incomplets'], true),
                'refus' => $refusees[$recette['id']] ?? null,
                'conflits' => ConflitExclusion::listeVersTableau($conflits[$recette['id']] ?? []),
                'conflit_niveau' => ConflitExclusion::niveauLePlusGrave($conflits[$recette['id']] ?? []),
            ];
        }
        $this->json(['recettes' => $resultats, 'plus' => count($recettes) > $limite]);
    }

    /** Ajoute une recette dans une case (POST). RG16 : si elle y est déjà, ses portions augmentent. */
    public function ajouterRepasJson(): void
    {
        $this->requirePost();
        $programme = $this->trouverProgramme(true);
        $recette = Recette::trouverParId((int) ($_POST['recette_id'] ?? 0));
        $portions = $this->nombreFacultatif($_POST['nb_portions'] ?? '');
        if ($recette === null) {
            $this->erreurJson('Cette recette n\'existe plus.');
        }
        if ($portions === null) {
            $this->erreurJson(RepasProgramme::messagePortions());
        }
        $date = (string) ($_POST['date'] ?? '');
        $type = (string) ($_POST['type'] ?? '');
        // Phase 8D, RG27 : une recette qui contient un aliment auquel le patient est ALLERGIQUE
        // n'est ajoutée qu'après une confirmation explicite (fenêtre rouge). Le contrôle est fait
        // ici, par le serveur : un appel direct sans confirmer_allergie=1 reçoit 409.
        $conflits = PatientExclusion::conflitsDuPatient($programme->getPatientId(), [$recette->getId()])[$recette->getId()] ?? [];
        if (ConflitExclusion::contientAllergie($conflits) && ($_POST['confirmer_allergie'] ?? '') !== '1') {
            $this->json([
                'confirmation_requise' => true,
                'erreur' => '« ' . $recette->getNom() . ' » contient un aliment auquel ' . $programme->getPatient()->getPrenom()
                    . ' est allergique : confirmez l\'ajout.',
                'recette' => $recette->getNom(),
                'conflits' => ConflitExclusion::listeVersTableau($conflits),
            ], 409);
        }
        try {
            $resultat = $programme->ajouterRepas($date, $type, $recette, $portions);
        } catch (\DomainException $e) {
            $this->erreurJson($e->getMessage());
        }
        $repas = $resultat['repas'];
        if ($resultat['fusion']) {
            // RG16 : message demandé par le cahier des charges.
            $message = 'Portions mises à jour : ' . Format::portions($repas->getNbPortions())
                . ($resultat['plafonne'] ? ' (maximum de ' . Format::nombre(RepasProgramme::PORTIONS_MAX, 0) . ' portions atteint)' : '');
        } else {
            $message = '« ' . $recette->getNom() . ' » ajouté(e) : ' . mb_strtolower(RepasProgramme::TYPES[$type]) . ' du '
                . Format::dateLongue($date) . ', ' . Format::portions($portions) . '.';
        }
        if ($conflits !== []) {
            // RG27 : jamais en silence (intolérance, aversion, ou allergie confirmée).
            $message .= ' Attention : ' . implode(' ; ', array_unique(array_map(fn (ConflitExclusion $c) => $c->getTexte(), $conflits))) . '.';
        }
        $this->repondreAvecSemaine($programme, $message, $resultat['plafonne'] || $conflits !== [] ? 'avertissement' : 'succes');
    }

    /** Modifie les portions et la remarque d'un repas planifié (POST). RG17 : refusé (422) si le repas est déjà suivi. */
    public function modifierRepasJson(): void
    {
        $this->requirePost();
        [$repas, $programme] = $this->trouverRepas();
        $portions = $this->nombreFacultatif($_POST['nb_portions'] ?? '');
        try {
            $programme->verifierModifiable();
            $repas->verifierNonVerrouille();   // RG17
            if ($portions === null) {
                throw new \DomainException(RepasProgramme::messagePortions());
            }
            $repas->modifierPortions($portions);
            $repas->modifierRemarque((string) ($_POST['remarque'] ?? ''));
        } catch (\DomainException $e) {
            $this->erreurJson($e->getMessage());
        }
        $this->repondreAvecSemaine($programme, '« ' . $repas->getRecette()->getNom() . ' » : ' . Format::portions($portions) . '.');
    }

    /** Retire un repas de la grille (POST). RG17 : refusé (422) si le repas est déjà suivi. */
    public function retirerRepasJson(): void
    {
        $this->requirePost();
        [$repas, $programme] = $this->trouverRepas();
        try {
            $programme->verifierModifiable();
            $repas->retirer();
        } catch (\DomainException $e) {
            $this->erreurJson($e->getMessage());
        }
        $this->repondreAvecSemaine($programme, '« ' . $repas->getRecette()->getNom() . ' » a été retiré(e) du ' . mb_strtolower($repas->getLibelleType())
            . ' du ' . Format::dateLongue($repas->getDateRepas()) . '.');
    }

    /** Copie un jour vers une ou plusieurs dates (POST : source, cibles[], mode). */
    public function copierJourJson(): void
    {
        $this->requirePost();
        $programme = $this->trouverProgramme(true);
        $cibles = array_values(array_filter((array) ($_POST['cibles'] ?? []), 'is_string'));
        if ($cibles === []) {
            $this->erreurJson('Choisissez au moins une date cible.');
        }
        try {
            $bilan = $programme->copierJour((string) ($_POST['source'] ?? ''), $cibles, (string) ($_POST['mode'] ?? ''));
        } catch (\DomainException $e) {
            $this->erreurJson($e->getMessage());
        }
        $bilan['conflits'] = count($programme->getRepasEnConflit($cibles));
        $this->repondreAvecSemaine($programme, $this->messageBilan($bilan), $this->typeMessageBilan($bilan));
    }

    /** Copie une semaine vers une autre (POST : semaine_source, semaine_cible, mode). */
    public function copierSemaineJson(): void
    {
        $this->requirePost();
        $programme = $this->trouverProgramme(true);
        try {
            $bilan = $programme->copierSemaine((int) ($_POST['semaine_source'] ?? 0), (int) ($_POST['semaine_cible'] ?? 0), (string) ($_POST['mode'] ?? ''));
        } catch (\DomainException $e) {
            $this->erreurJson($e->getMessage());
        }
        $bilan['conflits'] = count($programme->getRepasEnConflit($programme->getJoursSemaine((int) $_POST['semaine_cible'])));
        $this->repondreAvecSemaine($programme, $this->messageBilan($bilan), $this->typeMessageBilan($bilan));
    }

    /** Vide un jour (POST : date). RG17 : les repas déjà suivis sont conservés et annoncés. */
    public function viderJourJson(): void
    {
        $this->requirePost();
        $programme = $this->trouverProgramme(true);
        $date = (string) ($_POST['date'] ?? '');
        try {
            $bilan = $programme->viderJour($date);
        } catch (\DomainException $e) {
            $this->erreurJson($e->getMessage());
        }
        $nb = $bilan['retires'];
        $message = Format::dateAvecJour($date) . ' : ' . $nb . ' repas retiré' . ($nb > 1 ? 's' : '');
        if ($bilan['verrouilles'] > 0) {
            $message .= ', ' . $this->texteVerrouilles($bilan['verrouilles']);
        }
        $this->repondreAvecSemaine($programme, $message . '.', $bilan['verrouilles'] > 0 ? 'avertissement' : 'succes');
    }

    // ------------------------------------------------------------------
    // Données de la grille (mises en forme pour l'affichage)
    // ------------------------------------------------------------------

    /**
     * Tout ce que la page doit afficher pour une semaine : 7 jours, leurs repas par type
     * et leurs totaux comparés aux objectifs. Les nombres sont déjà au format français :
     * le JavaScript ne fait aucun calcul.
     */
    private function donneesSemaine(Programme $programme, int $numero): array
    {
        $parJour = [];
        $repasSemaine = $programme->getRepasSemaine($numero);
        foreach ($repasSemaine as $repas) {
            $parJour[$repas->getDateRepas()][] = $repas;
        }
        // Phase 8D (RG27) : recettes de la semaine qui contiennent une exclusion du patient (une requête).
        $conflits = PatientExclusion::conflitsDuPatient(
            $programme->getPatientId(),
            array_map(fn (RepasProgramme $r) => $r->getRecette()->getId(), $repasSemaine)
        );
        $semaines = $programme->getSemaines();
        $unites = $this->unites();
        $noms = $this->nomsNutriments();
        $aujourdhui = (new \DateTimeImmutable('today'))->format('Y-m-d');
        // Phase 8C : programme à revoir → plats signalés par le patient dans sa dernière réponse.
        $avisParRepas = [];
        if ($programme->getStatut() === Programme::STATUT_A_REVOIR) {
            $avisParRepas = $programme->getDernierRetour()?->getAvisParRepas() ?? [];
        }

        $jours = [];
        foreach ($programme->getJoursSemaine($numero) as $date) {
            $repasDuJour = $parJour[$date] ?? [];
            $cases = array_fill_keys(array_keys(RepasProgramme::TYPES), []);
            $nbVerrouilles = 0;
            foreach ($repasDuJour as $repas) {
                $suivi = $repas->getSuivi();
                $nbVerrouilles += $suivi === null ? 0 : 1;
                $cases[$repas->getTypeRepas()][] = [
                    'id' => $repas->getId(),
                    'nom' => $repas->getRecette()->getNom(),
                    // Fiche ouverte dans le contexte du patient (phase 8D : ses exclusions y sont signalées).
                    'url' => url('recettes/voir', ['id' => $repas->getRecette()->getId(), 'patient' => $programme->getPatientId()]),
                    'portions' => $repas->getNbPortions(),
                    'portions_texte' => Format::portions($repas->getNbPortions()),
                    'energie' => Format::valeur($repas->calculerApports()->get('energie'), $unites['energie']),
                    'remarque' => $repas->getRemarque(),
                    // RG17 : repas déjà suivi → verrouillé (icône cadenas, couleur du statut, pas de menu).
                    'verrouille' => $suivi !== null,
                    'suivi' => $suivi?->getStatut(),
                    'suivi_libelle' => $suivi?->getLibelleStatut(),
                    // Phase 8C : « Ce plat ne me convient pas » (icône + raison en info-bulle).
                    'avis' => isset($avisParRepas[$repas->getId()]) ? $avisParRepas[$repas->getId()]->getTexteMotif() : null,
                    // Phase 8D : « Contient : arachide — allergie de Lina » (badge coloré par niveau).
                    'conflits' => ConflitExclusion::listeVersTableau($conflits[$repas->getRecette()->getId()] ?? []),
                    'conflit_niveau' => ConflitExclusion::niveauLePlusGrave($conflits[$repas->getRecette()->getId()] ?? []),
                ];
            }
            $comparaison = $programme->comparerApports(Programme::sommerApports($repasDuJour), count($repasDuJour));
            $totaux = [];
            foreach (self::CODES_TOTAUX as $code) {
                $totaux[] = $this->donneesTotal($noms[$code], $unites[$code], $comparaison[$code]);
            }
            $objet = new \DateTimeImmutable($date);
            $jours[] = [
                'date' => $date,
                'jour' => Format::majuscule(Format::JOURS[(int) $objet->format('N')]),
                'date_courte' => $objet->format('d/m'),
                'libelle' => Format::dateAvecJour($date),
                'dans_programme' => $programme->contientDate($date),
                'aujourdhui' => $date === $aujourdhui,
                'nb_repas' => count($repasDuJour),
                'nb_repas_modifiables' => count($repasDuJour) - $nbVerrouilles,
                'repas' => $cases,
                'totaux' => $totaux,
            ];
        }

        return [
            'numero' => $numero,
            'libelle' => $semaines[$numero]['libelle'],
            'nb_semaines' => $programme->getNbSemaines(),
            'modifiable' => $programme->estModifiable(),
            'types' => array_map(fn ($code, $libelle) => ['code' => $code, 'libelle' => $libelle], array_keys(RepasProgramme::TYPES), RepasProgramme::TYPES),
            'jours' => $jours,
        ];
    }

    /** Un total du jour comparé à son objectif (texte, barre de progression, info-bulle). */
    private function donneesTotal(string $nom, string $unite, array $c): array
    {
        $valeur = Format::valeur($c['valeur'] ?? 0.0, $unite);
        $cible = $c['cible'] === null ? null : Format::valeur($c['cible'], $unite);
        $pourcentage = $c['ratio'] === null ? null : (int) round($c['ratio'] * 100);
        $infobulle = $nom . ' : ' . $valeur . ($cible === null ? ' (pas d\'objectif)' : ' sur ' . $cible . ' (' . $pourcentage . ' %)')
            . ($c['complet'] ? '' : ' — estimation incomplète');
        return [
            'nom' => $nom,
            'valeur' => $valeur,
            'cible' => $cible,
            'pourcentage' => $pourcentage,
            'largeur' => $pourcentage === null ? 0 : min(100, $pourcentage),   // largeur de la barre (100 % au plus)
            'niveau' => $c['niveau'],
            'complet' => $c['complet'],
            'infobulle' => $infobulle,
        ];
    }

    /** Réponse JSON d'une modification : message (toast) et semaine affichée, mise à jour. */
    private function repondreAvecSemaine(Programme $programme, string $message, string $type = 'succes'): void
    {
        $this->json([
            'message' => $message,
            'type' => $type,
            'semaine' => $this->donneesSemaine($programme, $this->numeroSemaineDemande($programme)),
        ]);
    }

    /** Bilan d'une copie en français (RG16 et RG08 : ce qui a été ignoré est annoncé). */
    private function messageBilan(array $bilan): string
    {
        $parties = [$bilan['copies'] . ' repas copié' . ($bilan['copies'] > 1 ? 's' : '')];
        if ($bilan['retires'] > 0) {
            $parties[] = $bilan['retires'] . ' repas remplacé' . ($bilan['retires'] > 1 ? 's' : '');
        }
        if ($bilan['doublons'] > 0) {
            $parties[] = $bilan['doublons'] . ' recette' . ($bilan['doublons'] > 1 ? 's' : '') . ' déjà présente'
                . ($bilan['doublons'] > 1 ? 's' : '') . ' dans la case ignorée' . ($bilan['doublons'] > 1 ? 's' : '');
        }
        if ($bilan['hors_dates'] > 0) {
            $parties[] = $bilan['hors_dates'] . ' repas ignoré' . ($bilan['hors_dates'] > 1 ? 's' : '') . ' car hors des dates du programme';
        }
        if ($bilan['verrouilles'] > 0) {
            $parties[] = $this->texteVerrouilles($bilan['verrouilles']);   // RG17
        }
        $message = 'Copie terminée : ' . implode(', ', $parties) . '.';
        // Phase 8D (RG27) : une copie n'est jamais bloquée, mais elle est signalée.
        $nbConflits = $bilan['conflits'] ?? 0;
        if ($nbConflits > 0) {
            $message .= ' Attention : ' . $nbConflits . ' repas ' . ($nbConflits > 1 ? 'contiennent' : 'contient')
                . ' une exclusion du patient (voir la grille).';
        }
        return $message;
    }

    private function typeMessageBilan(array $bilan): string
    {
        return ($bilan['doublons'] > 0 || $bilan['hors_dates'] > 0 || $bilan['verrouilles'] > 0 || ($bilan['conflits'] ?? 0) > 0)
            ? 'avertissement' : 'succes';
    }

    /**
     * RG27 : résumé des repas planifiés qui contiennent une exclusion du patient
     * (date, repas, plat, aliment, niveau), affiché avant « Proposer au patient » (GET, JSON).
     */
    public function conflitsJson(): void
    {
        $programme = $this->trouverProgramme(true);
        $lignes = [];
        $allergie = false;
        foreach ($programme->getRepasEnConflit() as $repas) {
            $allergie = $allergie || ConflitExclusion::contientAllergie($repas['conflits']);
            $lignes[] = [
                'date' => Format::dateAvecJour($repas['date']),
                'repas' => RepasProgramme::TYPES[$repas['type']],
                'plat' => $repas['recette_nom'],
                'niveau' => ConflitExclusion::niveauLePlusGrave($repas['conflits']),
                'conflits' => ConflitExclusion::listeVersTableau($repas['conflits']),
            ];
        }
        $this->json(['repas' => $lignes, 'allergie' => $allergie, 'patient' => $programme->getPatient()->getPrenom()]);
    }

    /** RG17 : « 1 repas déjà suivi conservé », « 2 repas déjà suivis conservés ». */
    private function texteVerrouilles(int $nb): string
    {
        return $nb . ' repas déjà suivi' . ($nb > 1 ? 's' : '') . ' conservé' . ($nb > 1 ? 's' : '');
    }

    /** @return array<string, string> code => unité (kcal, g…) */
    private function unites(): array
    {
        $unites = [];
        foreach (Nutriment::trouverTous() as $n) {
            $unites[$n->getCode()] = $n->getUnite();
        }
        return $unites;
    }

    /** @return array<string, string> code => nom affiché */
    private function nomsNutriments(): array
    {
        $noms = [];
        foreach (Nutriment::trouverTous() as $n) {
            $noms[$n->getCode()] = $n->getNom();
        }
        return $noms;
    }

    // ------------------------------------------------------------------
    // Contrôle d'accès (RG15)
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
     * Charge le programme de l'URL (?id=…) et vérifie l'accès.
     * RG15 : on vérifie le nutritionniste ACTUEL du patient (peutGererPatient), jamais l'auteur.
     * 404 si le programme n'existe pas, 403 si le patient est suivi par un autre nutritionniste.
     *
     * @param bool $json réponse d'erreur en JSON (points d'accès appelés par fetch())
     */
    private function trouverProgramme(bool $json = false): Programme
    {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $programme = $id ? Programme::trouverParId($id) : null;
        if ($programme === null) {
            if ($json) {
                $this->json(['erreur' => 'Programme introuvable.'], 404);
            }
            $this->afficherErreur(404);
        }
        if (!$this->nutritionniste()->peutGererPatient($programme->getPatient())) {
            $message = 'Ce programme appartient à un patient suivi par un autre nutritionniste : vous n\'y avez pas accès.';
            if ($json) {
                $this->json(['erreur' => $message], 403);
            }
            $this->afficherErreur(403, $message);
        }
        return $programme;
    }

    /**
     * Charge le repas planifié (?repas=…) et son programme, avec le même contrôle d'accès.
     * @return array{0: RepasProgramme, 1: Programme}
     */
    private function trouverRepas(): array
    {
        $id = filter_var($_GET['repas'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $repas = $id ? RepasProgramme::trouverParId($id) : null;
        if ($repas === null) {
            $this->json(['erreur' => 'Ce repas n\'existe plus. Rechargez la page.'], 404);
        }
        $programme = Programme::trouverParId($repas->getProgrammeId());
        if ($programme === null || !$this->nutritionniste()->peutGererPatient($programme->getPatient())) {
            $this->json(['erreur' => 'Accès refusé.'], 403);
        }
        return [$repas, $programme];
    }

    /** Patient de l'URL (?patient=…) que l'utilisateur suit (ou chef) ; sinon 404 / 403. */
    private function trouverPatientDeLUrl(): Patient
    {
        $patient = Utilisateur::trouverParId($this->idDepuisUrl('patient'));
        if (!$patient instanceof Patient) {
            $this->afficherErreur(404);
        }
        if (!$this->nutritionniste()->peutGererPatient($patient)) {
            $this->afficherErreur(403, 'Ce patient est suivi par un autre nutritionniste : vous ne pouvez pas lui créer de programme.');
        }
        return $patient;
    }

    /** Semaine demandée (?semaine=… ou champ POST « semaine ») ; par défaut celle d'aujourd'hui. */
    private function numeroSemaineDemande(Programme $programme): int
    {
        $numero = (int) ($_POST['semaine'] ?? $_GET['semaine'] ?? 0);
        if ($programme->semaineExiste($numero)) {
            return $numero;
        }
        return $programme->numeroSemaineDe((new \DateTimeImmutable('today'))->format('Y-m-d'));
    }

    /** Erreur métier d'un point d'accès JSON (422 : la demande est comprise mais refusée). */
    private function erreurJson(string $message): never
    {
        $this->json(['erreur' => $message], 422);
        exit;   // json() arrête déjà le script ; « never » le rend visible
    }

    /** Nombre saisi (virgule ou point) ; null si vide ou invalide. */
    private function nombreFacultatif(mixed $saisie): ?float
    {
        return is_string($saisie) && trim($saisie) !== '' ? Validator::normaliserNombre($saisie) : null;
    }

    // ------------------------------------------------------------------
    // Formulaire des informations
    // ------------------------------------------------------------------

    private function lireFormulaire(): array
    {
        $donnees = [];
        foreach (['titre', 'date_debut', 'date_fin', 'objectif_energie', 'objectif_proteines', 'objectif_glucides', 'objectif_lipides', 'remarques'] as $champ) {
            $donnees[$champ] = trim((string) ($_POST[$champ] ?? ''));
        }
        return $donnees;
    }

    /** @return array<string, string> champ => message */
    private function valider(array $donnees): array
    {
        $v = (new Validator($donnees))
            ->obligatoire('titre', 'Le titre')->longueurMax('titre', 150)
            ->obligatoire('date_debut', 'La date de début')->date('date_debut')
            ->obligatoire('date_fin', 'La date de fin')->date('date_fin')
            ->dateApres('date_debut', 'date_fin', 'La date de fin doit être égale ou postérieure à la date de début.')   // RG08
            ->entre('objectif_energie', 1, 10000)
            ->entre('objectif_proteines', 1, 1000)
            ->entre('objectif_glucides', 1, 1000)
            ->entre('objectif_lipides', 1, 1000)
            ->longueurMax('remarques', 5000);
        $debut = Validator::lireDate($donnees['date_debut']);
        $fin = Validator::lireDate($donnees['date_fin']);
        if ($debut !== null && $fin !== null && $fin >= $debut && $debut->diff($fin)->days + 1 > Programme::DUREE_MAX_JOURS) {
            $v->ajouterErreur('date_fin', 'Un programme ne peut pas dépasser ' . Programme::DUREE_MAX_JOURS . ' jours.');
        }
        return $v->getErreurs();
    }

    /** Données validées converties pour le modèle (objectifs vides → null). */
    private function donneesModele(array $donnees): array
    {
        $objectifs = [];
        foreach (Programme::OBJECTIFS as $code => $colonne) {
            $objectifs[$code] = $donnees[$colonne] === '' ? null : Validator::normaliserNombre($donnees[$colonne]);
        }
        return [
            'titre' => $donnees['titre'],
            'date_debut' => $donnees['date_debut'],
            'date_fin' => $donnees['date_fin'],
            'objectifs' => $objectifs,
            'remarques' => $donnees['remarques'],
        ];
    }

    private function afficherFormulaire(Patient $patient, ?Programme $programme, array $valeurs, array $erreurs): void
    {
        $this->render('programmes/formulaire', [
            'titre' => $programme === null ? 'Nouveau programme' : 'Modifier « ' . $programme->getTitre() . ' »',
            'patient' => $patient,
            'programme' => $programme,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'estChef' => $this->nutritionniste() instanceof NutritionnisteChef,
        ]);
    }
}
