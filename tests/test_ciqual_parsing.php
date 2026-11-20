<?php

/**
 * Tests de la lecture de la table Ciqual (classe ImportCiqual).
 *
 * Un petit fichier d'essai est fabriqué à la volée : en-têtes au format Ciqual,
 * aliments FICTIFS (« Aliment test … ») avec des valeurs inventées pour le test
 * uniquement — ce ne sont pas des données nutritionnelles réelles.
 * L'import d'essai se fait dans une transaction annulée : la base n'est pas modifiée.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_ciqual_parsing.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Aliment;
use App\Models\ImportCiqual;

section('Lecture des valeurs');
$cas = [
    ['-', null, true, '« - » → inconnue'],
    ['', null, true, 'vide → inconnue'],
    ['traces', 0.0, true, '« traces » → 0'],
    ['Traces', 0.0, true, '« Traces » (majuscule) → 0'],
    ['< 0,5', 0.0, true, '« < 0,5 » → 0'],
    ['<0.2', 0.0, true, '« <0.2 » → 0'],
    ['12,5', 12.5, true, '« 12,5 » → 12.5'],
    ['12.5', 12.5, true, '« 12.5 » → 12.5'],
    ['0', 0.0, true, '« 0 » → 0 (connu, pas inconnu)'],
    [' 3,10 ', 3.1, true, '« 3,10 » avec espaces → 3.1'],
    ['1 234,5', 1234.5, true, 'séparateur de milliers « 1 234,5 » → 1234.5'],
    ['n.d.', null, false, '« n.d. » → inconnue + avertissement'],
    ['abc', null, false, '« abc » → inconnue + avertissement'],
];
foreach ($cas as [$brut, $attendu, $reconnue, $description]) {
    $r = ImportCiqual::convertirValeur($brut);
    verifier($description, $r['valeur'] === $attendu && $r['reconnue'] === $reconnue,
        'obtenu ' . var_export($r, true));
}

section('Encodage');
$windows1252 = "P\xE2tes, cuites"; // « Pâtes, cuites » en Windows-1252 (â = octet E2)
[$converti, $encodage] = ImportCiqual::convertirEnUtf8($windows1252);
verifierEgal('Windows-1252 converti en UTF-8', 'Pâtes, cuites', $converti);
verifier('encodage Windows-1252 détecté', str_contains($encodage, 'Windows-1252'));
[$converti, $encodage] = ImportCiqual::convertirEnUtf8("\xEF\xBB\xBFalim_code;nom");
verifierEgal('BOM UTF-8 retiré', 'alim_code;nom', $converti);
verifierEgal('BOM détecté', 'UTF-8 avec BOM', $encodage);
[$converti, $encodage] = ImportCiqual::convertirEnUtf8('Pâtes');
verifier('UTF-8 sans BOM laissé tel quel', $converti === 'Pâtes' && $encodage === 'UTF-8');

section('Séparateur');
verifierEgal('point-virgule', ';', ImportCiqual::detecterSeparateur('alim_code;alim_nom_fr;"Protéines, N x facteur de Jones (g/100 g)"'));
verifierEgal('virgule (les virgules entre guillemets ne comptent pas)', ',',
    ImportCiqual::detecterSeparateur('alim_code,alim_nom_fr,"Protéines, N x 6.25 (g/100 g)",Lipides (g/100 g)'));
verifierEgal('tabulation', "\t", ImportCiqual::detecterSeparateur("alim_code\talim_nom_fr\tLipides (g/100 g)"));

section('En-têtes');
verifierEgal('normalisation : minuscules, sans accents', 'proteines, n x facteur de jones (g/100 g)',
    ImportCiqual::normaliserEntete('  Protéines,   N x facteur de Jones (g/100 g) '));

/** En-têtes au format de la table Ciqual (avec des colonnes voisines qui ne doivent PAS être prises). */
$entetes = [
    'alim_grp_code', 'alim_grp_nom_fr', 'alim_code', 'alim_nom_fr',
    'Energie, Règlement UE N° 1169/2011 (kJ/100 g)', 'Energie, Règlement UE N° 1169/2011 (kcal/100 g)',
    'Energie, N x facteur Jones, avec fibres  (kcal/100 g)',
    'Protéines, N x facteur de Jones (g/100 g)', 'Protéines, N x 6.25 (g/100 g)',
    'Glucides (g/100 g)', 'Lipides (g/100 g)', 'Sucres (g/100 g)', 'Fructose (g/100 g)',
    'Fibres alimentaires (g/100 g)', 'AG saturés (g/100 g)', 'AG monoinsaturés (g/100 g)',
    'Sel chlorure de sodium (g/100 g)', 'Calcium (mg/100 g)', 'Fer (mg/100 g)', 'Magnésium (mg/100 g)',
    'Potassium (mg/100 g)', 'Vitamine D (µg/100 g)', 'Vitamine C (mg/100 g)', 'Vitamine B1 ou Thiamine (mg/100 g)',
];
[$colonnes, $erreurs] = ImportCiqual::associerColonnes($entetes);
verifierEgal('toutes les colonnes associées, sans erreur', [], $erreurs);
verifierEgal('énergie = colonne « N x facteur Jones, avec fibres » en kcal (pas kJ, pas Règlement 1169/2011)', 6, $colonnes['energie'] ?? null);
verifierEgal('protéines = N x facteur de Jones (pas N x 6.25)', 7, $colonnes['proteines'] ?? null);
verifierEgal('sucres = « Sucres » (pas le fructose)', 11, $colonnes['sucres'] ?? null);
verifierEgal('AG saturés (pas monoinsaturés)', 14, $colonnes['ags'] ?? null);
verifierEgal('vitamine D', 21, $colonnes['vit_d'] ?? null);

