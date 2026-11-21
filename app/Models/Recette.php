<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Recette de la bibliothèque partagée, avec ses ingrédients et le calcul
 * de ses apports nutritionnels (cahier des charges §3.3 et §5).
 *
 *   apport d'un ingrédient = valeur pour 100 × quantité / 100
 *   apport de la recette   = somme des apports des ingrédients
 *   apport d'une portion   = apport de la recette ÷ nombre de portions
 *
 * Règles : RG02 (au moins 1 ingrédient et 1 portion, quantités > 0),
 * RG03 (un aliment une seule fois), RG05 (une recette planifiée ne peut pas
 * être supprimée).
 */
class Recette extends Model
{
    public const ORIGINE_TRADITIONNELLE = 'traditionnelle';
    public const ORIGINE_MODERNE = 'moderne';

    public const ORIGINES = [
        self::ORIGINE_TRADITIONNELLE => 'Traditionnelle',
        self::ORIGINE_MODERNE => 'Moderne',
    ];

    public const PORTIONS_MIN = 1;
    public const PORTIONS_MAX = 50;

    private const SQL_SELECTION = "SELECT r.id, r.nom, r.categorie_id, c.nom AS categorie_nom, r.origine, r.description,
            r.instructions, r.nb_portions, r.temps_preparation, r.auteur_id, CONCAT(u.prenom, ' ', u.nom) AS auteur_nom,
            r.date_creation, r.date_modification
        FROM recette r
        JOIN categorie_recette c ON c.id = r.categorie_id
        JOIN utilisateur u ON u.id = r.auteur_id";

    private ?int $id = null;
    private string $nom = '';
    private ?int $categorieId = null;
    private string $categorieNom = '';
    private string $origine = self::ORIGINE_TRADITIONNELLE;
    private ?string $description = null;
    private ?string $instructions = null;
    private int $nbPortions = 1;
    private ?int $tempsPreparation = null;
    private ?int $auteurId = null;
    private string $auteurNom = '';
    private ?string $dateCreation = null;
    private ?string $dateModification = null;

    /** @var Ingredient[]|null null = pas encore chargés depuis la base */
    private ?array $ingredients = null;

    // ------------------------------------------------------------------
    // Recherche
    // ------------------------------------------------------------------

    public static function trouverParId(int $id): ?Recette
    {
        $ligne = self::lireUne(self::SQL_SELECTION . ' WHERE r.id = ?', [$id]);
        if ($ligne === null) {
            return null;
        }
        $recette = self::depuisLigne($ligne);
        self::chargerIngredients([$recette]);
        return $recette;
    }

