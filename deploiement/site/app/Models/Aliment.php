<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Aliment et ses valeurs nutritionnelles pour 100 g (ou 100 ml).
 *
 * Les valeurs sont gardées dans un tableau « code du nutriment => valeur » ;
 * une valeur null signifie « inconnue » (jamais confondue avec 0).
 * RG01 : toutes les valeurs sont pour 100 unités de référence (g ou ml).
 * RG04 : un aliment utilisé dans une recette ne peut pas être supprimé.
 */
class Aliment extends Model
{
    public const SOURCE_CIQUAL = 'ciqual';
    public const SOURCE_PERSONNALISE = 'personnalise';

    public const SOURCES = [
        self::SOURCE_CIQUAL => 'Ciqual (ANSES)',
        self::SOURCE_PERSONNALISE => 'Ajout personnalisé',
    ];

    public const UNITES = ['g' => '100 g', 'ml' => '100 ml'];

    /** Colonnes lues pour un aliment, avec le nom de sa catégorie et de son créateur. */
    private const SQL_SELECTION = "SELECT a.id, a.nom, a.categorie_id, c.nom AS categorie_nom, a.unite, a.source,
            a.code_ciqual, a.remarque, a.cree_par, a.date_creation,
            CONCAT(u.prenom, ' ', u.nom) AS createur_nom
        FROM aliment a
        JOIN categorie_aliment c ON c.id = a.categorie_id
        LEFT JOIN utilisateur u ON u.id = a.cree_par";

    private ?int $id = null;
    private string $nom = '';
    private ?int $categorieId = null;
    private string $categorieNom = '';
    private string $unite = 'g';
    private string $source = self::SOURCE_PERSONNALISE;
    private ?int $codeCiqual = null;
    private ?string $remarque = null;
    private ?int $creePar = null;
    private ?string $createurNom = null;
    private ?string $dateCreation = null;

    /** @var array<string, float|null> code du nutriment => valeur pour 100 (null = inconnue) */
    private array $valeurs = [];

    // ------------------------------------------------------------------
    // Recherche
    // ------------------------------------------------------------------

    /** Un aliment avec toutes ses valeurs nutritionnelles, ou null. */
    public static function trouverParId(int $id): ?Aliment
    {
        $ligne = self::lireUne(self::SQL_SELECTION . ' WHERE a.id = ?', [$id]);
        if ($ligne === null) {
            return null;
        }
        $aliment = self::depuisLigne($ligne);
        self::chargerValeurs([$aliment]);
        return $aliment;
    }

    /** Aliment Ciqual par son code (utilisé par le script des recettes algériennes). */
    public static function trouverParCodeCiqual(int $code): ?Aliment
    {
        $id = self::lireValeur('SELECT id FROM aliment WHERE code_ciqual = ?', [$code]);
        return $id === null ? null : self::trouverParId((int) $id);
    }

    /** Aliment personnalisé par son nom exact (utilisé par le script des recettes algériennes). */
    public static function trouverPersonnaliseParNom(string $nom): ?Aliment
    {
        $id = self::lireValeur('SELECT id FROM aliment WHERE nom = ? AND source = ?', [$nom, self::SOURCE_PERSONNALISE]);
        return $id === null ? null : self::trouverParId((int) $id);
    }