// En-têtes au format de la table Ciqual 2025 : retours à la ligne à la place des « / ».
$entetes2025 = array_map(fn (string $e) => str_replace(['/', ' (', ', '], ["\r\n", "\r\n(", ",\r\n"], $e), $entetes);
[$colonnes2025, $erreurs2025] = ImportCiqual::associerColonnes($entetes2025);
verifierEgal('format Ciqual 2025 (retours à la ligne) : toutes les colonnes associées', [], $erreurs2025);
verifierEgal('format Ciqual 2025 : même association qu\'avec les « / »', $colonnes, $colonnes2025);
$avecKj = array_values(array_filter($entetes, fn ($e) => !str_contains($e, 'avec fibres  (kcal')));
$avecKj[] = 'Energie, N x facteur Jones, avec fibres (kJ/100 g)';
[, $erreurs] = ImportCiqual::associerColonnes($avecKj);
verifier('seule la version kJ présente : énergie introuvable (le kJ n\'est jamais pris)', count($erreurs) === 1 && str_contains($erreurs[0], 'energie'));

$sansFibres = array_values(array_filter($entetes, fn ($e) => !str_starts_with($e, 'Fibres')));
[, $erreurs] = ImportCiqual::associerColonnes($sansFibres);
verifier('colonne manquante : import arrêté avec un message', count($erreurs) === 1 && str_contains($erreurs[0], 'fibres'));
$doublon = array_merge($entetes, ['Glucides (g/100g)']);
[, $erreurs] = ImportCiqual::associerColonnes($doublon);
verifier('colonne ambiguë : import arrêté et les candidats sont listés',
    count($erreurs) === 1 && str_contains($erreurs[0], 'plusieurs colonnes') && substr_count($erreurs[0], 'Glucides') === 2);

section('Lecture d\'un fichier d\'essai (Windows-1252, point-virgule)');
// Aliments FICTIFS, valeurs inventées pour le test.
$lignes = [
    implode(';', array_map(fn ($e) => str_contains($e, ',') ? '"' . $e . '"' : $e, $entetes)),
    //       grp;    groupe;           code;      nom;                    kJ;   kcal; jones; prot; p6.25; gluc; lip; suc; fru; fib; ags; agmi; sel; ca; fe; mg; k; vitd; vitc; b1
    '01;Groupe test é;99990001;Aliment test A, cuit;1000;250;240;10,5;11;40;2,5;traces;0;3,1;0,4;1;< 0,5;20;1,2;30;150;-;0;0,1',
    '01;Groupe test é;99990002;Aliment test B;100;25;24;1;1;-;0;2;1;;-;-;0,01;5;0,1;3;100;0;12,5;-',
    '02;;99990003;Aliment test C sans groupe;10;2;2;0;0;0;0;0;0;0;0;0;0;0;0;0;0;0;0;0',
    "02;\"groupe test\r\n2\";99990004;\"Aliment  test\r\nD\";10;2;2;n.d.;0;0;0;0;0;0;0;0;0;0;0;0;0;0;0;0",
    '02;Groupe test 2;;Ligne sans code;10;2;2;0;0;0;0;0;0;0;0;0;0;0;0;0;0;0;0;0',
    '',
];
$fichier = tempnam(sys_get_temp_dir(), 'ciqual_test_') . '.csv';
file_put_contents($fichier, mb_convert_encoding(implode("\r\n", $lignes), 'Windows-1252', 'UTF-8'));

