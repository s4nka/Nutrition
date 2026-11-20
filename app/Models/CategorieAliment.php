<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Catégorie d'aliments (groupes Ciqual et catégories ajoutées par le chef).
 * Une catégorie ne peut être supprimée que si aucun aliment ne l'utilise.
 */
class CategorieAliment extends Model
{
    private ?int $id = null;
    private string $nom = '';
    private int $nbAliments = 0;

    /**
     * Toutes les catégories, par ordre alphabétique, avec leur nombre d'aliments.
     * @return CategorieAliment[]
     */
    public static function trouverToutes(): array
    {
        $lignes = self::lireTout(
            'SELECT c.id, c.nom, COUNT(a.id) AS nb_aliments
             FROM categorie_aliment c
             LEFT JOIN aliment a ON a.categorie_id = c.id
             GROUP BY c.id, c.nom
             ORDER BY c.nom'
        );
        return array_map(fn (array $ligne) => self::depuisLigne($ligne), $lignes);
    }

    public static function trouverParId(int $id): ?CategorieAliment
    {
        $ligne = self::lireUne(
            'SELECT c.id, c.nom, (SELECT COUNT(*) FROM aliment a WHERE a.categorie_id = c.id) AS nb_aliments
             FROM categorie_aliment c WHERE c.id = ?',
            [$id]
        );
        return $ligne === null ? null : self::depuisLigne($ligne);
    }

    /**
     * Renvoie l'identifiant de la catégorie portant ce nom, en la créant si besoin
     * (utilisé par l'import Ciqual, qui crée les catégories à partir des groupes d'aliments).
     */
    public static function idParNomOuCreer(string $nom): int
    {
        $id = self::lireValeur('SELECT id FROM categorie_aliment WHERE nom = ?', [$nom]);
        if ($id !== null) {
            return (int) $id;
        }
        self::executer('INSERT INTO categorie_aliment (nom) VALUES (?)', [$nom]);
        return (int) self::db()->lastInsertId();
    }

    private static function depuisLigne(array $ligne): CategorieAliment
    {
        $c = new CategorieAliment();
        $c->id = (int) $ligne['id'];
        $c->nom = $ligne['nom'];
        $c->nbAliments = (int) ($ligne['nb_aliments'] ?? 0);
        return $c;
    }

    /** Crée ou renomme la catégorie. */
    public function enregistrer(): void
    {
        if ($this->id === null) {
            self::executer('INSERT INTO categorie_aliment (nom) VALUES (?)', [$this->nom]);
            $this->id = (int) self::db()->lastInsertId();
        } else {
            self::executer('UPDATE categorie_aliment SET nom = ? WHERE id = ?', [$this->nom, $this->id]);
        }
    }

    /** Aucun aliment n'appartient-il à cette catégorie ? */
    public function estVide(): bool
    {
        return (int) self::lireValeur('SELECT COUNT(*) FROM aliment WHERE categorie_id = ?', [$this->id]) === 0;
    }

    /**
     * Supprime la catégorie si elle est vide.
     * @throws \DomainException si des aliments l'utilisent encore
     */
    public function supprimer(): void
    {
        if (!$this->estVide()) {
            throw new \DomainException('La catégorie « ' . $this->nom . ' » contient encore des aliments : '
                . 'déplacez-les dans une autre catégorie avant de la supprimer.');
        }
        self::executer('DELETE FROM categorie_aliment WHERE id = ?', [$this->id]);
    }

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

    public function getNbAliments(): int
    {
        return $this->nbAliments;
    }
}
