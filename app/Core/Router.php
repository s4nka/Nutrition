<?php

declare(strict_types=1);

namespace App\Core;

use App\Controllers\AccueilController;
use App\Controllers\AlimentController;
use App\Controllers\AllergeneController;
use App\Controllers\AuthController;
use App\Controllers\InscriptionController;
use App\Controllers\CategorieAlimentController;
use App\Controllers\CompteController;
use App\Controllers\DemandeController;
use App\Controllers\NutrimentController;
use App\Controllers\PatientController;
use App\Controllers\ProgrammeController;
use App\Controllers\PropositionController;
use App\Controllers\RechercheController;
use App\Controllers\RecetteController;
use App\Controllers\SuiviController;
use App\Controllers\EspacePatientController;
use App\Controllers\ErreurController;
use App\Controllers\ExclusionController;
use App\Controllers\NutritionnisteController;
use App\Controllers\TableauDeBordController;

/**
 * Routeur : associe chaque route (?route=module/action) à une méthode
 * de contrôleur et vérifie le rôle de l'utilisateur avant de l'appeler.
 *
 * Toutes les routes sont écrites explicitement dans ROUTES : on voit d'un
 * coup d'œil ce que l'application expose et qui y a droit.
 */
final class Router
{
    private const CHEF = 'chef';
    private const NUTRITIONNISTE = 'nutritionniste';
    private const PATIENT = 'patient';

    /** Valeur de la 3e colonne pour une route accessible sans être connecté. */
    private const PUBLIQUE = null;

