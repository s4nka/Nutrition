<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\CategorieAliment;

/**
 * Paramètres : catégories d'aliments (réservé au chef).
 * Tout se fait sur une seule page : liste, ajout, renommage (fenêtre) et suppression.
 */
final class CategorieAlimentController extends Controller
{
    public function liste(): void
    {
        $this->afficherListe([], '');
    }

    /** Ajoute une catégorie (POST). */
    public function enregistrer(): void
    {
        $this->requirePost();
        $nom = trim((string) ($_POST['nom'] ?? ''));
        $validation = $this->valider($nom, null);
        if (!$validation->estValide()) {
            $this->afficherListe($validation->getErreurs(), $nom);
            return;
        }
        $categorie = new CategorieAliment();
        $categorie->setNom($nom);
        $categorie->enregistrer();
        Flash::succes('La catégorie « ' . $categorie->getNom() . ' » a été ajoutée.');
        $this->redirect('categories-aliments/liste');
    }

    /** Renomme une catégorie (POST). */
    public function renommer(): void
    {
        $this->requirePost();
        $categorie = $this->trouverCategorie();
        $nom = trim((string) ($_POST['nom'] ?? ''));
        $validation = $this->valider($nom, $categorie->getId());
        if (!$validation->estValide()) {
            Flash::erreur('Renommage impossible : ' . implode(' ', $validation->getErreurs()));
            $this->redirect('categories-aliments/liste');
        }
        $ancien = $categorie->getNom();
        $categorie->setNom($nom);
        $categorie->enregistrer();
        Flash::succes("La catégorie « $ancien » a été renommée en « {$categorie->getNom()} ».");
        $this->redirect('categories-aliments/liste');
    }

    /** Supprime une catégorie vide (POST). */
    public function supprimer(): void
    {
        $this->requirePost();
        $categorie = $this->trouverCategorie();
        try {
            $categorie->supprimer();
            Flash::succes('La catégorie « ' . $categorie->getNom() . ' » a été supprimée.');
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
        }
        $this->redirect('categories-aliments/liste');
    }

    private function trouverCategorie(): CategorieAliment
    {
        $categorie = CategorieAliment::trouverParId($this->idDepuisUrl());
        if ($categorie === null) {
            $this->afficherErreur(404);
        }
        return $categorie;
    }

    private function valider(string $nom, ?int $id): Validator
    {
        return (new Validator(['nom' => $nom]))
            ->obligatoire('nom', 'Le nom')->longueurMax('nom', 150)
            ->unique('nom', 'categorie_aliment', 'nom', 'Une catégorie porte déjà ce nom.', $id);
    }

    private function afficherListe(array $erreurs, string $nomSaisi): void
    {
        $this->render('categories-aliments/liste', [
            'titre' => 'Catégories d\'aliments',
            'categories' => CategorieAliment::trouverToutes(),
            'erreurs' => $erreurs,
            'nomSaisi' => $nomSaisi,
        ]);
    }
}
