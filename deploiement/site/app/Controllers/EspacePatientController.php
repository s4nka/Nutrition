<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Format;
use App\Models\ConflitExclusion;
use App\Models\Nutriment;
use App\Models\IllustrationPlat;
use App\Models\Patient;
use App\Models\PatientExclusion;
use App\Models\Programme;
use App\Models\RepasProgramme;

/**
 * Espace du patient (pensé pour le téléphone) : « Aujourd'hui », « Mon programme »,
 * fiche d'un repas et « Historique » (cahier des charges §3.7).
 *
 * Contrôle d'accès, en plus du rôle « patient » vérifié par le routeur : chaque
 * programme et chaque repas passent par Patient::peutConsulterProgramme() :
 * le programme doit être À CE PATIENT et ne pas être un brouillon (sinon 403).
 * Un programme proposé ou à revoir s'examine sur sa page (PropositionController) ;
 * la fiche d'un de ses repas reste consultable ici, sans suivi possible (RG12).
 *
 * Le suivi des repas (boutons Réalisé / Partiellement / Non réalisé) est enregistré
 * par SuiviController (point d'accès JSON) ; ici, on ne fait qu'afficher.
 */
final class EspacePatientController extends Controller
{
    /** Nutriments affichés sur les cartes de repas, dans l'ordre. */
    private const CODES_MACROS = ['proteines' => 'Prot.', 'glucides' => 'Gluc.', 'lipides' => 'Lip.'];

    /** Nombre de jours montrés après aujourd'hui (« les jours suivants »). */
    private const JOURS_SUIVANTS = 3;

    /** @var array<int, ConflitExclusion[]> recette => exclusions du patient qu'elle contient (chargerConflits()) */
    private array $conflits = [];

    // ------------------------------------------------------------------
    // Pages
    // ------------------------------------------------------------------

    /**
     * Page d'attente d'une personne inscrite en ligne (RG22) : inscription en cours de
     * traitement (et la suite), ou refus du chef avec sa réponse ; coordonnées de la clinique.
     * Dès qu'un nutritionniste est attribué, la page renvoie vers « Aujourd'hui ».
     */
    public function bienvenue(): void
    {
        $patient = $this->patientConnecte();
        if (!$patient->estEnAttenteAffectation()) {
            $this->redirect('patient/aujourdhui');
        }
        $this->render('patient/bienvenue', [
            'titre' => 'Bienvenue',
            'patient' => $patient,
            'inscription' => $patient->getDemandeInscription(),
        ]);
    }

    /**
     * Page d'accueil : les repas du jour (avec les boutons de suivi), la journée
     * prévue comparée aux objectifs, puis les jours suivants.
     */
    public function aujourdhui(): void
    {
        $patient = $this->patient();
        $programme = $patient->getProgrammeActif();
        $aujourdhui = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $donnees = [
            'titre' => "Aujourd'hui",
            'aujourdhui' => $aujourdhui,
            'programme' => $programme,
            'aDesHistoriques' => $patient->getHistorique() !== [],
            // Phase 8C : bandeau « Votre nutritionniste vous propose un programme ».
            'enExamen' => $patient->getProgrammeEnExamen(),
            'scripts' => ['js/celebration.js', 'js/suivi-patient.js'],
        ];
        if ($programme !== null) {
            $unites = $this->unites();
            $repasDuJour = $programme->getRepasDuJour($aujourdhui);
            $this->chargerConflits($patient, $repasDuJour);
            $donnees['jour'] = $this->donneesJour($programme, $aujourdhui, $repasDuJour, $unites);
            // Jours suivants : une seule requête pour les 3 jours.
            $demain = (new \DateTimeImmutable('tomorrow'));
            $suivants = [];
            foreach (RepasProgramme::trouverParProgramme($programme->getId(), $demain->format('Y-m-d'), $demain->modify('+' . (self::JOURS_SUIVANTS - 1) . ' days')->format('Y-m-d')) as $repas) {
                $suivants[$repas->getDateRepas()][$repas->getTypeRepas()][] = $repas->getRecette()->getNom();
            }
            $donnees['joursSuivants'] = $suivants;
            $donnees['numeroSemaine'] = $programme->numeroSemaineDe($aujourdhui);
            // Phase 8E : série de jours complets et bilan de la semaine en cours.
            $donnees['serie'] = $patient->calculerSerie($aujourdhui);
            $donnees['bilanSemaine'] = $programme->getBilanSemaine($donnees['numeroSemaine']);
        }
        $this->render('patient/aujourdhui', $donnees);
    }

