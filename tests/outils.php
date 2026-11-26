<?php

/**
 * Outils communs aux scripts de test (sans PHPUnit).
 *
 * Chaque test appelle verifier('description', condition) qui affiche
 * « OK » ou « ÉCHEC ». resume() affiche le bilan et termine le script
 * avec le code 0 (tout est passé) ou 1 (au moins un échec).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Tests en ligne de commande uniquement.');
}

require dirname(__DIR__) . '/app/demarrage.php';

$GLOBALS['resultats_tests'] = ['ok' => 0, 'echec' => 0];

/** Vérifie une condition et affiche le résultat. */
function verifier(string $description, bool $condition, string $detail = ''): void
{
    if ($condition) {
        $GLOBALS['resultats_tests']['ok']++;
        echo "  OK     $description\n";
    } else {
        $GLOBALS['resultats_tests']['echec']++;
        echo "  ÉCHEC  $description" . ($detail !== '' ? " → $detail" : '') . "\n";
    }
}

/** Vérifie que deux valeurs sont identiques (affiche la valeur obtenue en cas d'échec). */
function verifierEgal(string $description, mixed $attendu, mixed $obtenu): void
{
    verifier($description, $attendu === $obtenu, 'attendu ' . var_export($attendu, true) . ', obtenu ' . var_export($obtenu, true));
}

/** Vérifie qu'une fonction lève une exception de la classe donnée. */
function verifierException(string $description, string $classe, callable $fonction): void
{
    try {
        $fonction();
        verifier($description, false, "aucune exception levée");
    } catch (Throwable $e) {
        verifier($description, $e instanceof $classe, 'exception ' . get_class($e) . ' : ' . $e->getMessage());
    }
}

/** Affiche un titre de section. */
function section(string $titre): void
{
    echo "\n== $titre ==\n";
}

/** Affiche le bilan et termine le script. */
function resume(): void
{
    $r = $GLOBALS['resultats_tests'];
    echo "\nBilan : {$r['ok']} OK, {$r['echec']} ÉCHEC\n";
    exit($r['echec'] === 0 ? 0 : 1);
}

/**
 * Phase 8C : rend un programme ACTIF comme dans la vraie vie, c'est-à-dire par l'acceptation
 * du patient (Programme::accepter(), seul chemin vers « actif » ; RG09 s'applique).
 *
 * Pour que les anciens tests restent simples, l'étape « proposé » est écrite directement
 * (sans les contrôles de proposer() : au moins un repas, RG25), puis la date d'acceptation est
 * ramenée au jour du début (programme accepté dès le premier jour : tous ses repas comptent, RG24).
 * Les tests de la phase 8C (test_proposition.php) vérifient proposer() lui-même.
 *
 * @param Programme|null $termine reçoit le programme terminé par RG09 (null s'il n'y en avait pas)
 * @return Programme le programme relu depuis la base (actif)
 */
function accepterPourTest(App\Models\Programme $programme, ?App\Models\Programme &$termine = null): App\Models\Programme
{
    $db = App\Core\Database::getConnexion();
    $db->prepare("UPDATE programme SET statut = 'propose', numero_tour = numero_tour + 1, date_proposition = NOW() WHERE id = ?")
        ->execute([$programme->getId()]);
    $propose = App\Models\Programme::trouverParId($programme->getId());
    $termine = $propose->accepter($propose->getPatient(), $propose->getNumeroTour());
    $db->prepare('UPDATE programme SET date_acceptation = LEAST(date_acceptation, CONCAT(date_debut, \' 08:00:00\')) WHERE id = ?')
        ->execute([$programme->getId()]);
    return App\Models\Programme::trouverParId($programme->getId());
}
