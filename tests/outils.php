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
