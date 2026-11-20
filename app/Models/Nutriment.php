<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Nutriment suivi par l'application (énergie, protéines, calcium…).
 *
 * La liste est stockée en base (table « nutriment ») : le chef peut la
 * modifier sans toucher au code. Le code (« energie », « proteines »…)
 * est l'identifiant stable utilisé partout dans le code PHP : il ne
 * change plus une fois créé.
 */
class Nutriment extends Model
{
    /** Unités proposées pour un nutriment. */
    public const UNITES = ['kcal', 'kJ', 'g', 'mg', 'µg'];

    /** Liste des nutriments gardée en mémoire pendant la requête (vidée à chaque enregistrement). */
    private static ?array $cache = null;

    private ?int $id = null;
    private string $code = '';
    private string $nom = '';
    private string $unite = 'g';
    private bool $principal = false;
    private int $ordre = 0;

    /**
     * Tous les nutriments, dans l'ordre d'affichage.
     * Le résultat est gardé en mémoire pendant la requête (il sert souvent).
     * @return Nutriment[]
     */
    public static function trouverTous(): array
    {
        if (self::$cache === null) {
            $lignes = self::lireTout('SELECT * FROM nutriment ORDER BY ordre, nom');
            self::$cache = array_map(fn (array $ligne) => self::depuisLigne($ligne), $lignes);
        }
        return self::$cache;
    }

    /** Nutriments principaux (affichés dans les listes, les programmes, l'espace patient). */
    public static function trouverPrincipaux(): array
    {
        return array_values(array_filter(self::trouverTous(), fn (Nutriment $n) => $n->estPrincipal()));
    }

    /** Nutriments secondaires (affichés dans les fiches détaillées). */
    public static function trouverSecondaires(): array
    {
        return array_values(array_filter(self::trouverTous(), fn (Nutriment $n) => !$n->estPrincipal()));
    }

    public static function trouverParId(int $id): ?Nutriment
    {
        $ligne = self::lireUne('SELECT * FROM nutriment WHERE id = ?', [$id]);
        return $ligne === null ? null : self::depuisLigne($ligne);
    }

    /** Ordre d'affichage proposé pour un nouveau nutriment (à la fin de la liste). */
    public static function ordreSuivant(): int
    {
        return (int) self::lireValeur('SELECT COALESCE(MAX(ordre), 0) + 1 FROM nutriment');
    }

    private static function depuisLigne(array $ligne): Nutriment
    {
        $n = new Nutriment();
        $n->id = (int) $ligne['id'];
        $n->code = $ligne['code'];
        $n->nom = $ligne['nom'];
        $n->unite = $ligne['unite'];
        $n->principal = (bool) $ligne['principal'];
        $n->ordre = (int) $ligne['ordre'];
        return $n;
    }

    /**
     * Enregistre le nutriment.
     * - Création : insère le nutriment puis une valeur INCONNUE (NULL) pour chaque
     *   aliment existant, dans une même transaction.
     * - Modification : le code n'est jamais modifié (il est utilisé par le code PHP).
     */
    public function enregistrer(): void
    {
        self::$cache = null;
        if ($this->id !== null) {
            self::executer(
                'UPDATE nutriment SET nom = ?, unite = ?, principal = ?, ordre = ? WHERE id = ?',
                [$this->nom, $this->unite, $this->principal, $this->ordre, $this->id]
            );
            return;
        }

        self::enTransaction(function (): void {
            self::executer(
                'INSERT INTO nutriment (code, nom, unite, principal, ordre) VALUES (?, ?, ?, ?, ?)',
                [$this->code, $this->nom, $this->unite, $this->principal, $this->ordre]
            );
            $this->id = (int) self::db()->lastInsertId();
            // Pour les aliments existants, la valeur de ce nouveau nutriment est inconnue (NULL).
            self::executer(
                'INSERT INTO aliment_nutriment (aliment_id, nutriment_id, valeur_pour_100) SELECT id, ?, NULL FROM aliment',
                [$this->id]
            );
        });
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    /** Le code ne peut être fixé qu'à la création. */
    public function setCode(string $code): void
    {
        if ($this->id !== null) {
            throw new \LogicException('Le code d\'un nutriment ne peut pas être modifié.');
        }
        $this->code = trim($code);
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): void
    {
        $this->nom = trim($nom);
    }

    public function getUnite(): string
    {
        return $this->unite;
    }

    public function setUnite(string $unite): void
    {
        $this->unite = $unite;
    }

    public function estPrincipal(): bool
    {
        return $this->principal;
    }

    public function setPrincipal(bool $principal): void
    {
        $this->principal = $principal;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): void
    {
        $this->ordre = $ordre;
    }
}
