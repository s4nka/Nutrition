<?php

/**
 * Tests de la « série » du patient (phase 8E) : Patient::compterSerie() (calcul pur) et
 * Patient::calculerSerie() (lecture en base), et du bilan de la semaine (Programme::getBilanSemaine()).
 *
 * Règles vérifiées : jours consécutifs où TOUS les repas prévus sont réalisés ou partiels ;
 * jours sans repas ignorés ; aujourd'hui compte seulement s'il est complet (sans casser la série sinon) ;
 * repas d'avant l'acceptation ignorés (RG24) ; brouillons ignorés ; la série continue d'un programme
 * terminé au programme actif.
 *
 * Tout se passe dans une transaction annulée à la fin : la base n'est pas modifiée. Prérequis : installer.php --demo
 * et les recettes de démonstration.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_serie.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Patient;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\Utilisateur;

/** Date relative à aujourd'hui (AAAA-MM-JJ). */
function jour(int $decalage): string
{
    return (new DateTimeImmutable('today'))->modify(($decalage >= 0 ? '+' : '') . $decalage . ' days')->format('Y-m-d');
}

section('Calcul pur : compterSerie()');
$t = '2026-11-26';
$j = fn (int $prevus, int $faits): array => ['prevus' => $prevus, 'faits' => $faits];
verifierEgal('aucun jour → 0', 0, Patient::compterSerie([], $t));
verifierEgal('3 jours complets avant aujourd\'hui, aujourd\'hui vide → 3', 3,
    Patient::compterSerie(['2026-11-23' => $j(3, 3), '2026-11-24' => $j(2, 2), '2026-11-25' => $j(4, 4)], $t));
verifierEgal('aujourd\'hui complet → compte (4)', 4,
    Patient::compterSerie(['2026-11-23' => $j(3, 3), '2026-11-24' => $j(2, 2), '2026-11-25' => $j(4, 4), $t => $j(2, 2)], $t));
verifierEgal('aujourd\'hui incomplet → ne compte pas mais ne casse pas (3)', 3,
    Patient::compterSerie(['2026-11-23' => $j(3, 3), '2026-11-24' => $j(2, 2), '2026-11-25' => $j(4, 4), $t => $j(2, 1)], $t));
verifierEgal('hier incomplet → série cassée (0)', 0,
    Patient::compterSerie(['2026-11-24' => $j(2, 2), '2026-11-25' => $j(4, 3)], $t));
verifierEgal('trou au milieu (jour incomplet) → seuls les jours après le trou (1)', 1,
    Patient::compterSerie(['2026-11-22' => $j(1, 1), '2026-11-23' => $j(2, 0), '2026-11-24' => $j(0, 0), '2026-11-25' => $j(1, 1)], $t));
verifierEgal('jours SANS repas ignorés (dates absentes) → la série continue (3)', 3,
    Patient::compterSerie(['2026-11-18' => $j(1, 1), '2026-11-21' => $j(2, 2), '2026-11-25' => $j(1, 1)], $t));
verifierEgal('jour avec 0 repas prévu ignoré (2)', 2,
    Patient::compterSerie(['2026-11-24' => $j(1, 1), '2026-11-25' => $j(0, 0), $t => $j(1, 1)], $t));
verifierEgal('jours futurs ignorés (1)', 1,
    Patient::compterSerie(['2026-11-25' => $j(1, 1), '2026-11-27' => $j(3, 0)], $t));
verifierEgal('ordre des clés indifférent', 2,
    Patient::compterSerie(['2026-11-25' => $j(1, 1), '2026-11-20' => $j(1, 0), '2026-11-24' => $j(2, 2)], $t));

$db = Database::getConnexion();
$db->beginTransaction();

