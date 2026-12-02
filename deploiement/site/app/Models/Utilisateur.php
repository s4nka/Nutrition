<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Utilisateur de l'application (classe abstraite).
 *
 * Elle regroupe ce qui est commun à tous les comptes : identité, e-mail,
 * mot de passe haché, état actif, et la logique de connexion.
 * Les sous-classes concrètes sont Nutritionniste (et NutritionnisteChef)
 * et Patient. En base, la table « utilisateur » est complétée par les
 * tables « nutritionniste » ou « patient » (une table par classe).
 */
abstract class Utilisateur extends Model
{
    public const ROLE_CHEF = 'chef';
    public const ROLE_NUTRITIONNISTE = 'nutritionniste';
    public const ROLE_PATIENT = 'patient';

    /**
     * Colonnes lues pour reconstruire n'importe quel utilisateur.
     * Les LEFT JOIN ramènent les colonnes de la sous-table qui le concerne
     * (les autres sont NULL). Les deux colonnes « telephone » sont renommées.
     * Pour un patient, « statut_inscription » est le statut de sa dernière demande
     * d'inscription en ligne (NULL si son dossier a été créé à la clinique).
     */
    protected const SQL_SELECTION = "SELECT u.id, u.nom, u.prenom, u.email, u.mot_de_passe, u.role, u.actif,
            u.date_creation, u.derniere_connexion, u.tour_vu_le,
            n.telephone AS nutritionniste_telephone, n.specialite,
            p.nutritionniste_id, p.sexe, p.date_naissance, p.telephone AS patient_telephone,
            p.taille_cm, p.poids_kg, p.niveau_activite, p.objectif, p.allergies, p.notes, p.date_consentement,
            (SELECT d.statut FROM demande d WHERE d.patient_id = u.id AND d.type = 'inscription'
                ORDER BY d.id DESC LIMIT 1) AS statut_inscription
        FROM utilisateur u
        LEFT JOIN nutritionniste n ON n.utilisateur_id = u.id
        LEFT JOIN patient p ON p.utilisateur_id = u.id";

    protected ?int $id = null;
    protected string $nom = '';
    protected string $prenom = '';
    protected string $email = '';
    protected string $motDePasse = '';          // haché, jamais en clair
    protected bool $actif = true;
    protected ?string $dateCreation = null;
    protected ?string $derniereConnexion = null;
    /** Phase 8F : date à laquelle la visite guidée a été vue ou passée (null = à montrer). */
    protected ?string $tourVuLe = null;

    // ------------------------------------------------------------------
    // Méthodes que chaque sous-classe doit définir
    // ------------------------------------------------------------------

    /** Rôle enregistré en base ('chef', 'nutritionniste' ou 'patient'). */
    abstract public function getRole(): string;

    /** Libellé du rôle affiché dans l'interface (badge). */
    abstract public function getLibelleRole(): string;

    // ------------------------------------------------------------------
    // Connexion et recherche
    // ------------------------------------------------------------------

    /**
     * Vérifie un e-mail et un mot de passe.
     * Renvoie l'utilisateur si tout est correct et le compte actif ;
     * sinon null, sans dire pourquoi (le message d'erreur reste générique).
     */
    public static function seConnecter(string $email, string $motDePasse): ?Utilisateur
    {
        $utilisateur = self::trouverParEmail($email);

        if ($utilisateur === null) {
            // On calcule quand même un hachage (aussi lent qu'une vérification) : la réponse
            // prend le même temps, et un attaquant ne peut pas deviner quels e-mails existent.
            self::hacherMotDePasse($motDePasse);
            return null;
        }
        if (!$utilisateur->verifierMotDePasse($motDePasse) || !$utilisateur->estActif()) {
            return null;   // RG06 : un compte désactivé ne peut plus se connecter
        }

        // Si l'algorithme de hachage par défaut de PHP a évolué, on met le hachage à jour.
        if (password_needs_rehash($utilisateur->motDePasse, PASSWORD_DEFAULT)) {
            $utilisateur->enregistrerMotDePasse($motDePasse);
        }
        $utilisateur->enregistrerConnexion();
        return $utilisateur;
    }

