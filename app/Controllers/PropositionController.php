<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Format;
use App\Models\AvisRepas;
use App\Models\ConflitExclusion;
use App\Models\Nutriment;
use App\Models\Patient;
use App\Models\PatientExclusion;
use App\Models\Programme;
use App\Models\RepasProgramme;

/**
 * Espace patient — examen d'un programme proposé par le nutritionniste (phase 8C).
 *
 * Le patient lit le programme semaine par semaine, signale les plats qui ne lui conviennent
 * pas (« Ce plat ne me convient pas » : motif + précision), puis :
 * - « Accepter le programme » → il devient actif (RG09 : l'ancien programme actif est terminé) ;
 * - « Demander des modifications » → il passe « à revoir » chez le nutritionniste.
 *
 * Les signalements sont gardés dans la SESSION du patient (comme un panier) jusqu'à sa réponse :
 *   $_SESSION['signalements'][id du programme] = ['tour' => n, 'avis' => [id du repas => [motif, precision]], 'commentaire' => '…']
 * Ils ne sont écrits en base (retour_programme + avis_repas) qu'avec la réponse, dans la
 * transaction de Programme::accepter() ou Programme::demanderModifications().
 *
 * Contrôles, en plus du rôle « patient » (routeur) : le programme est À CE PATIENT et n'est
 * pas un brouillon (sinon 403) ; les actions qui modifient sont en POST avec jeton CSRF ;
 * les règles (statut, tour, dates) sont revérifiées par le modèle.
 */
final class PropositionController extends Controller
{
    private const CLE_SESSION = 'signalements';

    /** Nutriments affichés sur les cartes de repas, dans l'ordre. */
    private const CODES_MACROS = ['proteines' => 'Prot.', 'glucides' => 'Gluc.', 'lipides' => 'Lip.'];

    // ------------------------------------------------------------------
    // Page « Programme proposé »
    // ------------------------------------------------------------------

    /**
     * Page d'examen (?id=…&semaine=…). Un programme proposé se lit et se signale ;
     * un programme « à revoir » se lit seulement, avec les signalements envoyés.
     * Un programme accepté renvoie vers « Mon programme ».
     */
    public function voir(): void
    {
        $patient = $this->patient();
        $programme = $this->programmeDuPatient($patient, $this->idDepuisUrl());
        if ($programme->estAccepte()) {
            $this->redirect('patient/programme', $programme->getStatut() === Programme::STATUT_TERMINE ? ['id' => $programme->getId()] : []);
        }

        $enAttente = $programme->getStatut() === Programme::STATUT_PROPOSE;
        $dernierRetour = $programme->getDernierRetour();
        // Signalements montrés sur les cartes : ceux du panier (proposé) ou ceux envoyés (à revoir).
        $signalements = [];
        if ($enAttente) {
            foreach ($this->panier($programme)['avis'] as $repasId => $s) {
                $signalements[$repasId] = AvisRepas::MOTIFS[$s['motif']] . ($s['precision'] !== '' ? ' : ' . $s['precision'] : '');
            }
        } elseif ($dernierRetour !== null) {
            foreach ($dernierRetour->getAvisParRepas() as $repasId => $avis) {
                $signalements[$repasId] = $avis->getTexteMotif();
            }
        }

        $aujourdhui = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $numero = (int) ($_GET['semaine'] ?? 0);
        if (!$programme->semaineExiste($numero)) {
            $numero = $programme->contientDate($aujourdhui) ? $programme->numeroSemaineDe($aujourdhui) : 1;
        }
        $parJour = [];
        $repasSemaine = $programme->getRepasSemaine($numero);
        foreach ($repasSemaine as $repas) {
            $parJour[$repas->getDateRepas()][] = $repas;
        }
        // Phase 8D (RG27) : plats qui contiennent une allergie ou exclusion déclarée (une requête).
        $conflits = PatientExclusion::conflitsDuPatient(
            $patient->getId(),
            array_map(fn (RepasProgramme $r) => $r->getRecette()->getId(), $repasSemaine)
        );
        $unites = $this->unites();
        $jours = [];
        foreach ($programme->getJoursSemaine($numero) as $date) {
            if ($programme->contientDate($date)) {
                $jours[] = $this->donneesJour($date, $parJour[$date] ?? [], $unites, $signalements, $conflits);
            }
        }

        $this->render('patient/programme_propose', [
            'titre' => 'Programme proposé',
            'programme' => $programme,
            'enAttente' => $enAttente,
            'semaines' => $programme->getSemaines(),
            'numero' => $numero,
            'jours' => $jours,
            'resume' => $enAttente ? $this->resumePanier($programme) : [],
            'commentaire' => $enAttente ? $this->panier($programme)['commentaire'] : '',
            'dernierRetour' => $dernierRetour,
            'concurrent' => $enAttente ? $programme->getProgrammeActifConcurrent() : null,   // RG09
            'nutritionniste' => $patient->getNutritionniste(),
            'motifs' => AvisRepas::MOTIFS,
            'scripts' => ['js/programme-propose.js'],
        ]);
    }

