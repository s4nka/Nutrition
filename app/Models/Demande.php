<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Demande écrite par un patient au nutritionniste chef (phase 8A) :
 * changement de nutritionniste, signalement d'un problème ou autre demande ;
 * et, depuis la phase 8B, demande d'INSCRIPTION écrite automatiquement quand une
 * personne s'inscrit en ligne (Inscription::enregistrer(), RG22).
 *
 * Règles :
 * - RG18 : une demande est CONFIDENTIELLE : seuls le patient qui l'a écrite et le chef
 *   la voient (routes réservées au chef, et pourPatient() pour le patient). Les
 *   nutritionnistes ne la voient jamais, même pour leurs propres patients ;
 * - RG19 : au plus une demande de changement en attente par patient ; motif d'au moins
 *   20 caractères ; nutritionniste souhaité (facultatif) actif et différent de l'actuel ;
 * - RG20 : un refus porte une réponse au patient ; accepter un changement (ou une
 *   inscription) affecte le patient dans la même transaction (NutritionnisteChef::accepterDemande()) ;
 * - RG22 / RG23 : la demande d'inscription garde le nutritionniste souhaité, le motif de
 *   consultation (facultatif) et l'adresse IP (limite de 3 inscriptions par heure).
 */
class Demande extends Model
{
    public const TYPE_CHANGEMENT = 'changement_nutritionniste';
    public const TYPE_SIGNALEMENT = 'signalement';
    public const TYPE_AUTRE = 'autre';
    /** Phase 8B : écrite par Inscription::enregistrer(), jamais choisie dans le formulaire du patient. */
    public const TYPE_INSCRIPTION = 'inscription';

    /** Libellés de tous les types (liste et filtre du chef). */
    public const TYPES = [
        self::TYPE_CHANGEMENT => 'Changer de nutritionniste',
        self::TYPE_SIGNALEMENT => 'Signaler un problème',
        self::TYPE_AUTRE => 'Autre demande',
        self::TYPE_INSCRIPTION => 'Inscription',
    ];

    /** Types qu'un patient peut choisir dans « Nouvelle demande » (ordre d'affichage). */
    public const TYPES_PATIENT = [
        self::TYPE_CHANGEMENT,
        self::TYPE_SIGNALEMENT,
        self::TYPE_AUTRE,
    ];

    /** RG22 : longueur maximale du motif de consultation (facultatif) d'une inscription. */
    public const MOTIF_INSCRIPTION_LONGUEUR_MAX = 2000;

    /** Phrase d'explication de chaque type (formulaire du patient). */
    public const AIDES_TYPES = [
        self::TYPE_CHANGEMENT => 'Le suivi ne vous convient pas et vous souhaitez être suivi(e) par un autre nutritionniste.',
        self::TYPE_SIGNALEMENT => 'Un problème avec votre suivi, un rendez-vous, l\'application ou un comportement.',
        self::TYPE_AUTRE => 'Toute autre question ou demande pour le responsable de la clinique.',
    ];

    /** Icône Bootstrap Icons de chaque type. */
    public const ICONES_TYPES = [
        self::TYPE_CHANGEMENT => 'arrow-left-right',
        self::TYPE_SIGNALEMENT => 'exclamation-triangle',
        self::TYPE_AUTRE => 'chat-left-text',
        self::TYPE_INSCRIPTION => 'person-plus',
    ];

    public const STATUT_EN_ATTENTE = 'en_attente';
    public const STATUT_ACCEPTEE = 'acceptee';
    public const STATUT_REFUSEE = 'refusee';

    /** Libellés des statuts (pour un signalement, « acceptée » se dit « Prise en compte » : getLibelleStatut()). */
    public const STATUTS = [
        self::STATUT_EN_ATTENTE => 'En attente',
        self::STATUT_ACCEPTEE => 'Acceptée',
        self::STATUT_REFUSEE => 'Refusée',
    ];

    /** Classe CSS du badge de chaque statut. */
    public const COULEURS_STATUTS = [
        self::STATUT_EN_ATTENTE => 'badge-demande-attente',
        self::STATUT_ACCEPTEE => 'badge-demande-acceptee',
        self::STATUT_REFUSEE => 'badge-demande-refusee',
    ];

    public const LIBELLE_SIGNALEMENT_ACCEPTE = 'Prise en compte';