    /** Trouve un utilisateur par son identifiant (objet de la bonne sous-classe). */
    public static function trouverParId(int $id): ?Utilisateur
    {
        $ligne = self::lireUne(self::SQL_SELECTION . ' WHERE u.id = ?', [$id]);
        return $ligne === null ? null : self::depuisLigne($ligne);
    }

    /** Trouve un utilisateur par son e-mail (insensible à la casse grâce à la collation). */
    public static function trouverParEmail(string $email): ?Utilisateur
    {
        $ligne = self::lireUne(self::SQL_SELECTION . ' WHERE u.email = ?', [trim($email)]);
        return $ligne === null ? null : self::depuisLigne($ligne);
    }

    /**
     * Fabrique : construit l'objet de la bonne sous-classe à partir d'une
     * ligne de la base, selon la colonne « role ».
     */
    public static function depuisLigne(array $ligne): Utilisateur
    {
        $utilisateur = match ($ligne['role'] ?? null) {
            self::ROLE_CHEF => new NutritionnisteChef(),
            self::ROLE_NUTRITIONNISTE => new Nutritionniste(),
            self::ROLE_PATIENT => new Patient(),
            default => throw new \UnexpectedValueException('Rôle inconnu : ' . ($ligne['role'] ?? '(vide)')),
        };
        $utilisateur->remplir($ligne);
        return $utilisateur;
    }

    /**
     * Copie les colonnes communes dans l'objet. Les sous-classes redéfinissent
     * cette méthode pour ajouter leurs propres colonnes (en appelant parent::remplir()).
     */
    protected function remplir(array $ligne): void
    {
        $this->id = (int) $ligne['id'];
        $this->nom = $ligne['nom'];
        $this->prenom = $ligne['prenom'];
        $this->email = $ligne['email'];
        $this->motDePasse = $ligne['mot_de_passe'];
        $this->actif = (bool) $ligne['actif'];
        $this->dateCreation = $ligne['date_creation'] ?? null;
        $this->derniereConnexion = $ligne['derniere_connexion'] ?? null;
        $this->tourVuLe = $ligne['tour_vu_le'] ?? null;
    }

    // ------------------------------------------------------------------
    // Mot de passe et état du compte
    // ------------------------------------------------------------------

    /** Hache un mot de passe en clair (bcrypt via PASSWORD_DEFAULT). */
    public static function hacherMotDePasse(string $motDePasseClair): string
    {
        return password_hash($motDePasseClair, PASSWORD_DEFAULT);
    }

    /**
     * Mot de passe provisoire lisible, facile à dicter ou à recopier :
     * 4 syllabes (consonne + voyelle), puis 2 chiffres, ex. « Tabimeku47 ».
     * Il respecte la règle des mots de passe (8 caractères, une lettre, un chiffre).
     * Les caractères ambigus (l, o, 0, 1) sont exclus. random_int() est un générateur sûr.
     */
    public static function genererMotDePasse(): string
    {
        $consonnes = 'bdfgjkmnprstvz';
        $voyelles = 'aeiu';
        $motDePasse = '';
        for ($i = 0; $i < 4; $i++) {
            $motDePasse .= $consonnes[random_int(0, strlen($consonnes) - 1)] . $voyelles[random_int(0, strlen($voyelles) - 1)];
        }
        return ucfirst($motDePasse) . random_int(2, 9) . random_int(2, 9);
    }

    /** Le mot de passe en clair correspond-il au hachage enregistré ? */
    public function verifierMotDePasse(string $motDePasseClair): bool
    {
        return $this->motDePasse !== '' && password_verify($motDePasseClair, $this->motDePasse);
    }

