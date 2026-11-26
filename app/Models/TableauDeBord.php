<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use DateTimeImmutable;

/**
 * Indicateurs du tableau de bord (cahier des charges §3.8).
 *
 * Un objet TableauDeBord porte un PÉRIMÈTRE : les patients d'un nutritionniste
 * (RG15 : son nutritionniste ACTUEL, patient.nutritionniste_id), ou toute la
 * clinique (périmètre null, pour le chef). On l'obtient toujours par
 * $nutritionniste->getTableauDeBord() : la méthode est redéfinie dans
 * NutritionnisteChef, et c'est donc le polymorphisme qui choisit le périmètre.
 *
 * Seuls les comptes patients ACTIFS sont comptés (un dossier désactivé ne fait plus
 * partie de l'activité courante). Chaque liste est obtenue par UNE requête : aucune
 * requête par patient ou par programme (pas de « N+1 »).
 */
final class TableauDeBord extends Model
{
    /** « Programmes se terminant dans les 7 jours ». */
    public const JOURS_FIN_PROCHE = 7;

    /** « Commentaires des 7 derniers jours » : aujourd'hui et les 6 jours précédents. */
    public const JOURS_COMMENTAIRES = 7;

    /** Nombre de commentaires affichés dans « Derniers commentaires des patients ». */
    public const NB_DERNIERS_COMMENTAIRES = 6;

    /** @var array<int, array>|null adhésion de chaque programme actif, calculée une seule fois */
    private ?array $adhesions = null;

    /**
     * @param int|null $nutritionnisteId périmètre : patients de ce nutritionniste, ou null = toute la clinique
     */
    public function __construct(private ?int $nutritionnisteId)
    {
    }

    /** Vrai pour le tableau de bord de toute la clinique (chef). */
    public function estGlobal(): bool
    {
        return $this->nutritionnisteId === null;
    }

    // ------------------------------------------------------------------
    // Indicateurs (cartes du haut)
    // ------------------------------------------------------------------

    /** Nombre de patients actifs du périmètre. */
    public function compterPatientsActifs(): int
    {
        [$filtre, $parametres] = $this->filtrePerimetre();
        return (int) self::lireValeur(
            "SELECT COUNT(*) FROM patient pa
             JOIN utilisateur pu ON pu.id = pa.utilisateur_id
             WHERE pu.actif = 1 $filtre",
            $parametres
        );
    }

    /** Nombre de programmes actifs du périmètre. */
    public function compterProgrammesActifs(): int
    {
        return count($this->getAdhesionsProgrammesActifs());
    }

    /**
     * Adhérence moyenne des programmes actifs (entre 0 et 1), ou null s'il n'y en a pas.
     *
     * C'est la moyenne des taux RG13 des programmes : chaque programme compte autant,
     * quel que soit son nombre de repas. Un programme qui n'a encore aucun repas prévu
     * jusqu'à aujourd'hui (il commence demain, par exemple) est laissé de côté : son taux
     * vaut 0 % par définition (RG13) et ferait baisser la moyenne sans raison.
     */
    public function calculerAdhesionMoyenne(): ?float
    {
        return self::moyenneDesTaux($this->getAdhesionsProgrammesActifs());
    }

    /** Nombre de commentaires laissés par les patients du périmètre pendant les 7 derniers jours. */
    public function compterCommentairesRecents(): int
    {
        [$filtre, $parametres] = $this->filtrePerimetre();
        $depuis = (new DateTimeImmutable('today'))->modify('-' . (self::JOURS_COMMENTAIRES - 1) . ' days');
        $parametres['depuis'] = $depuis->format('Y-m-d 00:00:00');
        return (int) self::lireValeur(
            "SELECT COUNT(*) FROM suivi_repas s
             JOIN repas_programme rp ON rp.id = s.repas_programme_id
             JOIN programme pr ON pr.id = rp.programme_id
             JOIN patient pa ON pa.utilisateur_id = pr.patient_id
             JOIN utilisateur pu ON pu.id = pa.utilisateur_id
             WHERE s.commentaire IS NOT NULL AND s.date_saisie >= :depuis AND pu.actif = 1 $filtre",
            $parametres
        );
    }

    // ------------------------------------------------------------------
    // Listes
    // ------------------------------------------------------------------

