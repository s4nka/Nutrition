<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Format;
use App\Core\Model;

/**
 * Import de la table Ciqual (ANSES), enregistrée au format CSV.
 *
 * Étapes :
 *  1. lecture du fichier : détection de l'encodage (UTF-8 avec ou sans BOM,
 *     ou Windows-1252 converti en UTF-8) et du séparateur (; , ou tabulation) ;
 *  2. association des colonnes : chaque colonne utile est reconnue par des mots
 *     de son en-tête (sans tenir compte des accents ni des majuscules). Si une
 *     colonne est introuvable ou ambiguë, l'import s'arrête : on ne devine jamais ;
 *  3. lecture des valeurs : « - » ou vide → inconnue (NULL), « traces » → 0,
 *     « < x » → 0, virgule décimale acceptée ;
 *  4. import (ou simulation) : mise à jour par code Ciqual, dans une transaction.
 *
 * Utilisée par le script database/import_ciqual.php.
 */
class ImportCiqual extends Model
{
    /**
     * Colonnes d'identification : nom normalisé exact de l'en-tête.
     */
    public const COLONNES_IDENTITE = [
        'code' => 'alim_code',
        'nom' => 'alim_nom_fr',
        'groupe' => 'alim_grp_nom_fr',
    ];

    /**
     * Colonnes des nutriments : expression régulière appliquée à l'en-tête normalisé
     * (minuscules, sans accents). \b = limite de mot : « vitamine d\b » ne reconnaît
     * pas « vitamine d3 ». Le « ( » qui suit force le nom exact (« sucres (g/100 g) »
     * mais pas « sucres totaux… »).
     */
    public const MOTIFS_NUTRIMENTS = [
        // Choix validé par l'étudiant (phase 2) : énergie calculée avec le facteur de Jones,
        // fibres comprises, en kcal — et non la colonne « Règlement UE 1169/2011 ».
        'energie' => '/^energie, n x facteur jones, avec fibres\b.*\bkcal\b/',
        'proteines' => '/^proteines, n x facteur de jones\b/',
        'glucides' => '/^glucides\s*\(/',
        'sucres' => '/^sucres\s*\(/',
        'lipides' => '/^lipides\s*\(/',
        'ags' => '/^ag satures\s*\(/',
        'fibres' => '/^fibres alimentaires\s*\(/',
        'sel' => '/^sel chlorure de sodium\b/',
        'calcium' => '/^calcium\s*\(/',
        'fer' => '/^fer\s*\(/',
        'magnesium' => '/^magnesium\s*\(/',
        'potassium' => '/^potassium\s*\(/',
        'vit_c' => '/^vitamine c\b/',
        'vit_d' => '/^vitamine d\b/',
    ];

    /**
     * Mot-clé de chaque nutriment, pour lister les en-têtes candidats quand
     * une colonne est introuvable ou ambiguë (aide à la décision).
     */
    public const MOTS_CLES = [
        'energie' => 'energie', 'proteines' => 'proteines', 'glucides' => 'glucides', 'sucres' => 'sucre',
        'lipides' => 'lipides', 'ags' => 'ag ', 'fibres' => 'fibres', 'sel' => 'sel', 'calcium' => 'calcium',
        'fer' => 'fer', 'magnesium' => 'magnesium', 'potassium' => 'potassium', 'vit_c' => 'vitamine c',
        'vit_d' => 'vitamine d',
    ];

    /** Catégorie utilisée si le groupe d'un aliment est vide. */
    public const GROUPE_PAR_DEFAUT = 'Non classé';

    private string $encodage = '';
    private string $separateur = '';
    /** @var string[] en-têtes du fichier */
    private array $entetes = [];
    /** @var array<int, string[]> lignes de données (sans l'en-tête) */
    private array $lignes = [];
    /** @var array<string, int> clé (code, nom, groupe ou code nutriment) => numéro de colonne */
    private array $colonnes = [];
    /** @var string[] problèmes d'association des colonnes (vide si tout va bien) */
    private array $erreursColonnes = [];

    // ------------------------------------------------------------------
    // Outils de lecture (statiques, testés séparément)
    // ------------------------------------------------------------------

