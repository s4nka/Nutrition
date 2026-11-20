<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Validator;

/**
 * « Mon compte » : informations de l'utilisateur connecté et changement
 * de mot de passe. Accessible à tous les rôles.
 */
final class CompteController extends Controller
{
    /** Affiche les informations du compte et le formulaire de mot de passe. */
    public function index(): void
    {
        $this->afficherPage([]);
    }

    /** Traite le changement de mot de passe (POST). */
    public function motDePasse(): void
    {
        $this->requirePost();
        $utilisateur = $this->getUtilisateur();

        $validation = (new Validator($_POST))
            ->obligatoire('ancien', 'Le mot de passe actuel')
            ->obligatoire('nouveau', 'Le nouveau mot de passe')
            ->motDePasse('nouveau')
            ->obligatoire('confirmation', 'La confirmation')
            ->identique('nouveau', 'confirmation', 'Les deux mots de passe ne sont pas identiques.');

        $ancien = (string) ($_POST['ancien'] ?? '');
        $nouveau = (string) ($_POST['nouveau'] ?? '');

        if ($ancien !== '' && !$utilisateur->verifierMotDePasse($ancien)) {
            $validation->ajouterErreur('ancien', 'Le mot de passe actuel est incorrect.');
        }
        if ($ancien !== '' && $ancien === $nouveau) {
            $validation->ajouterErreur('nouveau', "Le nouveau mot de passe doit être différent de l'actuel.");
        }

        if (!$validation->estValide()) {
            // Les mots de passe ne sont jamais réaffichés dans le formulaire.
            $this->afficherPage($validation->getErreurs());
            return;
        }

        $utilisateur->changerMotDePasse($ancien, $nouveau);
        Flash::succes('Votre mot de passe a été modifié.');
        $this->redirect('compte/index');
    }

    private function afficherPage(array $erreurs): void
    {
        $this->render('compte/index', [
            'titre' => 'Mon compte',
            'erreurs' => $erreurs,
        ]);
    }
}
