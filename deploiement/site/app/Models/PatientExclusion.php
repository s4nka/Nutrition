<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Exclusion alimentaire d'un patient (phase 8D) : une FAMILLE d'allergènes (« Arachides »)
 * ou un ALIMENT seul (« Navet, pelé, cru »), avec un niveau et une précision facultative.
 *
 * Règles :
 * - RG26 : une famille exclut tous les aliments qui lui sont liés (allergene_aliment) ;
 * - RG27 : le nutritionniste est AVERTI quand une recette contient un aliment exclu
 *   (jamais bloqué en silence) ; pour une allergie, l'ajout demande une confirmation explicite ;
 * - RG28 : ce sont des données de santé : mêmes règles d'accès que le dossier du patient
 *   (le patient lui-même, son nutritionniste actuel, le chef). Les contrôleurs vérifient
 *   l'accès au patient AVANT d'appeler cette classe.
 */
class PatientExclusion extends Model
{
    public const NIVEAU_ALLERGIE = 'allergie';
    public const NIVEAU_INTOLERANCE = 'intolerance';
    public const NIVEAU_AVERSION = 'aversion';

    /** Niveaux, du plus grave au moins grave, avec leur libellé. */
    public const NIVEAUX = [
        self::NIVEAU_ALLERGIE => 'Allergie',
        self::NIVEAU_INTOLERANCE => 'Intolérance',
        self::NIVEAU_AVERSION => 'Aversion',
    ];

    /** Type d'élément exclu (valeur des champs cachés du formulaire et des suggestions). */
    public const TYPE_FAMILLE = 'allergene';
    public const TYPE_ALIMENT = 'aliment';

    public const LONGUEUR_PRECISION = 150;
    /** Garde-fou : nombre maximal d'exclusions envoyées par un formulaire. */
    public const MAXIMUM = 60;
    /** Suggestions : au moins 2 lettres, au plus 10 résultats. */
    public const LONGUEUR_MIN_RECHERCHE = 2;
    public const LIMITE_SUGGESTIONS = 10;

    /**
     * Sous-requête « recettes qui contiennent au moins un aliment exclu par le patient »
     * (paramètre :exclusion_patient). C'est la MÊME jointure que conflitsPourRecettes() :
     * le filtre de la recherche et les badges ne peuvent donc pas se contredire.
     * - un aliment seul : e.aliment_id ;
     * - une famille (RG26) : chacun de ses aliments, aa.aliment_id.
     */
    public const SQL_RECETTES_EXCLUES = 'SELECT i.recette_id
        FROM patient_exclusion e
        LEFT JOIN allergene_aliment aa ON aa.allergene_id = e.allergene_id
        JOIN ingredient i ON i.aliment_id = COALESCE(e.aliment_id, aa.aliment_id)
        WHERE e.patient_id = :exclusion_patient';

    private ?int $id = null;
    private int $patientId = 0;
    private ?int $allergeneId = null;
    private ?int $alimentId = null;
    private string $niveau = self::NIVEAU_ALLERGIE;
    private ?string $precision = null;
    private ?int $declareePar = null;
    private ?string $dateAjout = null;
    /** Lus avec l'exclusion : nom de la famille ou de l'aliment, type de famille, déclarant. */
    private string $nom = '';
    private ?string $typeAllergene = null;
    private ?string $declareeParNom = null;
    private ?string $declareeParRole = null;

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Exclusions d'un patient, de la plus grave à la moins grave, puis par nom.
     * @return PatientExclusion[]
     */
    public static function pourPatient(int $patientId): array
    {
        $lignes = self::lireTout(
            "SELECT e.id, e.patient_id, e.allergene_id, e.aliment_id, e.niveau, e.precision_exclusion,
                e.declaree_par, e.date_ajout,
                COALESCE(al.nom, a.nom) AS nom, al.type AS type_allergene,
                CONCAT(u.prenom, ' ', u.nom) AS declaree_par_nom, u.role AS declaree_par_role
             FROM patient_exclusion e
             LEFT JOIN allergene al ON al.id = e.allergene_id
             LEFT JOIN aliment a ON a.id = e.aliment_id
             JOIN utilisateur u ON u.id = e.declaree_par
             WHERE e.patient_id = ?
             ORDER BY FIELD(e.niveau, 'allergie', 'intolerance', 'aversion'), nom",
            [$patientId]
        );
        return array_map(fn (array $l) => self::depuisLigne($l), $lignes);
    }