    /** RG19 : longueur du motif. */
    public const MOTIF_LONGUEUR_MIN = 20;
    public const MOTIF_LONGUEUR_MAX = 2000;
    public const REPONSE_LONGUEUR_MAX = 2000;

    /** Colonnes lues, avec les noms du patient, du nutritionniste souhaité et du chef. */
    private const SQL_SELECTION = "SELECT d.id, d.patient_id, d.type, d.motif, d.nutritionniste_souhaite_id, d.statut,
            d.reponse, d.traitee_par, d.date_creation, d.date_traitement,
            CONCAT(up.prenom, ' ', up.nom) AS patient_nom,
            CONCAT(us.prenom, ' ', us.nom) AS souhaite_nom,
            CONCAT(ut.prenom, ' ', ut.nom) AS traitee_par_nom
        FROM demande d
        JOIN utilisateur up ON up.id = d.patient_id
        LEFT JOIN utilisateur us ON us.id = d.nutritionniste_souhaite_id
        LEFT JOIN utilisateur ut ON ut.id = d.traitee_par";

    /**
     * Ordre de la liste du chef : d'abord les demandes en attente, la plus ANCIENNE en
     * premier (elle attend depuis le plus longtemps) ; ensuite les demandes traitées,
     * de la plus récemment traitée à la plus ancienne.
     */
    private const SQL_ORDRE = "ORDER BY (d.statut = 'en_attente') DESC,
            CASE WHEN d.statut = 'en_attente' THEN d.date_creation END ASC,
            d.date_traitement DESC, d.id DESC";

    private int $id;
    private int $patientId;
    private string $patientNom;
    private string $type;
    private string $motif;
    private ?int $nutritionnisteSouhaiteId;
    private ?string $nutritionnisteSouhaiteNom;
    private string $statut;
    private ?string $reponse;
    private ?int $traiteeParId;
    private ?string $traiteeParNom;
    private string $dateCreation;
    private ?string $dateTraitement;

    /** Construit l'objet à partir d'une ligne de SQL_SELECTION. */
    private function __construct(array $ligne)
    {
        $this->id = (int) $ligne['id'];
        $this->patientId = (int) $ligne['patient_id'];
        $this->patientNom = $ligne['patient_nom'];
        $this->type = $ligne['type'];
        $this->motif = $ligne['motif'];
        $this->nutritionnisteSouhaiteId = $ligne['nutritionniste_souhaite_id'] === null ? null : (int) $ligne['nutritionniste_souhaite_id'];
        $this->nutritionnisteSouhaiteNom = $ligne['souhaite_nom'];
        $this->statut = $ligne['statut'];
        $this->reponse = $ligne['reponse'];
        $this->traiteeParId = $ligne['traitee_par'] === null ? null : (int) $ligne['traitee_par'];
        $this->traiteeParNom = $ligne['traitee_par_nom'];
        $this->dateCreation = $ligne['date_creation'];
        $this->dateTraitement = $ligne['date_traitement'];
    }

    // ------------------------------------------------------------------
    // Création (par le patient)
    // ------------------------------------------------------------------

    /**
     * Vérifie une nouvelle demande (RG19) et renvoie les erreurs par champ, en français.
     * Utilisée par le formulaire (messages sous les champs) et par creer() (garde-fou).
     *
     * @return array<string, string> champ => message (vide si tout est correct)
     */
    public static function valider(Patient $patient, string $type, string $motif, ?int $souhaiteId): array
    {
        $erreurs = [];
        if ($patient->estEnAttenteAffectation()) {
            // RG22 : tant que l'inscription n'est pas validée, le patient ne peut que consulter.
            $erreurs['type'] = 'Votre inscription n\'est pas encore validée : vous pourrez écrire une demande '
                . 'quand un nutritionniste vous aura été attribué.';
        } elseif (!in_array($type, self::TYPES_PATIENT, true)) {
            $erreurs['type'] = 'Choisissez le type de votre demande.';
        } elseif ($type === self::TYPE_CHANGEMENT && self::trouverChangementEnAttente($patient->getId()) !== null) {
            $erreurs['type'] = 'Vous avez déjà une demande de changement de nutritionniste en attente. '
                . 'Le responsable vous répondra bientôt.';
        }

        $longueur = mb_strlen(trim($motif));
        if ($longueur === 0) {
            $erreurs['motif'] = 'Expliquez votre demande en quelques phrases.';
        } elseif ($longueur < self::MOTIF_LONGUEUR_MIN) {
            $erreurs['motif'] = 'Votre message doit contenir au moins ' . self::MOTIF_LONGUEUR_MIN
                . ' caractères, pour que le responsable comprenne bien votre demande.';
        } elseif ($longueur > self::MOTIF_LONGUEUR_MAX) {
            $erreurs['motif'] = 'Votre message ne doit pas dépasser ' . self::MOTIF_LONGUEUR_MAX . ' caractères.';
        }

        // Le nutritionniste souhaité n'a de sens que pour un changement ; il est facultatif.
        if ($type === self::TYPE_CHANGEMENT && $souhaiteId !== null) {
            $souhaite = Utilisateur::trouverParId($souhaiteId);
            if (!$souhaite instanceof Nutritionniste || !$souhaite->estActif()) {
                $erreurs['nutritionniste_souhaite_id'] = 'Choisissez un nutritionniste de la liste.';
            } elseif ($souhaiteId === $patient->getNutritionnisteId()) {
                $erreurs['nutritionniste_souhaite_id'] = 'Ce nutritionniste vous suit déjà : choisissez-en un autre ou « Sans préférence ».';
            }
        }
        return $erreurs;
    }

