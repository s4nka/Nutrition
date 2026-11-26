<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Nutritionniste : membre de l'équipe de la clinique.
 *
 * Hérite de Utilisateur et ajoute le téléphone et la spécialité
 * (table « nutritionniste »). Il gère ses propres patients et ne modifie
 * que les aliments et recettes qu'il a créés.
 */
class Nutritionniste extends Utilisateur
{
    protected ?string $telephone = null;
    protected ?string $specialite = null;

    public function getRole(): string
    {
        return self::ROLE_NUTRITIONNISTE;
    }

    public function getLibelleRole(): string
    {
        return 'Nutritionniste';
    }

    /** Ajoute les colonnes propres au nutritionniste. */
    protected function remplir(array $ligne): void
    {
        parent::remplir($ligne);
        $this->telephone = $ligne['nutritionniste_telephone'] ?? null;
        $this->specialite = $ligne['specialite'] ?? null;
    }

    // ------------------------------------------------------------------
    // Droits (redéfinis dans NutritionnisteChef)
    // ------------------------------------------------------------------

    /**
     * Un nutritionniste ne gère que ses propres patients.
     *
     * RG15 : c'est le nutritionniste ACTUEL du patient (patient.nutritionniste_id)
     * qui compte, jamais l'auteur d'un programme. Pour un programme, même passé,
     * on appelle donc peutGererPatient($programme->getPatient()). Après une
     * réaffectation, l'ancien nutritionniste n'a plus accès (403).
     * RG22 : une personne inscrite en ligne qui n'a pas encore de nutritionniste (null)
     * n'est accessible à AUCUN nutritionniste (seul le chef la voit).
     */
    public function peutGererPatient(Patient $patient): bool
    {
        return $patient->getNutritionnisteId() !== null && $patient->getNutritionnisteId() === $this->id;
    }

    /** Un nutritionniste ne modifie que les aliments et recettes dont il est l'auteur. */
    public function peutModifierContenuDe(?int $auteurId): bool
    {
        return $auteurId !== null && $auteurId === $this->id;
    }

    // ------------------------------------------------------------------
    // Patients (redéfinis dans NutritionnisteChef)
    // ------------------------------------------------------------------

    /**
     * Patients de CE nutritionniste, page par page. Le filtre est imposé ici, dans
     * le modèle : un nutritionniste ne peut pas obtenir la liste des patients d'un autre.
     * Le paramètre $filtreNutritionniste ne sert qu'au chef (il est ignoré ici).
     *
     * @return Patient[]
     */
    public function getPatients(string $recherche, ?bool $actif, int $page, ?int $filtreNutritionniste = null): array
    {
        return Patient::rechercher($recherche, $actif, $this->id, $page);
    }

    /** Nombre de résultats de getPatients() (pour la pagination). */
    public function compterPatients(string $recherche, ?bool $actif, ?int $filtreNutritionniste = null): int
    {
        return Patient::compterRecherche($recherche, $actif, $this->id);
    }

    /**
     * Crée le compte d'un patient rattaché à ce nutritionniste.
     * Le paramètre $referent ne sert qu'au chef (il est ignoré ici : un nutritionniste
     * ne crée des patients que pour lui-même).
     */
    public function creerPatient(array $donnees, string $motDePasseProvisoire, ?Nutritionniste $referent = null, ?array $exclusions = null): Patient
    {
        $patient = new Patient();
        $patient->modifierInformations($donnees);
        if ($exclusions !== null) {
            // Phase 8D : allergies et exclusions enregistrées dans la même transaction que le dossier.
            $patient->definirExclusions($exclusions, $this);
        }
        $patient->setNutritionnisteId($this->id);
        $patient->creer($motDePasseProvisoire, $this->id);
        return $patient;
    }

    // ------------------------------------------------------------------
    // Programmes (redéfinis dans NutritionnisteChef)
    // ------------------------------------------------------------------

    /**
     * Crée un programme (brouillon) pour un patient que ce nutritionniste suit.
     * Le nutritionniste connecté en devient l'auteur (« Élaboré par … »).
     * @throws \DomainException si le patient est suivi par un autre nutritionniste (RG15)
     */
    public function creerProgramme(Patient $patient, array $donnees): Programme
    {
        if (!$this->peutGererPatient($patient)) {
            throw new \DomainException('Ce patient est suivi par un autre nutritionniste.');
        }
        return Programme::creer($patient, $this, $donnees);
    }

    /**
     * Programmes des patients que CE nutritionniste suit actuellement (RG15 : même
     * ceux élaborés par un collègue avant une réaffectation), page par page.
     * @return Programme[]
     */
    public function getProgrammes(string $recherche, ?string $statut, ?int $patientId, int $page): array
    {
        return Programme::rechercher($this->id, $recherche, $statut, $patientId, $page);
    }

    public function compterProgrammes(string $recherche, ?string $statut, ?int $patientId): int
    {
        return Programme::compterRecherche($this->id, $recherche, $statut, $patientId);
    }

    /**
     * Programmes (brouillon ou actif) de SES patients où l'on peut encore ajouter un repas
     * (« Ajouter au programme… » depuis la recherche de repas).
     * @return Programme[]
     */
    public function getProgrammesModifiables(): array
    {
        return Programme::modifiablesPourReferent($this->id);
    }

