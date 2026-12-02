<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\CacheFichier;
use App\Core\Controller;
use App\Models\Aliment;
use App\Models\Nutritionniste;
use App\Models\Recette;
use App\Models\Vitrine;

/**
 * Page d'accueil publique de la clinique (phase 8B, interactive depuis la phase 8F) :
 * démonstration « Composez votre assiette », « Du plat aux chiffres », fonctionnalités,
 * plats analysés, fonctionnement, équipe, questions fréquentes, horaires et contact.
 *
 * Elle est visible sans être connecté. Un utilisateur connecté est renvoyé vers la
 * page d'accueil de son espace (comme avant la phase 8B).
 */
final class AccueilController extends Controller
{
    /** Durée du cache des données publiques (10 minutes) : une recette modifiée apparaît au plus tard 10 min après. */
    public const DUREE_CACHE = 600;

    /** Version du format des données en cache : à augmenter quand Vitrine change de forme (l'ancien cache est ignoré). */
    private const VERSION_CACHE = 'v3';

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
            // Phase 8E : compteurs animés (vrais nombres lus en base).
            'chiffres' => [
                'recettes' => Recette::compterRecherche('', null, null, null),
                'aliments' => Aliment::compterRecherche('', null, null),
                'nutritionnistes' => count($equipe),
            ],
            // Phase 8F : plats de la bibliothèque (démonstration, bandeau défilant) et détail du couscous.
            'plats' => self::plats(),
            'calcul' => CacheFichier::obtenir('accueil-calcul-couscous-' . self::VERSION_CACHE, self::DUREE_CACHE,
                fn (): array => Vitrine::detailCalcul('Couscous') ?? []),
            'scripts' => ['js/accueil.js'],
        ], 'public');
    }

    /**
     * Point d'accès public (GET) : plats de la bibliothèque et leurs apports par portion.
     * Aucune donnée personnelle (ni auteur, ni patient). Mis en cache 10 minutes.
     */
    public function platsJson(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            header('Allow: GET');
            $this->json(['erreur' => 'Méthode non autorisée.'], 405);
        }
        header('Cache-Control: public, max-age=300');
        $this->json(['plats' => self::plats()]);
    }

    /** Plats publics, lus dans le cache (ou calculés). */
    private static function plats(): array
    {
        return CacheFichier::obtenir('accueil-plats-' . self::VERSION_CACHE, self::DUREE_CACHE, fn (): array => Vitrine::plats());
    }
}
