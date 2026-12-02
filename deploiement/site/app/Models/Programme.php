<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Format;
use App\Core\Model;
use DateTimeImmutable;

/**
 * Programme alimentaire daté d'un patient (cahier des charges §3.6).
 *
 * Un programme couvre une période réelle (date de début → date de fin), découpée
 * en « semaines » de 7 jours à partir de la date de début. Chaque jour contient
 * des repas planifiés (RepasProgramme), rangés par type de repas.
 *
 * Règles :
 * - RG08 : date de fin ≥ date de début ; un repas a une date comprise entre les deux ;
 * - RG09 : un seul programme actif par patient ; un programme ne devient actif QUE lorsque le
 *   patient l'accepte (accepter()), et l'ancien programme actif est alors terminé ;
 * - RG10 : un programme actif dont la date de fin est passée devient « terminé »
 *   (mettreAJourStatuts(), appelée à la connexion et au tableau de bord) ;
 * - RG11 : seul un programme jamais accepté (brouillon, à revoir) peut être supprimé ;
 * - RG14 : portions entre 0,5 et 5 par pas de 0,5 (RepasProgramme) ;
 * - RG15 : l'auteur (nutritionniste_id) n'est conservé que pour la traçabilité
 *   (« Élaboré par … ») ; l'ACCÈS se décide par Nutritionniste::peutGererPatient($programme->getPatient()) ;
 * - RG16 : une recette au plus une fois par case ; la rajouter augmente ses portions ;
 * - RG17 : un repas déjà suivi par le patient est verrouillé : il n'est ni retiré, ni
 *   modifié, ni remplacé (« Vider ce jour » et la copie en mode « remplacer » le conservent) ;
 * - RG24 : la date d'acceptation est enregistrée ; les repas antérieurs ne comptent pas dans
 *   l'adhésion (RG13) et ne peuvent pas être suivis (RG12) ;
 * - RG25 : au plus un programme « proposé » par patient ; le patient répond au tour qu'il a lu.
 *
 * Cycle de vie (phase 8C, diagramme docs/uml/etats_programme.puml) :
 *   brouillon → propose (proposer, nutritionniste) → actif (accepter, PATIENT) → termine ;
 *   propose → brouillon (retirerProposition) ; propose → a_revoir (demanderModifications, patient) ;
 *   a_revoir → propose (proposer : nouveau tour).
 * Un programme proposé ou terminé est en lecture seule pour le nutritionniste.
 */
class Programme extends Model
{
    public const STATUT_BROUILLON = 'brouillon';
    public const STATUT_PROPOSE = 'propose';
    public const STATUT_A_REVOIR = 'a_revoir';
    public const STATUT_ACTIF = 'actif';
    public const STATUT_TERMINE = 'termine';

    public const STATUTS = [
        self::STATUT_BROUILLON => 'Brouillon',
        self::STATUT_PROPOSE => 'Proposé au patient',
        self::STATUT_A_REVOIR => 'À revoir',
        self::STATUT_ACTIF => 'Actif',
        self::STATUT_TERMINE => 'Terminé',
    ];

    /** Longueur maximale du commentaire général du patient (demande de modifications). */
    public const COMMENTAIRE_MAX = 2000;

    /** RG25 : le patient répond à un tour qui n'est plus le tour actuel. */
    private const MESSAGE_PROGRAMME_CHANGE = 'Ce programme a changé depuis que vous l\'avez ouvert : relisez-le avant de répondre.';

    /** Modes de copie d'un jour ou d'une semaine. */
    public const MODE_REMPLACER = 'remplacer';
    public const MODE_AJOUTER = 'ajouter';

    public const MODES = [
        self::MODE_REMPLACER => 'Remplacer les repas existants',
        self::MODE_AJOUTER => 'Ajouter aux repas existants',
    ];

    /** Objectifs journaliers : code du nutriment => colonne de la table programme. */
    public const OBJECTIFS = [
        'energie' => 'objectif_energie',
        'proteines' => 'objectif_proteines',
        'glucides' => 'objectif_glucides',
        'lipides' => 'objectif_lipides',
    ];

    /** Niveaux de la comparaison aux objectifs (couleur des barres de progression). */
    public const NIVEAU_VERT = 'vert';
    public const NIVEAU_ORANGE = 'orange';
    public const NIVEAU_ROUGE = 'rouge';
    public const NIVEAU_NEUTRE = 'neutre';

    /** Écart relatif à l'objectif : jusqu'à 10 % → vert, jusqu'à 20 % → orange, au-delà → rouge. */
    public const SEUIL_VERT = 0.10;
    public const SEUIL_ORANGE = 0.20;

    /** Durée maximale d'un programme (en jours), pour garder une grille lisible. */
    public const DUREE_MAX_JOURS = 365;

    private const SQL_SELECTION = "SELECT pr.id, pr.patient_id, pr.nutritionniste_id, pr.titre, pr.date_debut, pr.date_fin,
            pr.objectif_energie, pr.objectif_proteines, pr.objectif_glucides, pr.objectif_lipides,
            pr.statut, pr.remarques, pr.date_creation, pr.date_proposition, pr.date_acceptation, pr.numero_tour,
            CONCAT(pu.prenom, ' ', pu.nom) AS patient_nom, CONCAT(au.prenom, ' ', au.nom) AS auteur_nom
        FROM programme pr
        JOIN patient pa ON pa.utilisateur_id = pr.patient_id
        JOIN utilisateur pu ON pu.id = pr.patient_id
        JOIN utilisateur au ON au.id = pr.nutritionniste_id";

    private ?int $id = null;
    private int $patientId;
    private string $patientNom = '';
    private int $auteurId;
    private string $auteurNom = '';
    private string $titre = '';
    private string $dateDebut = '';
    private string $dateFin = '';
    /** @var array<string, float|null> code du nutriment => objectif journalier (null = pas d'objectif) */
    private array $objectifs = ['energie' => null, 'proteines' => null, 'glucides' => null, 'lipides' => null];
    private string $statut = self::STATUT_BROUILLON;
    private ?string $remarques = null;
    private ?string $dateCreation = null;
    /** Phase 8C : dernière proposition au patient, acceptation (RG24), nombre de propositions faites. */
    private ?string $dateProposition = null;
    private ?string $dateAcceptation = null;
    private int $numeroTour = 0;

    /** Patient chargé à la demande (getPatient()). */
    private ?Patient $patient = null;

    // ------------------------------------------------------------------
    // Recherche
    // ------------------------------------------------------------------

    public static function trouverParId(int $id): ?Programme
    {
        $ligne = self::lireUne(self::SQL_SELECTION . ' WHERE pr.id = ?', [$id]);
        return $ligne === null ? null : self::depuisLigne($ligne);
    }

    /**
     * Tous les programmes d'un patient, du plus récent au plus ancien.
     * @return Programme[]
     */
    public static function trouverParPatient(int $patientId): array
    {
        $lignes = self::lireTout(self::SQL_SELECTION . ' WHERE pr.patient_id = ? ORDER BY pr.date_debut DESC, pr.id DESC', [$patientId]);
        return array_map(fn (array $l) => self::depuisLigne($l), $lignes);
    }