    /**
     * Convertit le contenu du fichier en UTF-8.
     * @return array{0: string, 1: string} [contenu en UTF-8, description de l'encodage détecté]
     */
    public static function convertirEnUtf8(string $contenu): array
    {
        if (str_starts_with($contenu, "\xEF\xBB\xBF")) {
            return [substr($contenu, 3), 'UTF-8 avec BOM'];
        }
        if (mb_check_encoding($contenu, 'UTF-8')) {
            return [$contenu, 'UTF-8'];
        }
        // Excel « CSV (séparateur : point-virgule) » enregistre en Windows-1252.
        return [mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252'), 'Windows-1252 (converti en UTF-8)'];
    }

    /** Détecte le séparateur le plus fréquent de la ligne d'en-tête : ; , ou tabulation. */
    public static function detecterSeparateur(string $ligneEntete): string
    {
        $comptes = [';' => 0, ',' => 0, "\t" => 0];
        // Les virgules à l'intérieur des guillemets (« Protéines, N x … ») ne comptent pas.
        $horsGuillemets = preg_replace('/"[^"]*"/', '', $ligneEntete);
        foreach (array_keys($comptes) as $separateur) {
            $comptes[$separateur] = substr_count($horsGuillemets, $separateur);
        }
        arsort($comptes);
        return (string) array_key_first($comptes);
    }

    /** En-tête « normalisé » : minuscules, sans accents, espaces simples. */
    public static function normaliserEntete(string $entete): string
    {
        $texte = mb_strtolower(trim($entete));
        $texte = strtr($texte, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ú' => 'u', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae', '°' => 'o', "\u{00A0}" => ' ',
        ]);
        return preg_replace('/\s+/', ' ', $texte);
    }

    /**
     * Lit une valeur Ciqual.
     *  - « - », vide → null (inconnue)
     *  - « traces » → 0
     *  - « < 0,5 » → 0 (sous la limite de détection)
     *  - « 12,5 » ou « 12.5 » → 12.5
     *  - autre chose → null, et « reconnue » vaut false (compté dans les avertissements)
     *
     * @return array{valeur: float|null, reconnue: bool}
     */
    public static function convertirValeur(string $brut): array
    {
        $texte = trim(str_replace("\u{00A0}", ' ', $brut));
        if ($texte === '' || $texte === '-') {
            return ['valeur' => null, 'reconnue' => true];
        }
        if (mb_strtolower($texte) === 'traces') {
            return ['valeur' => 0.0, 'reconnue' => true];
        }
        if (str_starts_with($texte, '<')) {
            return ['valeur' => 0.0, 'reconnue' => true];
        }
        $nombre = str_replace([',', ' '], ['.', ''], $texte);
        if (preg_match('/^\d+(\.\d+)?$/', $nombre)) {
            return ['valeur' => (float) $nombre, 'reconnue' => true];
        }
        return ['valeur' => null, 'reconnue' => false];
    }

    /**
     * Associe les en-têtes aux colonnes attendues.
     * @param string[] $entetes
     * @return array{0: array<string, int>, 1: string[]} [clé => numéro de colonne, messages d'erreur]
     */
    public static function associerColonnes(array $entetes): array
    {
        $normalises = array_map([self::class, 'normaliserEntete'], $entetes);
        $colonnes = [];
        $erreurs = [];

        foreach (self::COLONNES_IDENTITE as $cle => $nomExact) {
            $trouvees = array_keys($normalises, $nomExact, true);
            if (count($trouvees) === 1) {
                $colonnes[$cle] = $trouvees[0];
            } else {
                $erreurs[] = "Colonne « $nomExact » " . ($trouvees === [] ? 'introuvable.' : 'présente plusieurs fois.');
            }
        }

        foreach (self::MOTIFS_NUTRIMENTS as $code => $motif) {
            $trouvees = array_keys(array_filter($normalises, fn (string $e) => preg_match($motif, $e) === 1));
            if (count($trouvees) === 1) {
                $colonnes[$code] = $trouvees[0];
                continue;
            }
            // Introuvable ou ambiguë : on liste les en-têtes candidats (ceux qui contiennent le mot-clé).
            $motCle = self::MOTS_CLES[$code];
            $candidats = $trouvees !== [] ? $trouvees
                : array_keys(array_filter($normalises, fn (string $e) => str_contains($e, $motCle)));
            $erreurs[] = "Nutriment « $code » : " . ($trouvees === [] ? 'aucune colonne trouvée' : 'plusieurs colonnes possibles')
                . '. En-têtes candidats : ' . ($candidats === [] ? '(aucun)'
                    : implode(' | ', array_map(fn (int $i) => '« ' . self::surUneLigne($entetes[$i]) . ' »', $candidats)));
        }
        return [$colonnes, $erreurs];
    }