    /**
     * Enregistre la demande du patient, au statut « en attente ».
     *
     * @param int|null $souhaiteId nutritionniste souhaité (changement seulement ; ignoré pour les autres types)
     * @throws \DomainException si la demande ne respecte pas RG19 (premier message)
     */
    public static function creer(Patient $patient, string $type, string $motif, ?int $souhaiteId = null): Demande
    {
        $souhaiteId = $type === self::TYPE_CHANGEMENT ? $souhaiteId : null;
        // Vérification et insertion dans une transaction : la règle « une seule demande
        // de changement en attente » est vérifiée juste avant l'écriture.
        return self::enTransaction(function () use ($patient, $type, $motif, $souhaiteId): Demande {
            $erreurs = self::valider($patient, $type, $motif, $souhaiteId);
            if ($erreurs !== []) {
                throw new \DomainException((string) reset($erreurs));
            }
            self::executer(
                'INSERT INTO demande (patient_id, type, motif, nutritionniste_souhaite_id) VALUES (?, ?, ?, ?)',
                [$patient->getId(), $type, trim($motif), $souhaiteId]
            );
            return self::trouverParId((int) self::db()->lastInsertId());
        });
    }

    /**
     * Écrit la demande d'inscription d'une personne qui vient de s'inscrire en ligne (RG22).
     * Appelée par Inscription::enregistrer(), dans la MÊME transaction que la création du
     * compte : si cette écriture échoue, le compte n'est pas créé non plus.
     *
     * Le souhait est vérifié une dernière fois ici (garde-fou) : la liste a pu changer entre
     * l'affichage du formulaire et l'envoi (un nutritionniste désactivé entre-temps).
     *
     * @param int|null    $souhaiteId nutritionniste souhaité (null = « Sans préférence »)
     * @param string|null $adresseIp  adresse de l'internaute (RG23) ; null pour les données de démonstration
     * @throws \DomainException si le nutritionniste souhaité n'est plus disponible ou si le motif est trop long
     */
    public static function creerInscription(Patient $patient, ?int $souhaiteId, string $motif, ?string $adresseIp): Demande
    {
        if ($souhaiteId !== null) {
            $souhaite = Utilisateur::trouverParId($souhaiteId);
            if (!$souhaite instanceof Nutritionniste || !$souhaite->estActif()) {
                throw new \DomainException('Le nutritionniste choisi n\'est plus disponible. Choisissez-en un autre ou « Sans préférence ».');
            }
        }
        $motif = trim($motif);
        if (mb_strlen($motif) > self::MOTIF_INSCRIPTION_LONGUEUR_MAX) {
            throw new \DomainException('Le motif ne doit pas dépasser ' . self::MOTIF_INSCRIPTION_LONGUEUR_MAX . ' caractères.');
        }
        self::executer(
            'INSERT INTO demande (patient_id, type, motif, nutritionniste_souhaite_id, adresse_ip) VALUES (?, ?, ?, ?, ?)',
            [$patient->getId(), self::TYPE_INSCRIPTION, $motif, $souhaiteId, $adresseIp]
        );
        return self::trouverParId((int) self::db()->lastInsertId());
    }

