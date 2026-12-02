<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Format;

/**
 * Patient suivi par un nutritionniste.
 *
 * Hérite de Utilisateur (il se connecte à son espace) et ajoute son dossier
 * (table « patient ») : identité, mesures, activité, objectif, allergies, notes.
 *
 * Règles :
 * - RG06 : un compte n'est jamais supprimé, seulement désactivé ;
 * - RG07 : un patient a au plus un nutritionniste à la fois ;
 * - RG15 : l'accès au dossier dépend de son nutritionniste ACTUEL
 *   (Nutritionniste::peutGererPatient()) ;
 * - RG22 : une personne inscrite en ligne n'a PAS de nutritionniste (null) tant que le
 *   chef n'a pas validé son inscription : elle n'accède alors qu'à sa page d'attente,
 *   à « Mes demandes » et à « Mon compte » (estEnAttenteAffectation()).
 */
class Patient extends Utilisateur
{
    /** Valeurs possibles et libellés affichés. */
    public const SEXES = [
        'homme' => 'Homme',
        'femme' => 'Femme',
    ];

    public const NIVEAUX_ACTIVITE = [
        'sedentaire' => 'Sédentaire',
        'leger' => 'Légèrement actif',
        'modere' => 'Modérément actif',
        'tres_actif' => 'Très actif',
        'extreme' => 'Extrêmement actif',
    ];

    public const OBJECTIFS = [
        'perte_poids' => 'Perte de poids',
        'prise_masse' => 'Prise de masse',
        'maintien' => 'Maintien',
        'reequilibrage' => 'Rééquilibrage alimentaire',
        'autre' => 'Autre',
    ];

    /**
     * Catégories de l'IMC de l'Organisation mondiale de la santé (adultes) :
     * borne supérieure (exclue) => libellé.
     */
    public const CATEGORIES_IMC = [
        '18.5' => 'Insuffisance pondérale',
        '25' => 'Corpulence normale',
        '30' => 'Surpoids',
        '35' => 'Obésité modérée (classe I)',
        '40' => 'Obésité sévère (classe II)',
        'INF' => 'Obésité morbide (classe III)',
    ];

    /**
     * Valeur du filtre « nutritionniste » de rechercher() pour les patients SANS nutritionniste
     * (inscriptions en ligne en attente ou refusées). Réservée au chef : un nutritionniste
     * passe toujours son propre identifiant (Nutritionniste::getPatients()).
     */
    public const SANS_NUTRITIONNISTE = 0;

    /**
     * Colonnes lues pour un patient, avec le nom de son nutritionniste.
     * LEFT JOIN : une personne inscrite en ligne n'a pas encore de nutritionniste (RG22) ;
     * avec un JOIN simple, elle disparaîtrait aussi de la liste du chef.
     */
    private const SQL_SELECTION_PATIENT = "SELECT u.id, u.nom, u.prenom, u.email, u.mot_de_passe, u.role, u.actif,
            u.date_creation, u.derniere_connexion,
            p.nutritionniste_id, p.sexe, p.date_naissance, p.telephone AS patient_telephone, p.taille_cm, p.poids_kg,
            p.niveau_activite, p.objectif, p.allergies, p.notes, p.date_consentement,
            (SELECT d.statut FROM demande d WHERE d.patient_id = u.id AND d.type = 'inscription'
                ORDER BY d.id DESC LIMIT 1) AS statut_inscription,
            CONCAT(r.prenom, ' ', r.nom) AS nutritionniste_nom
        FROM utilisateur u
        JOIN patient p ON p.utilisateur_id = u.id
        LEFT JOIN utilisateur r ON r.id = p.nutritionniste_id";