    // ------------------------------------------------------------------
    // Lecture du fichier
    // ------------------------------------------------------------------

    /**
     * Lit le fichier CSV (sans rien écrire en base).
     * @throws \RuntimeException si le fichier est illisible ou vide
     */
    public function __construct(string $chemin)
    {
        if (!is_file($chemin) || !is_readable($chemin)) {
            throw new \RuntimeException("Fichier introuvable ou illisible : $chemin");
        }
        [$contenu, $this->encodage] = self::convertirEnUtf8(file_get_contents($chemin));
        $premiereLigne = strtok($contenu, "\r\n");
        if ($premiereLigne === false || trim($premiereLigne) === '') {
            throw new \RuntimeException('Le fichier est vide.');
        }
        $this->separateur = self::detecterSeparateur($premiereLigne);

        // Lecture ligne à ligne avec fgetcsv (gère les guillemets) depuis la mémoire.
        $flux = fopen('php://memory', 'r+');
        fwrite($flux, $contenu);
        rewind($flux);
        $this->entetes = fgetcsv($flux, 0, $this->separateur, '"', '') ?: [];
        while (($ligne = fgetcsv($flux, 0, $this->separateur, '"', '')) !== false) {
            if ($ligne !== [null] && trim(implode('', $ligne)) !== '') {   // ignore les lignes vides
                $this->lignes[] = $ligne;
            }
        }
        fclose($flux);

        [$this->colonnes, $this->erreursColonnes] = self::associerColonnes($this->entetes);
    }

    public function getEncodage(): string
    {
        return $this->encodage;
    }

    /** Séparateur lisible : « ; », « , » ou « tabulation ». */
    public function getSeparateurLisible(): string
    {
        return $this->separateur === "\t" ? 'tabulation' : $this->separateur;
    }

    public function getNbLignes(): int
    {
        return count($this->lignes);
    }

    /** @return string[] messages d'erreur d'association (vide = toutes les colonnes trouvées) */
    public function getErreursColonnes(): array
    {
        return $this->erreursColonnes;
    }

    /** @return array<string, string> clé => en-tête du fichier qui lui est associé (sur une seule ligne) */
    public function getAssociation(): array
    {
        $association = [];
        foreach ($this->colonnes as $cle => $numero) {
            $association[$cle] = self::surUneLigne($this->entetes[$numero]);
        }
        return $association;
    }

    /**
     * En-tête affiché sur une seule ligne : la table Ciqual 2025 contient des retours
     * à la ligne dans ses en-têtes (à la place des « / » : « kcal⏎100 g »).
     */
    public static function surUneLigne(string $entete): string
    {
        return trim(preg_replace('/\s+/u', ' ', $entete));
    }

    /**
     * Aliments lus dans le fichier, prêts à importer.
     * @return array{aliments: array<int, array{code: int, nom: string, groupe: string, valeurs: array<string, ?float>}>,
     *               avertissements: string[], ignorees: int}
     */
    public function lireAliments(): array
    {
        if ($this->erreursColonnes !== []) {
            throw new \LogicException('Les colonnes du fichier n\'ont pas toutes été reconnues.');
        }
        $aliments = [];
        $avertissements = [];
        $ignorees = 0;
        foreach ($this->lignes as $numero => $ligne) {
            $code = trim((string) ($ligne[$this->colonnes['code']] ?? ''));
            // La table Ciqual 2025 contient des retours à la ligne et des espaces doubles
            // dans les noms : on les remet sur une seule ligne.
            $nom = self::surUneLigne((string) ($ligne[$this->colonnes['nom']] ?? ''));
            if (!ctype_digit($code) || $nom === '') {
                $ignorees++;   // ligne sans code numérique ou sans nom
                continue;
            }
            // Groupe sur une ligne, première lettre en majuscule (« viandes, oeufs, poissons » → « Viandes, oeufs, poissons »).
            $groupe = Format::majuscule(self::surUneLigne((string) ($ligne[$this->colonnes['groupe']] ?? '')));
            $valeurs = [];
            foreach (array_keys(self::MOTIFS_NUTRIMENTS) as $codeNutriment) {
                $brut = (string) ($ligne[$this->colonnes[$codeNutriment]] ?? '');
                $resultat = self::convertirValeur($brut);
                if (!$resultat['reconnue']) {
                    // Ligne n° +2 : l'en-tête est la ligne 1 et le comptage commence à 0.
                    $avertissements[] = 'Ligne ' . ($numero + 2) . " (code $code, $codeNutriment) : valeur « $brut » non reconnue → inconnue";
                }
                $valeurs[$codeNutriment] = $resultat['valeur'];
            }
            $aliments[] = [
                'code' => (int) $code,
                'nom' => $nom,
                'groupe' => ($groupe === '' || $groupe === '-') ? self::GROUPE_PAR_DEFAUT : $groupe,
                'valeurs' => $valeurs,
            ];
        }
        return ['aliments' => $aliments, 'avertissements' => $avertissements, 'ignorees' => $ignorees];
    }