    private static function depuisLigne(array $l): PatientExclusion
    {
        $e = new PatientExclusion();
        $e->id = (int) $l['id'];
        $e->patientId = (int) $l['patient_id'];
        $e->allergeneId = $l['allergene_id'] === null ? null : (int) $l['allergene_id'];
        $e->alimentId = $l['aliment_id'] === null ? null : (int) $l['aliment_id'];
        $e->niveau = $l['niveau'];
        $e->precision = $l['precision_exclusion'];
        $e->declareePar = (int) $l['declaree_par'];
        $e->dateAjout = $l['date_ajout'];
        $e->nom = $l['nom'];
        $e->typeAllergene = $l['type_allergene'];
        $e->declareeParNom = $l['declaree_par_nom'];
        $e->declareeParRole = $l['declaree_par_role'];
        return $e;
    }

    /**
     * Parmi ces patients, ceux qui ont au moins une exclusion (liste des patients : une requête).
     * @param int[] $patientIds
     * @return array<int, true> identifiant du patient => true
     */
    public static function patientsAvecExclusions(array $patientIds): array
    {
        $patientIds = array_values(array_unique(array_map('intval', $patientIds)));
        if ($patientIds === []) {
            return [];
        }
        $marqueurs = implode(', ', array_fill(0, count($patientIds), '?'));
        $ids = self::executer("SELECT DISTINCT patient_id FROM patient_exclusion WHERE patient_id IN ($marqueurs)", $patientIds)
            ->fetchAll(\PDO::FETCH_COLUMN);
        return array_fill_keys(array_map('intval', $ids), true);
    }

    /**
     * Exclusions regroupées par niveau (encadré du dossier, « Mon compte »).
     * @return array<string, PatientExclusion[]> niveau => exclusions (niveaux vides absents)
     */
    public static function regrouperParNiveau(array $exclusions): array
    {
        $groupes = [];
        foreach (array_keys(self::NIVEAUX) as $niveau) {
            $liste = array_values(array_filter($exclusions, fn (PatientExclusion $e) => $e->niveau === $niveau));
            if ($liste !== []) {
                $groupes[$niveau] = $liste;
            }
        }
        return $groupes;
    }

    // ------------------------------------------------------------------
    // Suggestions de la saisie par étiquettes
    // ------------------------------------------------------------------