    protected ?int $nutritionnisteId = null;
    protected ?string $nutritionnisteNom = null;
    protected string $sexe = '';
    protected ?string $dateNaissance = null;
    protected ?string $telephone = null;
    protected ?float $tailleCm = null;
    protected ?float $poidsKg = null;
    protected ?string $niveauActivite = null;
    protected ?string $objectif = null;
    protected ?string $allergies = null;
    protected ?string $notes = null;
    protected ?string $dateConsentement = null;
    /** Statut de la dernière demande d'inscription en ligne (null = dossier créé à la clinique). */
    protected ?string $statutInscription = null;
    /** @var PatientExclusion[]|null exclusions lues à la demande (getExclusions()) */
    protected ?array $exclusions = null;
    /** Exclusions à enregistrer avec le dossier (definirExclusions()), et leur auteur. */
    private ?array $exclusionsAEnregistrer = null;
    private ?Utilisateur $auteurExclusions = null;

    public function getRole(): string
    {
        return self::ROLE_PATIENT;
    }

    public function getLibelleRole(): string
    {
        return 'Patient';
    }

    /** Ajoute les colonnes propres au patient. */
    protected function remplir(array $ligne): void
    {
        parent::remplir($ligne);
        $this->nutritionnisteId = isset($ligne['nutritionniste_id']) ? (int) $ligne['nutritionniste_id'] : null;
        $this->nutritionnisteNom = $ligne['nutritionniste_nom'] ?? null;
        $this->sexe = $ligne['sexe'] ?? '';
        $this->dateNaissance = $ligne['date_naissance'] ?? null;
        $this->telephone = $ligne['patient_telephone'] ?? null;
        $this->tailleCm = isset($ligne['taille_cm']) ? (float) $ligne['taille_cm'] : null;
        $this->poidsKg = isset($ligne['poids_kg']) ? (float) $ligne['poids_kg'] : null;
        $this->niveauActivite = $ligne['niveau_activite'] ?? null;
        $this->objectif = $ligne['objectif'] ?? null;
        $this->allergies = $ligne['allergies'] ?? null;
        $this->notes = $ligne['notes'] ?? null;
        $this->dateConsentement = $ligne['date_consentement'] ?? null;
        $this->statutInscription = $ligne['statut_inscription'] ?? null;
    }

    // ------------------------------------------------------------------
    // Recherche (toujours limitée par le nutritionniste : voir Nutritionniste::getPatients())
    // ------------------------------------------------------------------

    /**
     * Patients correspondant à une recherche, page par page.
     * Cette méthode est appelée par Nutritionniste::getPatients(), qui impose son
     * propre identifiant : un nutritionniste ne reçoit ainsi jamais les patients d'un autre.
     *
     * @param int|null $nutritionnisteId patients de ce nutritionniste seulement (null = tous, réservé au chef ;
     *                               SANS_NUTRITIONNISTE = ceux qui attendent une affectation, chef seulement)
     * @return Patient[]
     */
    public static function rechercher(string $texte, ?bool $actif, ?int $nutritionnisteId, int $page, int $parPage = ELEMENTS_PAR_PAGE): array
    {
        [$where, $parametres] = self::conditionsRecherche($texte, $actif, $nutritionnisteId);
        $parametres['limite'] = $parPage;
        $parametres['decalage'] = ($page - 1) * $parPage;
        $lignes = self::lireTout(
            self::SQL_SELECTION_PATIENT . " WHERE $where ORDER BY u.nom, u.prenom LIMIT :limite OFFSET :decalage",
            $parametres
        );
        return array_map(fn (array $l) => self::depuisLigne($l), $lignes);
    }

    /** Nombre total de résultats de rechercher() (pour la pagination). */
    public static function compterRecherche(string $texte, ?bool $actif, ?int $nutritionnisteId): int
    {
        [$where, $parametres] = self::conditionsRecherche($texte, $actif, $nutritionnisteId);
        return (int) self::lireValeur(
            "SELECT COUNT(*) FROM utilisateur u JOIN patient p ON p.utilisateur_id = u.id WHERE $where",
            $parametres
        );
    }

