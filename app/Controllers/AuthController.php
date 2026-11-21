<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Programme;
use App\Models\Utilisateur;

/**
 * Connexion et déconnexion.
 */
final class AuthController extends Controller
{
    /** Message unique en cas d'échec : on ne dit pas si c'est l'e-mail ou le mot de passe qui est faux. */
    private const ERREUR_CONNEXION = 'E-mail ou mot de passe incorrect.';

    /**
     * GET : affiche le formulaire de connexion.
     * POST : vérifie les identifiants, ouvre la session et redirige selon le rôle.
     */
    public function connexion(): void
    {
        // Déjà connecté : inutile de revoir le formulaire.
        if (Auth::estConnecte()) {
            $this->redirect(Auth::routeAccueil());
        }

        $email = '';
        $erreur = null;

        if ($this->estPost()) {
            $this->requirePost();
            $email = trim((string) ($_POST['email'] ?? ''));
            $motDePasse = (string) ($_POST['mot_de_passe'] ?? '');

            $validation = (new Validator(['email' => $email, 'mot_de_passe' => $motDePasse]))
                ->obligatoire('email', "L'e-mail")
                ->obligatoire('mot_de_passe', 'Le mot de passe');

            $utilisateur = $validation->estValide() ? Utilisateur::seConnecter($email, $motDePasse) : null;

            if ($utilisateur !== null) {
                Auth::connecter($utilisateur);
                // RG10 : les programmes dont la date de fin est passée deviennent « terminés »
                // (diagramme de séquence « Authentification »).
                Programme::mettreAJourStatuts();
                Flash::succes('Bienvenue, ' . $utilisateur->getPrenom() . ' !');
                $this->redirect(Auth::routeAccueil());
            }
            $erreur = $validation->estValide() ? self::ERREUR_CONNEXION : 'Saisissez votre e-mail et votre mot de passe.';
        }

        $this->render('auth/connexion', [
            'titre' => 'Connexion',
            'email' => $email,
            'erreur' => $erreur,
        ], 'connexion');
    }

    /** Déconnexion (POST + jeton CSRF, pour qu'un lien piégé ne puisse pas déconnecter). */
    public function deconnexion(): void
    {
        $this->requirePost();
        Auth::deconnecter();
        Flash::info('Vous êtes déconnecté. À bientôt !');
        $this->redirect('auth/connexion');
    }
}
