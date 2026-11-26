<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Demande;
use App\Models\Nutritionniste;
use App\Models\Programme;

/**
 * Tableau de bord du nutritionniste et du chef (cahier des charges §3.8).
 *
 * Les chiffres viennent de TableauDeBord, obtenu par $utilisateur->getTableauDeBord() :
 * un nutritionniste reçoit celui de SES patients, le chef celui de toute la clinique
 * (méthode redéfinie dans NutritionnisteChef). Aucune donnée fictive.
 */
final class TableauDeBordController extends Controller
{
    public function index(): void
    {
        // RG10 : aussi à l'affichage du tableau de bord (une session peut durer au-delà de minuit).
        Programme::mettreAJourStatuts();

        /** @var Nutritionniste $utilisateur */
        $utilisateur = $this->getUtilisateur();
        $tableau = $utilisateur->getTableauDeBord();

        $parNutritionniste = [];
        $scripts = [];
        $graphique = null;
        if ($tableau->estGlobal()) {
            $parNutritionniste = $tableau->getStatistiquesParNutritionniste();
            // Graphique Chart.js : adhérence moyenne (en %) de chaque nutritionniste ;
            // null = aucun programme actif à mesurer (pas de barre).
            $graphique = [
                'noms' => array_map(fn (array $n) => $n['nom'], $parNutritionniste),
                'taux' => array_map(fn (array $n) => $n['adhesion'] === null ? null : round($n['adhesion'] * 100, 1), $parNutritionniste),
            ];
            $scripts = ['vendor/chartjs/chart.umd.min.js', 'js/graphiques.js', 'js/tableau-de-bord.js'];
        }

        $this->render('tableau-de-bord/index', [
            'titre' => 'Tableau de bord',
            'estGlobal' => $tableau->estGlobal(),
            'nbPatients' => $tableau->compterPatientsActifs(),
            'nbProgrammes' => $tableau->compterProgrammesActifs(),
            'adhesionMoyenne' => $tableau->calculerAdhesionMoyenne(),
            'nbCommentaires' => $tableau->compterCommentairesRecents(),
            'programmesSeTerminant' => $tableau->getProgrammesSeTerminant(),
            'commentaires' => $tableau->getDerniersCommentaires(),
            'patientsSansProgramme' => $tableau->getPatientsSansProgrammeActif(),
            // Phase 8C : propositions en attente de la réponse du patient, et programmes à revoir.
            'nbEnAttenteReponse' => $tableau->compterProgrammesEnAttenteReponse(),
            'enAttenteReponse' => $tableau->getProgrammesEnAttenteReponse(),
            'nbARevoir' => $tableau->compterProgrammesARevoir(),
            'aRevoir' => array_map(
                fn (Programme $p) => ['programme' => $p, 'retour' => $p->getDernierRetour()],
                $tableau->getProgrammesARevoir()
            ),
            'parNutritionniste' => $parNutritionniste,
            'graphique' => $graphique,
            'scripts' => $scripts,
            'nbNutritionnistesActifs' => $tableau->estGlobal() ? Nutritionniste::compterParEtat(true) : 0,
            // Chef : parmi les demandes en attente, les inscriptions en ligne (RG22).
            'nbInscriptionsEnAttente' => $tableau->estGlobal() ? Demande::compterEnAttente(Demande::TYPE_INSCRIPTION) : 0,
        ]);
    }
}