    /**
     * Programmes correspondant à une recherche, page par page (actifs d'abord).
     * Appelée par Nutritionniste::getProgrammes(), qui impose son identifiant.
     *
     * @param int|null $referentId RG15 : programmes des patients dont c'est le nutritionniste ACTUEL (null = tous, chef)
     * @return Programme[]
     */
    public static function rechercher(?int $referentId, string $texte, ?string $statut, ?int $patientId, int $page, int $parPage = ELEMENTS_PAR_PAGE): array
    {
        [$where, $parametres] = self::conditionsRecherche($referentId, $texte, $statut, $patientId);
        $parametres['limite'] = $parPage;
        $parametres['decalage'] = ($page - 1) * $parPage;
        $lignes = self::lireTout(
            self::SQL_SELECTION . " WHERE $where
             ORDER BY FIELD(pr.statut, 'actif', 'propose', 'a_revoir', 'brouillon', 'termine'), pr.date_debut DESC, pr.id DESC
             LIMIT :limite OFFSET :decalage",
            $parametres
        );
        return array_map(fn (array $l) => self::depuisLigne($l), $lignes);
    }

    public static function compterRecherche(?int $referentId, string $texte, ?string $statut, ?int $patientId): int
    {
        [$where, $parametres] = self::conditionsRecherche($referentId, $texte, $statut, $patientId);
        return (int) self::lireValeur(
            "SELECT COUNT(*) FROM programme pr
             JOIN patient pa ON pa.utilisateur_id = pr.patient_id
             JOIN utilisateur pu ON pu.id = pr.patient_id
             WHERE $where",
            $parametres
        );
    }

    /** @return array{0: string, 1: array} */
    private static function conditionsRecherche(?int $referentId, string $texte, ?string $statut, ?int $patientId): array
    {
        $conditions = ['1 = 1'];
        $parametres = [];
        if ($referentId !== null) {
            $conditions[] = 'pa.nutritionniste_id = :referent';   // RG15 : nutritionniste actuel du patient
            $parametres['referent'] = $referentId;
        }
        if (trim($texte) !== '') {
            $conditions[] = "(pr.titre LIKE :t1 OR CONCAT(pu.prenom, ' ', pu.nom) LIKE :t2 OR pu.nom LIKE :t3)";
            $motif = self::motifRecherche($texte);
            $parametres += ['t1' => $motif, 't2' => $motif, 't3' => $motif];
        }
        if ($statut !== null) {
            $conditions[] = 'pr.statut = :statut';
            $parametres['statut'] = $statut;
        }
        if ($patientId !== null) {
            $conditions[] = 'pr.patient_id = :patient';
            $parametres['patient'] = $patientId;
        }
        return [implode(' AND ', $conditions), $parametres];
    }

    /**
     * Programmes encore modifiables (brouillon, à revoir ou actif) des patients actifs suivis par
     * un nutritionniste — choix « Ajouter au programme… » de la recherche de repas.
     * Appelée par Nutritionniste::getProgrammesModifiables(), qui impose son identifiant.
     *
     * @param int|null $referentId RG15 : nutritionniste ACTUEL des patients (null = toute la clinique, chef)
     * @return Programme[] triés par patient, le programme actif d'abord
     */
    public static function modifiablesPourReferent(?int $referentId): array
    {
        $sql = self::SQL_SELECTION . ' WHERE pr.statut IN (?, ?, ?) AND pu.actif = 1';
        $parametres = [self::STATUT_ACTIF, self::STATUT_A_REVOIR, self::STATUT_BROUILLON];
        if ($referentId !== null) {
            $sql .= ' AND pa.nutritionniste_id = ?';
            $parametres[] = $referentId;
        }
        $sql .= " ORDER BY pu.nom, pu.prenom, FIELD(pr.statut, 'actif', 'a_revoir', 'brouillon'), pr.date_debut DESC";
        return array_map(fn (array $l) => self::depuisLigne($l), self::lireTout($sql, $parametres));
    }

    /**
     * Programmes d'un statut donné (tableaux de bord : « en attente de réponse », « à revoir »),
     * les plus anciens d'abord (ceux qui attendent depuis le plus longtemps).
     *
     * @param int|null $referentId RG15 : nutritionniste ACTUEL des patients (null = toute la clinique, chef)
     * @return Programme[]
     */
    public static function parStatutPourReferent(?int $referentId, string $statut, int $limite = 5): array
    {
        $sql = self::SQL_SELECTION . ' WHERE pr.statut = :statut AND pu.actif = 1';
        $parametres = ['statut' => $statut];
        if ($referentId !== null) {
            $sql .= ' AND pa.nutritionniste_id = :referent';
            $parametres['referent'] = $referentId;
        }
        $sql .= ' ORDER BY pr.date_proposition, pr.id LIMIT :limite';
        $parametres['limite'] = $limite;
        return array_map(fn (array $l) => self::depuisLigne($l), self::lireTout($sql, $parametres));
    }

    /** Nombre de programmes d'un statut donné (même périmètre que parStatutPourReferent()). */
    public static function compterParStatutPourReferent(?int $referentId, string $statut): int
    {
        $sql = 'SELECT COUNT(*) FROM programme pr JOIN patient pa ON pa.utilisateur_id = pr.patient_id
                JOIN utilisateur pu ON pu.id = pr.patient_id WHERE pr.statut = ? AND pu.actif = 1';
        $parametres = [$statut];
        if ($referentId !== null) {
            $sql .= ' AND pa.nutritionniste_id = ?';
            $parametres[] = $referentId;
        }
        return (int) self::lireValeur($sql, $parametres);
    }