    /**
     * « Mon programme » : le programme actif semaine par semaine (?semaine=…), ou un
     * programme terminé de l'historique (?id=…), en lecture seule.
     * Les repas futurs se consultent mais ne se renseignent pas (RG12).
     */
    public function programme(): void
    {
        $patient = $this->patient();
        if (isset($_GET['id'])) {
            $programme = $this->programmeDuPatient($patient, $this->idDepuisUrl());
            if (!$programme->estAccepte()) {
                // Phase 8C : un programme proposé ou à revoir se consulte sur sa page d'examen.
                $this->redirect('patient/programme-propose', ['id' => $programme->getId()]);
            }
        } else {
            $programme = $patient->getProgrammeActif();
        }
        if ($programme === null) {
            $this->render('patient/programme', ['titre' => 'Mon programme', 'programme' => null, 'enExamen' => $patient->getProgrammeEnExamen()]);
            return;
        }

        $aujourdhui = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $numero = (int) ($_GET['semaine'] ?? 0);
        if (!$programme->semaineExiste($numero)) {
            $numero = $programme->numeroSemaineDe($aujourdhui);
        }
        $parJour = [];
        $repasSemaine = $programme->getRepasSemaine($numero);
        $this->chargerConflits($patient, $repasSemaine);
        foreach ($repasSemaine as $repas) {
            $parJour[$repas->getDateRepas()][] = $repas;
        }
        $unites = $this->unites();
        $jours = [];
        foreach ($programme->getJoursSemaine($numero) as $date) {
            if ($programme->contientDate($date)) {
                $jours[] = $this->donneesJour($programme, $date, $parJour[$date] ?? [], $unites);
            }
        }
        $this->render('patient/programme', [
            'titre' => $programme->getStatut() === Programme::STATUT_ACTIF ? 'Mon programme' : $programme->getTitre(),
            'programme' => $programme,
            'semaines' => $programme->getSemaines(),
            'numero' => $numero,
            'jours' => $jours,
            'taux' => $programme->getStatut() === Programme::STATUT_TERMINE ? $programme->calculerTauxAdhesion() : null,
            'enExamen' => $programme->getStatut() === Programme::STATUT_ACTIF ? $patient->getProgrammeEnExamen() : null,
        ]);
    }

    /**
     * Fiche d'un repas : plat, portions recommandées, ingrédients AJUSTÉS à la portion
     * du patient, apports de sa portion, étapes, et son suivi (RG12).
     */
    public function repas(): void
    {
        $patient = $this->patient();
        $repas = RepasProgramme::trouverParId($this->idDepuisUrl());
        if ($repas === null) {
            $this->afficherErreur(404);
        }
        $programme = $this->programmeDuPatient($patient, $repas->getProgrammeId());
        $recette = $repas->getRecette();
        $this->chargerConflits($patient, [$repas]);
        $this->render('patient/repas', [
            'titre' => $recette->getNom(),
            'repas' => $repas,
            'recette' => $recette,
            'programme' => $programme,
            'ingredients' => $repas->getIngredientsAjustes(),
            'apports' => $repas->calculerApports(),
            'principaux' => Nutriment::trouverPrincipaux(),
            'secondaires' => Nutriment::trouverSecondaires(),
            'carte' => $this->donneesRepas($repas, $programme, $this->unites()),
            'scripts' => ['js/suivi-patient.js'],
        ]);
    }

    /** « Historique » : programmes terminés, avec leur taux d'adhésion (RG13). */
    public function historique(): void
    {
        $programmes = [];
        foreach ($this->patient()->getHistorique() as $programme) {
            $programmes[] = ['programme' => $programme, 'taux' => $programme->calculerTauxAdhesion()];
        }
        $this->render('patient/historique', ['titre' => 'Historique', 'programmes' => $programmes]);
    }

    // ------------------------------------------------------------------
    // Données mises en forme pour les vues
    // ------------------------------------------------------------------

    /**
     * Une journée : ses repas rangés par type, le nombre de repas déjà suivis, et ses
     * apports prévus comparés aux objectifs (calculés par Programme, affichés ici).
     *
     * @param RepasProgramme[] $repasDuJour
     */
    private function donneesJour(Programme $programme, string $date, array $repasDuJour, array $unites): array
    {
        $parType = [];
        $nbSuivis = 0;
        $nbFaits = 0;   // phase 8E : repas « Réalisé » ou « Partiellement » (journée complète = tous)
        foreach ($repasDuJour as $repas) {
            $parType[$repas->getTypeRepas()][] = $this->donneesRepas($repas, $programme, $unites);
            $nbSuivis += $repas->getSuivi() === null ? 0 : 1;
            $nbFaits += $repas->getSuivi()?->estFait() ? 1 : 0;
        }
        $types = [];
        foreach (RepasProgramme::TYPES as $code => $libelle) {
            if (isset($parType[$code])) {
                $types[] = ['code' => $code, 'libelle' => $libelle, 'repas' => $parType[$code]];
            }
        }
        $comparaison = $programme->comparerApports(Programme::sommerApports($repasDuJour), count($repasDuJour));
        $objectifs = [];
        foreach (['energie' => 'Énergie', 'proteines' => 'Protéines', 'glucides' => 'Glucides', 'lipides' => 'Lipides'] as $code => $nom) {
            $c = $comparaison[$code];
            $objectifs[] = [
                'nom' => $nom,
                'valeur' => Format::valeur($c['valeur'] ?? 0.0, $unites[$code]),
                'cible' => $c['cible'] === null ? null : Format::valeur($c['cible'], $unites[$code]),
                'largeur' => $c['ratio'] === null ? 0 : (int) min(100, round($c['ratio'] * 100)),
                'niveau' => $c['niveau'],
            ];
        }
        $aujourdhui = (new \DateTimeImmutable('today'))->format('Y-m-d');
        return [
            'date' => $date,
            'libelle' => Format::majuscule(Format::dateLongue($date)),
            'aujourdhui' => $date === $aujourdhui,
            'futur' => $date > $aujourdhui,
            'types' => $types,
            'nb_repas' => count($repasDuJour),
            'nb_suivis' => $nbSuivis,
            'nb_faits' => $nbFaits,
            'objectifs' => $objectifs,
        ];
    }