    // ------------------------------------------------------------------
    // Import en base
    // ------------------------------------------------------------------

    /**
     * Importe les aliments dans une transaction : un aliment déjà présent (même
     * code Ciqual) est mis à jour, sinon il est créé (source « ciqual », unité « g »).
     * Les nutriments ajoutés par le chef et absents de Ciqual ne sont pas touchés.
     *
     * @param array $aliments résultat de lireAliments()['aliments']
     * @param callable|null $progression appelée avec (nombre traité, total)
     * @return array{inseres: int, mis_a_jour: int, categories_creees: int}
     */
    public function importer(array $aliments, ?callable $progression = null): array
    {
        return self::enTransaction(function () use ($aliments, $progression): array {
            $db = self::db();
            $categoriesAvant = (int) self::lireValeur('SELECT COUNT(*) FROM categorie_aliment');

            // Identifiants des nutriments par code (seuls ceux présents en base sont importés).
            $nutriments = [];
            foreach (Nutriment::trouverTous() as $n) {
                if (isset(self::MOTIFS_NUTRIMENTS[$n->getCode()])) {
                    $nutriments[$n->getCode()] = $n->getId();
                }
            }

            // Requêtes préparées une seule fois puis réutilisées (plus rapide pour 3 500 aliments).
            $chercher = $db->prepare('SELECT id FROM aliment WHERE code_ciqual = ?');
            $inserer = $db->prepare("INSERT INTO aliment (nom, categorie_id, unite, source, code_ciqual) VALUES (?, ?, 'g', 'ciqual', ?)");
            $modifier = $db->prepare('UPDATE aliment SET nom = ?, categorie_id = ? WHERE id = ?');
            // REPLACE : remplace la valeur si la ligne (aliment, nutriment) existe déjà, sinon l'insère.
            $valeur = $db->prepare('REPLACE INTO aliment_nutriment (aliment_id, nutriment_id, valeur_pour_100) VALUES (?, ?, ?)');

            $categories = [];
            $inseres = 0;
            $misAJour = 0;
            foreach ($aliments as $i => $aliment) {
                $categories[$aliment['groupe']] ??= CategorieAliment::idParNomOuCreer($aliment['groupe']);
                $categorieId = $categories[$aliment['groupe']];

                $chercher->execute([$aliment['code']]);
                $id = $chercher->fetchColumn();
                if ($id === false) {
                    $inserer->execute([$aliment['nom'], $categorieId, $aliment['code']]);
                    $id = (int) $db->lastInsertId();
                    $inseres++;
                } else {
                    $id = (int) $id;
                    $modifier->execute([$aliment['nom'], $categorieId, $id]);
                    $misAJour++;
                }
                foreach ($nutriments as $code => $nutrimentId) {
                    $v = $aliment['valeurs'][$code];
                    $valeur->bindValue(1, $id, \PDO::PARAM_INT);
                    $valeur->bindValue(2, $nutrimentId, \PDO::PARAM_INT);
                    $valeur->bindValue(3, $v === null ? null : (string) $v, $v === null ? \PDO::PARAM_NULL : \PDO::PARAM_STR);
                    $valeur->execute();
                }
                if ($progression !== null && (($i + 1) % 500 === 0 || $i + 1 === count($aliments))) {
                    $progression($i + 1, count($aliments));
                }
            }

            return [
                'inseres' => $inseres,
                'mis_a_jour' => $misAJour,
                'categories_creees' => (int) self::lireValeur('SELECT COUNT(*) FROM categorie_aliment') - $categoriesAvant,
            ];
        });
    }
}