    /**
     * RG23 : nombre d'inscriptions en ligne envoyées depuis cette adresse IP pendant la
     * dernière heure (seules les inscriptions réussies sont comptées).
     */
    public static function compterInscriptionsRecentes(string $adresseIp): int
    {
        return (int) self::lireValeur(
            'SELECT COUNT(*) FROM demande
             WHERE type = ? AND adresse_ip = ? AND date_creation > NOW() - INTERVAL 1 HOUR',
            [self::TYPE_INSCRIPTION, $adresseIp]
        );
    }

    // ------------------------------------------------------------------
    // Traitement (par le chef : voir NutritionnisteChef::accepterDemande() / refuserDemande())
    // ------------------------------------------------------------------

    /**
     * Enregistre la décision du chef. La condition « statut = en_attente » dans le
     * WHERE évite qu'une demande soit traitée deux fois (deux onglets ouverts) :
     * si aucune ligne n'est modifiée, la demande avait déjà été traitée.
     *
     * @throws \DomainException si la demande n'est plus en attente, ou si la réponse est trop longue
     */
    public function enregistrerTraitement(string $statut, ?string $reponse, NutritionnisteChef $chef): void
    {
        if (!in_array($statut, [self::STATUT_ACCEPTEE, self::STATUT_REFUSEE], true)) {
            throw new \InvalidArgumentException('Statut de traitement inconnu : ' . $statut);
        }
        $reponse = trim((string) $reponse);
        if (mb_strlen($reponse) > self::REPONSE_LONGUEUR_MAX) {
            throw new \DomainException('La réponse ne doit pas dépasser ' . self::REPONSE_LONGUEUR_MAX . ' caractères.');
        }
        $requete = self::executer(
            "UPDATE demande SET statut = ?, reponse = ?, traitee_par = ?, date_traitement = NOW()
             WHERE id = ? AND statut = 'en_attente'",
            [$statut, $reponse === '' ? null : $reponse, $chef->getId(), $this->id]
        );
        if ($requete->rowCount() !== 1) {
            throw new \DomainException('Cette demande a déjà été traitée.');
        }
        $relue = self::trouverParId($this->id);
        $this->statut = $relue->statut;
        $this->reponse = $relue->reponse;
        $this->traiteeParId = $relue->traiteeParId;
        $this->traiteeParNom = $relue->traiteeParNom;
        $this->dateTraitement = $relue->dateTraitement;
    }

    // ------------------------------------------------------------------
    // Recherche
    // ------------------------------------------------------------------

    public static function trouverParId(int $id): ?Demande
    {
        $ligne = self::lireUne(self::SQL_SELECTION . ' WHERE d.id = ?', [$id]);
        return $ligne === null ? null : new Demande($ligne);
    }

    /**
     * Demandes d'un patient, de la plus récente à la plus ancienne.
     * C'est la SEULE liste que reçoit un patient : la sienne (RG18).
     * @return Demande[]
     */
    public static function pourPatient(int $patientId): array
    {
        $lignes = self::lireTout(self::SQL_SELECTION . ' WHERE d.patient_id = ? ORDER BY d.date_creation DESC, d.id DESC', [$patientId]);
        return array_map(fn (array $l) => new Demande($l), $lignes);
    }

    /** La demande de changement de nutritionniste en attente du patient (RG19 : au plus une), ou null. */
    public static function trouverChangementEnAttente(int $patientId): ?Demande
    {
        $ligne = self::lireUne(
            self::SQL_SELECTION . ' WHERE d.patient_id = ? AND d.type = ? AND d.statut = ? ORDER BY d.id LIMIT 1',
            [$patientId, self::TYPE_CHANGEMENT, self::STATUT_EN_ATTENTE]
        );
        return $ligne === null ? null : new Demande($ligne);
    }

    /** Dernière demande d'inscription en ligne du patient (RG22), ou null. */
    public static function trouverInscription(int $patientId): ?Demande
    {
        $ligne = self::lireUne(
            self::SQL_SELECTION . ' WHERE d.patient_id = ? AND d.type = ? ORDER BY d.id DESC LIMIT 1',
            [$patientId, self::TYPE_INSCRIPTION]
        );
        return $ligne === null ? null : new Demande($ligne);
    }

