<?php

/**
 * Lance tous les scripts de test (tests/test_*.php) et affiche un bilan global.
 *
 * Chaque script est exécuté dans un processus PHP séparé (comme si on le
 * lançait à la main). Les lignes en échec sont réaffichées dans le bilan.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/lancer_tests.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Tests en ligne de commande uniquement.');
}

$fichiers = glob(__DIR__ . '/test_*.php');
sort($fichiers);

$totalOk = 0;
$totalEchecs = 0;
$scriptsEnEchec = [];

foreach ($fichiers as $fichier) {
    $nom = basename($fichier);
    $sortie = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($fichier) . ' 2>&1', $sortie, $codeRetour);
    $texte = implode("\n", $sortie);

    $ok = 0;
    $echecs = 0;
    if (preg_match('/Bilan : (\d+) OK, (\d+) ÉCHEC/u', $texte, $m)) {
        $ok = (int) $m[1];
        $echecs = (int) $m[2];
    }
    $totalOk += $ok;
    $totalEchecs += $echecs;

    $etat = $codeRetour === 0 ? 'OK    ' : 'ÉCHEC ';
    printf("%s %-24s %4d OK, %d ÉCHEC\n", $etat, $nom, $ok, $echecs);

    if ($codeRetour !== 0) {
        $scriptsEnEchec[] = $nom;
        // Réaffiche les lignes utiles : échecs, tests ignorés, erreurs PHP.
        foreach ($sortie as $ligne) {
            if (preg_match('/ÉCHEC|IGNORÉ|Erreur|Fatal/u', $ligne) && !str_starts_with($ligne, 'Bilan')) {
                echo '         ', trim($ligne), "\n";
            }
        }
    }
}

echo "\n==============================================\n";
echo "Bilan global : $totalOk OK, $totalEchecs ÉCHEC — " . count($fichiers) . " scripts\n";
if ($scriptsEnEchec !== []) {
    echo 'Scripts en échec : ' . implode(', ', $scriptsEnEchec) . "\n";
}
exit($scriptsEnEchec === [] ? 0 : 1);