    /** @return array{0: string, 1: array} */
    private static function conditionsRecherche(string $texte, ?bool $actif, ?int $nutritionnisteId): array
    {
        $conditions = ['1 = 1'];
        $parametres = [];
        if ($nutritionnisteId === self::SANS_NUTRITIONNISTE) {
            $conditions[] = 'p.nutritionniste_id IS NULL';
        } elseif ($nutritionnisteId !== null) {
            $conditions[] = 'p.nutritionniste_id = :nutritionniste';
            $parametres['nutritionniste'] = $nutritionnisteId;
        }
        if (trim($texte) !== '') {
            // Un nom de paramètre par usage : les requêtes préparées natives l'exigent.
            $conditions[] = "(u.nom LIKE :r1 OR u.prenom LIKE :r2 OR u.email LIKE :r3 OR CONCAT(u.prenom, ' ', u.nom) LIKE :r4)";
            $motif = self::motifRecherche($texte);
            $parametres += ['r1' => $motif, 'r2' => $motif, 'r3' => $motif, 'r4' => $motif];
        }
        if ($actif !== null) {
            $conditions[] = 'u.actif = :actif';
            $parametres['actif'] = $actif;
        }
        return [implode(' AND ', $conditions), $parametres];
    }

    // ------------------------------------------------------------------
    // Création, modification, état du compte
    // ------------------------------------------------------------------