    /**
     * Programmes actifs dont la date de fin tombe dans les 7 prochains jours (aujourd'hui compris),
     * avec leur taux d'adhésion, du plus proche au plus lointain.
     *
     * @return array<int, array{id: int, titre: string, patient_id: int, patient_nom: string,
     *               nutritionniste_nom: string, date_fin: string, jours_restants: int, taux: float|null}>
     */
    public function getProgrammesSeTerminant(): array
    {
        [$filtre, $parametres] = $this->filtrePerimetre();
        $aujourdhui = new DateTimeImmutable('today');
        $parametres['debut'] = $aujourdhui->format('Y-m-d');
        $parametres['fin'] = $aujourdhui->modify('+' . self::JOURS_FIN_PROCHE . ' days')->format('Y-m-d');
        $lignes = self::lireTout(
            "SELECT pr.id, pr.titre, pr.patient_id, pr.date_fin,
                    CONCAT(pu.prenom, ' ', pu.nom) AS patient_nom, CONCAT(nu.prenom, ' ', nu.nom) AS nutritionniste_nom
             FROM programme pr
             JOIN patient pa ON pa.utilisateur_id = pr.patient_id
             JOIN utilisateur pu ON pu.id = pa.utilisateur_id
             JOIN utilisateur nu ON nu.id = pa.nutritionniste_id
             WHERE pr.statut = 'actif' AND pu.actif = 1 AND pr.date_fin BETWEEN :debut AND :fin $filtre
             ORDER BY pr.date_fin, pu.nom, pu.prenom",
            $parametres
        );
        $adhesions = $this->getAdhesionsProgrammesActifs();
        $resultat = [];
        foreach ($lignes as $l) {
            $id = (int) $l['id'];
            $resultat[] = [
                'id' => $id,
                'titre' => $l['titre'],
                'patient_id' => (int) $l['patient_id'],
                'patient_nom' => $l['patient_nom'],
                'nutritionniste_nom' => $l['nutritionniste_nom'],
                'date_fin' => $l['date_fin'],
                'jours_restants' => (int) $aujourdhui->diff(new DateTimeImmutable($l['date_fin']))->days,
                'taux' => isset($adhesions[$id]) && $adhesions[$id]['prevus'] > 0 ? $adhesions[$id]['taux'] : null,
            ];
        }
        return $resultat;
    }

    /**
     * Derniers commentaires laissés par les patients du périmètre (du plus récent au plus ancien).
     *
     * @return array<int, array{programme_id: int, patient_id: int, patient_nom: string, date_repas: string,
     *               type_repas: string, recette_nom: string, statut: string, commentaire: string, date_saisie: string}>
     */
    public function getDerniersCommentaires(int $limite = self::NB_DERNIERS_COMMENTAIRES): array
    {
        [$filtre, $parametres] = $this->filtrePerimetre();
        $parametres['limite'] = $limite;
        $lignes = self::lireTout(
            "SELECT pr.id AS programme_id, pr.patient_id, CONCAT(pu.prenom, ' ', pu.nom) AS patient_nom,
                    rp.date_repas, rp.type_repas, r.nom AS recette_nom, s.statut, s.commentaire, s.date_saisie
             FROM suivi_repas s
             JOIN repas_programme rp ON rp.id = s.repas_programme_id
             JOIN recette r ON r.id = rp.recette_id
             JOIN programme pr ON pr.id = rp.programme_id
             JOIN patient pa ON pa.utilisateur_id = pr.patient_id
             JOIN utilisateur pu ON pu.id = pa.utilisateur_id
             WHERE s.commentaire IS NOT NULL AND pu.actif = 1 $filtre
             ORDER BY s.date_saisie DESC, s.id DESC
             LIMIT :limite",
            $parametres
        );
        return array_map(function (array $l): array {
            $l['programme_id'] = (int) $l['programme_id'];
            $l['patient_id'] = (int) $l['patient_id'];
            return $l;
        }, $lignes);
    }