try {
    $karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $serieYasmineAvant = Utilisateur::trouverParEmail('y.boudiaf@patient.dz')->calculerSerie(jour(0));
    $recette = Recette::trouverParId((int) $db->query('SELECT MIN(id) FROM recette')->fetchColumn());
    $patient = $karim->creerPatient(['nom' => 'Série', 'prenom' => 'Test', 'email' => 'serie@test-serie.test',
        'sexe' => 'femme', 'date_naissance' => '1992-03-03'], 'Patient@2026');

    /** Ajoute des repas (un par type demandé) et renvoie leurs identifiants. */
    $ajouter = function (Programme $p, int $decalage, array $types) use ($recette): array {
        $ids = [];
        foreach ($types as $type) {
            $ids[] = $p->ajouterRepas(jour($decalage), $type, $recette, 1.0)['repas']->getId();
        }
        return $ids;
    };
    /** Écrit un suivi directement (préparation des données du test, sans les contrôles de RG12). */
    $suivre = function (int $repasId, string $statut) use ($db): void {
        $db->prepare('INSERT INTO suivi_repas (repas_programme_id, statut) VALUES (?, ?)
                      ON DUPLICATE KEY UPDATE statut = VALUES(statut)')->execute([$repasId, $statut]);
    };

    // Programme A (terminé) : jours −8 à −5.
    $a = $karim->creerProgramme($patient, ['titre' => 'Série A', 'date_debut' => jour(-8), 'date_fin' => jour(-5), 'objectifs' => []]);
    $a8 = $ajouter($a, -8, ['dejeuner']);
    $a7 = $ajouter($a, -7, ['dejeuner']);
    $a6 = $ajouter($a, -6, ['dejeuner', 'diner']);
    $a5 = $ajouter($a, -5, ['dejeuner']);
    $db->prepare("UPDATE programme SET statut = 'termine', date_acceptation = CONCAT(date_debut, ' 08:00:00') WHERE id = ?")
        ->execute([$a->getId()]);
    $suivre($a8[0], 'realise');
    $suivre($a7[0], 'non_realise');
    $suivre($a6[0], 'realise');
    $suivre($a6[1], 'partiel');
    $suivre($a5[0], 'realise');

    // Programme B (actif) : jours −3 à +3, accepté seulement le jour −2 (RG24 : le jour −3 ne compte pas).
    $b = $karim->creerProgramme($patient, ['titre' => 'Série B', 'date_debut' => jour(-3), 'date_fin' => jour(3), 'objectifs' => []]);
    $b3 = $ajouter($b, -3, ['dejeuner']);
    $b2 = $ajouter($b, -2, ['dejeuner']);
    $b1 = $ajouter($b, -1, ['petit_dejeuner', 'dejeuner']);
    $b0 = $ajouter($b, 0, ['dejeuner', 'diner']);
    $ajouter($b, 1, ['dejeuner']);
    $b = accepterPourTest($b);
    $db->prepare("UPDATE programme SET date_acceptation = ? WHERE id = ?")->execute([jour(-2) . ' 09:00:00', $b->getId()]);
    $suivre($b2[0], 'partiel');
    $suivre($b1[0], 'realise');
    $suivre($b1[1], 'realise');
    $suivre($b0[0], 'realise');

    // Brouillon avec un repas hier jamais renseigné : ne doit pas casser la série.
    $brouillon = $karim->creerProgramme($patient, ['titre' => 'Série brouillon', 'date_debut' => jour(-1), 'date_fin' => jour(2), 'objectifs' => []]);
    $ajouter($brouillon, -1, ['collation']);

    $patient = Patient::trouverParId($patient->getId());

    section('Lecture en base : calculerSerie()');
    // Aujourd'hui incomplet (1 sur 2) ; −1 ✓, −2 ✓, −3 avant l'acceptation (ignoré), −4 sans repas, −5 ✓, −6 ✓, −7 non réalisé → arrêt.
    verifierEgal('série = 4 (aujourd\'hui incomplet, −3 et −4 ignorés, arrêt au jour −7)', 4, $patient->calculerSerie(jour(0)));
    $suivre($b0[1], 'partiel');
    verifierEgal('dernier repas du jour « Partiellement » → aujourd\'hui compte : 5', 5, $patient->calculerSerie(jour(0)));
    $suivre($b0[1], 'non_realise');
    verifierEgal('… repassé à « Non réalisé » → retour à 4 (la journée n\'est pas « complète »)', 4, $patient->calculerSerie(jour(0)));
    verifierEgal('calcul au jour −7 (« aujourd\'hui » non réalisé) → 1 (le jour −8)', 1, $patient->calculerSerie(jour(-7)));
    verifierEgal('calcul au jour −6 → 1 (le jour −7 casse la série)', 1, $patient->calculerSerie(jour(-6)));
    $suivre($b3[0], 'non_realise');
    verifierEgal('repas d\'avant l\'acceptation renseigné « Non réalisé » → toujours ignoré (4)', 4, $patient->calculerSerie(jour(0)));
    $db->prepare("UPDATE programme SET statut = 'brouillon', date_acceptation = NULL WHERE id = ?")->execute([$a->getId()]);
    verifierEgal('programme A redevenu brouillon (jamais accepté) → ses jours sont ignorés (série = 2 : jours −1 et −2)', 2, $patient->calculerSerie(jour(0)));
    $db->prepare("UPDATE programme SET statut = 'termine', date_acceptation = CONCAT(date_debut, ' 08:00:00') WHERE id = ?")->execute([$a->getId()]);
    $suivre($b1[1], 'non_realise');
    verifierEgal('hier incomplet → « Nouvelle série » : 0', 0, $patient->calculerSerie(jour(0)));
    $yasmine = Utilisateur::trouverParEmail('y.boudiaf@patient.dz');
    verifierEgal('autre patient (Yasmine) : sa série n\'est pas changée par ces données', $serieYasmineAvant, $yasmine->calculerSerie(jour(0)));

    section('Bilan de la semaine : getBilanSemaine()');
    $b = Programme::trouverParId($b->getId());
    // Semaine 1 de B = jours −3 à +3 ; suivi à partir du jour −2 : repas −2 (1), −1 (2), 0 (2), +1 (1) = 6 prévus.
    // Renseignés : −2, −1 (×2), 0 (×2) = 5 (le repas du jour −3, avant l'acceptation, n'est pas compté).
    verifierEgal('6 repas à suivre, 5 renseignés', ['prevus' => 6, 'renseignes' => 5], $b->getBilanSemaine(1));
    $brouillon = Programme::trouverParId($brouillon->getId());
    verifierEgal('programme jamais accepté → 0 / 0', ['prevus' => 0, 'renseignes' => 0], $brouillon->getBilanSemaine(1));
} finally {
    $db->rollBack();
}

resume();
