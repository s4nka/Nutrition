<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Nutritionniste;
use App\Models\Programme;
use App\Models\Utilisateur;

/**
 * Tableau de bord du nutritionniste et du chef.
 * N'affiche que des chiffres réellement disponibles (ils s'enrichiront
 * au fil des phases : patients, programmes, suivi).
 */
final class TableauDeBordController extends Controller
{
    public function index(): void
    {
        // RG10 : aussi à l'affichage du tableau de bord (une session peut durer au-delà de minuit).
        Programme::mettreAJourStatuts();

        $utilisateur = $this->getUtilisateur();
        $indicateurs = null;

        if ($utilisateur->getRole() === Utilisateur::ROLE_CHEF) {
            $indicateurs = [
                'actifs' => Nutritionniste::compterParEtat(true),
                'inactifs' => Nutritionniste::compterParEtat(false),
            ];
        }

        // Patients actifs : les siens pour un nutritionniste, toute la clinique pour le chef
        // (Nutritionniste::compterPatients() est redéfinie dans NutritionnisteChef).
        $this->render('tableau-de-bord/index', [
            'titre' => 'Tableau de bord',
            'indicateurs' => $indicateurs,
            'nbPatients' => $utilisateur instanceof Nutritionniste ? $utilisateur->compterPatients('', true) : 0,
        ]);
    }
}
