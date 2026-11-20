<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Format;
use App\Core\Validator;
use App\Models\Aliment;
use App\Models\CategorieAliment;
use App\Models\Nutriment;

/**
 * Gestion des aliments (nutritionnistes et chef).
 *
 * Droits (en plus du rôle, vérifié par le routeur) :
 * - tout le monde consulte la bibliothèque partagée ;
 * - un nutritionniste ne modifie / supprime que les aliments personnalisés qu'il a créés ;
 * - les aliments Ciqual ne sont modifiables que par le chef (Aliment::peutEtreModifiePar()).
 */
final class AlimentController extends Controller
{
    /** Valeur maximale acceptée pour 100 g / 100 ml (la plus grande valeur Ciqual reste très en dessous). */
    private const VALEUR_MAX = 100000;

    /** Liste avec recherche, filtres et pagination. */
    public function liste(): void
    {
        $recherche = trim((string) ($_GET['q'] ?? ''));
        $categorieId = filter_var($_GET['categorie'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $source = (string) ($_GET['source'] ?? '');
        if (!isset(Aliment::SOURCES[$source])) {
            $source = '';
        }

        $total = Aliment::compterRecherche($recherche, $categorieId, $source ?: null);
        $nbPages = max(1, (int) ceil($total / ELEMENTS_PAR_PAGE));
        $page = min($this->pageDepuisUrl(), $nbPages);

        $this->render('aliments/liste', [
            'titre' => 'Aliments',
            'aliments' => Aliment::rechercher($recherche, $categorieId, $source ?: null, $page),
            'categories' => CategorieAliment::trouverToutes(),
            'nutriments' => Nutriment::trouverPrincipaux(),
            'recherche' => $recherche,
            'categorieId' => $categorieId,
            'source' => $source,
            'total' => $total,
            'pagination' => [
                'page' => $page,
                'nbPages' => $nbPages,
                'route' => 'aliments/liste',
                'parametres' => array_filter(['q' => $recherche, 'categorie' => $categorieId, 'source' => $source]),
            ],
        ]);
    }

    /** Fiche d'un aliment. */
    public function voir(): void
    {
        $aliment = $this->trouverAliment();
        $this->render('aliments/voir', [
            'titre' => $aliment->getNom(),
            'aliment' => $aliment,
            'principaux' => Nutriment::trouverPrincipaux(),
            'secondaires' => Nutriment::trouverSecondaires(),
            'recettes' => $aliment->getRecettesUtilisatrices(),
            'peutModifier' => $aliment->peutEtreModifiePar($this->getUtilisateur()),
        ]);
    }

    /** Formulaire d'ajout d'un aliment personnalisé. */
    public function creer(): void
    {
        $this->afficherFormulaire(null, ['unite' => 'g'], []);
    }

    /** Enregistre un nouvel aliment personnalisé (POST). */
    public function enregistrer(): void
    {
        $this->requirePost();
        $donnees = $this->lireFormulaire();
        $validation = $this->valider($donnees, null);
        if (!$validation->estValide()) {
            $this->afficherFormulaire(null, $donnees, $validation->getErreurs());
            return;
        }

        $aliment = new Aliment();
        $aliment->setCreePar($this->getUtilisateur()->getId());
        $this->appliquerDonnees($aliment, $donnees);
        $aliment->enregistrer();

        Flash::succes('L\'aliment « ' . $aliment->getNom() . ' » a été ajouté.');
        $this->redirect('aliments/voir', ['id' => $aliment->getId()]);
    }

    /** Formulaire de modification. */
    public function modifier(): void
    {
        $aliment = $this->trouverAlimentModifiable();
        $valeurs = [
            'nom' => $aliment->getNom(),
            'categorie_id' => (string) $aliment->getCategorieId(),
            'unite' => $aliment->getUnite(),
            'remarque' => $aliment->getRemarque() ?? '',
        ];
        foreach (Nutriment::trouverTous() as $n) {
            $v = $aliment->getValeur($n->getCode());
            // Valeur affichée avec une virgule, sans zéros inutiles (12,5 et non 12,500).
            $valeurs['valeur_' . $n->getCode()] = $v === null ? '' : str_replace('.', ',', (string) $v);
        }
        $this->afficherFormulaire($aliment, $valeurs, []);
    }

    /** Enregistre les modifications (POST). */
    public function mettreAJour(): void
    {
        $this->requirePost();
        $aliment = $this->trouverAlimentModifiable();
        $donnees = $this->lireFormulaire();
        if ($aliment->estCiqual()) {
            $donnees['unite'] = 'g';   // RG01 : les aliments Ciqual sont toujours pour 100 g
        }
        $validation = $this->valider($donnees, $aliment);
        if (!$validation->estValide()) {
            $this->afficherFormulaire($aliment, $donnees, $validation->getErreurs());
            return;
        }

        $this->appliquerDonnees($aliment, $donnees);
        $aliment->enregistrer();
        Flash::succes('L\'aliment « ' . $aliment->getNom() . ' » a été modifié.');
        $this->redirect('aliments/voir', ['id' => $aliment->getId()]);
    }

    /** Supprime un aliment (POST), sauf s'il est utilisé dans une recette (RG04). */
    public function supprimer(): void
    {
        $this->requirePost();
        $aliment = $this->trouverAlimentModifiable();
        try {
            $aliment->supprimer();
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
            $this->redirect('aliments/voir', ['id' => $aliment->getId()]);
        }
        Flash::succes('L\'aliment « ' . $aliment->getNom() . ' » a été supprimé.');
        $this->redirect('aliments/liste');
    }

    /**
     * Recherche pour l'auto-complétion (phase 3) : GET ?route=aliments/recherche-json&q=sem
     * Réponse : {"resultats": [{id, nom, unite, categorie, energie, energie_texte}, …]} (15 au plus).
     * Moins de 2 caractères : liste vide.
     */
    public function rechercheJson(): void
    {
        $texte = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($texte) < 2) {
            $this->json(['resultats' => []]);
        }
        $resultats = array_map(function (array $a): array {
            $a['energie_texte'] = Format::valeur($a['energie'], 'kcal') . ($a['energie'] === null ? '' : ' / 100 ' . $a['unite']);
            return $a;
        }, Aliment::rechercheRapide($texte, 15));
        $this->json(['resultats' => $resultats]);
    }

    // ------------------------------------------------------------------
    // Outils internes
    // ------------------------------------------------------------------

    private function trouverAliment(): Aliment
    {
        $aliment = Aliment::trouverParId($this->idDepuisUrl());
        if ($aliment === null) {
            $this->afficherErreur(404);
        }
        return $aliment;
    }

    /** Charge l'aliment et vérifie que l'utilisateur a le droit de le modifier ; sinon 403. */
    private function trouverAlimentModifiable(): Aliment
    {
        $aliment = $this->trouverAliment();
        if (!$aliment->peutEtreModifiePar($this->getUtilisateur())) {
            $this->afficherErreur(403, $aliment->estCiqual()
                ? 'Les aliments de la table Ciqual ne peuvent être modifiés que par le nutritionniste chef.'
                : 'Vous ne pouvez modifier que les aliments que vous avez ajoutés.');
        }
        return $aliment;
    }

    /** Champs du formulaire, valeurs nutritionnelles comprises (champs « valeur_<code> »). */
    private function lireFormulaire(): array
    {
        $donnees = [];
        foreach (['nom', 'categorie_id', 'unite', 'remarque'] as $champ) {
            $donnees[$champ] = trim((string) ($_POST[$champ] ?? ''));
        }
        foreach (Nutriment::trouverTous() as $n) {
            $donnees['valeur_' . $n->getCode()] = trim((string) ($_POST['valeur_' . $n->getCode()] ?? ''));
        }
        return $donnees;
    }

    private function valider(array $donnees, ?Aliment $aliment): Validator
    {
        $idsCategories = array_map(fn (CategorieAliment $c) => (string) $c->getId(), CategorieAliment::trouverToutes());
        $v = (new Validator($donnees))
            ->obligatoire('nom', 'Le nom')->longueurMax('nom', 255)
            ->obligatoire('categorie_id', 'La catégorie')->dansListe('categorie_id', $idsCategories)
            ->obligatoire('unite', "L'unité")->dansListe('unite', array_keys(Aliment::UNITES))
            ->longueurMax('remarque', 2000);

        // Pour un aliment personnalisé, on doit savoir d'où viennent les valeurs.
        if ($aliment === null || !$aliment->estCiqual()) {
            $v->obligatoire('remarque', 'L\'origine des valeurs');
        }
        // L'unité d'un aliment déjà utilisé ne change plus : les quantités des recettes
        // sont exprimées dans cette unité (RG01).
        if ($aliment !== null && $donnees['unite'] !== $aliment->getUnite() && $aliment->estUtilise()) {
            $v->ajouterErreur('unite', 'L\'unité ne peut plus être changée : cet aliment est utilisé dans une recette.');
        }
        foreach (Nutriment::trouverTous() as $n) {
            $v->entre('valeur_' . $n->getCode(), 0, self::VALEUR_MAX);
        }
        return $v;
    }

    /** Copie les données validées dans l'aliment (champ vide = valeur inconnue). */
    private function appliquerDonnees(Aliment $aliment, array $donnees): void
    {
        $aliment->setNom($donnees['nom']);
        $aliment->setCategorieId((int) $donnees['categorie_id']);
        $aliment->setUnite($donnees['unite']);
        $aliment->setRemarque($donnees['remarque']);
        foreach (Nutriment::trouverTous() as $n) {
            $saisie = $donnees['valeur_' . $n->getCode()];
            $aliment->setValeur($n->getCode(), $saisie === '' ? null : Validator::normaliserNombre($saisie));
        }
    }

    private function afficherFormulaire(?Aliment $aliment, array $valeurs, array $erreurs): void
    {
        $this->render('aliments/formulaire', [
            'titre' => $aliment === null ? 'Nouvel aliment' : 'Modifier « ' . $aliment->getNom() . ' »',
            'aliment' => $aliment,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'categories' => CategorieAliment::trouverToutes(),
            'principaux' => Nutriment::trouverPrincipaux(),
            'secondaires' => Nutriment::trouverSecondaires(),
        ]);
    }
}
