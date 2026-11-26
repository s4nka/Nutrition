<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Aliment;
use App\Models\Nutritionniste;
use App\Models\Recette;

/**
 * Page d'accueil publique de la clinique (phase 8B) : présentation, services,
 * fonctionnement, équipe, horaires et contact.
 *
 * Elle est visible sans être connecté. Un utilisateur connecté est renvoyé vers la
 * page d'accueil de son espace (comme avant la phase 8B).
 */
final class AccueilController extends Controller
{
    public function index(): void
    {
        if (Auth::estConnecte()) {
            $this->redirect(Auth::routeAccueil());
        }
        $equipe = Nutritionniste::trouverActifs();
        $this->render('accueil/index', [
            'titre' => 'Clinique de nutrition et suivi personnalisé',
            'description' => APP_NAME . ' : clinique de nutrition à Alger. Consultations, programmes alimentaires '
                . 'personnalisés à base de plats algériens et modernes, et suivi de vos repas en ligne.',
            // « Notre équipe » : comptes ACTIFS seulement. La vue n'affiche que le nom, le titre et la
            // spécialité : jamais l'e-mail ni le téléphone des membres de l'équipe.
            'equipe' => $equipe,
            // Phase 8E : compteurs animés « La clinique en chiffres » (vrais nombres lus en base).
            'chiffres' => [
                'recettes' => Recette::compterRecherche('', null, null, null),
                'aliments' => Aliment::compterRecherche('', null, null),
                'nutritionnistes' => count($equipe),
            ],
        ], 'public');
    }
}