    // ------------------------------------------------------------------
    // « Ce plat ne me convient pas » (points d'accès JSON, panier en session)
    // ------------------------------------------------------------------

    /** Signale un repas (POST : motif, precision). Remplace un signalement existant du même repas. */
    public function signalerJson(): void
    {
        $this->requirePost();
        [$repas, $programme] = $this->repasSignalable();
        $motif = (string) ($_POST['motif'] ?? '');
        $precision = trim((string) ($_POST['precision'] ?? ''));
        $erreur = AvisRepas::erreurMotif($motif, $precision);
        if ($erreur !== null) {
            $this->json(['erreur' => $erreur], 422);
        }
        $panier = $this->panier($programme);
        $panier['avis'][$repas->getId()] = ['motif' => $motif, 'precision' => $precision];
        $this->enregistrerPanier($programme, $panier);
        $this->json([
            'message' => '« ' . $repas->getRecette()->getNom() . ' » est signalé. Pensez à envoyer votre réponse en bas de la page.',
            'texte' => AvisRepas::MOTIFS[$motif] . ($precision !== '' ? ' : ' . $precision : ''),
            'nombre' => count($panier['avis']),
        ]);
    }

    /** Annule le signalement d'un repas (POST). */
    public function annulerSignalementJson(): void
    {
        $this->requirePost();
        [$repas, $programme] = $this->repasSignalable();
        $panier = $this->panier($programme);
        unset($panier['avis'][$repas->getId()]);
        $this->enregistrerPanier($programme, $panier);
        $this->json([
            'message' => 'Signalement de « ' . $repas->getRecette()->getNom() . ' » annulé.',
            'nombre' => count($panier['avis']),
        ]);
    }

    // ------------------------------------------------------------------
    // Réponse du patient (formulaires POST)
    // ------------------------------------------------------------------

    /**
     * « Accepter le programme » (POST : tour). Le programme devient actif ; RG09 : l'ancien
     * programme actif est terminé dans la même transaction. Les plats signalés sont transmis
     * au nutritionniste à titre d'information.
     */
    public function accepter(): void
    {
        $this->requirePost();
        $patient = $this->patient();
        $programme = $this->programmeDuPatient($patient, $this->idDepuisUrl());
        try {
            $avis = $this->avisDuPanier($programme);
            $termine = $programme->accepter($patient, (int) ($_POST['tour'] ?? 0), $avis);
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
            $this->redirect('patient/programme-propose', ['id' => $programme->getId()]);
        }
        $this->viderPanier($programme);
        Flash::succes('Vous avez accepté le programme « ' . $programme->getTitre() . ' ». Bon courage !'
            . ($termine !== null ? ' Votre programme précédent, « ' . $termine->getTitre() . ' », est terminé : il est dans votre historique.' : '')
            . ($avis !== [] ? ' Vos remarques sur ' . count($avis) . ' plat' . (count($avis) > 1 ? 's' : '') . ' ont été transmises à votre nutritionniste.' : ''));
        $this->redirect('patient/aujourdhui');
    }

