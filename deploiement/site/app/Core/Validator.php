<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Validation des données d'un formulaire, côté serveur.
 *
 * Utilisation :
 *   $v = new Validator($_POST);
 *   $v->obligatoire('email', "L'e-mail")->email('email');
 *   if (!$v->estValide()) { … $v->getErreurs() … }
 *
 * Chaque règle ajoute au plus un message par champ (le premier problème
 * trouvé), en français, prêt à être affiché sous le champ.
 * La validation JavaScript n'est qu'un confort : celle-ci fait foi.
 */
final class Validator
{
    /** Tables et colonnes autorisées pour la règle unique() (les noms ne peuvent pas être des paramètres SQL). */
    private const COLONNES_UNIQUES = [
        'utilisateur' => ['email'],
        'categorie_aliment' => ['nom'],
        'categorie_recette' => ['nom'],
        'nutriment' => ['code'],
    ];

    /** @var array<string, mixed> */
    private array $donnees;

    /** @var array<string, string> message d'erreur par champ */
    private array $erreurs = [];

    public function __construct(array $donnees)
    {
        $this->donnees = $donnees;
    }

    // ------------------------------------------------------------------
    // Règles
    // ------------------------------------------------------------------

    /** Le champ doit être rempli. */
    public function obligatoire(string $champ, string $libelle): self
    {
        if ($this->texte($champ) === '') {
            $this->ajouterErreur($champ, $libelle . ' est obligatoire.');
        }
        return $this;
    }

    /** Adresse e-mail valide (si le champ est rempli). */
    public function email(string $champ): self
    {
        $valeur = $this->texte($champ);
        if ($valeur !== '' && filter_var($valeur, FILTER_VALIDATE_EMAIL) === false) {
            $this->ajouterErreur($champ, "L'adresse e-mail n'est pas valide.");
        }
        return $this;
    }

    /** Longueur minimale en caractères (si le champ est rempli). */
    public function longueurMin(string $champ, int $min): self
    {
        $valeur = $this->texte($champ);
        if ($valeur !== '' && mb_strlen($valeur) < $min) {
            $this->ajouterErreur($champ, "Ce champ doit contenir au moins $min caractères.");
        }
        return $this;
    }

    /** Longueur maximale en caractères. */
    public function longueurMax(string $champ, int $max): self
    {
        if (mb_strlen($this->texte($champ)) > $max) {
            $this->ajouterErreur($champ, "Ce champ ne doit pas dépasser $max caractères.");
        }
        return $this;
    }

    /** Nombre décimal, avec virgule ou point (si le champ est rempli). */
    public function nombre(string $champ): self
    {
        $valeur = $this->texte($champ);
        if ($valeur !== '' && self::normaliserNombre($valeur) === null) {
            $this->ajouterErreur($champ, 'Saisissez un nombre (par exemple 12,5).');
        }
        return $this;
    }

    /** Nombre compris entre $min et $max inclus (si le champ est rempli). */
    public function entre(string $champ, float $min, float $max): self
    {
        $valeur = $this->texte($champ);
        if ($valeur === '') {
            return $this;
        }
        $nombre = self::normaliserNombre($valeur);
        if ($nombre === null) {
            $this->ajouterErreur($champ, 'Saisissez un nombre (par exemple 12,5).');
        } elseif ($nombre < $min || $nombre > $max) {
            $this->ajouterErreur($champ, 'La valeur doit être comprise entre '
                . Format::nombre($min, self::decimales($min)) . ' et ' . Format::nombre($max, self::decimales($max)) . '.');
        }
        return $this;
    }

    /** Date valide au format AAAA-MM-JJ (celui de <input type="date">), si le champ est rempli. */
    public function date(string $champ): self
    {
        $valeur = $this->texte($champ);
        if ($valeur !== '' && self::lireDate($valeur) === null) {
            $this->ajouterErreur($champ, "La date n'est pas valide.");
        }
        return $this;
    }

    /** La date de $champFin doit être égale ou postérieure à celle de $champDebut. */
    public function dateApres(string $champDebut, string $champFin, string $message): self
    {
        $debut = self::lireDate($this->texte($champDebut));
        $fin = self::lireDate($this->texte($champFin));
        if ($debut !== null && $fin !== null && $fin < $debut) {
            $this->ajouterErreur($champFin, $message);
        }
        return $this;
    }

    /** La valeur doit faire partie d'une liste (si le champ est rempli). */
    public function dansListe(string $champ, array $valeursAutorisees): self
    {
        $valeur = $this->texte($champ);
        if ($valeur !== '' && !in_array($valeur, $valeursAutorisees, true)) {
            $this->ajouterErreur($champ, "La valeur choisie n'est pas valide.");
        }
        return $this;
    }