    /**
     * Plusieurs recettes avec leurs ingrédients, en un nombre fixe de requêtes
     * (utilisé par les programmes : une semaine entière = 4 requêtes pour toutes ses recettes).
     *
     * @param int[] $ids
     * @return array<int, Recette> identifiant => recette
     */
    public static function trouverParIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $marqueurs = implode(', ', array_fill(0, count($ids), '?'));
        $recettes = [];
        foreach (self::lireTout(self::SQL_SELECTION . " WHERE r.id IN ($marqueurs)", $ids) as $ligne) {
            $recette = self::depuisLigne($ligne);
            $recettes[$recette->id] = $recette;
        }
        self::chargerIngredients(array_values($recettes));
        return $recettes;
    }

    /**
     * Recherche de recettes avec des filtres sur les apports PAR PORTION
     * (fenêtre « Ajouter une recette » de l'éditeur de programme).
     *
     * Les apports par portion ne sont pas stockés (cahier §5) : ils sont calculés
     * ici par une requête agrégée, avec la même formule que ApportsNutritionnels :
     *   Σ (valeur pour 100 × quantité / 100) ÷ nombre de portions.
     * SUM() ignore les valeurs NULL : une valeur inconnue compte pour 0, comme dans la classe.
     *
     * @return Recette[] au plus $limite recettes, triées par nom, avec leurs ingrédients
     */
    public static function rechercherParApports(string $texte, ?int $categorieId, ?float $energieMax, ?float $proteinesMin, int $limite = 30): array
    {
        [$where, $parametres] = self::conditionsRecherche($texte, $categorieId, null, null);
        $conditionsApports = [];
        if ($energieMax !== null) {
            $conditionsApports[] = "COALESCE(SUM(CASE WHEN n.code = 'energie' THEN an.valeur_pour_100 * i.quantite / 100 END), 0) / r.nb_portions <= :energie_max";
            $parametres['energie_max'] = (string) $energieMax;
        }
        if ($proteinesMin !== null) {
            $conditionsApports[] = "COALESCE(SUM(CASE WHEN n.code = 'proteines' THEN an.valeur_pour_100 * i.quantite / 100 END), 0) / r.nb_portions >= :proteines_min";
            $parametres['proteines_min'] = (string) $proteinesMin;
        }
        $having = $conditionsApports === [] ? '' : ' HAVING ' . implode(' AND ', $conditionsApports);
        $parametres['limite'] = $limite;

        $ids = array_column(self::lireTout(
            "SELECT r.id FROM recette r
             LEFT JOIN ingredient i ON i.recette_id = r.id
             LEFT JOIN aliment_nutriment an ON an.aliment_id = i.aliment_id
             LEFT JOIN nutriment n ON n.id = an.nutriment_id
             WHERE $where
             GROUP BY r.id, r.nom, r.nb_portions$having
             ORDER BY r.nom LIMIT :limite",
            $parametres
        ), 'id');
        $recettes = self::trouverParIds($ids);
        // trouverParIds() ne garantit pas l'ordre : on reprend celui de la requête (par nom).
        return array_values(array_filter(array_map(fn ($id) => $recettes[(int) $id] ?? null, $ids)));
    }

    /** Recette par son nom exact (utilisé par le script des recettes algériennes). */
    public static function trouverParNom(string $nom): ?Recette
    {
        $id = self::lireValeur('SELECT id FROM recette WHERE nom = ?', [$nom]);
        return $id === null ? null : self::trouverParId((int) $id);
    }

    /**
     * Liste paginée avec recherche et filtres. Les ingrédients de toute la page sont
     * chargés en 3 requêtes (et non 3 par recette) pour afficher les apports par portion.
     *
     * @return Recette[]
     */
    public static function rechercher(string $texte, ?int $categorieId, ?string $origine, ?int $auteurId, int $page, int $parPage = ELEMENTS_PAR_PAGE): array
    {
        [$where, $parametres] = self::conditionsRecherche($texte, $categorieId, $origine, $auteurId);
        $parametres['limite'] = $parPage;
        $parametres['decalage'] = ($page - 1) * $parPage;
        $lignes = self::lireTout(self::SQL_SELECTION . " WHERE $where ORDER BY r.nom LIMIT :limite OFFSET :decalage", $parametres);
        $recettes = array_map(fn (array $l) => self::depuisLigne($l), $lignes);
        self::chargerIngredients($recettes);
        return $recettes;
    }

    public static function compterRecherche(string $texte, ?int $categorieId, ?string $origine, ?int $auteurId): int
    {
        [$where, $parametres] = self::conditionsRecherche($texte, $categorieId, $origine, $auteurId);
        return (int) self::lireValeur("SELECT COUNT(*) FROM recette r WHERE $where", $parametres);
    }

    /** @return array{0: string, 1: array} */
    private static function conditionsRecherche(string $texte, ?int $categorieId, ?string $origine, ?int $auteurId): array
    {
        $conditions = ['1 = 1'];
        $parametres = [];
        if (trim($texte) !== '') {
            $conditions[] = 'r.nom LIKE :texte';
            $parametres['texte'] = self::motifRecherche($texte);
        }
        if ($categorieId !== null) {
            $conditions[] = 'r.categorie_id = :categorie';
            $parametres['categorie'] = $categorieId;
        }
        if ($origine !== null) {
            $conditions[] = 'r.origine = :origine';
            $parametres['origine'] = $origine;
        }
        if ($auteurId !== null) {
            $conditions[] = 'r.auteur_id = :auteur';
            $parametres['auteur'] = $auteurId;
        }
        return [implode(' AND ', $conditions), $parametres];
    }

    /**
     * Charge les ingrédients de plusieurs recettes : une requête pour les lignes
     * « ingredient », puis Aliment::trouverParIds() (2 requêtes) pour les aliments
     * et TOUTES leurs valeurs. Jamais une requête par ingrédient ou par nutriment.
     *
     * @param Recette[] $recettes
     */
    private static function chargerIngredients(array $recettes): void
    {
        if ($recettes === []) {
            return;
        }
        $parId = [];
        foreach ($recettes as $recette) {
            $recette->ingredients = [];
            $parId[$recette->id] = $recette;
        }
        $marqueurs = implode(', ', array_fill(0, count($parId), '?'));
        $lignes = self::lireTout(
            "SELECT id, recette_id, aliment_id, quantite, ordre FROM ingredient
             WHERE recette_id IN ($marqueurs) ORDER BY recette_id, ordre, id",
            array_keys($parId)
        );
        $aliments = Aliment::trouverParIds(array_column($lignes, 'aliment_id'));
        foreach ($lignes as $l) {
            $parId[(int) $l['recette_id']]->ingredients[] =
                new Ingredient($aliments[(int) $l['aliment_id']], (float) $l['quantite'], (int) $l['ordre'], (int) $l['id']);
        }
    }

    private static function depuisLigne(array $l): Recette
    {
        $r = new Recette();
        $r->id = (int) $l['id'];
        $r->nom = $l['nom'];
        $r->categorieId = (int) $l['categorie_id'];
        $r->categorieNom = $l['categorie_nom'];
        $r->origine = $l['origine'];
        $r->description = $l['description'];
        $r->instructions = $l['instructions'];
        $r->nbPortions = (int) $l['nb_portions'];
        $r->tempsPreparation = $l['temps_preparation'] === null ? null : (int) $l['temps_preparation'];
        $r->auteurId = (int) $l['auteur_id'];
        $r->auteurNom = $l['auteur_nom'];
        $r->dateCreation = $l['date_creation'];
        $r->dateModification = $l['date_modification'];
        return $r;
    }

    // ------------------------------------------------------------------
    // Calcul des apports (cahier des charges §5)
    // ------------------------------------------------------------------

    /** Apports de la recette entière : somme des apports de ses ingrédients. */
    public function calculerApports(): ApportsNutritionnels
    {
        $total = ApportsNutritionnels::vide();
        foreach ($this->getIngredients() as $ingredient) {
            $total = $total->ajouter($ingredient->calculerApports());
        }
        return $total;
    }

    /** Apports d'une portion : apports de la recette ÷ nombre de portions. */
    public function calculerApportsParPortion(): ApportsNutritionnels
    {
        return $this->calculerApports()->diviser($this->nbPortions);
    }

    /**
     * Contribution de chaque ingrédient (tableau de détail de la fiche recette).
     * @return array<int, array{ingredient: Ingredient, apports: ApportsNutritionnels}>
     */
    public function calculerContributions(): array
    {
        return array_map(
            fn (Ingredient $i) => ['ingredient' => $i, 'apports' => $i->calculerApports()],
            $this->getIngredients()
        );
    }

    // ------------------------------------------------------------------
    // Règles de gestion, enregistrement, duplication, suppression
    // ------------------------------------------------------------------

    /**
     * Vérifie les règles métier de la recette (RG02, RG03).
     * Les clés des erreurs correspondent aux champs du formulaire.
     * @return array<string, string> champ => message (vide si tout est correct)
     */
    public function valider(): array
    {
        $erreurs = [];
        if ($this->nbPortions < self::PORTIONS_MIN || $this->nbPortions > self::PORTIONS_MAX) {
            $erreurs['nb_portions'] = 'Le nombre de portions doit être un entier entre ' . self::PORTIONS_MIN . ' et ' . self::PORTIONS_MAX . '.';
        }
        $ingredients = $this->getIngredients();
        if ($ingredients === []) {
            $erreurs['ingredients'] = 'Une recette doit contenir au moins un ingrédient.';   // RG02
        }
        $vus = [];
        foreach ($ingredients as $i => $ingredient) {
            if ($ingredient->getQuantite() <= 0) {
                $erreurs["ingredients.$i.quantite"] = 'La quantité doit être strictement positive.';   // RG02
            }
            $alimentId = $ingredient->getAliment()->getId();
            if (isset($vus[$alimentId])) {
                // RG03 : on additionne plutôt que de dupliquer la ligne.
                $erreurs["ingredients.$i.aliment"] = '« ' . $ingredient->getAliment()->getNom()
                    . ' » figure déjà dans la recette : augmentez sa quantité au lieu d\'ajouter une deuxième ligne.';
            }
            $vus[$alimentId] = true;
        }
        return $erreurs;
    }

    /**
     * Enregistre la recette ET ses ingrédients dans une seule transaction.
     * En modification, la liste des ingrédients est entièrement remplacée.
     * @throws \DomainException si les règles RG02 / RG03 ne sont pas respectées
     */
    public function enregistrer(): void
    {
        $erreurs = $this->valider();
        if ($erreurs !== []) {
            throw new \DomainException(implode(' ', array_unique($erreurs)));
        }
        self::enTransaction(function (): void {
            if ($this->id === null) {
                self::executer(
                    'INSERT INTO recette (nom, categorie_id, origine, description, instructions, nb_portions, temps_preparation, auteur_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$this->nom, $this->categorieId, $this->origine, $this->description, $this->instructions,
                        $this->nbPortions, $this->tempsPreparation, $this->auteurId]
                );
                $this->id = (int) self::db()->lastInsertId();
            } else {
                self::executer(
                    'UPDATE recette SET nom = ?, categorie_id = ?, origine = ?, description = ?, instructions = ?,
                     nb_portions = ?, temps_preparation = ? WHERE id = ?',
                    [$this->nom, $this->categorieId, $this->origine, $this->description, $this->instructions,
                        $this->nbPortions, $this->tempsPreparation, $this->id]
                );
                self::executer('DELETE FROM ingredient WHERE recette_id = ?', [$this->id]);
            }
            foreach ($this->getIngredients() as $ordre => $ingredient) {
                self::executer(
                    'INSERT INTO ingredient (recette_id, aliment_id, quantite, ordre) VALUES (?, ?, ?, ?)',
                    [$this->id, $ingredient->getAliment()->getId(), (string) $ingredient->getQuantite(), $ordre + 1]
                );
            }
        });
    }

    /**
     * Crée une copie de la recette (même contenu, nom suivi de « (copie) »),
     * dont l'auteur est l'utilisateur qui duplique : il pourra la modifier.
     */
    public function dupliquer(Nutritionniste $auteur): Recette
    {
        $copie = new Recette();
        $copie->nom = mb_substr($this->nom . ' (copie)', 0, 150);
        $copie->categorieId = $this->categorieId;
        $copie->origine = $this->origine;
        $copie->description = $this->description;
        $copie->instructions = $this->instructions;
        $copie->nbPortions = $this->nbPortions;
        $copie->tempsPreparation = $this->tempsPreparation;
        $copie->auteurId = $auteur->getId();
        $copie->ingredients = array_map(
            fn (Ingredient $i) => new Ingredient($i->getAliment(), $i->getQuantite(), $i->getOrdre()),
            $this->getIngredients()
        );
        $copie->enregistrer();
        return $copie;
    }

    /** RG05 : nombre de repas planifiés (dans des programmes) qui utilisent cette recette. */
    public function compterUtilisations(): int
    {
        return (int) self::lireValeur('SELECT COUNT(*) FROM repas_programme WHERE recette_id = ?', [$this->id]);
    }

    public function estUtilisee(): bool
    {
        return $this->compterUtilisations() > 0;
    }

    /**
     * Supprime la recette (ses ingrédients sont supprimés en cascade).
     * @throws \DomainException RG05 : si elle est planifiée dans un programme
     */
    public function supprimer(): void
    {
        $nbRepas = $this->compterUtilisations();
        if ($nbRepas > 0) {
            $nbProgrammes = (int) self::lireValeur('SELECT COUNT(DISTINCT programme_id) FROM repas_programme WHERE recette_id = ?', [$this->id]);
            throw new \DomainException('Impossible de supprimer « ' . $this->nom . ' » : elle est planifiée dans '
                . $nbRepas . ' repas de ' . $nbProgrammes . ' programme' . ($nbProgrammes > 1 ? 's' : '')
                . ' alimentaire' . ($nbProgrammes > 1 ? 's' : '') . '. Une recette utilisée dans un programme est conservée pour l\'historique.');
        }
        self::executer('DELETE FROM recette WHERE id = ?', [$this->id]);
    }

    /**
     * Le chef peut modifier toute recette ; un nutritionniste seulement celles dont il est l'auteur.
     */
    public function peutEtreModifieePar(Utilisateur $utilisateur): bool
    {
        return $utilisateur instanceof Nutritionniste && $utilisateur->peutModifierContenuDe($this->auteurId);
    }

    /**
     * Étapes de préparation : une par ligne non vide du champ « instructions »
     * (une numérotation déjà saisie, « 1. » ou « 1) », est retirée : la vue numérote elle-même).
     * @return string[]
     */
    public function getEtapes(): array
    {
        $etapes = [];
        foreach (preg_split('/\R/u', (string) $this->instructions) as $ligne) {
            $ligne = trim(preg_replace('/^\s*\d+\s*[.)\-]\s*/u', '', $ligne));
            if ($ligne !== '') {
                $etapes[] = $ligne;
            }
        }
        return $etapes;
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): void
    {
        $this->nom = trim($nom);
    }

    public function getCategorieId(): ?int
    {
        return $this->categorieId;
    }

    public function setCategorieId(int $categorieId): void
    {
        $this->categorieId = $categorieId;
    }

    public function getCategorieNom(): string
    {
        return $this->categorieNom;
    }

    public function getOrigine(): string
    {
        return $this->origine;
    }

    public function setOrigine(string $origine): void
    {
        if (!isset(self::ORIGINES[$origine])) {
            throw new \InvalidArgumentException("Origine inconnue : $origine");
        }
        $this->origine = $origine;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $description = trim((string) $description);
        $this->description = $description === '' ? null : $description;
    }

    public function getInstructions(): ?string
    {
        return $this->instructions;
    }

    public function setInstructions(?string $instructions): void
    {
        $instructions = trim((string) $instructions);
        $this->instructions = $instructions === '' ? null : $instructions;
    }

    public function getNbPortions(): int
    {
        return $this->nbPortions;
    }

    public function setNbPortions(int $nbPortions): void
    {
        $this->nbPortions = $nbPortions;
    }

    public function getTempsPreparation(): ?int
    {
        return $this->tempsPreparation;
    }

    public function setTempsPreparation(?int $minutes): void
    {
        $this->tempsPreparation = $minutes;
    }

    public function getAuteurId(): ?int
    {
        return $this->auteurId;
    }

    /** L'auteur est fixé une seule fois, à la création. */
    public function setAuteurId(int $auteurId): void
    {
        if ($this->id !== null) {
            throw new \LogicException('L\'auteur d\'une recette ne change pas.');
        }
        $this->auteurId = $auteurId;
    }

    public function getAuteurNom(): string
    {
        return $this->auteurNom;
    }

    public function getDateCreation(): ?string
    {
        return $this->dateCreation;
    }

    public function getDateModification(): ?string
    {
        return $this->dateModification;
    }

    /** @return Ingredient[] */
    public function getIngredients(): array
    {
        return $this->ingredients ?? [];
    }

    /** Remplace la liste des ingrédients (enregistrée par enregistrer()). @param Ingredient[] $ingredients */
    public function setIngredients(array $ingredients): void
    {
        $this->ingredients = array_values($ingredients);
    }
}
