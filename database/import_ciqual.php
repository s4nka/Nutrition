<?php

/**
 * Import de la table Ciqual (ANSES) — ligne de commande uniquement.
 *
 * Utilisation (depuis le dossier du projet) :
 *   C:\wamp64\bin\php\php8.3.28\php.exe database/import_ciqual.php database/data/ciqual.csv [--simulation]
 *
 * --simulation : affiche l'association des colonnes, 5 aliments d'exemple et
 *                les comptes, SANS rien écrire en base.
 * Sans option   : importe (ou met à jour, d'après le code Ciqual) tous les aliments,
 *                dans une seule transaction.
 *
 * Préparation du fichier : ouvrir la table Ciqual (Excel) et l'enregistrer
 * au format « CSV UTF-8 (délimité par des virgules) » ou « CSV (point-virgule) ».
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script s\'exécute uniquement en ligne de commande.');
}

require dirname(__DIR__) . '/app/demarrage.php';

use App\Core\Format;
use App\Models\ImportCiqual;
use App\Models\Nutriment;

$arguments = array_slice($argv, 1);
$simulation = in_array('--simulation', $arguments, true);
$fichiers = array_values(array_filter($arguments, fn (string $a) => !str_starts_with($a, '--')));

if (count($fichiers) !== 1) {
    fwrite(STDERR, "Utilisation : php database/import_ciqual.php chemin/vers/ciqual.csv [--simulation]\n");
    exit(1);
}

echo '=== Import Ciqual ' . ($simulation ? '— SIMULATION (rien ne sera écrit)' : '') . " ===\n";

try {
    $import = new ImportCiqual($fichiers[0]);
} catch (RuntimeException $e) {
    fwrite(STDERR, 'ERREUR : ' . $e->getMessage() . "\n");
    exit(1);
}

echo 'Fichier      : ' . realpath($fichiers[0]) . "\n";
echo 'Encodage     : ' . $import->getEncodage() . "\n";
echo 'Séparateur   : « ' . $import->getSeparateurLisible() . " »\n";
echo 'Lignes       : ' . $import->getNbLignes() . " (hors en-tête)\n\n";

// 1. Association des colonnes : affichée AVANT tout import.
echo "--- Association des colonnes ---\n";
foreach ($import->getAssociation() as $cle => $entete) {
    printf("  %-10s ← %s\n", $cle, $entete);
}
if ($import->getErreursColonnes() !== []) {
    echo "\nIMPORT ARRÊTÉ : certaines colonnes n'ont pas pu être associées sans ambiguïté.\n";
    foreach ($import->getErreursColonnes() as $erreur) {
        echo "  - $erreur\n";
    }
    echo "Rien n'a été écrit. Indiquez quelle colonne utiliser, puis relancez.\n";
    exit(1);
}

// Nutriments suivis en base mais absents de Ciqual (ajoutés par le chef) : signalés, non modifiés.
$nonImportes = array_filter(Nutriment::trouverTous(), fn (Nutriment $n) => !isset(ImportCiqual::MOTIFS_NUTRIMENTS[$n->getCode()]));
foreach ($nonImportes as $n) {
    echo "  (nutriment « {$n->getCode()} » suivi en base mais absent de cet import : ses valeurs ne sont pas modifiées)\n";
}

// 2. Lecture des aliments
$lecture = $import->lireAliments();
$aliments = $lecture['aliments'];
$groupes = array_unique(array_column($aliments, 'groupe'));
$inconnues = 0;
foreach ($aliments as $a) {
    $inconnues += count(array_filter($a['valeurs'], fn ($v) => $v === null));
}

echo "\n--- Comptes ---\n";
echo '  Aliments lus            : ' . count($aliments) . "\n";
echo '  Lignes ignorées         : ' . $lecture['ignorees'] . " (sans code numérique ou sans nom)\n";
echo '  Groupes (catégories)    : ' . count($groupes) . "\n";
echo '  Valeurs inconnues (NULL): ' . $inconnues . ' sur ' . (count($aliments) * count(ImportCiqual::MOTIFS_NUTRIMENTS)) . "\n";
echo '  Avertissements          : ' . count($lecture['avertissements']) . " (valeurs non reconnues, enregistrées comme inconnues)\n";
foreach (array_slice($lecture['avertissements'], 0, 20) as $avertissement) {
    echo "    - $avertissement\n";
}
if (count($lecture['avertissements']) > 20) {
    echo '    … et ' . (count($lecture['avertissements']) - 20) . " autres\n";
}

if ($simulation) {
    echo "\n--- 5 aliments d'exemple (valeurs pour 100 g ; — = inconnue) ---\n";
    $unites = [];
    foreach (Nutriment::trouverTous() as $n) {
        $unites[$n->getCode()] = $n->getUnite();
    }
    // Exemples répartis dans le fichier (début, quart, milieu, trois quarts, fin).
    $total = count($aliments);
    $indices = array_unique([0, intdiv($total, 4), intdiv($total, 2), intdiv(3 * $total, 4), max(0, $total - 1)]);
    foreach ($indices as $i) {
        if (!isset($aliments[$i])) {
            continue;
        }
        $a = $aliments[$i];
        echo "\n  [{$a['code']}] {$a['nom']} — {$a['groupe']}\n    ";
        $morceaux = [];
        foreach ($a['valeurs'] as $code => $v) {
            $morceaux[] = "$code " . str_replace(Format::ESPACE, ' ', Format::valeur($v, $unites[$code] ?? ''));
        }
        echo implode(' | ', $morceaux), "\n";
    }
    echo "\nSIMULATION TERMINÉE : rien n'a été écrit en base.\n";
    exit(0);
}

// 3. Import réel
echo "\n--- Import ---\n";
$debut = microtime(true);
try {
    $bilan = $import->importer($aliments, function (int $fait, int $total): void {
        echo "  $fait / $total aliments traités\n";
    });
} catch (Throwable $e) {
    fwrite(STDERR, 'ERREUR : import annulé, aucune donnée modifiée (' . $e->getMessage() . ")\n");
    exit(1);
}

echo "\n--- Bilan ---\n";
echo '  Aliments créés          : ' . $bilan['inseres'] . "\n";
echo '  Aliments mis à jour     : ' . $bilan['mis_a_jour'] . "\n";
echo '  Catégories créées       : ' . $bilan['categories_creees'] . "\n";
echo '  Avertissements          : ' . count($lecture['avertissements']) . "\n";
printf("  Durée                   : %.1f s\n", microtime(true) - $debut);
echo "IMPORT TERMINÉ.\n";