    /**
     * Indicateurs du tableau de bord pour SES patients (RG15 : nutritionniste actuel).
     * Redéfinie dans NutritionnisteChef : toute la clinique.
     */
    public function getTableauDeBord(): TableauDeBord
    {
        return new TableauDeBord($this->id);
    }

    // ------------------------------------------------------------------
    // Enregistrement
    // ------------------------------------------------------------------

    /**
     * Enregistre le nutritionniste : création (utilisateur + nutritionniste,
     * dans une transaction) si l'objet est nouveau, sinon mise à jour.
     *
     * @param string|null $motDePasseClair obligatoire à la création
     */
    public function enregistrer(?string $motDePasseClair = null): void
    {
        if ($this->id === null && ($motDePasseClair === null || $motDePasseClair === '')) {
            throw new \InvalidArgumentException('Un mot de passe est obligatoire pour créer un compte.');
        }
        self::enTransaction(function () use ($motDePasseClair): void {
            if ($this->id === null) {
                $this->insererUtilisateur($motDePasseClair);
                self::executer(
                    'INSERT INTO nutritionniste (utilisateur_id, telephone, specialite) VALUES (?, ?, ?)',
                    [$this->id, $this->telephone, $this->specialite]
                );
            } else {
                $this->mettreAJourUtilisateur();
                self::executer(
                    'UPDATE nutritionniste SET telephone = ?, specialite = ? WHERE utilisateur_id = ?',
                    [$this->telephone, $this->specialite, $this->id]
                );
            }
        });
    }

    // ------------------------------------------------------------------
    // Recherche (liste des nutritionnistes, réservée au chef)
    // ------------------------------------------------------------------

    /**
     * Nutritionnistes (hors chef) correspondant à une recherche, page par page.
     *
     * @param string    $recherche texte cherché dans le nom, le prénom ou l'e-mail
     * @param bool|null $actif     true = actifs, false = désactivés, null = tous
     * @return Nutritionniste[]
     */
    public static function rechercher(string $recherche, ?bool $actif, int $page, int $parPage = ELEMENTS_PAR_PAGE): array
    {
        [$where, $parametres] = self::conditionsRecherche($recherche, $actif);
        $parametres['limite'] = $parPage;
        $parametres['decalage'] = ($page - 1) * $parPage;

        $lignes = self::lireTout(
            self::SQL_SELECTION . ' WHERE ' . $where . ' ORDER BY u.nom, u.prenom LIMIT :limite OFFSET :decalage',
            $parametres
        );
        return array_map(fn (array $ligne) => self::depuisLigne($ligne), $lignes);
    }

    /** Nombre total de résultats de rechercher() (pour la pagination). */
    public static function compterRecherche(string $recherche, ?bool $actif): int
    {
        [$where, $parametres] = self::conditionsRecherche($recherche, $actif);
        return (int) self::lireValeur('SELECT COUNT(*) FROM utilisateur u WHERE ' . $where, $parametres);
    }

    /**
     * Nutritionnistes actifs, chef compris (pour choisir le référent d'un patient).
     * @return Nutritionniste[]
     */
    public static function trouverActifs(): array
    {
        $lignes = self::lireTout(
            self::SQL_SELECTION . ' WHERE u.role IN (?, ?) AND u.actif = 1 ORDER BY u.nom, u.prenom',
            [self::ROLE_CHEF, self::ROLE_NUTRITIONNISTE]
        );
        return array_map(fn (array $ligne) => self::depuisLigne($ligne), $lignes);
    }

    /** Nombre de nutritionnistes (hors chef) actifs ou désactivés. */
    public static function compterParEtat(bool $actif): int
    {
        return (int) self::lireValeur(
            'SELECT COUNT(*) FROM utilisateur WHERE role = ? AND actif = ?',
            [self::ROLE_NUTRITIONNISTE, $actif]
        );
    }

    /**
     * Construit la clause WHERE commune à rechercher() et compterRecherche().
     * Seules des valeurs (jamais du SQL saisi) sont passées en paramètres.
     * @return array{0: string, 1: array}
     */
    private static function conditionsRecherche(string $recherche, ?bool $actif): array
    {
        $conditions = ['u.role = :role'];
        $parametres = ['role' => self::ROLE_NUTRITIONNISTE];

        if (trim($recherche) !== '') {
            // Un nom de paramètre par usage : les requêtes préparées natives l'exigent.
            $conditions[] = '(u.nom LIKE :r1 OR u.prenom LIKE :r2 OR u.email LIKE :r3'
                . " OR CONCAT(u.prenom, ' ', u.nom) LIKE :r4)";
            $motif = self::motifRecherche($recherche);
            $parametres += ['r1' => $motif, 'r2' => $motif, 'r3' => $motif, 'r4' => $motif];
        }
        if ($actif !== null) {
            $conditions[] = 'u.actif = :actif';
            $parametres['actif'] = $actif;
        }
        return [implode(' AND ', $conditions), $parametres];
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): void
    {
        $telephone = trim((string) $telephone);
        $this->telephone = $telephone === '' ? null : $telephone;
    }

    public function getSpecialite(): ?string
    {
        return $this->specialite;
    }

    public function setSpecialite(?string $specialite): void
    {
        $specialite = trim((string) $specialite);
        $this->specialite = $specialite === '' ? null : $specialite;
    }
}