    /**
     * Suggestions pour le texte saisi : les FAMILLES d'abord (nom ou synonyme), puis les
     * ALIMENTS, au plus 10 en tout. Insensible aux accents et à la casse (collation
     * utf8mb4_unicode_ci : « cacahuete » trouve « cacahuète »). Les éléments déjà choisis
     * ($exclus, clés « allergene-3 », « aliment-45 ») ne sont pas proposés de nouveau.
     * Seuls l'identifiant, le type, le nom et le badge sont renvoyés (aucune valeur nutritionnelle).
     *
     * @param string[] $exclus
     * @return array<int, array{type: string, id: int, nom: string, badge: string}>
     */
    public static function suggestions(string $texte, array $exclus = []): array
    {
        $texte = trim(preg_replace('/\s+/u', ' ', $texte) ?? '');
        if (mb_strlen($texte) < self::LONGUEUR_MIN_RECHERCHE) {
            return [];
        }
        $famillesExclues = [0];
        $alimentsExclus = [0];
        foreach ($exclus as $cle) {
            [$type, $id] = self::decouperCle((string) $cle);
            if ($type === self::TYPE_FAMILLE) {
                $famillesExclues[] = $id;
            } elseif ($type === self::TYPE_ALIMENT) {
                $alimentsExclus[] = $id;
            }
        }
        $motif = self::motifRecherche($texte);
        $debut = addcslashes($texte, '%_\\') . '%';

        // 1. Familles : le nom commence par le texte d'abord, puis les allergènes majeurs.
        $marqueursF = implode(', ', array_fill(0, count($famillesExclues), '?'));
        $familles = self::lireTout(
            "SELECT id, nom, type FROM allergene
             WHERE (nom LIKE ? OR synonymes LIKE ?) AND id NOT IN ($marqueursF)
             ORDER BY (nom LIKE ?) DESC, type = 'majeur' DESC, nom
             LIMIT ?",
            array_merge([$motif, $motif], $famillesExclues, [$debut, self::LIMITE_SUGGESTIONS])
        );
        $resultats = array_map(fn (array $l) => [
            'type' => self::TYPE_FAMILLE,
            'id' => (int) $l['id'],
            'nom' => $l['nom'],
            'badge' => $l['type'] === Allergene::TYPE_MAJEUR ? 'Allergène majeur' : 'Famille',
        ], $familles);

        // 2. Aliments, pour compléter jusqu'à 10 (même ordre que l'auto-complétion des recettes).
        $reste = self::LIMITE_SUGGESTIONS - count($resultats);
        if ($reste > 0) {
            $marqueursA = implode(', ', array_fill(0, count($alimentsExclus), '?'));
            $aliments = self::lireTout(
                "SELECT id, nom FROM aliment
                 WHERE nom LIKE ? AND id NOT IN ($marqueursA)
                 ORDER BY (nom LIKE ?) DESC, CHAR_LENGTH(nom), nom
                 LIMIT ?",
                array_merge([$motif], $alimentsExclus, [$debut, $reste])
            );
            foreach ($aliments as $l) {
                $resultats[] = ['type' => self::TYPE_ALIMENT, 'id' => (int) $l['id'], 'nom' => $l['nom'], 'badge' => 'Aliment'];
            }
        }
        return $resultats;
    }

    // ------------------------------------------------------------------
    // Saisie (champs cachés envoyés par assets/js/saisie-etiquettes.js)
    // ------------------------------------------------------------------