$import = new ImportCiqual($fichier);
verifier('encodage du fichier détecté : Windows-1252', str_contains($import->getEncodage(), 'Windows-1252'));
verifierEgal('séparateur détecté', ';', $import->getSeparateurLisible());
verifierEgal('5 lignes de données (ligne vide ignorée)', 5, $import->getNbLignes());
verifierEgal('colonnes reconnues', [], $import->getErreursColonnes());
$lecture = $import->lireAliments();
$aliments = $lecture['aliments'];
verifierEgal('4 aliments lus', 4, count($aliments));
verifierEgal('1 ligne sans code ignorée', 1, $lecture['ignorees']);
verifierEgal('1 avertissement (« n.d. »)', 1, count($lecture['avertissements']));
$a = $aliments[0];
verifierEgal('nom avec accents relu correctement', 'Groupe test é', $a['groupe']);
verifierEgal('énergie lue dans la bonne colonne (Jones, kcal : 240, et non 250 ni 1000)', 240.0, $a['valeurs']['energie']);
verifierEgal('virgule décimale', 10.5, $a['valeurs']['proteines']);
verifierEgal('traces → 0', 0.0, $a['valeurs']['sucres']);
verifierEgal('< 0,5 → 0', 0.0, $a['valeurs']['sel']);
verifierEgal('- → inconnue', null, $a['valeurs']['vit_d']);
verifierEgal('vide → inconnue', null, $aliments[1]['valeurs']['fibres']);
verifierEgal('groupe vide → « Non classé »', ImportCiqual::GROUPE_PAR_DEFAUT, $aliments[2]['groupe']);
verifierEgal('nom avec retour à la ligne et espace double remis sur une ligne', 'Aliment test D', $aliments[3]['nom']);
verifierEgal('groupe sur une ligne, première lettre en majuscule', 'Groupe test 2', $aliments[3]['groupe']);

section('Import d\'essai (transaction annulée)');
$db = Database::getConnexion();
$db->beginTransaction();
try {
    $bilan = $import->importer($aliments);
    verifierEgal('premier import : 4 aliments créés', 4, $bilan['inseres']);
    verifier('catégories créées à partir des groupes', $bilan['categories_creees'] >= 2);
    $id = (int) $db->query('SELECT id FROM aliment WHERE code_ciqual = 99990001')->fetchColumn();
    $aliment = Aliment::trouverParId($id);
    verifier('source ciqual, unité g, sans créateur',
        $aliment->estCiqual() && $aliment->getUnite() === 'g' && $aliment->getCreePar() === null);
    verifierEgal('valeur relue : énergie', 240.0, $aliment->getValeur('energie'));
    verifierEgal('inconnue relue comme null', null, $aliment->getValeur('vit_d'));
    verifierEgal('0 relu comme 0', 0.0, $aliment->getValeur('vit_c'));

    // Deuxième import, avec une valeur modifiée : mise à jour, pas de doublon.
    $aliments[0]['valeurs']['energie'] = 260.0;
    $aliments[0]['nom'] = 'Aliment test A, cuit (corrigé)';
    $bilan = $import->importer($aliments);
    verifier('second import : 0 créé, 4 mis à jour', $bilan['inseres'] === 0 && $bilan['mis_a_jour'] === 4);
    verifierEgal('aucun doublon', 1, (int) $db->query('SELECT COUNT(*) FROM aliment WHERE code_ciqual = 99990001')->fetchColumn());
    $aliment = Aliment::trouverParId($id);
    verifierEgal('valeur mise à jour', 260.0, $aliment->getValeur('energie'));
    verifierEgal('nom mis à jour', 'Aliment test A, cuit (corrigé)', $aliment->getNom());
} finally {
    $db->rollBack();
    unlink($fichier);
}
verifierEgal('transaction annulée : aucun aliment d\'essai ne reste', 0,
    (int) $db->query('SELECT COUNT(*) FROM aliment WHERE code_ciqual BETWEEN 99990001 AND 99990004')->fetchColumn());

resume();