    /** Un repas tel qu'il est affiché sur une carte (textes déjà au format français). */
    private function donneesRepas(RepasProgramme $repas, Programme $programme, array $unites): array
    {
        $apports = $repas->calculerApports();
        $macros = [];
        foreach (self::CODES_MACROS as $code => $abreviation) {
            $macros[] = $abreviation . ' ' . Format::valeur($apports->get($code), $unites[$code]);
        }
        return [
            'id' => $repas->getId(),
            'nom' => $repas->getRecette()->getNom(),
            // Phase 8F : illustration de la catégorie du plat (décorative).
            'illustration' => IllustrationPlat::fichier(IllustrationPlat::pour($repas->getRecette()->getNom(), $repas->getRecette()->getCategorieNom())),
            'url' => url('patient/repas', ['id' => $repas->getId()]),
            'portions' => Format::portions($repas->getNbPortions()),
            'energie' => Format::valeur($apports->get('energie'), $unites['energie']),
            'macros' => implode(' · ', $macros),
            'remarque' => $repas->getRemarque(),
            'suivi' => $repas->getSuivi(),
            'raison' => $repas->raisonNonSaisissable($programme),   // null = le patient peut le renseigner (RG12)
            'futur' => $repas->getDateRepas() > (new \DateTimeImmutable('today'))->format('Y-m-d'),
            // RG24 : repas antérieur à l'acceptation (ou programme pas encore accepté) : jamais suivi.
            'avant_acceptation' => $repas->getDateRepas() < ($programme->getDebutSuivi() ?? '9999-12-31'),
            // Phase 8D (RG27) : « Ce plat contient « Lait » : parlez-en à votre nutritionniste. »
            'alerte' => $this->alerteExclusion($repas),
            'alerte_niveau' => ConflitExclusion::niveauLePlusGrave($this->conflits[$repas->getRecette()->getId()] ?? []),
        ];
    }

    /**
     * Phase 8D : charge, en UNE requête, les exclusions du patient contenues dans les recettes
     * de ces repas (RG26 : familles comprises). Le patient est celui de la session (RG28).
     * @param RepasProgramme[] $repas
     */
    private function chargerConflits(Patient $patient, array $repas): void
    {
        $this->conflits = PatientExclusion::conflitsDuPatient(
            $patient->getId(),
            array_map(fn (RepasProgramme $r) => $r->getRecette()->getId(), $repas)
        );
    }

    /** Texte d'avertissement d'un repas pour le patient, ou null. */
    private function alerteExclusion(RepasProgramme $repas): ?string
    {
        $conflits = $this->conflits[$repas->getRecette()->getId()] ?? [];
        if ($conflits === []) {
            return null;
        }
        return implode(' ', array_unique(array_map(fn (ConflitExclusion $c) => $c->getTextePatient(), $conflits)));
    }

    /** @return array<string, string> code du nutriment => unité */
    private function unites(): array
    {
        $unites = [];
        foreach (Nutriment::trouverTous() as $n) {
            $unites[$n->getCode()] = $n->getUnite();
        }
        return $unites;
    }

    // ------------------------------------------------------------------
    // Contrôle d'accès
    // ------------------------------------------------------------------

    /**
     * Patient connecté (le routeur a vérifié le rôle).
     * RG22 : un patient qui n'a pas encore de nutritionniste (inscription en ligne en attente
     * ou refusée) n'a ni programme ni suivi : il est renvoyé vers sa page d'attente.
     */
    private function patient(): Patient
    {
        $patient = $this->patientConnecte();
        if ($patient->estEnAttenteAffectation()) {
            $this->redirect('patient/bienvenue');
        }
        return $patient;
    }

    private function patientConnecte(): Patient
    {
        $utilisateur = $this->getUtilisateur();
        if (!$utilisateur instanceof Patient) {
            $this->afficherErreur(403);
        }
        return $utilisateur;
    }

    /**
     * Programme que le patient a le droit de voir : le sien, actif ou terminé.
     * 404 s'il n'existe pas ; 403 s'il appartient à un autre patient ou s'il est en brouillon.
     */
    private function programmeDuPatient(Patient $patient, int $id): Programme
    {
        $programme = Programme::trouverParId($id);
        if ($programme === null) {
            $this->afficherErreur(404);
        }
        if (!$patient->peutConsulterProgramme($programme)) {
            $this->afficherErreur(403, 'Ce programme ne vous concerne pas, ou il n\'est pas encore disponible.');
        }
        return $programme;
    }
}
