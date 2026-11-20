<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Nutritionniste;
use App\Models\NutritionnisteChef;
use App\Models\Utilisateur;

/**
 * Gestion des comptes des nutritionnistes (réservée au chef ; le routeur
 * l'a déjà vérifié). On ne supprime jamais un compte : on le désactive (RG06).
 */
final class NutritionnisteController extends Controller
{
    /** Filtres d'état acceptés dans la liste : valeur de l'URL => valeur pour le modèle. */
    private const ETATS = ['actif' => true, 'inactif' => false, '' => null];

    /** Liste avec recherche, filtre d'état et pagination. */
    public function liste(): void
    {
        $recherche = trim((string) ($_GET['q'] ?? ''));
        $etat = (string) ($_GET['etat'] ?? '');
        if (!array_key_exists($etat, self::ETATS)) {
            $etat = '';
        }
        $page = $this->pageDepuisUrl();

        $total = Nutritionniste::compterRecherche($recherche, self::ETATS[$etat]);
        $nbPages = max(1, (int) ceil($total / ELEMENTS_PAR_PAGE));
        $page = min($page, $nbPages);

        $this->render('nutritionnistes/liste', [
            'titre' => 'Nutritionnistes',
            'nutritionnistes' => Nutritionniste::rechercher($recherche, self::ETATS[$etat], $page),
            'recherche' => $recherche,
            'etat' => $etat,
            'total' => $total,
            'pagination' => [
                'page' => $page,
                'nbPages' => $nbPages,
                'route' => 'nutritionnistes/liste',
                'parametres' => array_filter(['q' => $recherche, 'etat' => $etat]),
            ],
        ]);
    }

    /** Fiche d'un nutritionniste. */
    public function voir(): void
    {
        $nutritionniste = $this->trouverNutritionniste($this->idDepuisUrl());
        $this->render('nutritionnistes/voir', [
            'titre' => $nutritionniste->getNomComplet(),
            'nutritionniste' => $nutritionniste,
        ]);
    }

    /** Formulaire de création. */
    public function creer(): void
    {
        $this->afficherFormulaire(null, [], []);
    }

    /** Enregistre un nouveau nutritionniste (POST). */
    public function enregistrer(): void
    {
        $this->requirePost();
        $donnees = $this->lireFormulaire();

        $validation = $this->valider($donnees, null)
            ->obligatoire('mot_de_passe', 'Le mot de passe provisoire')
            ->motDePasse('mot_de_passe')
            ->identique('mot_de_passe', 'confirmation', 'Les deux mots de passe ne sont pas identiques.');

        if (!$validation->estValide()) {
            $this->afficherFormulaire(null, $donnees, $validation->getErreurs());
            return;
        }

        $nutritionniste = $this->chef()->ajouterNutritionniste($donnees, (string) $_POST['mot_de_passe']);
        Flash::succes('Le compte de ' . $nutritionniste->getNomComplet() . ' a été créé. '
            . 'Communiquez-lui son mot de passe provisoire.');
        $this->redirect('nutritionnistes/voir', ['id' => $nutritionniste->getId()]);
    }

    /** Formulaire de modification. */
    public function modifier(): void
    {
        $nutritionniste = $this->trouverNutritionniste($this->idDepuisUrl());
        $this->afficherFormulaire($nutritionniste, [
            'nom' => $nutritionniste->getNom(),
            'prenom' => $nutritionniste->getPrenom(),
            'email' => $nutritionniste->getEmail(),
            'telephone' => $nutritionniste->getTelephone() ?? '',
            'specialite' => $nutritionniste->getSpecialite() ?? '',
        ], []);
    }

    /** Enregistre les modifications (POST). */
    public function mettreAJour(): void
    {
        $this->requirePost();
        $nutritionniste = $this->trouverNutritionniste($this->idDepuisUrl());
        $donnees = $this->lireFormulaire();

        $validation = $this->valider($donnees, $nutritionniste->getId());
        if (!$validation->estValide()) {
            $this->afficherFormulaire($nutritionniste, $donnees, $validation->getErreurs());
            return;
        }

        $this->chef()->modifierNutritionniste($nutritionniste, $donnees);
        Flash::succes('Les informations de ' . $nutritionniste->getNomComplet() . ' ont été enregistrées.');
        $this->redirect('nutritionnistes/voir', ['id' => $nutritionniste->getId()]);
    }

    /** Réactive un compte (POST). */
    public function activer(): void
    {
        $this->requirePost();
        $nutritionniste = $this->trouverNutritionniste($this->idDepuisUrl());
        $this->chef()->activerCompte($nutritionniste);
        Flash::succes('Le compte de ' . $nutritionniste->getNomComplet() . ' est de nouveau actif.');
        $this->redirect('nutritionnistes/voir', ['id' => $nutritionniste->getId()]);
    }

    /** Désactive un compte (POST) : la personne ne peut plus se connecter (RG06). */
    public function desactiver(): void
    {
        $this->requirePost();
        $nutritionniste = $this->trouverNutritionniste($this->idDepuisUrl());
        try {
            $this->chef()->desactiverCompte($nutritionniste);
            Flash::succes('Le compte de ' . $nutritionniste->getNomComplet() . ' a été désactivé. '
                . 'Son historique est conservé.');
        } catch (\LogicException $e) {
            Flash::erreur($e->getMessage());
        }
        $this->redirect('nutritionnistes/voir', ['id' => $nutritionniste->getId()]);
    }

    // ------------------------------------------------------------------
    // Outils internes
    // ------------------------------------------------------------------

    /** Le chef connecté (le routeur garantit le rôle). */
    private function chef(): NutritionnisteChef
    {
        $chef = $this->getUtilisateur();
        if (!$chef instanceof NutritionnisteChef) {
            $this->afficherErreur(403);
        }
        return $chef;
    }

    /**
     * Charge un nutritionniste (pas le chef, pas un patient) ; sinon page 404.
     */
    private function trouverNutritionniste(int $id): Nutritionniste
    {
        $utilisateur = Utilisateur::trouverParId($id);
        if ($utilisateur === null || $utilisateur->getRole() !== Utilisateur::ROLE_NUTRITIONNISTE) {
            $this->afficherErreur(404);
        }
        return $utilisateur;
    }

    /** Champs texte du formulaire (le mot de passe est lu à part, jamais réaffiché). */
    private function lireFormulaire(): array
    {
        $donnees = [];
        foreach (['nom', 'prenom', 'email', 'telephone', 'specialite'] as $champ) {
            $donnees[$champ] = trim((string) ($_POST[$champ] ?? ''));
        }
        return $donnees;
    }

    /** Règles communes à la création et à la modification. */
    private function valider(array $donnees, ?int $id): Validator
    {
        return (new Validator($donnees + $_POST))
            ->obligatoire('nom', 'Le nom')->longueurMax('nom', 100)
            ->obligatoire('prenom', 'Le prénom')->longueurMax('prenom', 100)
            ->obligatoire('email', "L'e-mail")->email('email')->longueurMax('email', 190)
            ->unique('email', 'utilisateur', 'email', 'Cette adresse e-mail est déjà utilisée par un autre compte.', $id)
            ->telephone('telephone')
            ->longueurMax('specialite', 150);
    }

    private function afficherFormulaire(?Nutritionniste $nutritionniste, array $valeurs, array $erreurs): void
    {
        $this->render('nutritionnistes/formulaire', [
            'titre' => $nutritionniste === null ? 'Nouveau nutritionniste' : 'Modifier ' . $nutritionniste->getNomComplet(),
            'nutritionniste' => $nutritionniste,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
        ]);
    }
}