    /**
     * Crée le compte du patient : ligne « utilisateur » + ligne « patient » + première ligne
     * de l'historique des nutritionnistes (affectation), dans UNE transaction
     * (si une écriture échoue, les autres sont annulées).
     *
     * @param int $creeParId nutritionniste (ou chef) qui crée le dossier
     */
    public function creer(string $motDePasseProvisoire, int $creeParId): void
    {
        if ($this->id !== null) {
            throw new \LogicException('Ce patient existe déjà.');
        }
        if ($this->nutritionnisteId === null) {
            throw new \LogicException('Un patient doit être rattaché à un nutritionniste (RG07).');
        }
        self::enTransaction(function () use ($motDePasseProvisoire, $creeParId): void {
            $this->insererUtilisateur($motDePasseProvisoire);
            self::executer(
                'INSERT INTO patient (utilisateur_id, nutritionniste_id, sexe, date_naissance, telephone, taille_cm, poids_kg,
                    niveau_activite, objectif, allergies, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$this->id, $this->nutritionnisteId, $this->sexe, $this->dateNaissance, $this->telephone,
                    self::decimal($this->tailleCm), self::decimal($this->poidsKg), $this->niveauActivite, $this->objectif,
                    $this->allergies, $this->notes]
            );
            // Historique : première affectation (pas d'ancien nutritionniste).
            Affectation::enregistrer($this->id, null, $this->nutritionnisteId, $creeParId);
            $this->enregistrerExclusions();
        });
    }

    /**
     * Crée le compte d'une personne qui s'inscrit EN LIGNE (RG22) : ligne « utilisateur » +
     * ligne « patient » SANS nutritionniste, avec la date du consentement (loi 18-07).
     * Aucune ligne d'historique : la première affectation sera écrite quand le chef
     * validera l'inscription (NutritionnisteChef::accepterDemande()).
     * Appelée par Inscription::enregistrer(), dans SA transaction (avec la demande d'inscription).
     */
    public function inscrire(string $motDePasse): void
    {
        if ($this->id !== null) {
            throw new \LogicException('Ce patient existe déjà.');
        }
        self::enTransaction(function () use ($motDePasse): void {
            $this->insererUtilisateur($motDePasse);
            self::executer(
                'INSERT INTO patient (utilisateur_id, nutritionniste_id, sexe, date_naissance, telephone, allergies, date_consentement)
                 VALUES (?, NULL, ?, ?, ?, ?, NOW())',
                [$this->id, $this->sexe, $this->dateNaissance, $this->telephone, $this->allergies]
            );
        });
        $this->nutritionnisteId = null;
        $this->dateConsentement = date('Y-m-d H:i:s');
    }

    /** Enregistre les modifications du dossier (identité et informations de santé), en une transaction. */
    public function modifier(): void
    {
        self::enTransaction(function (): void {
            $this->mettreAJourUtilisateur();
            self::executer(
                'UPDATE patient SET sexe = ?, date_naissance = ?, telephone = ?, taille_cm = ?, poids_kg = ?,
                    niveau_activite = ?, objectif = ?, allergies = ?, notes = ?
                 WHERE utilisateur_id = ?',
                [$this->sexe, $this->dateNaissance, $this->telephone, self::decimal($this->tailleCm), self::decimal($this->poidsKg),
                    $this->niveauActivite, $this->objectif, $this->allergies, $this->notes, $this->id]
            );
            $this->enregistrerExclusions();
        });
    }

    /**
     * Phase 8D : allergies et exclusions à enregistrer AVEC le dossier, dans la même
     * transaction que creer() ou modifier() (tout ou rien).
     * @param PatientExclusion[] $exclusions résultat de PatientExclusion::depuisSaisie()
     */
    public function definirExclusions(array $exclusions, Utilisateur $auteur): void
    {
        $this->exclusionsAEnregistrer = $exclusions;
        $this->auteurExclusions = $auteur;
    }

    /** Écrit les exclusions définies par definirExclusions() (appelée dans la transaction du dossier). */
    private function enregistrerExclusions(): void
    {
        if ($this->exclusionsAEnregistrer === null || $this->auteurExclusions === null) {
            return;
        }
        PatientExclusion::synchroniser($this->id, $this->exclusionsAEnregistrer, $this->auteurExclusions);
        $this->exclusionsAEnregistrer = null;
        $this->exclusions = null;
    }

    /** Désactive le compte : le patient ne peut plus se connecter, son dossier est conservé (RG06). */
    public function desactiver(): void
    {
        $this->modifierActif(false);
    }

    /** Réactive le compte. */
    public function reactiver(): void
    {
        $this->modifierActif(true);
    }

    /**
     * Génère et enregistre un nouveau mot de passe provisoire.
     * @return string le mot de passe en clair, à communiquer au patient (il n'est stocké que haché)
     */
    public function reinitialiserMotDePasse(): string
    {
        $motDePasse = self::genererMotDePasse();
        $this->enregistrerMotDePasse($motDePasse);
        return $motDePasse;
    }

    /**
     * Rattache le patient à un autre nutritionniste (RG07 : un seul à la fois) et écrit la
     * ligne d'historique (affectation) dans la MÊME transaction : il n'existe aucun moyen
     * de changer de nutritionniste sans laisser de trace.
     * Les contrôles (chef uniquement, nouveau nutritionniste actif et différent) sont faits
     * par NutritionnisteChef::reaffecterPatient() et accepterDemande().
     *
     * @param int|null    $demandeId demande du patient à l'origine du changement (null = décision directe du chef)
     * @param string|null $note      note interne du chef (visible par le chef seulement, RG18)
     */
    public function reaffecter(Nutritionniste $nouveau, NutritionnisteChef $chef, ?int $demandeId = null, ?string $note = null): Affectation
    {
        $ancienId = $this->nutritionnisteId;
        $affectation = self::enTransaction(function () use ($nouveau, $chef, $demandeId, $note, $ancienId): Affectation {
            self::executer('UPDATE patient SET nutritionniste_id = ? WHERE utilisateur_id = ?', [$nouveau->getId(), $this->id]);
            return Affectation::enregistrer($this->id, $ancienId, $nouveau->getId(), $chef->getId(), $demandeId, $note);
        });
        $this->nutritionnisteId = $nouveau->getId();
        $this->nutritionnisteNom = $nouveau->getNomComplet();
        return $affectation;
    }

    /**
     * Copie les informations d'un formulaire déjà validé (nom, prénom, e-mail, sexe,
     * date de naissance, téléphone, taille, poids, activité, objectif, allergies, notes).
     * Les champs facultatifs vides deviennent null.
     */
    public function modifierInformations(array $donnees): void
    {
        $this->setNom($donnees['nom']);
        $this->setPrenom($donnees['prenom']);
        $this->setEmail($donnees['email']);
        $this->sexe = $donnees['sexe'];
        $this->dateNaissance = $donnees['date_naissance'];
        $this->telephone = self::texteOuNull($donnees['telephone'] ?? null);
        $this->tailleCm = $donnees['taille_cm'] ?? null;
        $this->poidsKg = $donnees['poids_kg'] ?? null;
        $this->niveauActivite = self::texteOuNull($donnees['niveau_activite'] ?? null);
        $this->objectif = self::texteOuNull($donnees['objectif'] ?? null);
        $this->allergies = self::texteOuNull($donnees['allergies'] ?? null);
        $this->notes = self::texteOuNull($donnees['notes'] ?? null);
    }

    // ------------------------------------------------------------------
    // Calculs d'affichage
    // ------------------------------------------------------------------

    /** Âge en années révolues, calculé à partir de la date de naissance. */
    public function getAge(): ?int
    {
        return $this->dateNaissance === null ? null : Format::age($this->dateNaissance);
    }

    /** IMC = poids (kg) ÷ taille (m)² ; null si la taille ou le poids manque. */
    public function calculerImc(): ?float
    {
        if ($this->tailleCm === null || $this->poidsKg === null || $this->tailleCm <= 0) {
            return null;
        }
        $tailleM = $this->tailleCm / 100;
        return $this->poidsKg / ($tailleM * $tailleM);
    }

    /**
     * Catégorie OMS de l'IMC. Ces seuils concernent les adultes : avant 18 ans, l'IMC
     * s'interprète avec des courbes de croissance, on ne donne donc pas de catégorie.
     */
    public function getCategorieImc(): ?string
    {
        $imc = $this->calculerImc();
        if ($imc === null) {
            return null;
        }
        if (($this->getAge() ?? 18) < 18) {
            return 'Moins de 18 ans : à interpréter avec les courbes de croissance';
        }
        foreach (self::CATEGORIES_IMC as $borne => $libelle) {
            if ($borne === 'INF' || $imc < (float) $borne) {
                return $libelle;
            }
        }
        return null;
    }

    /** Tous les programmes du patient, du plus récent au plus ancien. @return Programme[] */
    public function getProgrammes(): array
    {
        return Programme::trouverParPatient($this->id);
    }

    /**
     * « Série » du patient (phase 8E) : nombre de jours consécutifs où TOUS les repas prévus
     * ont été marqués « Réalisé » ou « Partiellement ».
     *
     * Règles (validées avec l'étudiant) :
     * - seuls comptent les programmes acceptés (actifs ou terminés), à partir de leur début de
     *   suivi (RG24 : max(date de début, date d'acceptation)) ; la série continue d'un programme au suivant ;
     * - les jours sans repas prévu sont ignorés (ils ne cassent pas la série) ;
     * - aujourd'hui ne compte que s'il est complet ; incomplet, il ne casse pas la série (la journée n'est pas finie) ;
     * - le premier jour passé incomplet arrête le décompte.
     *
     * @param string|null $aujourdhui date « AAAA-MM-JJ » (null = aujourd'hui), pour les tests
     */
    public function calculerSerie(?string $aujourdhui = null): int
    {
        $aujourdhui = $aujourdhui ?? (new \DateTimeImmutable('today'))->format('Y-m-d');
        // Une ligne par jour qui a des repas à suivre : nombre de repas, nombre de repas « faits ».
        $lignes = self::lireTout(
            "SELECT rp.date_repas AS date_repas, COUNT(*) AS prevus,
                    COALESCE(SUM(s.statut IN ('realise', 'partiel')), 0) AS faits
             FROM repas_programme rp
             JOIN programme p ON p.id = rp.programme_id
             LEFT JOIN suivi_repas s ON s.repas_programme_id = rp.id
             WHERE p.patient_id = ?
               AND p.statut IN ('actif', 'termine')
               AND p.date_acceptation IS NOT NULL
               AND rp.date_repas >= GREATEST(p.date_debut, DATE(p.date_acceptation))
               AND rp.date_repas <= ?
             GROUP BY rp.date_repas",
            [$this->id, $aujourdhui]
        );
        $jours = [];
        foreach ($lignes as $ligne) {
            $jours[$ligne['date_repas']] = ['prevus' => (int) $ligne['prevus'], 'faits' => (int) $ligne['faits']];
        }
        return self::compterSerie($jours, $aujourdhui);
    }

    /**
     * Calcul de la série à partir des jours (sans base de données, testé à part).
     *
     * @param array<string, array{prevus: int, faits: int}> $jours date « AAAA-MM-JJ » => repas prévus et faits
     */
    public static function compterSerie(array $jours, string $aujourdhui): int
    {
        krsort($jours);   // du plus récent au plus ancien
        $serie = 0;
        foreach ($jours as $date => $jour) {
            if ($date > $aujourdhui || $jour['prevus'] === 0) {
                continue;
            }
            $complet = $jour['faits'] >= $jour['prevus'];
            if ($date === $aujourdhui) {
                $serie += $complet ? 1 : 0;   // journée en cours : compte si complète, ne casse rien sinon
                continue;
            }
            if (!$complet) {
                break;
            }
            $serie++;
        }
        return $serie;
    }

    /** Programme actif (au plus un, RG09), ou null. */
    public function getProgrammeActif(): ?Programme
    {
        foreach ($this->getProgrammes() as $programme) {
            if ($programme->getStatut() === Programme::STATUT_ACTIF) {
                return $programme;
            }
        }
        return null;
    }

    /**
     * Programme qui attend la réponse du patient (« proposé », au plus un : RG25)
     * ou, à défaut, celui pour lequel il a demandé des modifications (« à revoir »). Null sinon.
     * Sert au bandeau « Votre nutritionniste vous propose un programme » de l'espace patient.
     */
    public function getProgrammeEnExamen(): ?Programme
    {
        $aRevoir = null;
        foreach ($this->getProgrammes() as $programme) {
            if ($programme->getStatut() === Programme::STATUT_PROPOSE) {
                return $programme;
            }
            if ($aRevoir === null && $programme->getStatut() === Programme::STATUT_A_REVOIR) {
                $aRevoir = $programme;
            }
        }
        return $aRevoir;
    }

    /**
     * Recettes que ce patient a déjà signalées (« Ce plat ne me convient pas »).
     * @return array<int, string> identifiant de la recette => motifs (« trop copieux, n'aime pas »)
     */
    public function getRecettesRefusees(): array
    {
        return AvisRepas::recettesRefuseesPar([$this->id])[$this->id] ?? [];
    }

    /**
     * « Plats refusés par le patient » (dossier) : ses avis, du plus récent au plus ancien.
     * @return array<int, array{avis: AvisRepas, date_retour: string, programme_titre: ?string, decision: string}>
     */
    public function getPlatsRefuses(): array
    {
        return AvisRepas::pourPatient($this->id);
    }

    /**
     * Le patient peut-il consulter ce programme ? Seulement s'il est À LUI et s'il n'est
     * pas un brouillon (un brouillon, ou une proposition retirée, ne lui est jamais montré).
     * Toutes les pages de l'espace patient passent par cette vérification.
     */
    public function peutConsulterProgramme(Programme $programme): bool
    {
        return $programme->getPatientId() === $this->id && $programme->estVisiblePourPatient();
    }

    /** Historique : programmes terminés, du plus récent au plus ancien. @return Programme[] */
    public function getHistorique(): array
    {
        return array_values(array_filter(
            $this->getProgrammes(),
            fn (Programme $p) => $p->getStatut() === Programme::STATUT_TERMINE
        ));
    }

    /**
     * Allergies et exclusions structurées du patient (phase 8D), de la plus grave à la moins grave.
     * RG28 : données de santé, à n'afficher qu'au patient, à son nutritionniste actuel et au chef.
     * Lues une seule fois par objet (plusieurs parties d'une page les utilisent).
     * @return PatientExclusion[]
     */
    public function getExclusions(): array
    {
        if ($this->exclusions === null) {
            $this->exclusions = $this->id === null ? [] : PatientExclusion::pourPatient($this->id);
        }
        return $this->exclusions;
    }

    /** Exclusions regroupées par niveau (allergie, intolérance, aversion). @return array<string, PatientExclusion[]> */
    public function getExclusionsParNiveau(): array
    {
        return PatientExclusion::regrouperParNiveau($this->getExclusions());
    }

    /** Le patient a-t-il des allergies ou exclusions (structurées ou en texte libre) à signaler ? */
    public function aDesExclusions(): bool
    {
        return $this->getExclusions() !== [] || $this->allergies !== null;
    }

    /** Oublie les exclusions lues (après leur enregistrement). */
    public function oublierExclusions(): void
    {
        $this->exclusions = null;
    }

    /**
     * Demandes écrites par ce patient au chef, de la plus récente à la plus ancienne.
     * À n'afficher qu'au patient lui-même et au chef (RG18).
     * @return Demande[]
     */
    public function getDemandes(): array
    {
        return Demande::pourPatient($this->id);
    }

    /**
     * Historique des nutritionnistes qui ont suivi ce patient, du plus ancien au plus récent.
     * @return Affectation[]
     */
    public function getHistoriqueAffectations(): array
    {
        return Affectation::pourPatient($this->id);
    }

    /**
     * RG22 : le patient attend-il qu'on lui attribue un nutritionniste ? (inscription en ligne
     * en attente ou refusée). Il n'accède alors qu'à sa page d'attente, « Mes demandes »
     * et « Mon compte ».
     */
    public function estEnAttenteAffectation(): bool
    {
        return $this->nutritionnisteId === null;
    }

    /** L'inscription en ligne de ce patient attend-elle la décision du chef ? */
    public function estInscriptionEnAttente(): bool
    {
        return $this->statutInscription === Demande::STATUT_EN_ATTENTE;
    }

    /** Le chef a-t-il refusé l'inscription en ligne de ce patient (sans l'affecter depuis) ? */
    public function estInscriptionRefusee(): bool
    {
        return $this->estEnAttenteAffectation() && $this->statutInscription === Demande::STATUT_REFUSEE;
    }

    /** Dernière demande d'inscription en ligne du patient, ou null (dossier créé à la clinique). */
    public function getDemandeInscription(): ?Demande
    {
        return Demande::trouverInscription($this->id);
    }

    /** Nutritionniste qui suit ce patient (null pendant une inscription en ligne, RG22). */
    public function getNutritionniste(): ?Nutritionniste
    {
        $nutritionniste = $this->nutritionnisteId === null ? null : Utilisateur::trouverParId($this->nutritionnisteId);
        return $nutritionniste instanceof Nutritionniste ? $nutritionniste : null;
    }

    /** Valeur décimale pour la base (le point comme séparateur, ou null). */
    private static function decimal(?float $valeur): ?string
    {
        return $valeur === null ? null : (string) $valeur;
    }

    private static function texteOuNull(?string $texte): ?string
    {
        $texte = trim((string) $texte);
        return $texte === '' ? null : $texte;
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getNutritionnisteId(): ?int
    {
        return $this->nutritionnisteId;
    }

    /** Le nutritionniste de rattachement d'un NOUVEAU patient (ensuite : reaffecter()). */
    public function setNutritionnisteId(int $nutritionnisteId): void
    {
        if ($this->id !== null) {
            throw new \LogicException('Pour changer de nutritionniste, utilisez la réaffectation.');
        }
        $this->nutritionnisteId = $nutritionnisteId;
    }

    /** Nom du nutritionniste (rempli par les listes ; sinon voir getNutritionniste()). */
    public function getNutritionnisteNom(): ?string
    {
        return $this->nutritionnisteNom;
    }

    public function getSexe(): string
    {
        return $this->sexe;
    }

    public function getDateNaissance(): ?string
    {
        return $this->dateNaissance;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function getTailleCm(): ?float
    {
        return $this->tailleCm;
    }

    public function getPoidsKg(): ?float
    {
        return $this->poidsKg;
    }

    public function getNiveauActivite(): ?string
    {
        return $this->niveauActivite;
    }

    public function getObjectif(): ?string
    {
        return $this->objectif;
    }

    public function getAllergies(): ?string
    {
        return $this->allergies;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    /** Date du consentement donné en ligne (loi 18-07), ou null (dossier créé à la clinique). */
    public function getDateConsentement(): ?string
    {
        return $this->dateConsentement;
    }

    /** Statut de la dernière demande d'inscription en ligne, ou null. */
    public function getStatutInscription(): ?string
    {
        return $this->statutInscription;
    }
}
