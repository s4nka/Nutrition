<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Patient;
use App\Models\Programme;
use App\Models\RepasProgramme;
use App\Models\SuiviRepas;

/**
 * Suivi des repas par le patient : point d'accès JSON appelé par assets/js/suivi-patient.js
 * (boutons Réalisé / Partiellement / Non réalisé et fenêtre « Ajouter un commentaire »).
 *
 * Contrôles, dans l'ordre : POST + jeton CSRF (requirePost), rôle patient (routeur),
 * le repas appartient à un programme DE CE PATIENT et visible (sinon 403),
 * RG12 : programme actif et repas du jour ou passé (sinon 422 avec la raison en français).
 */
final class SuiviController extends Controller
{
    /**
     * Enregistre le suivi d'un repas (POST : statut, commentaire facultatif).
     * Si le champ « commentaire » n'est pas envoyé (simple bouton de statut),
     * le commentaire déjà saisi est conservé.
     */
    public function enregistrerJson(): void
    {
        $this->requirePost();
        $patient = $this->getUtilisateur();
        if (!$patient instanceof Patient) {
            $this->json(['erreur' => 'Accès refusé.'], 403);
        }
        // RG22 : pas de suivi tant qu'aucun nutritionniste n'est attribué (inscription en ligne).
        if ($patient->estEnAttenteAffectation()) {
            $this->json(['erreur' => 'Votre inscription n\'est pas encore validée.'], 403);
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

        try {
            $statut = (string) ($_POST['statut'] ?? '');
            $suivi = SuiviRepas::pour($repas, $statut);
            $suivi->setStatut($statut);
            if (array_key_exists('commentaire', $_POST)) {
                $suivi->setCommentaire((string) $_POST['commentaire']);
            }
            $suivi->enregistrer($repas, $programme);   // RG12 vérifiée ici
        } catch (\DomainException $e) {
            $this->json(['erreur' => $e->getMessage()], 422);
        }

        // Compteur de la journée (« 3 repas suivis sur 5 ») : relu après l'enregistrement.
        $repasDuJour = $programme->getRepasDuJour($repas->getDateRepas());
        $nbSuivis = count(array_filter($repasDuJour, fn (RepasProgramme $r) => $r->getSuivi() !== null));
        // Phase 8E : repas réalisés ou partiels (tous → « Journée complète, bravo ! »).
        $nbFaits = count(array_filter($repasDuJour, fn (RepasProgramme $r) => $r->getSuivi()?->estFait() ?? false));
        // Phase 8E : semaine du programme qui contient ce repas (carte « Cette semaine »).
        $numeroSemaine = $programme->numeroSemaineDe($repas->getDateRepas());
        $this->json([
            'message' => '« ' . $repas->getRecette()->getNom() . ' » : ' . mb_strtolower($suivi->getLibelleStatut()) . '.',
            'statut' => $suivi->getStatut(),
            'libelle' => $suivi->getLibelleStatut(),
            'couleur' => $suivi->getCouleur(),
            'icone' => $suivi->getIcone(),
            'commentaire' => $suivi->getCommentaire(),
            'jour' => ['date' => $repas->getDateRepas(), 'nb_suivis' => $nbSuivis, 'nb_faits' => $nbFaits, 'nb_repas' => count($repasDuJour)],
            // Phase 8E : série et bilan de la semaine du repas, pour mettre à jour « Aujourd'hui » sans recharger.
            'serie' => $patient->calculerSerie(),
            'semaine' => ['numero' => $numeroSemaine] + $programme->getBilanSemaine($numeroSemaine),
        ]);
    }
}