    /**
     * « Demander des modifications » (POST : tour, commentaire). Il faut au moins un plat
     * signalé ou un commentaire. Le programme passe « à revoir » chez le nutritionniste.
     */
    public function demanderModifications(): void
    {
        $this->requirePost();
        $patient = $this->patient();
        $programme = $this->programmeDuPatient($patient, $this->idDepuisUrl());
        $commentaire = trim((string) ($_POST['commentaire'] ?? ''));
        try {
            $avis = $this->avisDuPanier($programme);
            $programme->demanderModifications($patient, (int) ($_POST['tour'] ?? 0), $commentaire, $avis);
        } catch (\DomainException $e) {
            // Le commentaire est gardé dans le panier : il est réaffiché dans le formulaire.
            if ($programme->getStatut() === Programme::STATUT_PROPOSE) {
                $panier = $this->panier($programme);
                $panier['commentaire'] = mb_substr($commentaire, 0, Programme::COMMENTAIRE_MAX + 100);
                $this->enregistrerPanier($programme, $panier);
            }
            Flash::erreur($e->getMessage());
            $this->redirect('patient/programme-propose', ['id' => $programme->getId()]);
        }
        $this->viderPanier($programme);
        Flash::succes('Votre demande de modifications est envoyée à votre nutritionniste. Il vous proposera une nouvelle version du programme.');
        $this->redirect('patient/aujourdhui');
    }

    // ------------------------------------------------------------------
    // Panier des signalements (session)
    // ------------------------------------------------------------------

    /**
     * Signalements en cours pour ce programme. Ils ne valent que pour le tour actuel :
     * si le nutritionniste a retiré puis reproposé le programme, le panier repart à zéro.
     * @return array{tour: int, avis: array<int, array{motif: string, precision: string}>, commentaire: string}
     */
    private function panier(Programme $programme): array
    {
        $panier = $_SESSION[self::CLE_SESSION][$programme->getId()] ?? null;
        if (!is_array($panier) || ($panier['tour'] ?? null) !== $programme->getNumeroTour()) {
            return ['tour' => $programme->getNumeroTour(), 'avis' => [], 'commentaire' => ''];
        }
        return $panier;
    }

    private function enregistrerPanier(Programme $programme, array $panier): void
    {
        $_SESSION[self::CLE_SESSION][$programme->getId()] = $panier;
    }

    private function viderPanier(Programme $programme): void
    {
        unset($_SESSION[self::CLE_SESSION][$programme->getId()]);
    }

    /**
     * Transforme le panier en avis (avec l'instantané de chaque repas). Un repas qui n'existe
     * plus, ou qui n'est plus dans ce programme, est ignoré.
     * @return AvisRepas[]
     * @throws \DomainException si un signalement est devenu invalide
     */
    private function avisDuPanier(Programme $programme): array
    {
        $avis = [];
        foreach ($this->panier($programme)['avis'] as $repasId => $s) {
            $repas = RepasProgramme::trouverParId((int) $repasId);
            if ($repas !== null && $repas->getProgrammeId() === $programme->getId()) {
                $avis[] = AvisRepas::depuisRepas($repas, $s['motif'], $s['precision']);
            }
        }
        return $avis;
    }

    /**
     * Résumé du panier (bas de page) : plat, date, type de repas et raison, par date.
     * @return array<int, array{nom: string, quand: string, texte: string}>
     */
    private function resumePanier(Programme $programme): array
    {
        $resume = [];
        foreach ($this->avisDuPanier($programme) as $a) {
            $resume[$a->getDateRepas() . $a->getTypeRepas() . $a->getRecetteNom()] = [
                'nom' => $a->getRecetteNom(),
                'quand' => $a->getLibelleType() . ' du ' . Format::dateLongue($a->getDateRepas()),
                'texte' => $a->getTexteMotif(),
            ];
        }
        ksort($resume);
        return array_values($resume);
    }

    // ------------------------------------------------------------------
    // Mise en forme
    // ------------------------------------------------------------------

