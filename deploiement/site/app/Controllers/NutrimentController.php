<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Nutriment;

/**
 * Paramètres : nutriments suivis (réservé au chef).
 * Le code d'un nutriment est fixé à la création et ne change plus.
 */
final class NutrimentController extends Controller
{
    public function liste(): void
    {
        $this->render('nutriments/liste', [
            'titre' => 'Nutriments suivis',
            'nutriments' => Nutriment::trouverTous(),
        ]);
    }

    public function creer(): void
    {
        $this->afficherFormulaire(null, ['ordre' => (string) Nutriment::ordreSuivant(), 'unite' => 'mg', 'principal' => '0'], []);
    }

    /** Ajoute un nutriment (POST) : les aliments existants reçoivent une valeur inconnue. */
    public function enregistrer(): void
    {
        $this->requirePost();
        $donnees = $this->lireFormulaire();
        $donnees['code'] = mb_strtolower(trim((string) ($_POST['code'] ?? '')));

        $validation = $this->valider($donnees)
            ->obligatoire('code', 'Le code')
            ->unique('code', 'nutriment', 'code', 'Ce code est déjà utilisé par un autre nutriment.');
        if ($donnees['code'] !== '' && !preg_match('/^[a-z][a-z0-9_]{1,29}$/', $donnees['code'])) {
            $validation->ajouterErreur('code', 'Le code doit commencer par une lettre et ne contenir que des lettres minuscules sans accent, des chiffres et « _ » (2 à 30 caractères).');
        }
        if (!$validation->estValide()) {
            $this->afficherFormulaire(null, $donnees, $validation->getErreurs());
            return;
        }

        $nutriment = new Nutriment();
        $nutriment->setCode($donnees['code']);
        $this->appliquerDonnees($nutriment, $donnees);
        $nutriment->enregistrer();
        Flash::succes('Le nutriment « ' . $nutriment->getNom() . ' » a été ajouté. Sa valeur est inconnue pour les aliments existants.');
        $this->redirect('nutriments/liste');
    }

    public function modifier(): void
    {
        $nutriment = $this->trouverNutriment();
        $this->afficherFormulaire($nutriment, [
            'nom' => $nutriment->getNom(),
            'unite' => $nutriment->getUnite(),
            'ordre' => (string) $nutriment->getOrdre(),
            'principal' => $nutriment->estPrincipal() ? '1' : '0',
        ], []);
    }

    /** Enregistre les modifications (POST) ; le code n'est jamais modifié. */
    public function mettreAJour(): void
    {
        $this->requirePost();
        $nutriment = $this->trouverNutriment();
        $donnees = $this->lireFormulaire();
        $validation = $this->valider($donnees);
        if (!$validation->estValide()) {
            $this->afficherFormulaire($nutriment, $donnees, $validation->getErreurs());
            return;
        }
        $this->appliquerDonnees($nutriment, $donnees);
        $nutriment->enregistrer();
        Flash::succes('Le nutriment « ' . $nutriment->getNom() . ' » a été modifié.');
        $this->redirect('nutriments/liste');
    }

    private function trouverNutriment(): Nutriment
    {
        $nutriment = Nutriment::trouverParId($this->idDepuisUrl());
        if ($nutriment === null) {
            $this->afficherErreur(404);
        }
        return $nutriment;
    }

    private function lireFormulaire(): array
    {
        return [
            'nom' => trim((string) ($_POST['nom'] ?? '')),
            'unite' => trim((string) ($_POST['unite'] ?? '')),
            'ordre' => trim((string) ($_POST['ordre'] ?? '')),
            'principal' => ($_POST['principal'] ?? '0') === '1' ? '1' : '0',
        ];
    }

    private function valider(array $donnees): Validator
    {
        $v = (new Validator($donnees))
            ->obligatoire('nom', 'Le nom')->longueurMax('nom', 100)
            ->obligatoire('unite', "L'unité")->dansListe('unite', Nutriment::UNITES)
            ->obligatoire('ordre', "L'ordre d'affichage")->entre('ordre', 0, 999);
        if ($donnees['ordre'] !== '' && !ctype_digit($donnees['ordre'])) {
            $v->ajouterErreur('ordre', "L'ordre d'affichage doit être un nombre entier.");
        }
        return $v;
    }

    private function appliquerDonnees(Nutriment $nutriment, array $donnees): void
    {
        $nutriment->setNom($donnees['nom']);
        $nutriment->setUnite($donnees['unite']);
        $nutriment->setOrdre((int) $donnees['ordre']);
        $nutriment->setPrincipal($donnees['principal'] === '1');
    }

    private function afficherFormulaire(?Nutriment $nutriment, array $valeurs, array $erreurs): void
    {
        $this->render('nutriments/formulaire', [
            'titre' => $nutriment === null ? 'Nouveau nutriment' : 'Modifier « ' . $nutriment->getNom() . ' »',
            'nutriment' => $nutriment,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
        ]);
    }
}
