<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Format;
use App\Core\Validator;
use App\Models\Aliment;
use App\Models\ApportsNutritionnels;
use App\Models\CategorieRecette;
use App\Models\Ingredient;
use App\Models\Nutriment;
use App\Models\Nutritionniste;
use App\Models\Patient;
use App\Models\PatientExclusion;
use App\Models\Recette;
use App\Models\Utilisateur;
use App\Models\Vitrine;

/**
 * Recettes (nutritionnistes et chef).
 *
 * La bibliothèque est partagée : tout le monde consulte et duplique toutes les
 * recettes ; un nutritionniste ne modifie et ne supprime que les siennes, le
 * chef toutes (Recette::peutEtreModifieePar()).
 * Aucun calcul nutritionnel ici : tout passe par Recette et ApportsNutritionnels.
 */
final class RecetteController extends Controller
{
    /** Filtre « auteur » de la liste : toutes les recettes ou seulement les miennes. */
    private const FILTRE_MES_RECETTES = 'moi';

    public function liste(): void
    {
        $recherche = trim((string) ($_GET['q'] ?? ''));
        $categorieId = filter_var($_GET['categorie'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $origine = (string) ($_GET['origine'] ?? '');
        if (!isset(Recette::ORIGINES[$origine])) {
            $origine = '';
        }
        $auteur = ($_GET['auteur'] ?? '') === self::FILTRE_MES_RECETTES ? self::FILTRE_MES_RECETTES : '';
        $auteurId = $auteur === self::FILTRE_MES_RECETTES ? $this->getUtilisateur()->getId() : null;

        $total = Recette::compterRecherche($recherche, $categorieId, $origine ?: null, $auteurId);
        $nbPages = max(1, (int) ceil($total / ELEMENTS_PAR_PAGE));
        $page = min($this->pageDepuisUrl(), $nbPages);

        $this->render('recettes/liste', [
            'titre' => 'Recettes',
            'recettes' => Recette::rechercher($recherche, $categorieId, $origine ?: null, $auteurId, $page),
            'categories' => CategorieRecette::trouverToutes(),
            'recherche' => $recherche,
            'categorieId' => $categorieId,
            'origine' => $origine,
            'auteur' => $auteur,
            'total' => $total,
            'pagination' => [
                'page' => $page,
                'nbPages' => $nbPages,
                'route' => 'recettes/liste',
                'parametres' => array_filter(['q' => $recherche, 'categorie' => $categorieId, 'origine' => $origine, 'auteur' => $auteur]),
            ],
        ]);
    }

    /** Fiche recette : ingrédients et contributions, apports totaux et par portion, étapes. */
    public function voir(): void
    {
        $recette = $this->trouverRecette();
        $total = $recette->calculerApports();
        // Phase 8D (RG27) : fiche ouverte depuis le contexte d'un patient (grille du programme) :
        // ses exclusions contenues dans la recette sont signalées. RG28 : seulement pour un
        // patient que l'utilisateur suit (ou le chef) ; sinon 403.
        $patientContexte = null;
        $conflits = [];
        if (isset($_GET['patient'])) {
            $patientContexte = Utilisateur::trouverParId($this->idDepuisUrl('patient'));
            $utilisateur = $this->getUtilisateur();
            if (!$patientContexte instanceof Patient) {
                $this->afficherErreur(404);
            }
            if (!$utilisateur instanceof Nutritionniste || !$utilisateur->peutGererPatient($patientContexte)) {
                $this->afficherErreur(403, 'Ce patient est suivi par un autre nutritionniste : vous n\'avez pas accès à ses allergies.');
            }
            $conflits = PatientExclusion::conflitsDuPatient($patientContexte->getId(), [$recette->getId()])[$recette->getId()] ?? [];
        }
        $this->render('recettes/voir', [
            'patientContexte' => $patientContexte,
            'conflits' => $conflits,
            'titre' => $recette->getNom(),
            'recette' => $recette,
            'contributions' => $recette->calculerContributions(),
            'total' => $total,
            'parPortion' => $total->diviser($recette->getNbPortions()),
            'principaux' => Nutriment::trouverPrincipaux(),
            'secondaires' => Nutriment::trouverSecondaires(),
            'peutModifier' => $recette->peutEtreModifieePar($this->getUtilisateur()),
            'nbUtilisations' => $recette->compterUtilisations(),
        ]);
    }

    public function creer(): void
    {
        $this->afficherFormulaire(null, ['origine' => Recette::ORIGINE_TRADITIONNELLE, 'nb_portions' => '4'], [], []);
    }

    /** Enregistre une nouvelle recette (POST). */
    public function enregistrer(): void
    {
        $this->requirePost();
        $recette = new Recette();
        $recette->setAuteurId($this->getUtilisateur()->getId());
        [$donnees, $lignes, $erreurs] = $this->lireFormulaire($recette);
        if ($erreurs !== []) {
            $this->afficherFormulaire(null, $donnees, $lignes, $erreurs);
            return;
        }
        $recette->enregistrer();
        Flash::succes('La recette « ' . $recette->getNom() . ' » a été enregistrée.');
        $this->redirect('recettes/voir', ['id' => $recette->getId()]);
    }

    public function modifier(): void
    {
        $recette = $this->trouverRecetteModifiable();
        $donnees = [
            'nom' => $recette->getNom(),
            'categorie_id' => (string) $recette->getCategorieId(),
            'origine' => $recette->getOrigine(),
            'nb_portions' => (string) $recette->getNbPortions(),
            'temps_preparation' => (string) ($recette->getTempsPreparation() ?? ''),
            'description' => $recette->getDescription() ?? '',
            'instructions' => $recette->getInstructions() ?? '',
        ];
        $lignes = array_map(fn (Ingredient $i) => [
            'aliment_id' => (string) $i->getAliment()->getId(),
            'quantite' => str_replace('.', ',', (string) $i->getQuantite()),
            'aliment' => $i->getAliment(),
        ], $recette->getIngredients());
        $this->afficherFormulaire($recette, $donnees, $lignes, []);
    }

    /** Enregistre les modifications (POST) : la liste des ingrédients est remplacée. */
    public function mettreAJour(): void
    {
        $this->requirePost();
        $recette = $this->trouverRecetteModifiable();
        [$donnees, $lignes, $erreurs] = $this->lireFormulaire($recette);
        if ($erreurs !== []) {
            $this->afficherFormulaire($recette, $donnees, $lignes, $erreurs);
            return;
        }
        $recette->enregistrer();
        Flash::succes('La recette « ' . $recette->getNom() . ' » a été modifiée.');
        $this->redirect('recettes/voir', ['id' => $recette->getId()]);
    }

    /** Duplique une recette (POST) : la copie appartient à l'utilisateur, qui peut la modifier. */
    public function dupliquer(): void
    {
        $this->requirePost();
        $recette = $this->trouverRecette();
        $auteur = $this->getUtilisateur();
        if (!$auteur instanceof Nutritionniste) {
            $this->afficherErreur(403);
        }
        $copie = $recette->dupliquer($auteur);
        Flash::succes('Copie créée : « ' . $copie->getNom() . ' ». Vous pouvez maintenant l\'adapter.');
        $this->redirect('recettes/modifier', ['id' => $copie->getId()]);
    }

    /** Supprime une recette (POST), sauf si elle est planifiée dans un programme (RG05). */
    public function supprimer(): void
    {
        $this->requirePost();
        $recette = $this->trouverRecetteModifiable();
        try {
            $recette->supprimer();
        } catch (\DomainException $e) {
            Flash::erreur($e->getMessage());
            $this->redirect('recettes/voir', ['id' => $recette->getId()]);
        }
        Flash::succes('La recette « ' . $recette->getNom() . ' » a été supprimée.');
        $this->redirect('recettes/liste');
    }

    /**
     * Phase 8F : aperçu d'une recette au survol ou au focus de son nom (GET, équipe seulement) :
     * nom, catégorie, illustration et apports par portion (Vitrine::resume, mêmes calculs que la fiche).
     * La bibliothèque est partagée par toute l'équipe : aucun contrôle de propriétaire à faire ici.
     */
    public function apercuJson(): void
    {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $recette = $id ? Recette::trouverParId($id) : null;
        if ($recette === null) {
            $this->json(['erreur' => 'Recette introuvable.'], 404);
        }
        $this->json(['recette' => Vitrine::resume($recette)]);
    }

    /**
     * Totaux en direct pour le formulaire (POST fetch, jeton dans l'en-tête X-CSRF-Token).
     * Utilise exactement les mêmes classes que la fiche recette : aucun calcul en JavaScript.
     * Les lignes incomplètes (sans aliment ou sans quantité valable) sont ignorées.
     */
    public function calculJson(): void
    {
        $this->requirePost();
        $portions = filter_var($_POST['nb_portions'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => Recette::PORTIONS_MIN, 'max_range' => Recette::PORTIONS_MAX]]) ?: 1;

        $lignes = $this->lireLignes();
        $aliments = Aliment::trouverParIds(array_column($lignes, 'aliment_id'));
        $total = ApportsNutritionnels::vide();
        $nbIngredients = 0;
        foreach ($lignes as $ligne) {
            $quantite = Validator::normaliserNombre($ligne['quantite']);
            $aliment = $aliments[(int) $ligne['aliment_id']] ?? null;
            if ($aliment !== null && $quantite !== null && $quantite > 0) {
                $total = $total->ajouter((new Ingredient($aliment, $quantite))->calculerApports());
                $nbIngredients++;
            }
        }
        $parPortion = $total->diviser($portions);

        $nutriments = [];
        $incomplets = [];
        foreach (Nutriment::trouverPrincipaux() as $n) {
            $code = $n->getCode();
            $nutriments[] = [
                'nom' => $n->getNom(),
                'total' => Format::valeur($total->get($code), $n->getUnite()),
                'portion' => Format::valeur($parPortion->get($code), $n->getUnite()),
                'complet' => $total->estComplet($code),
            ];
            if (!$total->estComplet($code)) {
                $incomplets[] = $n->getNom() . ' : ' . implode(', ', $total->getIngredientsIncomplets($code));
            }
        }
        $this->json([
            'nb_ingredients' => $nbIngredients,
            'nb_portions' => $portions,
            'nutriments' => $nutriments,
            'incomplets' => $incomplets,
        ]);
    }

    // ------------------------------------------------------------------
    // Outils internes
    // ------------------------------------------------------------------

    private function trouverRecette(): Recette
    {
        $recette = Recette::trouverParId($this->idDepuisUrl());
        if ($recette === null) {
            $this->afficherErreur(404);
        }
        return $recette;
    }

    /** Charge la recette et vérifie le droit de la modifier (auteur ou chef) ; sinon 403. */
    private function trouverRecetteModifiable(): Recette
    {
        $recette = $this->trouverRecette();
        if (!$recette->peutEtreModifieePar($this->getUtilisateur())) {
            $this->afficherErreur(403, 'Vous ne pouvez modifier que les recettes dont vous êtes l\'auteur. '
                . 'Utilisez « Dupliquer » pour créer votre propre version.');
        }
        return $recette;
    }

    /**
     * Lignes d'ingrédients envoyées par le formulaire, sans les lignes entièrement vides.
     * @return array<int, array{aliment_id: string, quantite: string}>
     */
    private function lireLignes(): array
    {
        $lignes = [];
        foreach ((array) ($_POST['ingredients'] ?? []) as $ligne) {
            if (!is_array($ligne)) {
                continue;
            }
            $alimentId = trim((string) ($ligne['aliment_id'] ?? ''));
            $quantite = trim((string) ($ligne['quantite'] ?? ''));
            if ($alimentId !== '' || $quantite !== '') {
                $lignes[] = ['aliment_id' => $alimentId, 'quantite' => $quantite];
            }
        }
        return $lignes;
    }

    /**
     * Lit et valide le formulaire, puis remplit la recette.
     * @return array{0: array, 1: array, 2: array} [champs saisis, lignes d'ingrédients, erreurs]
     */
    private function lireFormulaire(Recette $recette): array
    {
        $donnees = [];
        foreach (['nom', 'categorie_id', 'origine', 'nb_portions', 'temps_preparation', 'description', 'instructions'] as $champ) {
            $donnees[$champ] = trim((string) ($_POST[$champ] ?? ''));
        }
        $idsCategories = array_map(fn (CategorieRecette $c) => (string) $c->getId(), CategorieRecette::trouverToutes());
        $v = (new Validator($donnees))
            ->obligatoire('nom', 'Le nom')->longueurMax('nom', 150)
            ->obligatoire('categorie_id', 'La catégorie')->dansListe('categorie_id', $idsCategories)
            ->obligatoire('origine', 'L\'origine')->dansListe('origine', array_keys(Recette::ORIGINES))
            ->obligatoire('nb_portions', 'Le nombre de portions')
            ->longueurMax('description', 2000)
            ->longueurMax('instructions', 10000);
        if ($donnees['nb_portions'] !== '' && (!ctype_digit($donnees['nb_portions'])
                || (int) $donnees['nb_portions'] < Recette::PORTIONS_MIN || (int) $donnees['nb_portions'] > Recette::PORTIONS_MAX)) {
            $v->ajouterErreur('nb_portions', 'Le nombre de portions doit être un entier entre ' . Recette::PORTIONS_MIN . ' et ' . Recette::PORTIONS_MAX . '.');
        }
        if ($donnees['temps_preparation'] !== '' && (!ctype_digit($donnees['temps_preparation']) || (int) $donnees['temps_preparation'] > 1440)) {
            $v->ajouterErreur('temps_preparation', 'Le temps de préparation est un nombre entier de minutes (1440 au plus).');
        }

        // Ingrédients : chaque ligne doit avoir un aliment existant et une quantité numérique.
        $lignes = $this->lireLignes();
        $aliments = Aliment::trouverParIds(array_column($lignes, 'aliment_id'));
        $ingredients = [];
        $ligneDeIngredient = [];   // position dans la recette => numéro de ligne du formulaire
        foreach ($lignes as $i => &$ligne) {
            $ligne['aliment'] = $aliments[(int) $ligne['aliment_id']] ?? null;
            $quantite = Validator::normaliserNombre($ligne['quantite']);
            if ($ligne['aliment'] === null) {
                $v->ajouterErreur("ingredients.$i.aliment", 'Choisissez un aliment dans la liste proposée.');
            }
            if ($quantite === null) {
                $v->ajouterErreur("ingredients.$i.quantite", 'Saisissez une quantité (par exemple 12,5).');
            } elseif ($quantite > 100000) {
                $v->ajouterErreur("ingredients.$i.quantite", 'Cette quantité est trop grande.');
            }
            if ($ligne['aliment'] !== null && $quantite !== null) {
                $ligneDeIngredient[count($ingredients)] = $i;
                $ingredients[] = new Ingredient($ligne['aliment'], $quantite, count($ingredients) + 1);
            }
        }
        unset($ligne);

        // Champs valides : on remplit la recette, puis on applique ses règles métier (RG02, RG03).
        $erreurs = $v->getErreurs();
        if (!isset($erreurs['nom'])) {
            $recette->setNom($donnees['nom']);
        }
        if (!isset($erreurs['categorie_id'])) {
            $recette->setCategorieId((int) $donnees['categorie_id']);
        }
        if (!isset($erreurs['origine'])) {
            $recette->setOrigine($donnees['origine']);
        }
        if (!isset($erreurs['nb_portions'])) {
            $recette->setNbPortions((int) $donnees['nb_portions']);
        }
        $recette->setTempsPreparation($donnees['temps_preparation'] === '' || isset($erreurs['temps_preparation']) ? null : (int) $donnees['temps_preparation']);
        $recette->setDescription($donnees['description']);
        $recette->setInstructions($donnees['instructions']);
        $recette->setIngredients($ingredients);

        foreach ($recette->valider() as $cle => $message) {
            // Les erreurs du modèle désignent la position dans la recette : on les ramène à la ligne du formulaire.
            if (preg_match('/^ingredients\.(\d+)\.(\w+)$/', $cle, $m)) {
                $cle = 'ingredients.' . $ligneDeIngredient[(int) $m[1]] . '.' . $m[2];
            }
            $erreurs[$cle] ??= $message;   // on garde le premier message de chaque champ
        }
        return [$donnees, $lignes, $erreurs];
    }

    private function afficherFormulaire(?Recette $recette, array $donnees, array $lignes, array $erreurs): void
    {
        $this->render('recettes/formulaire', [
            'titre' => $recette === null || $recette->getId() === null ? 'Nouvelle recette' : 'Modifier « ' . $recette->getNom() . ' »',
            'recette' => $recette !== null && $recette->getId() !== null ? $recette : null,
            'valeurs' => $donnees,
            'lignes' => $lignes,
            'erreurs' => $erreurs,
            'categories' => CategorieRecette::trouverToutes(),
        ]);
    }
}
