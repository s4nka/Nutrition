<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Famille d'allergènes (phase 8D) : « Arachides », « Lait », « Gluten »…
 *
 * Une famille a un nom, des synonymes (utilisés seulement par la recherche de suggestions :
 * « cacahuète » trouve « Arachides ») et la liste ENREGISTRÉE de ses aliments
 * (table allergene_aliment). RG26 : exclure une famille pour un patient exclut tous ses aliments.
 * Aucun mot-clé n'est utilisé pendant le fonctionnement de l'application : les mots-clés
 * servent seulement à PROPOSER des aliments au chef (proposerAlimentsParMotCle()),
 * qui choisit ensuite ceux qu'il ajoute.
 */
class Allergene extends Model
{
    /** Allergène majeur du règlement (UE) n° 1169/2011, ou famille courante ajoutée par la clinique. */
    public const TYPE_MAJEUR = 'majeur';
    public const TYPE_COURANT = 'courant';

    public const TYPES = [
        self::TYPE_MAJEUR => 'Allergène majeur',
        self::TYPE_COURANT => 'Famille courante',
    ];

    /** Nombre maximal d'aliments proposés par un mot-clé (aperçu du chef). */
    public const LIMITE_PROPOSITIONS = 200;

    private ?int $id = null;
    private string $nom = '';
    private ?string $synonymes = null;
    private string $type = self::TYPE_COURANT;
    private ?string $dateCreation = null;
    private int $nbAliments = 0;
    private int $nbPatients = 0;

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Toutes les familles (majeures d'abord, puis par nom), avec leur nombre d'aliments
     * et le nombre de patients qui les ont déclarées.
     * @return Allergene[]
     */
    public static function lister(): array
    {
        $lignes = self::lireTout(
            "SELECT al.id, al.nom, al.synonymes, al.type, al.date_creation,
                (SELECT COUNT(*) FROM allergene_aliment aa WHERE aa.allergene_id = al.id) AS nb_aliments,
                (SELECT COUNT(*) FROM patient_exclusion e WHERE e.allergene_id = al.id) AS nb_patients
             FROM allergene al
             ORDER BY al.type = 'majeur' DESC, al.nom"
        );
        return array_map(fn (array $l) => self::depuisLigne($l), $lignes);
    }

    public static function trouverParId(int $id): ?Allergene
    {
        $ligne = self::lireUne(
            'SELECT al.id, al.nom, al.synonymes, al.type, al.date_creation,
                (SELECT COUNT(*) FROM allergene_aliment aa WHERE aa.allergene_id = al.id) AS nb_aliments,
                (SELECT COUNT(*) FROM patient_exclusion e WHERE e.allergene_id = al.id) AS nb_patients
             FROM allergene al WHERE al.id = ?',
            [$id]
        );
        return $ligne === null ? null : self::depuisLigne($ligne);
    }

    /** Famille par son nom exact (insensible à la casse et aux accents, comme la colonne). */
    public static function trouverParNom(string $nom): ?Allergene
    {
        $id = self::lireValeur('SELECT id FROM allergene WHERE nom = ?', [trim($nom)]);
        return $id === null ? null : self::trouverParId((int) $id);
    }

    private static function depuisLigne(array $l): Allergene
    {
        $a = new Allergene();
        $a->id = (int) $l['id'];
        $a->nom = $l['nom'];
        $a->synonymes = $l['synonymes'];
        $a->type = $l['type'];
        $a->dateCreation = $l['date_creation'];
        $a->nbAliments = (int) ($l['nb_aliments'] ?? 0);
        $a->nbPatients = (int) ($l['nb_patients'] ?? 0);
        return $a;
    }

    /**
     * Aliments de la famille, par ordre alphabétique (tous, ou une page filtrée par nom).
     * @return array<int, array{id: int, nom: string, categorie: string, source: string}>
     */
    public function getAliments(string $texte = '', ?int $page = null, int $parPage = ELEMENTS_PAR_PAGE): array
    {
        $parametres = ['famille' => $this->id];
        $filtre = '';
        if (trim($texte) !== '') {
            $filtre = ' AND a.nom LIKE :texte';
            $parametres['texte'] = self::motifRecherche($texte);
        }
        $pagination = '';
        if ($page !== null) {
            $pagination = ' LIMIT :limite OFFSET :decalage';
            $parametres['limite'] = $parPage;
            $parametres['decalage'] = (max(1, $page) - 1) * $parPage;
        }
        $lignes = self::lireTout(
            "SELECT a.id, a.nom, a.source, c.nom AS categorie
             FROM allergene_aliment aa
             JOIN aliment a ON a.id = aa.aliment_id
             JOIN categorie_aliment c ON c.id = a.categorie_id
             WHERE aa.allergene_id = :famille$filtre
             ORDER BY a.nom$pagination",
            $parametres
        );
        return array_map(fn (array $l) => [
            'id' => (int) $l['id'], 'nom' => $l['nom'], 'categorie' => $l['categorie'], 'source' => $l['source'],
        ], $lignes);
    }

    /** Nombre d'aliments de la famille dont le nom contient le texte (pagination). */
    public function compterAliments(string $texte = ''): int
    {
        if (trim($texte) === '') {
            return (int) self::lireValeur('SELECT COUNT(*) FROM allergene_aliment WHERE allergene_id = ?', [$this->id]);
        }
        return (int) self::lireValeur(
            'SELECT COUNT(*) FROM allergene_aliment aa JOIN aliment a ON a.id = aa.aliment_id
             WHERE aa.allergene_id = ? AND a.nom LIKE ?',
            [$this->id, self::motifRecherche($texte)]
        );
    }

    // ------------------------------------------------------------------
    // Saisie et enregistrement (chef)
    // ------------------------------------------------------------------

    /**
     * Vérifie la famille avant l'enregistrement.
     * @return array<string, string> champ => message d'erreur (vide si tout est correct)
     */
    public function valider(): array
    {
        $erreurs = [];
        if ($this->nom === '') {
            $erreurs['nom'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($this->nom) > 100) {
            $erreurs['nom'] = 'Le nom ne doit pas dépasser 100 caractères.';
        } else {
            $existante = self::trouverParNom($this->nom);
            if ($existante !== null && $existante->getId() !== $this->id) {
                $erreurs['nom'] = 'Une famille porte déjà ce nom (« ' . $existante->getNom() . ' »).';
            }
        }
        if ($this->synonymes !== null && mb_strlen($this->synonymes) > 500) {
            $erreurs['synonymes'] = 'Les synonymes ne doivent pas dépasser 500 caractères.';
        }
        if (!array_key_exists($this->type, self::TYPES)) {
            $erreurs['type'] = 'Choisissez le type de la famille.';
        }
        return $erreurs;
    }

    /** Crée ou modifie la famille (nom, synonymes, type). */
    public function enregistrer(): void
    {
        if ($this->id === null) {
            self::executer(
                'INSERT INTO allergene (nom, synonymes, type) VALUES (?, ?, ?)',
                [$this->nom, $this->synonymes, $this->type]
            );
            $this->id = (int) self::db()->lastInsertId();
        } else {
            self::executer(
                'UPDATE allergene SET nom = ?, synonymes = ?, type = ? WHERE id = ?',
                [$this->nom, $this->synonymes, $this->type, $this->id]
            );
        }
    }

    /** Ajoute un aliment à la famille. @return bool faux s'il y était déjà */
    public function ajouterAliment(int $alimentId): bool
    {
        if (Aliment::trouverParId($alimentId) === null) {
            throw new \DomainException('Cet aliment n\'existe pas.');
        }
        $requete = self::executer(
            'INSERT IGNORE INTO allergene_aliment (allergene_id, aliment_id) VALUES (?, ?)',
            [$this->id, $alimentId]
        );
        return $requete->rowCount() === 1;
    }

    /**
     * Ajoute plusieurs aliments (choisis dans l'aperçu « Proposer des aliments par mot-clé »)
     * en UNE transaction. Les identifiants inconnus et les aliments déjà présents sont ignorés.
     * @param int[] $alimentIds
     * @return int nombre d'aliments réellement ajoutés
     */
    public function ajouterAliments(array $alimentIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $alimentIds), fn (int $id) => $id > 0)));
        return (int) self::enTransaction(function () use ($ids): int {
            $ajoutes = 0;
            foreach ($ids as $id) {
                // INSERT … SELECT : un identifiant d'aliment inconnu n'insère simplement rien.
                $ajoutes += self::executer(
                    'INSERT IGNORE INTO allergene_aliment (allergene_id, aliment_id) SELECT ?, a.id FROM aliment a WHERE a.id = ?',
                    [$this->id, $id]
                )->rowCount();
            }
            return $ajoutes;
        });
    }

    /** Retire un aliment de la famille. */
    public function retirerAliment(int $alimentId): void
    {
        self::executer('DELETE FROM allergene_aliment WHERE allergene_id = ? AND aliment_id = ?', [$this->id, $alimentId]);
    }

    /**
     * Aperçu pour le chef : aliments dont le nom contient l'un des mots-clés (séparés par des
     * virgules) et qui ne sont PAS encore dans la famille. Rien n'est enregistré ici :
     * le chef coche ceux qu'il veut ajouter (ajouterAliments()).
     * La comparaison ignore les accents et la casse (collation utf8mb4_unicode_ci).
     *
     * @return array<int, array{id: int, nom: string, categorie: string}>
     */
    public function proposerAlimentsParMotCle(string $motsCles): array
    {
        $mots = self::decouperListe($motsCles);
        $mots = array_values(array_filter($mots, fn (string $m) => mb_strlen($m) >= 2));
        if ($mots === []) {
            return [];
        }
        $conditions = [];
        $parametres = ['famille' => $this->id];
        foreach ($mots as $i => $mot) {
            $conditions[] = "a.nom LIKE :mot$i";
            $parametres["mot$i"] = self::motifRecherche($mot);
        }
        $parametres['limite'] = self::LIMITE_PROPOSITIONS;
        $lignes = self::lireTout(
            'SELECT a.id, a.nom, c.nom AS categorie
             FROM aliment a
             JOIN categorie_aliment c ON c.id = a.categorie_id
             WHERE (' . implode(' OR ', $conditions) . ')
               AND a.id NOT IN (SELECT aa.aliment_id FROM allergene_aliment aa WHERE aa.allergene_id = :famille)
             ORDER BY a.nom
             LIMIT :limite',
            $parametres
        );
        return array_map(fn (array $l) => ['id' => (int) $l['id'], 'nom' => $l['nom'], 'categorie' => $l['categorie']], $lignes);
    }

    /** Un patient a-t-il déclaré cette famille ? */
    public function estUtilise(): bool
    {
        return (int) self::lireValeur('SELECT COUNT(*) FROM patient_exclusion WHERE allergene_id = ?', [$this->id]) > 0;
    }

    /**
     * Supprime la famille (ses liens avec les aliments sont supprimés en cascade).
     * @throws \DomainException si un patient l'a déclarée : son exclusion disparaîtrait
     */
    public function supprimer(): void
    {
        if ($this->estUtilise()) {
            throw new \DomainException('Impossible de supprimer « ' . $this->nom . ' » : des patients l\'ont déclarée '
                . 'dans leurs allergies ou exclusions.');
        }
        self::executer('DELETE FROM allergene WHERE id = ?', [$this->id]);
    }

    /**
     * Découpe une liste saisie « cacahuète, cacahouète » en mots nettoyés, sans doublon.
     * @return string[]
     */
    public static function decouperListe(string $texte): array
    {
        $mots = [];
        foreach (explode(',', $texte) as $mot) {
            $mot = trim(preg_replace('/\s+/u', ' ', $mot) ?? '');
            if ($mot !== '' && !in_array(mb_strtolower($mot), array_map('mb_strtolower', $mots), true)) {
                $mots[] = $mot;
            }
        }
        return $mots;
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
        $this->nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? '');
    }

    public function getSynonymes(): ?string
    {
        return $this->synonymes;
    }

    /** Synonymes saisis « a, b ,, a » → « a, b » (null si vide). */
    public function setSynonymes(?string $synonymes): void
    {
        $liste = self::decouperListe((string) $synonymes);
        $this->synonymes = $liste === [] ? null : implode(', ', $liste);
    }

    /** @return string[] */
    public function getListeSynonymes(): array
    {
        return self::decouperListe((string) $this->synonymes);
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function estMajeur(): bool
    {
        return $this->type === self::TYPE_MAJEUR;
    }

    /** « Allergène majeur » ou « Famille » (badge des suggestions et des listes). */
    public function getBadge(): string
    {
        return $this->estMajeur() ? 'Allergène majeur' : 'Famille';
    }

    public function getDateCreation(): ?string
    {
        return $this->dateCreation;
    }

    public function getNbAliments(): int
    {
        return $this->nbAliments;
    }

    public function getNbPatients(): int
    {
        return $this->nbPatients;
    }
}