    /**
     * route => [classe du contrôleur, méthode, rôles autorisés (null = publique)]
     */
    private const ROUTES = [
        // Pages publiques (phase 8B) : présentation de la clinique et inscription en ligne.
        // Un utilisateur déjà connecté est renvoyé vers sa page d'accueil (dans le contrôleur).
        'accueil/index' => [AccueilController::class, 'index', self::PUBLIQUE],
        // Phase 8F : plats de la bibliothèque et apports par portion (démonstration de la page d'accueil).
        'accueil/plats-json' => [AccueilController::class, 'platsJson', self::PUBLIQUE],
        'inscription/formulaire' => [InscriptionController::class, 'formulaire', self::PUBLIQUE],
        'inscription/enregistrer' => [InscriptionController::class, 'enregistrer', self::PUBLIQUE],

        // Authentification
        'auth/connexion' => [AuthController::class, 'connexion', self::PUBLIQUE],
        'auth/deconnexion' => [AuthController::class, 'deconnexion', [self::CHEF, self::NUTRITIONNISTE, self::PATIENT]],

        // Mon compte (tous les rôles)
        'compte/index' => [CompteController::class, 'index', [self::CHEF, self::NUTRITIONNISTE, self::PATIENT]],
        'compte/mot-de-passe' => [CompteController::class, 'motDePasse', [self::CHEF, self::NUTRITIONNISTE, self::PATIENT]],
        // Phase 8D : le patient déclare SES allergies et exclusions dans « Mon compte ».
        'compte/exclusions' => [CompteController::class, 'exclusions', [self::PATIENT]],
        // Phase 8F : visite guidée de l'espace patient vue ou passée.
        'compte/tour-vu-json' => [CompteController::class, 'tourVuJson', [self::PATIENT]],

        // Phase 8D : suggestions de la saisie par étiquettes (familles d'allergènes puis aliments).
        // Utilisateurs connectés, et visiteur qui a ouvert le formulaire d'inscription : la route est
        // donc « publique » pour le routeur, et le contrôleur fait la vérification lui-même.
        'exclusions/suggestions-json' => [ExclusionController::class, 'suggestionsJson', self::PUBLIQUE],

        // Tableau de bord de l'équipe
        'tableau-de-bord/index' => [TableauDeBordController::class, 'index', [self::CHEF, self::NUTRITIONNISTE]],

        // Gestion des nutritionnistes (chef uniquement)
        'nutritionnistes/liste' => [NutritionnisteController::class, 'liste', [self::CHEF]],
        'nutritionnistes/voir' => [NutritionnisteController::class, 'voir', [self::CHEF]],
        'nutritionnistes/creer' => [NutritionnisteController::class, 'creer', [self::CHEF]],
        'nutritionnistes/enregistrer' => [NutritionnisteController::class, 'enregistrer', [self::CHEF]],
        'nutritionnistes/modifier' => [NutritionnisteController::class, 'modifier', [self::CHEF]],
        'nutritionnistes/mettre-a-jour' => [NutritionnisteController::class, 'mettreAJour', [self::CHEF]],
        'nutritionnistes/activer' => [NutritionnisteController::class, 'activer', [self::CHEF]],
        'nutritionnistes/desactiver' => [NutritionnisteController::class, 'desactiver', [self::CHEF]],

        // Aliments (équipe) — les droits fins (aliment Ciqual, auteur) sont vérifiés dans le contrôleur
        'aliments/liste' => [AlimentController::class, 'liste', [self::CHEF, self::NUTRITIONNISTE]],
        'aliments/voir' => [AlimentController::class, 'voir', [self::CHEF, self::NUTRITIONNISTE]],
        'aliments/creer' => [AlimentController::class, 'creer', [self::CHEF, self::NUTRITIONNISTE]],
        'aliments/enregistrer' => [AlimentController::class, 'enregistrer', [self::CHEF, self::NUTRITIONNISTE]],
        'aliments/modifier' => [AlimentController::class, 'modifier', [self::CHEF, self::NUTRITIONNISTE]],
        'aliments/mettre-a-jour' => [AlimentController::class, 'mettreAJour', [self::CHEF, self::NUTRITIONNISTE]],
        'aliments/supprimer' => [AlimentController::class, 'supprimer', [self::CHEF, self::NUTRITIONNISTE]],
        'aliments/recherche-json' => [AlimentController::class, 'rechercheJson', [self::CHEF, self::NUTRITIONNISTE]],

        // Recettes (équipe) — modifier / supprimer : auteur ou chef, vérifié dans le contrôleur
        'recettes/liste' => [RecetteController::class, 'liste', [self::CHEF, self::NUTRITIONNISTE]],
        'recettes/voir' => [RecetteController::class, 'voir', [self::CHEF, self::NUTRITIONNISTE]],
        'recettes/creer' => [RecetteController::class, 'creer', [self::CHEF, self::NUTRITIONNISTE]],
        'recettes/enregistrer' => [RecetteController::class, 'enregistrer', [self::CHEF, self::NUTRITIONNISTE]],
        'recettes/modifier' => [RecetteController::class, 'modifier', [self::CHEF, self::NUTRITIONNISTE]],
        'recettes/mettre-a-jour' => [RecetteController::class, 'mettreAJour', [self::CHEF, self::NUTRITIONNISTE]],
        'recettes/dupliquer' => [RecetteController::class, 'dupliquer', [self::CHEF, self::NUTRITIONNISTE]],
        'recettes/supprimer' => [RecetteController::class, 'supprimer', [self::CHEF, self::NUTRITIONNISTE]],
        'recettes/calcul-json' => [RecetteController::class, 'calculJson', [self::CHEF, self::NUTRITIONNISTE]],
        // Phase 8F : aperçu d'une recette au survol de son nom (bibliothèque partagée de l'équipe).
        'recettes/apercu-json' => [RecetteController::class, 'apercuJson', [self::CHEF, self::NUTRITIONNISTE]],

        // Recherche de repas par critères nutritionnels (équipe)
        'recherche/repas' => [RechercheController::class, 'repas', [self::CHEF, self::NUTRITIONNISTE]],
        // Phase 8F : palette de commandes (Ctrl+K) : patients (RG15), recettes, aliments.
        'recherche/palette-json' => [RechercheController::class, 'paletteJson', [self::CHEF, self::NUTRITIONNISTE]],

        // Dossiers patients (équipe) — accès au dossier : nutritionniste actuel du patient ou chef (RG15)
        'patients/liste' => [PatientController::class, 'liste', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/voir' => [PatientController::class, 'voir', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/creer' => [PatientController::class, 'creer', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/enregistrer' => [PatientController::class, 'enregistrer', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/identifiants' => [PatientController::class, 'identifiants', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/modifier' => [PatientController::class, 'modifier', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/mettre-a-jour' => [PatientController::class, 'mettreAJour', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/desactiver' => [PatientController::class, 'desactiver', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/reactiver' => [PatientController::class, 'reactiver', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/reinitialiser-mot-de-passe' => [PatientController::class, 'reinitialiserMotDePasse', [self::CHEF, self::NUTRITIONNISTE]],
        'patients/reaffecter' => [PatientController::class, 'reaffecter', [self::CHEF]],
        'patients/mot-de-passe-json' => [PatientController::class, 'motDePasseJson', [self::CHEF, self::NUTRITIONNISTE]],

        // Programmes alimentaires (équipe) — accès : nutritionniste ACTUEL du patient ou chef (RG15),
        // vérifié dans le contrôleur pour chaque programme et chaque repas
        'programmes/liste' => [ProgrammeController::class, 'liste', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/creer' => [ProgrammeController::class, 'creer', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/enregistrer' => [ProgrammeController::class, 'enregistrer', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/voir' => [ProgrammeController::class, 'voir', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/modifier' => [ProgrammeController::class, 'modifier', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/mettre-a-jour' => [ProgrammeController::class, 'mettreAJour', [self::CHEF, self::NUTRITIONNISTE]],
        // Phase 8C : le nutritionniste PROPOSE ; aucune route ne lui permet de rendre un programme actif.
        'programmes/proposer' => [ProgrammeController::class, 'proposer', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/retirer-proposition' => [ProgrammeController::class, 'retirerProposition', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/terminer' => [ProgrammeController::class, 'terminer', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/supprimer' => [ProgrammeController::class, 'supprimer', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/semaine-json' => [ProgrammeController::class, 'semaineJson', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/recettes-json' => [ProgrammeController::class, 'recettesJson', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/ajouter-repas-json' => [ProgrammeController::class, 'ajouterRepasJson', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/modifier-repas-json' => [ProgrammeController::class, 'modifierRepasJson', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/retirer-repas-json' => [ProgrammeController::class, 'retirerRepasJson', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/copier-jour-json' => [ProgrammeController::class, 'copierJourJson', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/copier-semaine-json' => [ProgrammeController::class, 'copierSemaineJson', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/vider-jour-json' => [ProgrammeController::class, 'viderJourJson', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/conflits-json' => [ProgrammeController::class, 'conflitsJson', [self::CHEF, self::NUTRITIONNISTE]],
        'programmes/suivi' => [ProgrammeController::class, 'suivi', [self::CHEF, self::NUTRITIONNISTE]],

        // Paramètres (chef uniquement) : nutriments suivis et catégories d'aliments
        'nutriments/liste' => [NutrimentController::class, 'liste', [self::CHEF]],
        'nutriments/creer' => [NutrimentController::class, 'creer', [self::CHEF]],
        'nutriments/enregistrer' => [NutrimentController::class, 'enregistrer', [self::CHEF]],
        'nutriments/modifier' => [NutrimentController::class, 'modifier', [self::CHEF]],
        'nutriments/mettre-a-jour' => [NutrimentController::class, 'mettreAJour', [self::CHEF]],
        'categories-aliments/liste' => [CategorieAlimentController::class, 'liste', [self::CHEF]],
        'categories-aliments/enregistrer' => [CategorieAlimentController::class, 'enregistrer', [self::CHEF]],
        'categories-aliments/renommer' => [CategorieAlimentController::class, 'renommer', [self::CHEF]],
        'categories-aliments/supprimer' => [CategorieAlimentController::class, 'supprimer', [self::CHEF]],
        // Phase 8D : familles d'allergènes et leurs aliments (chef)
        'allergenes/liste' => [AllergeneController::class, 'liste', [self::CHEF]],
        'allergenes/creer' => [AllergeneController::class, 'creer', [self::CHEF]],
        'allergenes/enregistrer' => [AllergeneController::class, 'enregistrer', [self::CHEF]],
        'allergenes/voir' => [AllergeneController::class, 'voir', [self::CHEF]],
        'allergenes/modifier' => [AllergeneController::class, 'modifier', [self::CHEF]],
        'allergenes/mettre-a-jour' => [AllergeneController::class, 'mettreAJour', [self::CHEF]],
        'allergenes/supprimer' => [AllergeneController::class, 'supprimer', [self::CHEF]],
        'allergenes/ajouter-aliment' => [AllergeneController::class, 'ajouterAliment', [self::CHEF]],
        'allergenes/retirer-aliment' => [AllergeneController::class, 'retirerAliment', [self::CHEF]],
        'allergenes/apercu-mot-cle-json' => [AllergeneController::class, 'apercuMotCleJson', [self::CHEF]],
        'allergenes/ajouter-aliments' => [AllergeneController::class, 'ajouterAliments', [self::CHEF]],

        // Espace patient — chaque programme et chaque repas : ceux du patient connecté, jamais un brouillon.
        // RG22 : un patient sans nutritionniste (inscription en ligne en attente ou refusée) est
        // renvoyé vers « patient/bienvenue » par EspacePatientController et SuiviController.
        'patient/bienvenue' => [EspacePatientController::class, 'bienvenue', [self::PATIENT]],
        'patient/aujourdhui' => [EspacePatientController::class, 'aujourdhui', [self::PATIENT]],
        'patient/programme' => [EspacePatientController::class, 'programme', [self::PATIENT]],
        'patient/repas' => [EspacePatientController::class, 'repas', [self::PATIENT]],
        'patient/historique' => [EspacePatientController::class, 'historique', [self::PATIENT]],
        'suivi/enregistrer-json' => [SuiviController::class, 'enregistrerJson', [self::PATIENT]],

        // Phase 8C : examen d'un programme proposé ; SEUL le patient l'accepte (le programme devient alors actif).
        'patient/programme-propose' => [PropositionController::class, 'voir', [self::PATIENT]],
        'patient/signaler-repas-json' => [PropositionController::class, 'signalerJson', [self::PATIENT]],
        'patient/annuler-signalement-json' => [PropositionController::class, 'annulerSignalementJson', [self::PATIENT]],
        'patient/accepter-programme' => [PropositionController::class, 'accepter', [self::PATIENT]],
        'patient/demander-modifications' => [PropositionController::class, 'demanderModifications', [self::PATIENT]],

        // Demandes des patients au nutritionniste chef — RG18 : confidentielles.
        // Le patient ne voit que les siennes ; seul le chef les traite ; un nutritionniste
        // n'a accès à AUCUNE de ces routes (403 par le routeur).
        'patient/demandes' => [DemandeController::class, 'mesDemandes', [self::PATIENT]],
        'patient/nouvelle-demande' => [DemandeController::class, 'nouvelle', [self::PATIENT]],
        'patient/envoyer-demande' => [DemandeController::class, 'envoyer', [self::PATIENT]],
        'demandes/liste' => [DemandeController::class, 'liste', [self::CHEF]],
        'demandes/voir' => [DemandeController::class, 'voir', [self::CHEF]],
        'demandes/accepter' => [DemandeController::class, 'accepter', [self::CHEF]],
        'demandes/refuser' => [DemandeController::class, 'refuser', [self::CHEF]],
    ];

    /**
     * Traite la requête : trouve la route, contrôle l'accès, appelle l'action.
     */
    public static function dispatch(string $route): void
    {
        $route = trim($route, '/');

        // Les routes « …-json » sont appelées par fetch() : on répond en JSON (401 / 403)
        // au lieu de rediriger vers une page HTML.
        $routeJson = str_ends_with($route, '-json');

        // Session expirée par inactivité : retour à la connexion avec un message.
        if (!Auth::verifierInactivite()) {
            if ($routeJson) {
                self::repondreJson(401, 'Votre session a expiré. Reconnectez-vous.');
            }
            Flash::info('Votre session a expiré après une période d\'inactivité. Veuillez vous reconnecter.');
            self::rediriger('auth/connexion');
        }

        // Adresse de base (sans route) : page d'accueil publique pour un visiteur,
        // page d'accueil de son espace pour un utilisateur connecté.
        if ($route === '') {
            self::rediriger(Auth::routeAccueil());
        }

        if (!isset(self::ROUTES[$route])) {
            (new ErreurController())->afficherErreur(404);
        }

        [$classe, $methode, $roles] = self::ROUTES[$route];

        if ($roles !== self::PUBLIQUE) {
            if (!Auth::estConnecte()) {
                if ($routeJson) {
                    self::repondreJson(401, 'Votre session a expiré. Reconnectez-vous.');
                }
                Flash::info('Veuillez vous connecter pour accéder à cette page.');
                self::rediriger('auth/connexion');
            }
            if (!Auth::aRole($roles)) {
                if ($routeJson) {
                    self::repondreJson(403, 'Accès refusé.');
                }
                (new ErreurController())->afficherErreur(403);
            }
        }

        (new $classe())->$methode();
    }

    /** Indique si une route existe (utile pour n'afficher que les liens valides). */
    public static function existe(string $route): bool
    {
        return isset(self::ROUTES[$route]);
    }

    private static function repondreJson(int $statut, string $message): void
    {
        http_response_code($statut);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erreur' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private static function rediriger(string $route): void
    {
        header('Location: ' . url($route));
        exit;
    }
}