    /**
     * Liste du chef, filtrée par statut et par type, page par page
     * (en attente d'abord, la plus ancienne en premier).
     * @return Demande[]
     */
    public static function rechercher(?string $statut, ?string $type, int $page, int $parPage = ELEMENTS_PAR_PAGE): array
    {
        [$where, $parametres] = self::conditionsRecherche($statut, $type);
        $parametres['limite'] = $parPage;
        $parametres['decalage'] = ($page - 1) * $parPage;
        $lignes = self::lireTout(self::SQL_SELECTION . " WHERE $where " . self::SQL_ORDRE . ' LIMIT :limite OFFSET :decalage', $parametres);
        return array_map(fn (array $l) => new Demande($l), $lignes);
    }

    /** Nombre total de résultats de rechercher() (pour la pagination). */
    public static function compterRecherche(?string $statut, ?string $type): int
    {
        [$where, $parametres] = self::conditionsRecherche($statut, $type);
        return (int) self::lireValeur("SELECT COUNT(*) FROM demande d WHERE $where", $parametres);
    }

    /**
     * Nombre de demandes en attente (badge du menu et indicateur du tableau de bord du chef).
     * @param string|null $type un seul type (par exemple TYPE_INSCRIPTION), ou null = tous
     */
    public static function compterEnAttente(?string $type = null): int
    {
        if ($type === null) {
            return (int) self::lireValeur('SELECT COUNT(*) FROM demande WHERE statut = ?', [self::STATUT_EN_ATTENTE]);
        }
        return (int) self::lireValeur('SELECT COUNT(*) FROM demande WHERE statut = ? AND type = ?', [self::STATUT_EN_ATTENTE, $type]);
    }

    /**
     * Clause WHERE de rechercher() et compterRecherche(). Les valeurs inconnues sont
     * ignorées (le contrôleur ne transmet que des valeurs de STATUTS et TYPES).
     * @return array{0: string, 1: array}
     */
    private static function conditionsRecherche(?string $statut, ?string $type): array
    {
        $conditions = ['1 = 1'];
        $parametres = [];
        if ($statut !== null && array_key_exists($statut, self::STATUTS)) {
            $conditions[] = 'd.statut = :statut';
            $parametres['statut'] = $statut;
        }
        if ($type !== null && array_key_exists($type, self::TYPES)) {
            $conditions[] = 'd.type = :type';
            $parametres['type'] = $type;
        }
        return [implode(' AND ', $conditions), $parametres];
    }

    // ------------------------------------------------------------------
    // Affichage
    // ------------------------------------------------------------------

    public function estEnAttente(): bool
    {
        return $this->statut === self::STATUT_EN_ATTENTE;
    }

    public function estChangement(): bool
    {
        return $this->type === self::TYPE_CHANGEMENT;
    }

    public function estInscription(): bool
    {
        return $this->type === self::TYPE_INSCRIPTION;
    }

    /**
     * Accepter cette demande attribue-t-il un nutritionniste au patient ?
     * Oui pour un changement (réaffectation) et pour une inscription (première affectation).
     */
    public function attribueUnNutritionniste(): bool
    {
        return $this->estChangement() || $this->estInscription();
    }

    public function getLibelleType(): string
    {
        return self::TYPES[$this->type];
    }

    /** Statut affiché : pour un signalement accepté, « Prise en compte ». */
    public function getLibelleStatut(): string
    {
        if ($this->type === self::TYPE_SIGNALEMENT && $this->statut === self::STATUT_ACCEPTEE) {
            return self::LIBELLE_SIGNALEMENT_ACCEPTE;
        }
        return self::STATUTS[$this->statut];
    }

    public function getClasseStatut(): string
    {
        return self::COULEURS_STATUTS[$this->statut];
    }

    public function getIconeType(): string
    {
        return self::ICONES_TYPES[$this->type];
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getId(): int
    {
        return $this->id;
    }

    public function getPatientId(): int
    {
        return $this->patientId;
    }

    public function getPatientNom(): string
    {
        return $this->patientNom;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getMotif(): string
    {
        return $this->motif;
    }

    public function getNutritionnisteSouhaiteId(): ?int
    {
        return $this->nutritionnisteSouhaiteId;
    }

    public function getNutritionnisteSouhaiteNom(): ?string
    {
        return $this->nutritionnisteSouhaiteNom;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getReponse(): ?string
    {
        return $this->reponse;
    }

    public function getTraiteeParId(): ?int
    {
        return $this->traiteeParId;
    }

    public function getTraiteeParNom(): ?string
    {
        return $this->traiteeParNom;
    }

    public function getDateCreation(): string
    {
        return $this->dateCreation;
    }

    public function getDateTraitement(): ?string
    {
        return $this->dateTraitement;
    }
}