    /**
     * Plusieurs aliments d'un coup, avec leurs valeurs : 2 requêtes au total, quel que
     * soit le nombre d'aliments (utilisé pour les ingrédients des recettes).
     *
     * @param int[] $ids
     * @return array<int, Aliment> identifiant => aliment (les identifiants inconnus sont absents)
     */
    public static function trouverParIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $marqueurs = implode(', ', array_fill(0, count($ids), '?'));
        $lignes = self::lireTout(self::SQL_SELECTION . " WHERE a.id IN ($marqueurs)", $ids);
        $aliments = [];
        foreach ($lignes as $ligne) {
            $aliment = self::depuisLigne($ligne);
            $aliments[$aliment->id] = $aliment;
        }
        self::chargerValeurs(array_values($aliments));
        return $aliments;
    }

    /**
     * Liste paginée avec recherche par nom (insensible aux accents et à la casse
     * grâce à la collation utf8mb4_unicode_ci) et filtres.
     * Deux requêtes seulement : la page d'aliments, puis toutes leurs valeurs.
     *
     * @return Aliment[]
     */
    public static function rechercher(string $texte, ?int $categorieId, ?string $source, int $page, int $parPage = ELEMENTS_PAR_PAGE): array
    {
        [$where, $parametres] = self::conditionsRecherche($texte, $categorieId, $source);
        $parametres['limite'] = $parPage;
        $parametres['decalage'] = ($page - 1) * $parPage;

        $lignes = self::lireTout(
            self::SQL_SELECTION . " WHERE $where ORDER BY a.nom LIMIT :limite OFFSET :decalage",
            $parametres
        );
        $aliments = array_map(fn (array $ligne) => self::depuisLigne($ligne), $lignes);
        self::chargerValeurs($aliments);
        return $aliments;
    }

    /** Nombre total de résultats de rechercher() (pour la pagination). */
    public static function compterRecherche(string $texte, ?int $categorieId, ?string $source): int
    {
        [$where, $parametres] = self::conditionsRecherche($texte, $categorieId, $source);
        return (int) self::lireValeur("SELECT COUNT(*) FROM aliment a WHERE $where", $parametres);
    }

    /**
     * Recherche rapide pour l'auto-complétion : au plus $limite aliments dont le nom
     * contient le texte ; ceux qui COMMENCENT par le texte viennent en premier.
     *
     * @return array<int, array{id: int, nom: string, unite: string, categorie: string, energie: ?float}>
     */
    public static function rechercheRapide(string $texte, int $limite = 15): array
    {
        $lignes = self::lireTout(
            "SELECT a.id, a.nom, a.unite, c.nom AS categorie, an.valeur_pour_100 AS energie
             FROM aliment a
             JOIN categorie_aliment c ON c.id = a.categorie_id
             LEFT JOIN nutriment n ON n.code = 'energie'
             LEFT JOIN aliment_nutriment an ON an.aliment_id = a.id AND an.nutriment_id = n.id
             WHERE a.nom LIKE :contient
             ORDER BY (a.nom LIKE :debut) DESC, CHAR_LENGTH(a.nom), a.nom
             LIMIT :limite",
            [
                'contient' => self::motifRecherche($texte),
                'debut' => addcslashes(trim($texte), '%_\\') . '%',
                'limite' => $limite,
            ]
        );
        return array_map(fn (array $l) => [
            'id' => (int) $l['id'],
            'nom' => $l['nom'],
            'unite' => $l['unite'],
            'categorie' => $l['categorie'],
            'energie' => $l['energie'] === null ? null : (float) $l['energie'],
        ], $lignes);
    }

    /**
     * Clause WHERE commune à rechercher() et compterRecherche().
     * @return array{0: string, 1: array}
     */
    private static function conditionsRecherche(string $texte, ?int $categorieId, ?string $source): array
    {
        $conditions = ['1 = 1'];
        $parametres = [];
        if (trim($texte) !== '') {
            $conditions[] = 'a.nom LIKE :texte';
            $parametres['texte'] = self::motifRecherche($texte);
        }
        if ($categorieId !== null) {
            $conditions[] = 'a.categorie_id = :categorie';
            $parametres['categorie'] = $categorieId;
        }
        if ($source !== null) {
            $conditions[] = 'a.source = :source';
            $parametres['source'] = $source;
        }
        return [implode(' AND ', $conditions), $parametres];
    }

    /**
     * Charge les valeurs nutritionnelles de plusieurs aliments en UNE requête
     * (et non une requête par aliment). Un nutriment sans ligne en base reste null (inconnu).
     *
     * @param Aliment[] $aliments
     */
    private static function chargerValeurs(array $aliments): void
    {
        if ($aliments === []) {
            return;
        }
        $parId = [];
        foreach ($aliments as $aliment) {
            // Au départ, toutes les valeurs sont inconnues.
            $aliment->valeurs = array_fill_keys(array_map(fn (Nutriment $n) => $n->getCode(), Nutriment::trouverTous()), null);
            $parId[$aliment->id] = $aliment;
        }
        // Un marqueur « ? » par identifiant : les valeurs restent des paramètres liés.
        $marqueurs = implode(', ', array_fill(0, count($parId), '?'));
        $lignes = self::lireTout(
            "SELECT an.aliment_id, n.code, an.valeur_pour_100
             FROM aliment_nutriment an
             JOIN nutriment n ON n.id = an.nutriment_id
             WHERE an.aliment_id IN ($marqueurs)",
            array_keys($parId)
        );
        foreach ($lignes as $ligne) {
            $parId[(int) $ligne['aliment_id']]->valeurs[$ligne['code']] =
                $ligne['valeur_pour_100'] === null ? null : (float) $ligne['valeur_pour_100'];
        }
    }

    private static function depuisLigne(array $ligne): Aliment
    {
        $a = new Aliment();
        $a->id = (int) $ligne['id'];
        $a->nom = $ligne['nom'];
        $a->categorieId = (int) $ligne['categorie_id'];
        $a->categorieNom = $ligne['categorie_nom'];
        $a->unite = $ligne['unite'];
        $a->source = $ligne['source'];
        $a->codeCiqual = $ligne['code_ciqual'] === null ? null : (int) $ligne['code_ciqual'];
        $a->remarque = $ligne['remarque'];
        $a->creePar = $ligne['cree_par'] === null ? null : (int) $ligne['cree_par'];
        $a->createurNom = $ligne['createur_nom'];
        $a->dateCreation = $ligne['date_creation'];
        return $a;
    }

    // ------------------------------------------------------------------
    // Enregistrement et suppression
    // ------------------------------------------------------------------

    /**
     * Enregistre l'aliment ET toutes ses valeurs dans une seule transaction :
     * soit tout est enregistré, soit rien.
     * Les valeurs sont remplacées : une ligne par nutriment suivi (NULL si inconnue).
     */
    public function enregistrer(): void
    {
        self::enTransaction(function (): void {
            if ($this->id === null) {
                self::executer(
                    'INSERT INTO aliment (nom, categorie_id, unite, source, code_ciqual, remarque, cree_par)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$this->nom, $this->categorieId, $this->unite, $this->source, $this->codeCiqual, $this->remarque, $this->creePar]
                );
                $this->id = (int) self::db()->lastInsertId();
            } else {
                self::executer(
                    'UPDATE aliment SET nom = ?, categorie_id = ?, unite = ?, remarque = ? WHERE id = ?',
                    [$this->nom, $this->categorieId, $this->unite, $this->remarque, $this->id]
                );
                self::executer('DELETE FROM aliment_nutriment WHERE aliment_id = ?', [$this->id]);
            }
            foreach (Nutriment::trouverTous() as $nutriment) {
                self::executer(
                    'INSERT INTO aliment_nutriment (aliment_id, nutriment_id, valeur_pour_100) VALUES (?, ?, ?)',
                    [$this->id, $nutriment->getId(), $this->valeurs[$nutriment->getCode()] ?? null]
                );
            }
        });
    }

    /** RG04 : l'aliment est-il utilisé dans au moins une recette ? */
    public function estUtilise(): bool
    {
        return (int) self::lireValeur('SELECT COUNT(*) FROM ingredient WHERE aliment_id = ?', [$this->id]) > 0;
    }

    /**
     * Recettes qui utilisent cet aliment (identifiant et nom), par ordre alphabétique.
     * @return array<int, array{id: int, nom: string}>
     */
    public function getRecettesUtilisatrices(): array
    {
        $lignes = self::lireTout(
            'SELECT DISTINCT r.id, r.nom FROM ingredient i JOIN recette r ON r.id = i.recette_id
             WHERE i.aliment_id = ? ORDER BY r.nom',
            [$this->id]
        );
        return array_map(fn (array $l) => ['id' => (int) $l['id'], 'nom' => $l['nom']], $lignes);
    }

    /**
     * Supprime l'aliment (ses valeurs sont supprimées en cascade).
     * @throws \DomainException RG04 : si une recette l'utilise, avec la liste des recettes
     */
    public function supprimer(): void
    {
        $recettes = $this->getRecettesUtilisatrices();
        if ($recettes !== []) {
            $noms = implode(', ', array_map(fn (array $r) => '« ' . $r['nom'] . ' »', $recettes));
            $plusieurs = count($recettes) > 1;
            throw new \DomainException('Impossible de supprimer « ' . $this->nom . ' » : il est utilisé dans '
                . ($plusieurs ? 'les recettes ' : 'la recette ') . $noms
                . '. Retirez-le de ' . ($plusieurs ? 'ces recettes' : 'cette recette') . ' avant de le supprimer.');
        }
        // Phase 8D : un aliment exclu par un patient (allergie, intolérance, aversion) est conservé,
        // sinon l'exclusion disparaîtrait sans que personne ne le sache. Le nom du patient n'est pas
        // donné (RG28 : la personne qui supprime ne suit peut-être pas ce patient).
        $nbPatients = (int) self::lireValeur('SELECT COUNT(*) FROM patient_exclusion WHERE aliment_id = ?', [$this->id]);
        if ($nbPatients > 0) {
            throw new \DomainException('Impossible de supprimer « ' . $this->nom . ' » : '
                . ($nbPatients > 1 ? $nbPatients . ' patients l\'ont déclaré' : 'un patient l\'a déclaré')
                . ' dans ses allergies ou exclusions.');
        }
        self::executer('DELETE FROM aliment WHERE id = ?', [$this->id]);
    }

    /**
     * Droits de modification et de suppression : le chef peut tout modifier ;
     * un nutritionniste seulement les aliments personnalisés qu'il a créés
     * (un aliment Ciqual n'a pas de créateur, il est donc réservé au chef).
     */
    public function peutEtreModifiePar(Utilisateur $utilisateur): bool
    {
        return $utilisateur instanceof Nutritionniste && $utilisateur->peutModifierContenuDe($this->creePar);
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

    public function getUnite(): string
    {
        return $this->unite;
    }

    public function setUnite(string $unite): void
    {
        if (!isset(self::UNITES[$unite])) {
            throw new \InvalidArgumentException("Unité inconnue : $unite");
        }
        $this->unite = $unite;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function estCiqual(): bool
    {
        return $this->source === self::SOURCE_CIQUAL;
    }

    public function getCodeCiqual(): ?int
    {
        return $this->codeCiqual;
    }

    public function getRemarque(): ?string
    {
        return $this->remarque;
    }

    public function setRemarque(?string $remarque): void
    {
        $remarque = trim((string) $remarque);
        $this->remarque = $remarque === '' ? null : $remarque;
    }

    public function getCreePar(): ?int
    {
        return $this->creePar;
    }

    /** Créateur d'un aliment personnalisé (fixé une seule fois, à la création). */
    public function setCreePar(int $utilisateurId): void
    {
        if ($this->id !== null) {
            throw new \LogicException('Le créateur d\'un aliment ne change pas.');
        }
        $this->creePar = $utilisateurId;
    }

    public function getCreateurNom(): ?string
    {
        return $this->createurNom;
    }

    public function getDateCreation(): ?string
    {
        return $this->dateCreation;
    }

    /** Valeur d'un nutriment pour 100 g/ml ; null si inconnue. */
    public function getValeur(string $codeNutriment): ?float
    {
        return $this->valeurs[$codeNutriment] ?? null;
    }

    /** @return array<string, float|null> */
    public function getValeurs(): array
    {
        return $this->valeurs;
    }

    /** Fixe la valeur d'un nutriment (null = inconnue ; 0 = connue et nulle). */
    public function setValeur(string $codeNutriment, ?float $valeur): void
    {
        if ($valeur !== null && $valeur < 0) {
            throw new \InvalidArgumentException('Une valeur nutritionnelle ne peut pas être négative.');
        }
        $this->valeurs[$codeNutriment] = $valeur;
    }
}