    /**
     * Lit et vérifie les exclusions envoyées par un formulaire :
     * exclusions[n][type] = allergene|aliment, [id], [niveau], [precision].
     * Les noms sont relus en base (jamais pris dans la saisie) : 2 requêtes au plus.
     *
     * @return array{0: PatientExclusion[], 1: string[]} les exclusions valides, et les messages d'erreur
     */
    public static function depuisSaisie(mixed $saisie): array
    {
        if (!is_array($saisie) || $saisie === []) {
            return [[], []];
        }
        if (count($saisie) > self::MAXIMUM) {
            return [[], ['Trop d\'allergies ou d\'exclusions (' . self::MAXIMUM . ' au plus).']];
        }
        $erreurs = [];
        $lignes = [];
        foreach ($saisie as $ligne) {
            if (!is_array($ligne)) {
                $erreurs[] = 'Une allergie ou exclusion est mal formée : rechargez la page.';
                continue;
            }
            $type = (string) ($ligne['type'] ?? '');
            $id = filter_var($ligne['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $niveau = (string) ($ligne['niveau'] ?? '');
            $precision = trim(preg_replace('/\s+/u', ' ', (string) ($ligne['precision'] ?? '')) ?? '');
            if (!in_array($type, [self::TYPE_FAMILLE, self::TYPE_ALIMENT], true) || $id === false) {
                $erreurs[] = 'Une allergie ou exclusion est mal formée : rechargez la page.';
                continue;
            }
            if (!array_key_exists($niveau, self::NIVEAUX)) {
                $erreurs[] = 'Choisissez le niveau (allergie, intolérance ou aversion) de chaque élément.';
                continue;
            }
            if (mb_strlen($precision) > self::LONGUEUR_PRECISION) {
                $erreurs[] = 'Une précision ne doit pas dépasser ' . self::LONGUEUR_PRECISION . ' caractères.';
                continue;
            }
            $cle = $type . '-' . $id;
            if (isset($lignes[$cle])) {
                continue; // même élément deux fois : on garde le premier
            }
            $lignes[$cle] = [$type, $id, $niveau, $precision === '' ? null : $precision];
        }

        // Noms relus en base : un identifiant inconnu est refusé.
        $noms = self::nomsDepuisBase($lignes);
        $exclusions = [];
        foreach ($lignes as $cle => [$type, $id, $niveau, $precision]) {
            if (!isset($noms[$cle])) {
                $erreurs[] = 'Un élément choisi n\'existe plus : retirez-le et choisissez-le de nouveau.';
                continue;
            }
            $e = new PatientExclusion();
            $e->allergeneId = $type === self::TYPE_FAMILLE ? $id : null;
            $e->alimentId = $type === self::TYPE_ALIMENT ? $id : null;
            $e->niveau = $niveau;
            $e->precision = $precision;
            $e->nom = $noms[$cle]['nom'];
            $e->typeAllergene = $noms[$cle]['type_allergene'];
            $exclusions[] = $e;
        }
        return [$exclusions, array_values(array_unique($erreurs))];
    }

    /**
     * Noms des familles et des aliments choisis (2 requêtes au plus).
     * @param array<string, array> $lignes clé « type-id » => saisie
     * @return array<string, array{nom: string, type_allergene: ?string}>
     */
    private static function nomsDepuisBase(array $lignes): array
    {
        $ids = [self::TYPE_FAMILLE => [], self::TYPE_ALIMENT => []];
        foreach ($lignes as [$type, $id]) {
            $ids[$type][] = $id;
        }
        $noms = [];
        if ($ids[self::TYPE_FAMILLE] !== []) {
            $marqueurs = implode(', ', array_fill(0, count($ids[self::TYPE_FAMILLE]), '?'));
            foreach (self::lireTout("SELECT id, nom, type FROM allergene WHERE id IN ($marqueurs)", $ids[self::TYPE_FAMILLE]) as $l) {
                $noms[self::TYPE_FAMILLE . '-' . $l['id']] = ['nom' => $l['nom'], 'type_allergene' => $l['type']];
            }
        }
        if ($ids[self::TYPE_ALIMENT] !== []) {
            $marqueurs = implode(', ', array_fill(0, count($ids[self::TYPE_ALIMENT]), '?'));
            foreach (self::lireTout("SELECT id, nom FROM aliment WHERE id IN ($marqueurs)", $ids[self::TYPE_ALIMENT]) as $l) {
                $noms[self::TYPE_ALIMENT . '-' . $l['id']] = ['nom' => $l['nom'], 'type_allergene' => null];
            }
        }
        return $noms;
    }

    /**
     * Remplace les exclusions du patient par celles du formulaire, en UNE transaction
     * (s'il y en a déjà une ouverte, par exemple celle de l'enregistrement du dossier ou de
     * l'inscription, on s'y joint) :
     * - élément retiré du formulaire → supprimé ;
     * - élément conservé → niveau et précision mis à jour (le déclarant et la date d'ajout restent) ;
     * - nouvel élément → ajouté, déclaré par $auteur.
     *
     * @param PatientExclusion[] $saisies          résultat de depuisSaisie()
     * @param bool               $seulementLesSiennes vrai pour le patient dans « Mon compte » : il ne
     *        peut ni retirer ni modifier une exclusion déclarée par son nutritionniste
     *        (elles sont conservées telles quelles, quoi que contienne le formulaire)
     * @return array{ajoutees: int, modifiees: int, retirees: int}
     */
    public static function synchroniser(int $patientId, array $saisies, Utilisateur $auteur, bool $seulementLesSiennes = false): array
    {
        $existantes = [];
        foreach (self::pourPatient($patientId) as $e) {
            $existantes[$e->getCle()] = $e;
        }
        $nouvelles = [];
        foreach ($saisies as $e) {
            $nouvelles[$e->getCle()] = $e;
        }
        $auteurId = (int) $auteur->getId();

        return self::enTransaction(function () use ($patientId, $existantes, $nouvelles, $auteurId, $seulementLesSiennes): array {
            $bilan = ['ajoutees' => 0, 'modifiees' => 0, 'retirees' => 0];
            foreach ($existantes as $cle => $existante) {
                if ($seulementLesSiennes && $existante->declareePar !== $auteurId) {
                    continue; // déclarée par le nutritionniste : le patient ne peut pas y toucher
                }
                if (!isset($nouvelles[$cle])) {
                    self::executer('DELETE FROM patient_exclusion WHERE id = ?', [$existante->id]);
                    $bilan['retirees']++;
                } elseif ($nouvelles[$cle]->niveau !== $existante->niveau || $nouvelles[$cle]->precision !== $existante->precision) {
                    self::executer(
                        'UPDATE patient_exclusion SET niveau = ?, precision_exclusion = ? WHERE id = ?',
                        [$nouvelles[$cle]->niveau, $nouvelles[$cle]->precision, $existante->id]
                    );
                    $bilan['modifiees']++;
                }
            }
            foreach ($nouvelles as $cle => $nouvelle) {
                if (isset($existantes[$cle])) {
                    continue;
                }
                self::executer(
                    'INSERT INTO patient_exclusion (patient_id, allergene_id, aliment_id, niveau, precision_exclusion, declaree_par)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [$patientId, $nouvelle->allergeneId, $nouvelle->alimentId, $nouvelle->niveau, $nouvelle->precision, $auteurId]
                );
                $bilan['ajoutees']++;
            }
            return $bilan;
        });
    }

    // ------------------------------------------------------------------
    // RG26 / RG27 : recettes qui contiennent un aliment exclu
    // ------------------------------------------------------------------

    /**
     * Pour un ensemble de patients et de recettes, les aliments exclus que contiennent ces
     * recettes, en UNE SEULE requête (pas une requête par recette).
     *
     * Jointure (la même que SQL_RECETTES_EXCLUES) : exclusion → aliments exclus
     * (l'aliment lui-même, ou chaque aliment de la famille : RG26) → ingrédients des recettes.
     *
     * @param int[] $patientIds
     * @param int[] $recetteIds
     * @return array<int, array<int, ConflitExclusion[]>> patient => recette => conflits
     *         (du plus grave au moins grave ; recettes sans conflit absentes)
     */
    public static function conflitsPourRecettes(array $patientIds, array $recetteIds): array
    {
        $patientIds = array_values(array_unique(array_filter(array_map('intval', $patientIds))));
        $recetteIds = array_values(array_unique(array_filter(array_map('intval', $recetteIds))));
        if ($patientIds === [] || $recetteIds === []) {
            return [];
        }
        $marqueursP = implode(', ', array_fill(0, count($patientIds), '?'));
        $marqueursR = implode(', ', array_fill(0, count($recetteIds), '?'));
        $lignes = self::lireTout(
            "SELECT e.patient_id, u.prenom AS patient_prenom, i.recette_id, a.id AS aliment_id, a.nom AS aliment_nom,
                e.allergene_id, COALESCE(al.nom, a.nom) AS exclusion_nom, e.niveau, e.precision_exclusion
             FROM patient_exclusion e
             JOIN utilisateur u ON u.id = e.patient_id
             LEFT JOIN allergene al ON al.id = e.allergene_id
             LEFT JOIN allergene_aliment aa ON aa.allergene_id = e.allergene_id
             JOIN ingredient i ON i.aliment_id = COALESCE(e.aliment_id, aa.aliment_id)
             JOIN aliment a ON a.id = i.aliment_id
             WHERE e.patient_id IN ($marqueursP) AND i.recette_id IN ($marqueursR)
             ORDER BY e.patient_id, i.recette_id, FIELD(e.niveau, 'allergie', 'intolerance', 'aversion'), exclusion_nom, a.nom",
            array_merge($patientIds, $recetteIds)
        );
        $resultat = [];
        foreach ($lignes as $l) {
            $resultat[(int) $l['patient_id']][(int) $l['recette_id']][] = new ConflitExclusion(
                (int) $l['patient_id'],
                $l['patient_prenom'],
                (int) $l['recette_id'],
                (int) $l['aliment_id'],
                $l['aliment_nom'],
                $l['exclusion_nom'],
                $l['allergene_id'] !== null,
                $l['niveau'],
                $l['precision_exclusion']
            );
        }
        return $resultat;
    }

    /** Conflits d'UN patient pour des recettes. @return array<int, ConflitExclusion[]> recette => conflits */
    public static function conflitsDuPatient(int $patientId, array $recetteIds): array
    {
        return self::conflitsPourRecettes([$patientId], $recetteIds)[$patientId] ?? [];
    }

    // ------------------------------------------------------------------
    // Petites aides
    // ------------------------------------------------------------------

    /** « allergene-3 » → ['allergene', 3] ; clé invalide → ['', 0]. @return array{0: string, 1: int} */
    public static function decouperCle(string $cle): array
    {
        if (preg_match('/^(allergene|aliment)-([1-9]\d{0,9})$/', $cle, $m) !== 1) {
            return ['', 0];
        }
        return [$m[1], (int) $m[2]];
    }

    /** Clé unique de l'élément exclu : « allergene-3 » ou « aliment-45 ». */
    public function getCle(): string
    {
        return $this->estFamille() ? self::TYPE_FAMILLE . '-' . $this->allergeneId : self::TYPE_ALIMENT . '-' . $this->alimentId;
    }

    /**
     * Données d'une étiquette pour la saisie JavaScript (attribut data-etiquettes, échappé par la vue).
     * @param int|null $patientConnecteId patient qui modifie SES exclusions : celles de son
     *                 nutritionniste sont alors verrouillées (non retirables)
     */
    public function versEtiquette(?int $patientConnecteId = null): array
    {
        return [
            'type' => $this->estFamille() ? self::TYPE_FAMILLE : self::TYPE_ALIMENT,
            'id' => $this->estFamille() ? $this->allergeneId : $this->alimentId,
            'nom' => $this->nom,
            'badge' => $this->getBadge(),
            'niveau' => $this->niveau,
            'precision' => (string) $this->precision,
            'verrouillee' => $patientConnecteId !== null && $this->declareePar !== null && $this->declareePar !== $patientConnecteId,
        ];
    }

    /** « déclarée par le patient » / « par Dr Karim Haddad » (dossier). */
    public function getTexteDeclaration(): string
    {
        if ($this->declareeParRole === Utilisateur::ROLE_PATIENT) {
            return 'déclarée par le patient';
        }
        return $this->declareeParNom === null ? '' : 'par Dr ' . $this->declareeParNom;
    }

    public function estDeclareeParLePatient(): bool
    {
        return $this->declareeParRole === Utilisateur::ROLE_PATIENT;
    }

    public function estFamille(): bool
    {
        return $this->allergeneId !== null;
    }

    /** « Allergène majeur », « Famille » ou « Aliment ». */
    public function getBadge(): string
    {
        if (!$this->estFamille()) {
            return 'Aliment';
        }
        return $this->typeAllergene === Allergene::TYPE_MAJEUR ? 'Allergène majeur' : 'Famille';
    }

    public function getLibelleNiveau(): string
    {
        return self::NIVEAUX[$this->niveau] ?? $this->niveau;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPatientId(): int
    {
        return $this->patientId;
    }

    public function getAllergeneId(): ?int
    {
        return $this->allergeneId;
    }

    public function getAlimentId(): ?int
    {
        return $this->alimentId;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getNiveau(): string
    {
        return $this->niveau;
    }

    public function getPrecision(): ?string
    {
        return $this->precision;
    }

    public function getDeclareePar(): ?int
    {
        return $this->declareePar;
    }

    public function getDateAjout(): ?string
    {
        return $this->dateAjout;
    }
}
