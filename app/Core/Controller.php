<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Demande;
use App\Models\Utilisateur;

/**
 * Contrôleur de base : affichage des vues, redirections, contrôle d'accès
 * et réponses JSON. Chaque module a son contrôleur qui en hérite.
 *
 * Les contrôleurs restent « minces » : ils lisent la requête, valident,
 * appellent les modèles et choisissent la vue. Ni SQL ni calcul métier ici.
 */
abstract class Controller
{
    /**
     * Affiche une vue dans un gabarit (layout).
     *
     * @param string      $vue     chemin sous app/Views, sans « .php » (ex. 'nutritionnistes/liste')
     * @param array       $donnees variables transmises à la vue
     * @param string|null $gabarit 'nutritionniste', 'patient' ou 'connexion' ; null = selon le rôle connecté
     */
    protected function render(string $vue, array $donnees = [], ?string $gabarit = null): void
    {
        $gabarit = $gabarit ?? $this->gabaritParDefaut();

        // Les clés du tableau deviennent des variables de la vue ($titre, $nutritionnistes…).
        extract($donnees, EXTR_SKIP);
        $utilisateurConnecte = Auth::utilisateur();
        // Chef : nombre de demandes de patients en attente (badge du menu « Demandes »,
        // indicateur du tableau de bord). Les autres rôles ne le voient jamais (RG18).
        $nbDemandesEnAttente = Auth::role() === Utilisateur::ROLE_CHEF ? Demande::compterEnAttente() : 0;

        // La vue est produite d'abord, puis insérée dans le gabarit ($contenu).
        ob_start();
        require RACINE . '/app/Views/' . $vue . '.php';
        $contenu = ob_get_clean();

        require RACINE . '/app/Views/layouts/' . $gabarit . '.php';
    }

    /** Redirige vers une route, puis arrête le script. */
    protected function redirect(string $route, array $parametres = []): void
    {
        header('Location: ' . url($route, $parametres));
        exit;
    }

    /** Renvoie une réponse JSON (pour les appels fetch()), puis arrête le script. */
    protected function json(array $donnees, int $statut = 200): void
    {
        http_response_code($statut);
        header('Content-Type: application/json; charset=utf-8');
        // JSON_HEX_TAG / JSON_HEX_AMP : « < », « > » et « & » écrits <… (défense en profondeur :
        // même affichée par erreur comme du HTML, une réponse ne peut pas contenir de balise).
        echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
        exit;
    }

    /** Utilisateur connecté (null sur la page de connexion). */
    protected function getUtilisateur(): ?Utilisateur
    {
        return Auth::utilisateur();
    }

    /**
     * Vérifie que l'utilisateur connecté a l'un des rôles donnés ; sinon page 403.
     * Le routeur le fait déjà pour chaque route : cette méthode sert aux contrôles
     * plus fins à l'intérieur d'une action.
     */
    protected function requireRole(string ...$roles): void
    {
        if (!Auth::aRole($roles)) {
            $this->afficherErreur(403);
        }
    }

    /**
     * Exige une requête POST munie d'un jeton CSRF valide.
     * À appeler au début de toute action qui modifie des données.
     */
    protected function requirePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Allow: POST');
            $this->afficherErreur(405);
        }
        if (!Csrf::verifier()) {
            if ($this->attendJson()) {
                $this->json(['erreur' => 'Jeton de sécurité invalide. Rechargez la page.'], 403);
            }
            $this->afficherErreur(403, 'Le formulaire a expiré ou ne provient pas de l\'application. '
                . 'Revenez à la page précédente, rechargez-la et réessayez.');
        }
    }

    /** La requête vient-elle de fetch() et attend-elle du JSON ? */
    protected function attendJson(): bool
    {
        return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    }

    /** Est-ce une requête POST ? */
    protected function estPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    /** Lit un identifiant entier positif dans l'URL (?id=…) ; sinon page 404. */
    protected function idDepuisUrl(string $nom = 'id'): int
    {
        $id = filter_var($_GET[$nom] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || $id === null) {
            $this->afficherErreur(404);
        }
        return $id;
    }

    /** Numéro de page demandé (?page=…), au moins 1. */
    protected function pageDepuisUrl(): int
    {
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $page === false ? 1 : $page;
    }

    /**
     * Affiche une page d'erreur (403, 404, 405) dans le bon gabarit, puis arrête le script.
     */
    public function afficherErreur(int $code, ?string $message = null): void
    {
        http_response_code($code);
        $titres = [
            403 => 'Accès refusé',
            404 => 'Page introuvable',
            405 => 'Action non autorisée',
        ];
        $this->render('erreurs/erreur', [
            'titre' => $titres[$code] ?? 'Erreur',
            'code' => $code,
            'message' => $message,
        ], Auth::estConnecte() ? null : 'connexion');
        exit;
    }

    /** Gabarit selon le rôle : espace patient, espace équipe, ou page de connexion. */
    private function gabaritParDefaut(): string
    {
        return match (Auth::role()) {
            Utilisateur::ROLE_PATIENT => 'patient',
            Utilisateur::ROLE_CHEF, Utilisateur::ROLE_NUTRITIONNISTE => 'nutritionniste',
            default => 'connexion',
        };
    }
}