    /**
     * Patients actifs du périmètre qui n'ont aucun programme actif, avec le nombre de leurs
     * brouillons (pour proposer « Créer un programme » ou « Reprendre le brouillon »).
     * Les deux sous-requêtes sont corrélées : elles font partie de la même requête.
     *
     * @return array<int, array{id: int, nom: string, nutritionniste_nom: string, nb_brouillons: int, brouillon_id: int|null}>
     */
    public function getPatientsSansProgrammeActif(): array
    {
        [$filtre, $parametres] = $this->filtrePerimetre();
        $lignes = self::lireTout(
            "SELECT pu.id, CONCAT(pu.prenom, ' ', pu.nom) AS nom, CONCAT(nu.prenom, ' ', nu.nom) AS nutritionniste_nom,
                    (SELECT COUNT(*) FROM programme b WHERE b.patient_id = pu.id AND b.statut = 'brouillon') AS nb_brouillons,
                    (SELECT MAX(b.id) FROM programme b WHERE b.patient_id = pu.id AND b.statut = 'brouillon') AS brouillon_id
             FROM patient pa
             JOIN utilisateur pu ON pu.id = pa.utilisateur_id
             JOIN utilisateur nu ON nu.id = pa.nutritionniste_id
             WHERE pu.actif = 1 $filtre
               AND NOT EXISTS (SELECT 1 FROM programme a WHERE a.patient_id = pu.id AND a.statut = 'actif')
             ORDER BY pu.nom, pu.prenom",
            $parametres
        );
        return array_map(fn (array $l) => [
            'id' => (int) $l['id'],
            'nom' => $l['nom'],
            'nutritionniste_nom' => $l['nutritionniste_nom'],
            'nb_brouillons' => (int) $l['nb_brouillons'],
            'brouillon_id' => $l['brouillon_id'] === null ? null : (int) $l['brouillon_id'],
        ], $lignes);
    }

    /**
     * Tableau du chef : pour chaque nutritionniste, ses patients actifs, ses programmes actifs
     * et l'adhérence moyenne de ces programmes. Deux requêtes en tout (les nutritionnistes avec
     * leur nombre de patients, puis l'adhésion de tous les programmes actifs, déjà chargée).
     * Un compte désactivé n'apparaît que s'il suit encore des patients actifs.
     *
     * @return array<int, array{id: int, nom: string, chef: bool, actif: bool, patients: int, programmes: int, adhesion: float|null}>
     */
    public function getStatistiquesParNutritionniste(): array
    {
        $lignes = self::lireTout(
            "SELECT u.id, CONCAT(u.prenom, ' ', u.nom) AS nom, u.role, u.actif, COUNT(pu.id) AS patients
             FROM nutritionniste n
             JOIN utilisateur u ON u.id = n.utilisateur_id
             LEFT JOIN patient pa ON pa.nutritionniste_id = n.utilisateur_id
             LEFT JOIN utilisateur pu ON pu.id = pa.utilisateur_id AND pu.actif = 1
             GROUP BY u.id, u.prenom, u.nom, u.role, u.actif
             HAVING u.actif = 1 OR COUNT(pu.id) > 0
             ORDER BY u.role = 'chef' DESC, u.nom, u.prenom"
        );

        // Programmes actifs regroupés par nutritionniste actuel du patient (RG15).
        $parNutritionniste = [];
        foreach ($this->getAdhesionsProgrammesActifs() as $adhesion) {
            $parNutritionniste[$adhesion['nutritionniste_id']][] = $adhesion;
        }

        $resultat = [];
        foreach ($lignes as $l) {
            $programmes = $parNutritionniste[(int) $l['id']] ?? [];
            $resultat[] = [
                'id' => (int) $l['id'],
                'nom' => $l['nom'],
                'chef' => $l['role'] === Utilisateur::ROLE_CHEF,
                'actif' => (bool) $l['actif'],
                'patients' => (int) $l['patients'],
                'programmes' => count($programmes),
                'adhesion' => self::moyenneDesTaux($programmes),
            ];
        }
        return $resultat;
    }

    // ------------------------------------------------------------------
    // Calculs internes
    // ------------------------------------------------------------------