    /**
     * Change le mot de passe de l'utilisateur après avoir vérifié l'ancien.
     * @throws \InvalidArgumentException si l'ancien mot de passe est faux
     */
    public function changerMotDePasse(string $ancien, string $nouveau): void
    {
        if (!$this->verifierMotDePasse($ancien)) {
            throw new \InvalidArgumentException('Le mot de passe actuel est incorrect.');
        }
        $this->enregistrerMotDePasse($nouveau);
    }

    /** Enregistre un nouveau mot de passe (haché) en base. */
    protected function enregistrerMotDePasse(string $motDePasseClair): void
    {
        $this->motDePasse = self::hacherMotDePasse($motDePasseClair);
        self::executer('UPDATE utilisateur SET mot_de_passe = ? WHERE id = ?', [$this->motDePasse, $this->id]);
    }

    /** Note la date de la connexion. */
    protected function enregistrerConnexion(): void
    {
        self::executer('UPDATE utilisateur SET derniere_connexion = NOW() WHERE id = ?', [$this->id]);
        $this->derniereConnexion = date('Y-m-d H:i:s');
    }

    /**
     * Active ou désactive le compte (RG06 : on ne supprime jamais un compte).
     * Les règles (qui a le droit de le faire) sont dans NutritionnisteChef.
     */
    public function modifierActif(bool $actif): void
    {
        self::executer('UPDATE utilisateur SET actif = ? WHERE id = ?', [$actif, $this->id]);
        $this->actif = $actif;
    }

    /**
     * Insère la ligne « utilisateur » (partie commune) et récupère l'identifiant.
     * Appelée par les sous-classes, à l'intérieur de leur transaction.
     */
    protected function insererUtilisateur(string $motDePasseClair): void
    {
        $this->motDePasse = self::hacherMotDePasse($motDePasseClair);
        self::executer(
            'INSERT INTO utilisateur (nom, prenom, email, mot_de_passe, role, actif) VALUES (?, ?, ?, ?, ?, ?)',
            [$this->nom, $this->prenom, $this->email, $this->motDePasse, $this->getRole(), $this->actif]
        );
        $this->id = (int) self::db()->lastInsertId();
    }

    /** Met à jour la ligne « utilisateur » (partie commune). */
    protected function mettreAJourUtilisateur(): void
    {
        self::executer(
            'UPDATE utilisateur SET nom = ?, prenom = ?, email = ? WHERE id = ?',
            [$this->nom, $this->prenom, $this->email, $this->id]
        );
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

    public function getPrenom(): string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): void
    {
        $this->prenom = trim($prenom);
    }

    /** Prénom et nom, par exemple « Amina Benali ». */
    public function getNomComplet(): string
    {
        return $this->prenom . ' ' . $this->nom;
    }

    /** Initiales pour l'avatar du menu, par exemple « AB ». */
    public function getInitiales(): string
    {
        return mb_strtoupper(mb_substr($this->prenom, 0, 1) . mb_substr($this->nom, 0, 1));
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = mb_strtolower(trim($email));
    }

    public function estActif(): bool
    {
        return $this->actif;
    }

    public function getDateCreation(): ?string
    {
        return $this->dateCreation;
    }

    public function getDerniereConnexion(): ?string
    {
        return $this->derniereConnexion;
    }

    // ------------------------------------------------------------------
    // Visite guidée (phase 8F)
    // ------------------------------------------------------------------

    public function getTourVuLe(): ?string
    {
        return $this->tourVuLe;
    }

    /** Vrai si la visite guidée a déjà été vue ou passée : elle n'est montrée qu'une fois. */
    public function aVuLeTour(): bool
    {
        return $this->tourVuLe !== null;
    }

    /**
     * Note que la visite guidée a été vue (terminée ou passée). La première date est conservée :
     * appeler la méthode deux fois ne change rien.
     */
    public function marquerTourVu(): void
    {
        self::executer('UPDATE utilisateur SET tour_vu_le = COALESCE(tour_vu_le, NOW()) WHERE id = ?', [$this->id]);
        $this->tourVuLe = $this->tourVuLe ?? date('Y-m-d H:i:s');
    }
}