    /**
     * La valeur ne doit pas déjà exister dans la table (ex. e-mail unique).
     * $ignorerId permet de modifier un enregistrement sans qu'il entre en conflit avec lui-même.
     */
    public function unique(string $champ, string $table, string $colonne, string $message, ?int $ignorerId = null): self
    {
        if (!in_array($colonne, self::COLONNES_UNIQUES[$table] ?? [], true)) {
            throw new \InvalidArgumentException("Règle unique() non autorisée pour $table.$colonne.");
        }
        $valeur = $this->texte($champ);
        if ($valeur === '') {
            return $this;
        }
        // Les noms de table et de colonne viennent de la liste blanche ci-dessus.
        $sql = "SELECT COUNT(*) FROM $table WHERE $colonne = ?";
        $parametres = [$valeur];
        if ($ignorerId !== null) {
            $sql .= ' AND id <> ?';
            $parametres[] = $ignorerId;
        }
        $requete = Database::getConnexion()->prepare($sql);
        $requete->execute($parametres);
        if ((int) $requete->fetchColumn() > 0) {
            $this->ajouterErreur($champ, $message);
        }
        return $this;
    }

    /**
     * Numéro de téléphone (si le champ est rempli) : chiffres, espaces, points ou tirets,
     * avec un « + » initial facultatif. Exemples acceptés : 0550 12 34 56, +213 550 12 34 56.
     */
    public function telephone(string $champ): self
    {
        $valeur = $this->texte($champ);
        $chiffres = preg_replace('/\D/', '', $valeur);
        if ($valeur !== '' && (!preg_match('/^\+?[0-9][0-9 .\-]*$/', $valeur) || strlen($chiffres) < 9 || strlen($chiffres) > 15)) {
            $this->ajouterErreur($champ, 'Le numéro de téléphone n\'est pas valide (exemple : 0550 12 34 56).');
        }
        return $this;
    }

    /** Mot de passe : au moins 8 caractères, dont au moins une lettre et un chiffre. */
    public function motDePasse(string $champ): self
    {
        $valeur = (string) ($this->donnees[$champ] ?? '');
        if ($valeur === '') {
            return $this;
        }
        if (mb_strlen($valeur) < 8 || !preg_match('/\p{L}/u', $valeur) || !preg_match('/\d/', $valeur)) {
            $this->ajouterErreur($champ, 'Le mot de passe doit contenir au moins 8 caractères, dont une lettre et un chiffre.');
        }
        return $this;
    }

    /** Deux champs doivent être identiques (confirmation du mot de passe). */
    public function identique(string $champ, string $champConfirmation, string $message): self
    {
        if (($this->donnees[$champ] ?? '') !== ($this->donnees[$champConfirmation] ?? '')) {
            $this->ajouterErreur($champConfirmation, $message);
        }
        return $this;
    }

    // ------------------------------------------------------------------
    // Résultat
    // ------------------------------------------------------------------

    public function estValide(): bool
    {
        return $this->erreurs === [];
    }

    /** @return array<string, string> */
    public function getErreurs(): array
    {
        return $this->erreurs;
    }

    /** Ajoute une erreur trouvée ailleurs (par exemple par un modèle). */
    public function ajouterErreur(string $champ, string $message): void
    {
        // On garde seulement le premier message de chaque champ.
        if (!isset($this->erreurs[$champ])) {
            $this->erreurs[$champ] = $message;
        }
    }

    // ------------------------------------------------------------------
    // Outils statiques
    // ------------------------------------------------------------------

    /**
     * Convertit une saisie en nombre : « 12,5 », « 12.5 » et « 12 » sont acceptés.
     * Renvoie null si la saisie n'est pas un nombre.
     */
    public static function normaliserNombre(string $saisie): ?float
    {
        $texte = str_replace(',', '.', trim($saisie));
        if (!preg_match('/^-?\d+(\.\d+)?$/', $texte)) {
            return null;
        }
        return (float) $texte;
    }

    /** Lit une date AAAA-MM-JJ stricte (refuse par exemple le 31/02). */
    public static function lireDate(string $saisie): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $saisie);
        return ($date !== false && $date->format('Y-m-d') === $saisie) ? $date : null;
    }

    /** Valeur texte d'un champ, sans les espaces autour. */
    private function texte(string $champ): string
    {
        $valeur = $this->donnees[$champ] ?? '';
        return is_scalar($valeur) ? trim((string) $valeur) : '';
    }

    /** Nombre de décimales à afficher pour une borne (0 pour un entier). */
    private static function decimales(float $nombre): int
    {
        return floor($nombre) === $nombre ? 0 : 1;
    }
}