    /**
     * Adhésion de CHAQUE programme actif du périmètre, en une seule requête agrégée
     * (même principe que Programme::getStatistiquesSuivi(), mais groupée par programme) :
     * repas prévus jusqu'à aujourd'hui inclus, réalisés, partiels, puis taux RG13
     * calculé par Programme::tauxAdhesion() (la formule n'est écrite qu'à un endroit).
     * Le résultat est gardé en mémoire : plusieurs indicateurs l'utilisent.
     *
     * @return array<int, array{nutritionniste_id: int, prevus: int, realises: int, partiels: int, taux: float}>
     *         identifiant du programme => comptes
     */
    private function getAdhesionsProgrammesActifs(): array
    {
        if ($this->adhesions !== null) {
            return $this->adhesions;
        }
        [$filtre, $parametres] = $this->filtrePerimetre();
        $parametres['aujourdhui'] = (new DateTimeImmutable('today'))->format('Y-m-d');
        // LEFT JOIN repas_programme : un programme sans repas reste présent (0 prévu).
        // La condition sur la date est dans le ON (et non dans le WHERE) pour la même raison.
        $lignes = self::lireTout(
            "SELECT pr.id, pa.nutritionniste_id,
                    COUNT(rp.id) AS prevus,
                    COALESCE(SUM(s.statut = 'realise'), 0) AS realises,
                    COALESCE(SUM(s.statut = 'partiel'), 0) AS partiels
             FROM programme pr
             JOIN patient pa ON pa.utilisateur_id = pr.patient_id
             JOIN utilisateur pu ON pu.id = pa.utilisateur_id
             LEFT JOIN repas_programme rp ON rp.programme_id = pr.id AND rp.date_repas <= :aujourdhui
                  AND rp.date_repas >= DATE(pr.date_acceptation)   -- RG24 : rien avant l'acceptation
             LEFT JOIN suivi_repas s ON s.repas_programme_id = rp.id
             WHERE pr.statut = 'actif' AND pu.actif = 1 $filtre
             GROUP BY pr.id, pa.nutritionniste_id",
            $parametres
        );
        $this->adhesions = [];
        foreach ($lignes as $l) {
            $prevus = (int) $l['prevus'];
            $realises = (int) $l['realises'];
            $partiels = (int) $l['partiels'];
            $this->adhesions[(int) $l['id']] = [
                'nutritionniste_id' => (int) $l['nutritionniste_id'],
                'prevus' => $prevus,
                'realises' => $realises,
                'partiels' => $partiels,
                'taux' => Programme::tauxAdhesion($prevus, $realises, $partiels),
            ];
        }
        return $this->adhesions;
    }

    // ------------------------------------------------------------------
    // Phase 8C : programmes en cours d'examen
    // ------------------------------------------------------------------

    /** Nombre de programmes proposés qui attendent la réponse du patient. */
    public function compterProgrammesEnAttenteReponse(): int
    {
        return Programme::compterParStatutPourReferent($this->nutritionnisteId, Programme::STATUT_PROPOSE);
    }

    /** Nombre de programmes pour lesquels le patient a demandé des modifications. */
    public function compterProgrammesARevoir(): int
    {
        return Programme::compterParStatutPourReferent($this->nutritionnisteId, Programme::STATUT_A_REVOIR);
    }

    /** Programmes en attente de réponse, ceux qui attendent depuis le plus longtemps d'abord. @return Programme[] */
    public function getProgrammesEnAttenteReponse(int $limite = 5): array
    {
        return Programme::parStatutPourReferent($this->nutritionnisteId, Programme::STATUT_PROPOSE, $limite);
    }

    /** Programmes à revoir (le patient a demandé des modifications). @return Programme[] */
    public function getProgrammesARevoir(int $limite = 5): array
    {
        return Programme::parStatutPourReferent($this->nutritionnisteId, Programme::STATUT_A_REVOIR, $limite);
    }

    /**
     * Moyenne des taux des programmes qui ont au moins un repas prévu jusqu'à aujourd'hui ;
     * null s'il n'y en a aucun (affiché « — » : rien à mesurer encore).
     *
     * @param array<int, array{prevus: int, taux: float}> $adhesions
     */
    public static function moyenneDesTaux(array $adhesions): ?float
    {
        $taux = [];
        foreach ($adhesions as $adhesion) {
            if ($adhesion['prevus'] > 0) {
                $taux[] = $adhesion['taux'];
            }
        }
        return $taux === [] ? null : array_sum($taux) / count($taux);
    }

    /**
     * Condition SQL du périmètre, à ajouter après un WHERE qui a l'alias « pa » (table patient).
     * Pour toute la clinique : les patients qui ONT un nutritionniste. Les personnes inscrites
     * en ligne qui attendent une affectation (RG22) ne sont pas encore « suivies » : elles
     * apparaissent dans l'indicateur des demandes en attente, pas dans les patients.
     *
     * @return array{0: string, 1: array}
     */
    private function filtrePerimetre(): array
    {
        if ($this->nutritionnisteId === null) {
            return ['AND pa.nutritionniste_id IS NOT NULL', []];
        }
        return ['AND pa.nutritionniste_id = :perimetre', ['perimetre' => $this->nutritionnisteId]];
    }
}