    /**
     * Programme actif de plusieurs patients (colonne « Programme actif » de la liste des patients).
     * @param int[] $patientIds
     * @return array<int, Programme> identifiant du patient => programme actif
     */
    public static function actifsParPatient(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }
        $marqueurs = implode(', ', array_fill(0, count($patientIds), '?'));
        $parametres = array_merge(array_map('intval', $patientIds), [self::STATUT_ACTIF]);
        $resultat = [];
        foreach (self::lireTout(self::SQL_SELECTION . " WHERE pr.patient_id IN ($marqueurs) AND pr.statut = ?", $parametres) as $ligne) {
            $resultat[(int) $ligne['patient_id']] = self::depuisLigne($ligne);
        }
        return $resultat;
    }

    private static function depuisLigne(array $l): Programme
    {
        $p = new Programme();
        $p->id = (int) $l['id'];
        $p->patientId = (int) $l['patient_id'];
        $p->patientNom = $l['patient_nom'];
        $p->auteurId = (int) $l['nutritionniste_id'];
        $p->auteurNom = $l['auteur_nom'];
        $p->titre = $l['titre'];
        $p->dateDebut = $l['date_debut'];
        $p->dateFin = $l['date_fin'];
        foreach (self::OBJECTIFS as $code => $colonne) {
            $p->objectifs[$code] = $l[$colonne] === null ? null : (float) $l[$colonne];
        }
        $p->statut = $l['statut'];
        $p->remarques = $l['remarques'];
        $p->dateCreation = $l['date_creation'];
        $p->dateProposition = $l['date_proposition'];
        $p->dateAcceptation = $l['date_acceptation'];
        $p->numeroTour = (int) $l['numero_tour'];
        return $p;
    }

    // ------------------------------------------------------------------
    // RG10 : fin automatique des programmes dépassés
    // ------------------------------------------------------------------

    /**
     * RG10 : tout programme actif dont la date de fin est passée devient « terminé ».
     * Appelée à chaque connexion et à l'affichage du tableau de bord.
     * @return int nombre de programmes terminés
     */
    public static function mettreAJourStatuts(): int
    {
        return self::executer(
            'UPDATE programme SET statut = ? WHERE statut = ? AND date_fin < CURDATE()',
            [self::STATUT_TERMINE, self::STATUT_ACTIF]
        )->rowCount();
    }

    // ------------------------------------------------------------------
    // Création et modification des informations
    // ------------------------------------------------------------------

    /**
     * Crée un programme (statut brouillon) pour un patient.
     * Le contrôle d'accès est fait avant, par Nutritionniste::creerProgramme().
     *
     * @param array{titre: string, date_debut: string, date_fin: string, objectifs: array<string, ?float>, remarques: ?string} $donnees
     * @throws \DomainException si les dates ne respectent pas RG08, si un objectif est invalide,
     *                          ou si le patient n'a pas encore de nutritionniste (RG22)
     */
    public static function creer(Patient $patient, Nutritionniste $auteur, array $donnees): Programme
    {
        // RG22 : même le chef (qui a accès à tout) ne crée pas de programme pour une personne
        // inscrite en ligne tant qu'aucun nutritionniste ne lui a été attribué.
        if ($patient->estEnAttenteAffectation()) {
            throw new \DomainException('Ce patient n\'a pas encore de nutritionniste : '
                . 'attribuez-lui d\'abord un nutritionniste, puis créez son programme.');
        }
        $programme = new Programme();
        $programme->patientId = $patient->getId();
        $programme->patientNom = $patient->getNomComplet();
        $programme->patient = $patient;
        $programme->auteurId = $auteur->getId();
        $programme->auteurNom = $auteur->getNomComplet();
        $programme->appliquerDonnees($donnees);

        self::executer(
            'INSERT INTO programme (patient_id, nutritionniste_id, titre, date_debut, date_fin,
                objectif_energie, objectif_proteines, objectif_glucides, objectif_lipides, statut, remarques)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array_merge(
                [$programme->patientId, $programme->auteurId, $programme->titre, $programme->dateDebut, $programme->dateFin],
                $programme->objectifsPourLaBase(),
                [self::STATUT_BROUILLON, $programme->remarques]
            )
        );
        $programme->id = (int) self::db()->lastInsertId();
        return $programme;
    }

    /**
     * Modifie les informations (titre, dates, objectifs, remarques).
     * RG08 : si des repas déjà planifiés tomberaient hors des nouvelles dates, on refuse
     * et on dit combien (il faut d'abord les retirer, aucun repas n'est supprimé en silence).
     *
     * @throws \DomainException
     */
    public function modifier(array $donnees): void
    {
        $this->verifierModifiable();
        $copie = clone $this;
        $copie->appliquerDonnees($donnees);   // valide sans toucher à l'objet tant que tout n'est pas correct

        $nbHorsDates = (int) self::lireValeur(
            'SELECT COUNT(*) FROM repas_programme WHERE programme_id = ? AND (date_repas < ? OR date_repas > ?)',
            [$this->id, $copie->dateDebut, $copie->dateFin]
        );
        if ($nbHorsDates > 0) {
            throw new \DomainException('Impossible de changer les dates : ' . $nbHorsDates . ' repas planifié'
                . ($nbHorsDates > 1 ? 's seraient' : ' serait') . ' en dehors de la nouvelle période (du '
                . Format::date($copie->dateDebut) . ' au ' . Format::date($copie->dateFin) . '). '
                . 'Retirez d\'abord ces repas, ou choisissez des dates qui les contiennent.');
        }
        $this->appliquerDonnees($donnees);
        self::executer(
            'UPDATE programme SET titre = ?, date_debut = ?, date_fin = ?, objectif_energie = ?, objectif_proteines = ?,
                objectif_glucides = ?, objectif_lipides = ?, remarques = ? WHERE id = ?',
            array_merge([$this->titre, $this->dateDebut, $this->dateFin], $this->objectifsPourLaBase(), [$this->remarques, $this->id])
        );
    }

    /**
     * Copie et vérifie les informations du programme (RG08, durée, objectifs > 0).
     * Le contrôleur valide déjà le formulaire ; ces contrôles protègent le modèle
     * quand il est appelé autrement (installateur, tests).
     */
    private function appliquerDonnees(array $donnees): void
    {
        $titre = trim((string) ($donnees['titre'] ?? ''));
        if ($titre === '') {
            throw new \DomainException('Le titre du programme est obligatoire.');
        }
        $debut = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($donnees['date_debut'] ?? ''));
        $fin = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($donnees['date_fin'] ?? ''));
        if ($debut === false || $fin === false) {
            throw new \DomainException('Les dates du programme ne sont pas valides.');
        }
        if ($fin < $debut) {
            throw new \DomainException('La date de fin doit être égale ou postérieure à la date de début.');   // RG08
        }
        if ($debut->diff($fin)->days + 1 > self::DUREE_MAX_JOURS) {
            throw new \DomainException('Un programme ne peut pas dépasser ' . self::DUREE_MAX_JOURS . ' jours.');
        }
        foreach (array_keys(self::OBJECTIFS) as $code) {
            $valeur = $donnees['objectifs'][$code] ?? null;
            if ($valeur !== null && $valeur <= 0) {
                throw new \DomainException('Un objectif journalier doit être strictement positif.');
            }
            $this->objectifs[$code] = $valeur === null ? null : (float) $valeur;
        }
        $remarques = trim((string) ($donnees['remarques'] ?? ''));
        $this->titre = $titre;
        $this->dateDebut = $debut->format('Y-m-d');
        $this->dateFin = $fin->format('Y-m-d');
        $this->remarques = $remarques === '' ? null : $remarques;
    }

    /** Objectifs dans l'ordre des colonnes, au format attendu par la base. @return array<int, ?string> */
    private function objectifsPourLaBase(): array
    {
        return array_map(fn (?float $v) => $v === null ? null : (string) $v, array_values($this->objectifs));
    }

    // ------------------------------------------------------------------
    // Calendrier : jours et semaines du programme
    // ------------------------------------------------------------------

    /** Nombre de jours du programme (bornes incluses). */
    public function getNbJours(): int
    {
        return self::jour($this->dateDebut)->diff(self::jour($this->dateFin))->days + 1;
    }

    /** Nombre de semaines (blocs de 7 jours à partir de la date de début ; la dernière peut être incomplète). */
    public function getNbSemaines(): int
    {
        return (int) ceil($this->getNbJours() / 7);
    }

    /** RG08 : la date (AAAA-MM-JJ) fait-elle partie du programme ? */
    public function contientDate(string $date): bool
    {
        // Les dates AAAA-MM-JJ se comparent correctement comme des textes.
        return $date >= $this->dateDebut && $date <= $this->dateFin;
    }

    /** Premier jour de la semaine numéro $numero (1 = semaine de la date de début). */
    public function debutSemaine(int $numero): DateTimeImmutable
    {
        return self::jour($this->dateDebut)->modify('+' . (7 * ($numero - 1)) . ' days');
    }

    /** Les 7 dates (AAAA-MM-JJ) de la semaine, y compris celles après la fin du programme (grisées). @return string[] */
    public function getJoursSemaine(int $numero): array
    {
        $debut = $this->debutSemaine($numero);
        $jours = [];
        for ($i = 0; $i < 7; $i++) {
            $jours[] = $debut->modify("+$i days")->format('Y-m-d');
        }
        return $jours;
    }

    /** Numéro de la semaine qui contient la date (1 si la date est avant le programme, la dernière si elle est après). */
    public function numeroSemaineDe(string $date): int
    {
        if ($date <= $this->dateDebut) {
            return 1;
        }
        if ($date > $this->dateFin) {
            return $this->getNbSemaines();
        }
        return intdiv(self::jour($this->dateDebut)->diff(self::jour($date))->days, 7) + 1;
    }

    /** La semaine existe-t-elle dans ce programme ? */
    public function semaineExiste(int $numero): bool
    {
        return $numero >= 1 && $numero <= $this->getNbSemaines();
    }

    /**
     * Semaines du programme, pour la navigation : « Semaine 1 — du 07/12 au 13/12 ».
     * @return array<int, array{numero: int, debut: string, fin: string, libelle: string}>
     */
    public function getSemaines(): array
    {
        $semaines = [];
        for ($n = 1; $n <= $this->getNbSemaines(); $n++) {
            $debut = $this->debutSemaine($n);
            $fin = min($debut->modify('+6 days'), self::jour($this->dateFin));
            $semaines[$n] = [
                'numero' => $n,
                'debut' => $debut->format('Y-m-d'),
                'fin' => $fin->format('Y-m-d'),
                'libelle' => 'Semaine ' . $n . ' — du ' . $debut->format('d/m') . ' au ' . $fin->format('d/m'),
            ];
        }
        return $semaines;
    }

    // ------------------------------------------------------------------
    // Repas et apports
    // ------------------------------------------------------------------

    /** @return RepasProgramme[] repas planifiés à cette date (AAAA-MM-JJ) */
    public function getRepasDuJour(string $date): array
    {
        return RepasProgramme::trouverParProgramme($this->id, $date, $date);
    }

    /**
     * Repas de la semaine numéro $numero : une requête pour les repas, puis leurs recettes d'un coup.
     * @return RepasProgramme[]
     */
    /**
     * Bilan d'une semaine du programme pour le patient (phase 8E, carte « Cette semaine ») :
     * repas à suivre de la semaine entière (à partir du début du suivi, RG24) et repas déjà renseignés.
     *
     * @return array{prevus: int, renseignes: int}
     */
    public function getBilanSemaine(int $numero): array
    {
        $debutSuivi = $this->getDebutSuivi();
        if ($debutSuivi === null) {
            return ['prevus' => 0, 'renseignes' => 0];
        }
        $jours = $this->getJoursSemaine($numero);
        $ligne = self::lireUne(
            "SELECT COUNT(*) AS prevus, COALESCE(SUM(s.id IS NOT NULL), 0) AS renseignes
             FROM repas_programme rp
             LEFT JOIN suivi_repas s ON s.repas_programme_id = rp.id
             WHERE rp.programme_id = ? AND rp.date_repas BETWEEN ? AND ?",
            [$this->id, max($jours[0], $debutSuivi), $jours[6]]
        );
        return ['prevus' => (int) $ligne['prevus'], 'renseignes' => (int) $ligne['renseignes']];
    }

    public function getRepasSemaine(int $numero): array
    {
        $jours = $this->getJoursSemaine($numero);
        return RepasProgramme::trouverParProgramme($this->id, $jours[0], $jours[6]);
    }

    /** Apports d'une journée : somme des apports de ses repas planifiés (cahier §5). */
    public function calculerApportsJour(string $date): ApportsNutritionnels
    {
        return self::sommerApports($this->getRepasDuJour($date));
    }

    /**
     * Somme des apports d'une liste de repas (déjà chargés : la grille d'une semaine
     * calcule ainsi ses 7 journées sans nouvelle requête).
     * @param RepasProgramme[] $repas
     */
    public static function sommerApports(array $repas): ApportsNutritionnels
    {
        $total = ApportsNutritionnels::vide();
        foreach ($repas as $r) {
            $total = $total->ajouter($r->calculerApports());
        }
        return $total;
    }

    /** Comparaison des apports d'une journée aux objectifs du programme (voir comparerApports()). */
    public function comparerAuxObjectifs(string $date): array
    {
        $repas = $this->getRepasDuJour($date);
        return $this->comparerApports(self::sommerApports($repas), count($repas));
    }

    /**
     * Pour chaque objectif (énergie, protéines, glucides, lipides) : valeur du jour,
     * cible, rapport valeur ÷ cible, écart relatif et niveau (vert / orange / rouge).
     * Sans objectif, ou un jour sans aucun repas planifié, le niveau est « neutre ».
     *
     * @return array<string, array{valeur: ?float, cible: ?float, ratio: ?float, ecart: ?float, niveau: string, complet: bool}>
     */
    public function comparerApports(ApportsNutritionnels $apports, int $nbRepas): array
    {
        $resultat = [];
        foreach ($this->objectifs as $code => $cible) {
            $valeur = $apports->get($code);
            $ratio = ($cible === null || $nbRepas === 0) ? null : ($valeur ?? 0.0) / $cible;
            $resultat[$code] = [
                'valeur' => $valeur,
                'cible' => $cible,
                'ratio' => $ratio,
                'ecart' => $ratio === null ? null : abs($ratio - 1),
                'niveau' => $nbRepas === 0 ? self::NIVEAU_NEUTRE : self::niveauEcart($valeur, $cible),
                'complet' => $apports->estComplet($code),
            ];
        }
        return $resultat;
    }

    /**
     * Niveau d'une valeur par rapport à sa cible : écart relatif = |valeur − cible| ÷ cible.
     * Jusqu'à 10 % (inclus) → vert ; jusqu'à 20 % (inclus) → orange ; au-delà → rouge ;
     * pas de cible → neutre. Une valeur inconnue compte pour 0.
     *
     * L'écart est arrondi à 6 décimales avant la comparaison : en virgule flottante,
     * 2 200 ÷ 2 000 − 1 donne 0,10000000000000009 et « exactement 10 % » serait sinon classé orange.
     */
    public static function niveauEcart(?float $valeur, ?float $cible): string
    {
        if ($cible === null || $cible <= 0) {
            return self::NIVEAU_NEUTRE;
        }
        $ecart = round(abs(($valeur ?? 0.0) - $cible) / $cible, 6);
        if ($ecart <= self::SEUIL_VERT) {
            return self::NIVEAU_VERT;
        }
        return $ecart <= self::SEUIL_ORANGE ? self::NIVEAU_ORANGE : self::NIVEAU_ROUGE;
    }

    // ------------------------------------------------------------------
    // Édition de la grille
    // ------------------------------------------------------------------

    /**
     * Ajoute une recette dans une case (date + type de repas).
     * RG16 : si la recette est déjà dans la case, ses portions sont additionnées
     * (plafonnées à 5, RG14) au lieu de créer une seconde ligne.
     *
     * @return array{repas: RepasProgramme, fusion: bool, plafonne: bool}
     *         fusion = la recette était déjà présente ; plafonne = la somme dépassait 5
     * @throws \DomainException RG08 (date hors programme), RG14 (portions), programme terminé
     */
    public function ajouterRepas(string $date, string $type, Recette $recette, float $nbPortions): array
    {
        $this->verifierModifiable();
        $this->verifierDateDansProgramme($date);
        if (!isset(RepasProgramme::TYPES[$type])) {
            throw new \DomainException('Type de repas inconnu.');
        }
        if (!RepasProgramme::portionsValides($nbPortions)) {
            throw new \DomainException(RepasProgramme::messagePortions());
        }
        return self::enTransaction(function () use ($date, $type, $recette, $nbPortions): array {
            $existant = $this->trouverDansCase($date, $type, $recette->getId());
            if ($existant === null) {
                $repas = new RepasProgramme($this->id, $date, $type, $recette, $nbPortions);
                $repas->inserer();
                return ['repas' => $repas, 'fusion' => false, 'plafonne' => false];
            }
            if ($existant->estVerrouille()) {
                // RG17 : augmenter les portions fausserait le suivi déjà indiqué par le patient.
                throw new \DomainException('« ' . $recette->getNom() . ' » est déjà dans cette case et a déjà été suivi par le patient : '
                    . 'ses portions ne peuvent plus changer.');
            }
            $somme = $existant->getNbPortions() + $nbPortions;
            $existant->modifierPortions(min($somme, RepasProgramme::PORTIONS_MAX));
            return ['repas' => $existant, 'fusion' => true, 'plafonne' => $somme > RepasProgramme::PORTIONS_MAX];
        });
    }

    /**
     * Copie les repas d'un jour vers une ou plusieurs dates du programme.
     * Mode « remplacer » : les repas de la date cible sont d'abord retirés, sauf ceux
     * déjà suivis par le patient (RG17), conservés et comptés dans le bilan.
     * Mode « ajouter » : RG16, une recette déjà présente dans la case cible est ignorée et comptée.
     * Une date cible hors du programme (RG08) est ignorée et ses repas sont comptés.
     *
     * @param string[] $cibles dates AAAA-MM-JJ
     * @return array{copies: int, doublons: int, hors_dates: int, retires: int, verrouilles: int} bilan de la copie
     */
    public function copierJour(string $source, array $cibles, string $mode): array
    {
        $this->verifierModifiable();
        $this->verifierMode($mode);
        $this->verifierDateDansProgramme($source);
        return self::enTransaction(function () use ($source, $cibles, $mode): array {
            $bilan = self::bilanVide();
            $repasSource = $this->getRepasDuJour($source);
            foreach (array_unique($cibles) as $cible) {
                if ($cible === $source) {
                    continue;
                }
                if (!$this->contientDate($cible)) {
                    $bilan['hors_dates'] += count($repasSource);
                    continue;
                }
                $this->copierRepasVers($repasSource, $cible, $mode, $bilan);
            }
            return $bilan;
        });
    }

    /**
     * Copie une semaine vers une autre : jour 1 → jour 1, jour 2 → jour 2…
     * Les jours cibles situés après la fin du programme sont ignorés et leurs repas
     * comptés dans le bilan (aucun repas n'est jamais créé hors des dates, RG08).
     *
     * @return array{copies: int, doublons: int, hors_dates: int, retires: int, verrouilles: int}
     */
    public function copierSemaine(int $numero, int $semaineCible, string $mode): array
    {
        $this->verifierModifiable();
        $this->verifierMode($mode);
        if (!$this->semaineExiste($numero) || !$this->semaineExiste($semaineCible)) {
            throw new \DomainException('Cette semaine n\'existe pas dans le programme.');
        }
        if ($numero === $semaineCible) {
            throw new \DomainException('Choisissez une autre semaine que celle que vous copiez.');
        }
        return self::enTransaction(function () use ($numero, $semaineCible, $mode): array {
            $bilan = self::bilanVide();
            $parJour = [];
            foreach ($this->getRepasSemaine($numero) as $repas) {
                $parJour[$repas->getDateRepas()][] = $repas;
            }
            $joursSource = $this->getJoursSemaine($numero);
            $joursCible = $this->getJoursSemaine($semaineCible);
            foreach ($joursSource as $i => $source) {
                if (!$this->contientDate($source)) {
                    continue;   // jour après la fin du programme : rien à copier
                }
                $repasSource = $parJour[$source] ?? [];
                if (!$this->contientDate($joursCible[$i])) {
                    $bilan['hors_dates'] += count($repasSource);
                    continue;
                }
                $this->copierRepasVers($repasSource, $joursCible[$i], $mode, $bilan);
            }
            return $bilan;
        });
    }

    /**
     * Retire les repas d'une date. RG17 : les repas déjà suivis par le patient sont conservés.
     * @return array{retires: int, verrouilles: int} repas retirés et repas suivis conservés
     */
    public function viderJour(string $date): array
    {
        $this->verifierModifiable();
        $this->verifierDateDansProgramme($date);
        return self::enTransaction(fn (): array => $this->retirerRepasNonSuivis($date));
    }

    /**
     * Retire les repas d'une date qui n'ont pas de suivi (RG17), et compte ceux qui en ont.
     * Partie commune à viderJour() et à la copie en mode « remplacer ».
     *
     * @return array{retires: int, verrouilles: int}
     */
    private function retirerRepasNonSuivis(string $date): array
    {
        $verrouilles = (int) self::lireValeur(
            'SELECT COUNT(*) FROM repas_programme rp JOIN suivi_repas s ON s.repas_programme_id = rp.id
             WHERE rp.programme_id = ? AND rp.date_repas = ?',
            [$this->id, $date]
        );
        // LEFT JOIN … WHERE s.id IS NULL : seulement les repas SANS suivi.
        $retires = self::executer(
            'DELETE rp FROM repas_programme rp LEFT JOIN suivi_repas s ON s.repas_programme_id = rp.id
             WHERE rp.programme_id = ? AND rp.date_repas = ? AND s.id IS NULL',
            [$this->id, $date]
        )->rowCount();
        return ['retires' => $retires, 'verrouilles' => $verrouilles];
    }

    /**
     * Copie une liste de repas vers une date (partie commune à copierJour() et copierSemaine()).
     * @param RepasProgramme[] $repasSource
     */
    private function copierRepasVers(array $repasSource, string $cible, string $mode, array &$bilan): void
    {
        if ($mode === self::MODE_REMPLACER) {
            $retrait = $this->retirerRepasNonSuivis($cible);   // RG17 : les repas suivis restent
            $bilan['retires'] += $retrait['retires'];
            $bilan['verrouilles'] += $retrait['verrouilles'];
        }
        foreach ($repasSource as $repas) {
            if ($this->trouverDansCase($cible, $repas->getTypeRepas(), $repas->getRecette()->getId()) !== null) {
                $bilan['doublons']++;   // RG16 : déjà dans la case cible (éventuellement un repas suivi conservé), ignorée
                continue;
            }
            (new RepasProgramme($this->id, $cible, $repas->getTypeRepas(), $repas->getRecette(), $repas->getNbPortions(), $repas->getRemarque()))->inserer();
            $bilan['copies']++;
        }
    }

    /** Repas de cette recette dans la case (date, type), s'il existe (RG16). */
    private function trouverDansCase(string $date, string $type, int $recetteId): ?RepasProgramme
    {
        $id = self::lireValeur(
            'SELECT id FROM repas_programme WHERE programme_id = ? AND date_repas = ? AND type_repas = ? AND recette_id = ?',
            [$this->id, $date, $type, $recetteId]
        );
        return $id === null ? null : RepasProgramme::trouverParId((int) $id);
    }

    /** @return array{copies: int, doublons: int, hors_dates: int, retires: int, verrouilles: int} */
    private static function bilanVide(): array
    {
        return ['copies' => 0, 'doublons' => 0, 'hors_dates' => 0, 'retires' => 0, 'verrouilles' => 0];
    }

    // ------------------------------------------------------------------
    // Suivi par le patient : taux d'adhésion (RG13), repas non réalisés, commentaires
    // ------------------------------------------------------------------

    /**
     * RG13 : taux d'adhésion du programme, entre 0 et 1.
     *   taux = (nb réalisés + 0,5 × nb partiels) ÷ nb de repas planifiés jusqu'à aujourd'hui inclus
     * Un repas sans suivi compte comme non réalisé ; 0 s'il n'y a encore aucun repas planifié.
     */
    public function calculerTauxAdhesion(): float
    {
        return $this->getStatistiquesSuivi()['taux'];
    }

    /** RG13 appliquée aux seuls repas de la semaine numéro $numero (jusqu'à aujourd'hui inclus). */
    public function calculerTauxAdhesionSemaine(int $numero): float
    {
        return $this->getStatistiquesSuivi($numero)['taux'];
    }

    /**
     * Comptes du suivi des repas planifiés jusqu'à aujourd'hui inclus (tout le programme,
     * ou une seule semaine), et taux d'adhésion RG13. Une seule requête agrégée :
     * LEFT JOIN suivi_repas garde les repas sans suivi (s.statut est alors NULL).
     *
     * @return array{prevus: int, realises: int, partiels: int, non_realises: int, sans_suivi: int, taux: float}
     */
    public function getStatistiquesSuivi(?int $semaine = null): array
    {
        $aujourdhui = (new DateTimeImmutable('today'))->format('Y-m-d');
        $debutSuivi = $this->getDebutSuivi();
        if ($debutSuivi === null) {
            // RG24 : un programme jamais accepté n'a aucun repas « à suivre ».
            return ['prevus' => 0, 'realises' => 0, 'partiels' => 0, 'non_realises' => 0, 'sans_suivi' => 0, 'taux' => 0.0];
        }
        $debut = $debutSuivi;   // RG24 : à partir de max(date de début, date d'acceptation)
        $fin = min($this->dateFin, $aujourdhui);   // « jusqu'à aujourd'hui inclus »
        if ($semaine !== null) {
            $jours = $this->getJoursSemaine($semaine);
            $debut = max($jours[0], $debutSuivi);
            $fin = min($jours[6], $fin);
        }
        $ligne = self::lireUne(
            "SELECT COUNT(*) AS prevus,
                    COALESCE(SUM(s.statut = 'realise'), 0) AS realises,
                    COALESCE(SUM(s.statut = 'partiel'), 0) AS partiels,
                    COALESCE(SUM(s.statut = 'non_realise'), 0) AS non_realises,
                    COALESCE(SUM(s.id IS NULL), 0) AS sans_suivi
             FROM repas_programme rp
             LEFT JOIN suivi_repas s ON s.repas_programme_id = rp.id
             WHERE rp.programme_id = ? AND rp.date_repas BETWEEN ? AND ?",
            [$this->id, $debut, $fin]
        );
        $stats = array_map('intval', $ligne);
        $stats['taux'] = self::tauxAdhesion($stats['prevus'], $stats['realises'], $stats['partiels']);
        return $stats;
    }

    /**
     * Formule de RG13 (séparée pour être testée et expliquée seule).
     * Exemple : 10 prévus, 6 réalisés, 2 partiels → (6 + 0,5 × 2) ÷ 10 = 0,70.
     */
    public static function tauxAdhesion(int $prevus, int $realises, int $partiels): float
    {
        if ($prevus === 0) {
            return 0.0;
        }
        return ($realises + 0.5 * $partiels) / $prevus;
    }

    /**
     * Repas planifiés jusqu'à aujourd'hui inclus qui n'ont pas été réalisés : statut
     * « Non réalisé » ou aucun suivi (RG13 : sans suivi = non réalisé). Du plus récent au plus ancien.
     * @return RepasProgramme[]
     */
    public function getRepasNonRealises(): array
    {
        return RepasProgramme::listeDepuisRequete(
            RepasProgramme::sqlSelection() . " WHERE rp.programme_id = ? AND rp.date_repas BETWEEN ? AND ? AND (s.id IS NULL OR s.statut = 'non_realise')
             ORDER BY rp.date_repas DESC, " . RepasProgramme::SQL_ORDRE_TYPES . ', rp.id',
            // RG24 : rien avant l'acceptation (un programme jamais accepté n'a aucun repas non réalisé).
            [$this->id, $this->getDebutSuivi() ?? '9999-12-31', (new DateTimeImmutable('today'))->format('Y-m-d')]
        );
    }

    /**
     * Repas dont le suivi porte un commentaire du patient, du plus récent au plus ancien
     * (date de saisie). Le commentaire est donné par $repas->getSuivi()->getCommentaire().
     * @return RepasProgramme[]
     */
    public function getCommentaires(): array
    {
        return RepasProgramme::listeDepuisRequete(
            RepasProgramme::sqlSelection() . ' WHERE rp.programme_id = ? AND s.commentaire IS NOT NULL
             ORDER BY s.date_saisie DESC, rp.date_repas DESC, rp.id DESC',
            [$this->id]
        );
    }

    /**
     * Le patient peut-il voir ce programme ? Jamais un brouillon (ni une proposition retirée,
     * qui redevient un brouillon) : il voit les programmes proposés, à revoir, actifs et terminés.
     */
    public function estVisiblePourPatient(): bool
    {
        return $this->statut !== self::STATUT_BROUILLON;
    }

    /** Le programme a-t-il été accepté par le patient (actif, puis terminé) ? */
    public function estAccepte(): bool
    {
        return $this->dateAcceptation !== null;
    }

    /** Le programme est-il en cours d'examen (proposé au patient, ou à revoir par le nutritionniste) ? */
    public function estEnExamen(): bool
    {
        return in_array($this->statut, [self::STATUT_PROPOSE, self::STATUT_A_REVOIR], true);
    }

    /**
     * RG24 : premier jour suivi = max(date de début, date d'acceptation) ; null si jamais accepté.
     * Les repas avant ce jour ne comptent pas dans l'adhésion (RG13) et ne peuvent pas être suivis (RG12).
     */
    public function getDebutSuivi(): ?string
    {
        if ($this->dateAcceptation === null) {
            return null;
        }
        // Dates au format AAAA-MM-JJ : la comparaison de textes suit l'ordre des dates.
        return max($this->dateDebut, substr($this->dateAcceptation, 0, 10));
    }

    // ------------------------------------------------------------------
    // Cycle de vie (phase 8C) : proposition, réponse du patient, fin
    // ------------------------------------------------------------------

    /**
     * RG09 : autre programme actif du même patient, qui serait terminé par accepter().
     * La page « Programme proposé » l'utilise pour que la confirmation le nomme au patient.
     */
    public function getProgrammeActifConcurrent(): ?Programme
    {
        $id = self::lireValeur(
            'SELECT id FROM programme WHERE patient_id = ? AND statut = ? AND id <> ? ORDER BY id LIMIT 1',
            [$this->patientId, self::STATUT_ACTIF, $this->id]
        );
        return $id === null ? null : self::trouverParId((int) $id);
    }

    /**
     * Pourquoi le programme ne peut pas être proposé au patient (null = il peut l'être).
     * Conditions : brouillon ou à revoir, au moins un repas, date de fin ≥ aujourd'hui,
     * patient actif et suivi par un nutritionniste, aucun autre programme proposé (RG25).
     */
    public function raisonNonProposable(): ?string
    {
        if (!in_array($this->statut, [self::STATUT_BROUILLON, self::STATUT_A_REVOIR], true)) {
            return 'Seul un programme en brouillon ou à revoir peut être proposé au patient.';
        }
        $nbRepas = (int) self::lireValeur('SELECT COUNT(*) FROM repas_programme WHERE programme_id = ?', [$this->id]);
        if ($nbRepas === 0) {
            return 'Planifiez au moins un repas avant de proposer ce programme au patient.';
        }
        if ($this->dateFin < (new DateTimeImmutable('today'))->format('Y-m-d')) {
            return 'La date de fin de ce programme est dépassée : modifiez ses dates avant de le proposer.';
        }
        $patient = $this->getPatient();
        if (!$patient->estActif()) {
            return 'Le compte de ce patient est désactivé : il ne pourrait pas consulter la proposition.';
        }
        if ($patient->estEnAttenteAffectation()) {
            return 'Ce patient n\'a pas encore de nutritionniste.';
        }
        $autre = self::lireValeur(
            'SELECT titre FROM programme WHERE patient_id = ? AND statut = ? AND id <> ? LIMIT 1',
            [$this->patientId, self::STATUT_PROPOSE, $this->id]
        );
        if ($autre !== null) {
            return 'Le programme « ' . $autre . ' » attend déjà la réponse de ce patient : un seul programme peut lui être proposé à la fois.';
        }
        return null;
    }

    /**
     * Propose le programme au patient (brouillon ou à revoir → proposé) : un nouveau « tour »
     * commence (numero_tour + 1). Le patient le voit ; le nutritionniste ne peut plus le modifier
     * sans retirer la proposition. Le programme ne sera actif que si le patient l'accepte.
     *
     * @throws \DomainException si une condition de raisonNonProposable() n'est pas remplie
     */
    public function proposer(): void
    {
        self::enTransaction(function (): void {
            // FOR UPDATE : verrouille les programmes du patient, pour que deux propositions
            // simultanées ne passent pas toutes les deux (RG25).
            self::lireTout('SELECT id FROM programme WHERE patient_id = ? FOR UPDATE', [$this->patientId]);
            $this->rafraichirCycle();
            $raison = $this->raisonNonProposable();
            if ($raison !== null) {
                throw new \DomainException($raison);
            }
            self::executer(
                'UPDATE programme SET statut = ?, numero_tour = numero_tour + 1, date_proposition = NOW() WHERE id = ?',
                [self::STATUT_PROPOSE, $this->id]
            );
            $this->rafraichirCycle();
        });
    }

    /**
     * Retire la proposition (proposé → brouillon) : le patient ne la voit plus, et le nutritionniste
     * peut de nouveau modifier le programme. La prochaine proposition sera un nouveau tour.
     *
     * @throws \DomainException si le programme n'est pas (ou plus) proposé, par exemple si le patient vient de répondre
     */
    public function retirerProposition(): void
    {
        // La clause WHERE revérifie le statut : si le patient a répondu entre-temps, rien ne change.
        $nb = self::executer(
            'UPDATE programme SET statut = ? WHERE id = ? AND statut = ?',
            [self::STATUT_BROUILLON, $this->id, self::STATUT_PROPOSE]
        )->rowCount();
        if ($nb === 0) {
            throw new \DomainException('Ce programme n\'est plus en attente de la réponse du patient (il vient peut-être de répondre) : rechargez la page.');
        }
        $this->statut = self::STATUT_BROUILLON;
    }

    /**
     * Le patient accepte le programme (proposé → actif). C'est le SEUL chemin vers « actif ».
     * RG09 : son éventuel programme actif passe à « terminé », dans la même transaction.
     * RG24 : la date d'acceptation est enregistrée. Les plats signalés mais pas envoyés ($avis)
     * sont enregistrés avec la réponse « accepté », à titre d'information pour le nutritionniste.
     *
     * @param int         $numeroTour tour que le patient a lu (RG25 : refus si le programme a changé depuis)
     * @param AvisRepas[] $avis
     * @return Programme|null le programme qui a été terminé (null s'il n'y en avait pas)
     * @throws \DomainException
     */
    public function accepter(Patient $patient, int $numeroTour, array $avis = []): ?Programme
    {
        $this->verifierReponsePossible($patient, $numeroTour);
        return self::enTransaction(function () use ($numeroTour, $avis): ?Programme {
            // FOR UPDATE : verrouille le programme actif du patient jusqu'à la fin de la transaction,
            // pour que deux acceptations simultanées ne laissent pas deux programmes actifs (RG09).
            $idAncien = self::lireValeur(
                'SELECT id FROM programme WHERE patient_id = ? AND statut = ? AND id <> ? ORDER BY id LIMIT 1 FOR UPDATE',
                [$this->patientId, self::STATUT_ACTIF, $this->id]
            );
            $ancien = $idAncien === null ? null : self::trouverParId((int) $idAncien);
            if ($ancien !== null) {
                $ancien->terminer();
            }
            $this->passerALaReponse(self::STATUT_ACTIF, $numeroTour);
            RetourProgramme::enregistrer($this, RetourProgramme::DECISION_ACCEPTE, null, $avis);
            return $ancien;
        });
    }

    /**
     * Le patient demande des modifications (proposé → à revoir), avec au moins un plat signalé
     * ou un commentaire général. Le nutritionniste corrige le programme puis le propose de nouveau.
     *
     * @param AvisRepas[] $avis
     * @throws \DomainException
     */
    public function demanderModifications(Patient $patient, int $numeroTour, ?string $commentaire, array $avis): void
    {
        $this->verifierReponsePossible($patient, $numeroTour);
        $commentaire = trim((string) $commentaire);
        if ($avis === [] && $commentaire === '') {
            throw new \DomainException('Indiquez au moins un plat qui ne vous convient pas, ou écrivez un commentaire pour votre nutritionniste.');
        }
        if (mb_strlen($commentaire) > self::COMMENTAIRE_MAX) {
            throw new \DomainException('Votre commentaire ne doit pas dépasser ' . Format::nombre(self::COMMENTAIRE_MAX, 0) . ' caractères.');
        }
        self::enTransaction(function () use ($numeroTour, $commentaire, $avis): void {
            $this->passerALaReponse(self::STATUT_A_REVOIR, $numeroTour);
            RetourProgramme::enregistrer($this, RetourProgramme::DECISION_MODIFICATIONS, $commentaire === '' ? null : $commentaire, $avis);
        });
    }

    /**
     * Contrôles communs aux deux réponses du patient : c'est SON programme, il est proposé,
     * c'est bien le tour qu'il a lu (RG25) et la date de fin n'est pas dépassée.
     * @throws \DomainException
     */
    private function verifierReponsePossible(Patient $patient, int $numeroTour): void
    {
        if ($patient->getId() !== $this->patientId) {
            throw new \DomainException('Ce programme ne vous est pas destiné.');
        }
        if ($this->statut !== self::STATUT_PROPOSE) {
            throw new \DomainException('Ce programme n\'attend pas (ou plus) votre réponse.');
        }
        if ($numeroTour !== $this->numeroTour) {
            throw new \DomainException(self::MESSAGE_PROGRAMME_CHANGE);
        }
        if ($this->dateFin < (new DateTimeImmutable('today'))->format('Y-m-d')) {
            throw new \DomainException('La date de fin de ce programme est dépassée : votre nutritionniste doit le modifier avant que vous puissiez répondre.');
        }
    }

    /**
     * Passe de « proposé » à la réponse du patient (actif ou à revoir). La clause WHERE revérifie
     * le statut et le tour DANS la transaction : si le nutritionniste a retiré ou reproposé le
     * programme entre-temps, aucune ligne n'est modifiée, et l'exception annule toute la transaction.
     */
    private function passerALaReponse(string $statut, int $numeroTour): void
    {
        $acceptation = $statut === self::STATUT_ACTIF ? ', date_acceptation = NOW()' : '';
        $nb = self::executer(
            'UPDATE programme SET statut = ?' . $acceptation . ' WHERE id = ? AND statut = ? AND numero_tour = ?',
            [$statut, $this->id, self::STATUT_PROPOSE, $numeroTour]
        )->rowCount();
        if ($nb === 0) {
            throw new \DomainException(self::MESSAGE_PROGRAMME_CHANGE);
        }
        $this->rafraichirCycle();
    }

    /** Relit le statut, les dates de proposition et d'acceptation et le tour (après une transition). */
    private function rafraichirCycle(): void
    {
        $l = self::lireUne('SELECT statut, date_proposition, date_acceptation, numero_tour FROM programme WHERE id = ?', [$this->id]);
        $this->statut = $l['statut'];
        $this->dateProposition = $l['date_proposition'];
        $this->dateAcceptation = $l['date_acceptation'];
        $this->numeroTour = (int) $l['numero_tour'];
    }

    /**
     * Réponses du patient, du premier au dernier tour (historique des propositions).
     * @return array<int, RetourProgramme> numéro du tour => réponse
     */
    public function getRetours(): array
    {
        return RetourProgramme::pourProgramme($this->id);
    }

    /** Dernière réponse du patient (null s'il n'a jamais répondu). */
    public function getDernierRetour(): ?RetourProgramme
    {
        $retours = $this->getRetours();
        return $retours === [] ? null : $retours[array_key_last($retours)];
    }

    /**
     * RG27 (phase 8D) : repas planifiés de ce programme qui contiennent un aliment exclu par
     * le patient (RG26 : une famille exclut tous ses aliments). Résumé affiché avant
     * « Proposer au patient » et bilan des copies.
     * 2 requêtes en tout : les repas (date, type, recette), puis les conflits de leurs recettes.
     *
     * @param string[]|null $dates seulement ces dates (null = tout le programme)
     * @return array<int, array{repas_id: int, date: string, type: string, recette_nom: string, conflits: ConflitExclusion[]}>
     */
    public function getRepasEnConflit(?array $dates = null): array
    {
        $parametres = [$this->id];
        $filtre = '';
        if ($dates !== null) {
            if ($dates === []) {
                return [];
            }
            $filtre = ' AND rp.date_repas IN (' . implode(', ', array_fill(0, count($dates), '?')) . ')';
            $parametres = array_merge($parametres, array_values($dates));
        }
        $repas = self::lireTout(
            "SELECT rp.id, rp.date_repas, rp.type_repas, rp.recette_id, r.nom AS recette_nom
             FROM repas_programme rp JOIN recette r ON r.id = rp.recette_id
             WHERE rp.programme_id = ?$filtre
             ORDER BY rp.date_repas, FIELD(rp.type_repas, 'petit_dejeuner', 'dejeuner', 'collation', 'diner'), r.nom",
            $parametres
        );
        $conflits = PatientExclusion::conflitsDuPatient($this->patientId, array_column($repas, 'recette_id'));
        $resultat = [];
        foreach ($repas as $r) {
            if (isset($conflits[(int) $r['recette_id']])) {
                $resultat[] = [
                    'repas_id' => (int) $r['id'],
                    'date' => $r['date_repas'],
                    'type' => $r['type_repas'],
                    'recette_nom' => $r['recette_nom'],
                    'conflits' => $conflits[(int) $r['recette_id']],
                ];
            }
        }
        return $resultat;
    }

    /**
     * Termine un programme actif avant sa date de fin. Il rejoint l'historique (non modifiable).
     * @throws \DomainException si le programme n'est pas actif
     */
    public function terminer(): void
    {
        if ($this->statut !== self::STATUT_ACTIF) {
            throw new \DomainException('Seul un programme actif peut être terminé.');
        }
        self::executer('UPDATE programme SET statut = ? WHERE id = ?', [self::STATUT_TERMINE, $this->id]);
        $this->statut = self::STATUT_TERMINE;
    }

    /**
     * Supprime le programme et ses repas (suppression en cascade). Les réponses du patient sont
     * conservées (programme_id passe à NULL) : elles renseignent sur ses goûts.
     * @throws \DomainException RG11 : seul un programme jamais accepté (brouillon, à revoir) peut être supprimé
     */
    public function supprimer(): void
    {
        if (!$this->estSupprimable()) {
            throw new \DomainException($this->statut === self::STATUT_PROPOSE
                ? 'Ce programme attend la réponse du patient : retirez d\'abord la proposition pour pouvoir le supprimer.'
                : 'Un programme accepté par le patient (actif ou terminé) est conservé pour l\'historique : il ne peut pas être supprimé.');
        }
        self::executer('DELETE FROM programme WHERE id = ?', [$this->id]);
    }

    /** RG11 : un programme jamais accepté (brouillon, à revoir) peut être supprimé. */
    public function estSupprimable(): bool
    {
        return in_array($this->statut, [self::STATUT_BROUILLON, self::STATUT_A_REVOIR], true);
    }

    /**
     * Le nutritionniste peut-il modifier les informations et la grille ? Non pour un programme
     * proposé (le patient est en train de le lire : il faut d'abord retirer la proposition),
     * ni pour un programme terminé (conservé tel quel dans l'historique).
     */
    public function estModifiable(): bool
    {
        return !in_array($this->statut, [self::STATUT_PROPOSE, self::STATUT_TERMINE], true);
    }

    /** @throws \DomainException si le programme est proposé ou terminé */
    public function verifierModifiable(): void
    {
        if ($this->statut === self::STATUT_PROPOSE) {
            throw new \DomainException('Ce programme est proposé au patient : retirez d\'abord la proposition pour le modifier.');
        }
        if ($this->statut === self::STATUT_TERMINE) {
            throw new \DomainException('Ce programme est terminé : il est conservé tel quel dans l\'historique et ne peut plus être modifié.');
        }
    }

    /** @throws \DomainException RG08 */
    private function verifierDateDansProgramme(string $date): void
    {
        if (!$this->contientDate($date)) {
            throw new \DomainException('Cette date est en dehors du programme (du ' . Format::date($this->dateDebut)
                . ' au ' . Format::date($this->dateFin) . ').');
        }
    }

    private function verifierMode(string $mode): void
    {
        if (!isset(self::MODES[$mode])) {
            throw new \DomainException('Mode de copie inconnu.');
        }
    }

    /** Date AAAA-MM-JJ → objet date (à minuit). */
    private static function jour(string $date): DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    }

    // ------------------------------------------------------------------
    // Accesseurs
    // ------------------------------------------------------------------

    public function getId(): ?int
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

    /** Patient du programme : c'est lui qui décide de l'accès (RG15, via peutGererPatient()). */
    public function getPatient(): Patient
    {
        if ($this->patient === null) {
            $patient = Utilisateur::trouverParId($this->patientId);
            if (!$patient instanceof Patient) {
                throw new \LogicException('Le patient du programme est introuvable.');
            }
            $this->patient = $patient;
        }
        return $this->patient;
    }

    /** Auteur du programme (« Élaboré par … »), conservé pour la traçabilité (RG15). */
    public function getAuteur(): ?Nutritionniste
    {
        $auteur = Utilisateur::trouverParId($this->auteurId);
        return $auteur instanceof Nutritionniste ? $auteur : null;
    }

    public function getAuteurId(): int
    {
        return $this->auteurId;
    }

    public function getAuteurNom(): string
    {
        return $this->auteurNom;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function getDateDebut(): string
    {
        return $this->dateDebut;
    }

    public function getDateFin(): string
    {
        return $this->dateFin;
    }

    /** @return array<string, float|null> code => objectif journalier */
    public function getObjectifs(): array
    {
        return $this->objectifs;
    }

    public function getObjectif(string $code): ?float
    {
        return $this->objectifs[$code] ?? null;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getLibelleStatut(): string
    {
        return self::STATUTS[$this->statut];
    }

    public function getRemarques(): ?string
    {
        return $this->remarques;
    }

    public function getDateCreation(): ?string
    {
        return $this->dateCreation;
    }

    public function getDateProposition(): ?string
    {
        return $this->dateProposition;
    }

    public function getDateAcceptation(): ?string
    {
        return $this->dateAcceptation;
    }

    public function getNumeroTour(): int
    {
        return $this->numeroTour;
    }
}