    /**
     * Une journée du programme proposé : ses repas par type, avec leur éventuel signalement.
     * @param RepasProgramme[] $repasDuJour
     * @param array<int, string> $signalements identifiant du repas => texte du signalement
     */
    private function donneesJour(string $date, array $repasDuJour, array $unites, array $signalements, array $conflits = []): array
    {
        $parType = [];
        foreach ($repasDuJour as $repas) {
            $apports = $repas->calculerApports();
            $macros = [];
            foreach (self::CODES_MACROS as $code => $abreviation) {
                $macros[] = $abreviation . ' ' . Format::valeur($apports->get($code), $unites[$code]);
            }
            $parType[$repas->getTypeRepas()][] = [
                'id' => $repas->getId(),
                'nom' => $repas->getRecette()->getNom(),
                'url' => url('patient/repas', ['id' => $repas->getId()]),
                'portions' => Format::portions($repas->getNbPortions()),
                'energie' => Format::valeur($apports->get('energie'), $unites['energie']),
                'macros' => implode(' · ', $macros),
                'remarque' => $repas->getRemarque(),
                'signalement' => $signalements[$repas->getId()] ?? null,
                // Phase 8D (RG27) : « Ce plat contient « Lait » : parlez-en à votre nutritionniste. »
                'alerte' => ($conflits[$repas->getRecette()->getId()] ?? []) === [] ? null : implode(' ', array_unique(array_map(
                    fn (ConflitExclusion $c) => $c->getTextePatient(),
                    $conflits[$repas->getRecette()->getId()]
                ))),
                'alerte_niveau' => ConflitExclusion::niveauLePlusGrave($conflits[$repas->getRecette()->getId()] ?? []),
            ];
        }
        $types = [];
        foreach (RepasProgramme::TYPES as $code => $libelle) {
            if (isset($parType[$code])) {
                $types[] = ['code' => $code, 'libelle' => $libelle, 'repas' => $parType[$code]];
            }
        }
        return ['date' => $date, 'libelle' => Format::majuscule(Format::dateLongue($date)), 'types' => $types];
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

    /** Patient connecté, suivi par un nutritionniste (RG22 : sinon, page d'attente ou 403 en JSON). */
    private function patient(): Patient
    {
        $utilisateur = $this->getUtilisateur();
        if (!$utilisateur instanceof Patient) {
            $this->afficherErreur(403);
        }
        if ($utilisateur->estEnAttenteAffectation()) {
            $this->redirect('patient/bienvenue');
        }
        return $utilisateur;
    }

    /** Programme de CE patient, visible (pas un brouillon) ; sinon 404 / 403. */
    private function programmeDuPatient(Patient $patient, int $id): Programme
    {
        $programme = Programme::trouverParId($id);
        if ($programme === null) {
            $this->afficherErreur(404);
        }
        if (!$patient->peutConsulterProgramme($programme)) {
            $this->afficherErreur(403, 'Ce programme ne vous concerne pas, ou il n\'est pas (ou plus) proposé.');
        }
        return $programme;
    }

    /**
     * Repas de l'URL (?repas=…) que le patient peut signaler : il appartient à un programme
     * DE CE PATIENT, actuellement proposé. Réponses JSON : 404, 403 ou 422.
     * @return array{0: RepasProgramme, 1: Programme}
     */
    private function repasSignalable(): array
    {
        $patient = $this->getUtilisateur();
        if (!$patient instanceof Patient || $patient->estEnAttenteAffectation()) {
            $this->json(['erreur' => 'Accès refusé.'], 403);
        }
        $id = filter_var($_GET['repas'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $repas = $id ? RepasProgramme::trouverParId($id) : null;
        if ($repas === null) {
            $this->json(['erreur' => 'Ce repas n\'existe plus. Rechargez la page.'], 404);
        }
        $programme = Programme::trouverParId($repas->getProgrammeId());
        if ($programme === null || !$patient->peutConsulterProgramme($programme)) {
            $this->json(['erreur' => 'Ce repas ne fait pas partie de vos programmes.'], 403);
        }
        if ($programme->getStatut() !== Programme::STATUT_PROPOSE) {
            $this->json(['erreur' => 'Ce programme n\'attend pas (ou plus) votre réponse : rechargez la page.'], 422);
        }
        return [$repas, $programme];
    }
}
