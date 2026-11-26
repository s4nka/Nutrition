<?php

/**
 * Familles d'allergènes et leurs aliments (phase 8D) — ligne de commande.
 *
 * Utilisation : C:\wamp64\bin\php\php8.3.28\php.exe database/seed_allergenes.php [--reinitialiser]
 * Prérequis   : installer.php, import_ciqual.php puis seed_recettes_algeriennes.php
 *               (les aliments personnalisés comme le smen ou le lben doivent exister).
 *
 * 1. Crée (ou met à jour) les 14 allergènes MAJEURS du règlement (UE) n° 1169/2011, annexe II,
 *    et 4 familles COURANTES (noix de coco, kiwi, fraise, tomate), avec leurs synonymes.
 * 2. Relie chaque famille à ses aliments par des RÈGLES DE MOTS-CLÉS appliquées une seule fois,
 *    ici, sur les noms des aliments (sans accents ni majuscules). Les liens sont ENREGISTRÉS
 *    dans allergene_aliment : l'application n'utilise jamais ces mots-clés ensuite, et le chef
 *    corrige la liste dans « Allergènes ».
 *    - Par défaut, les liens existants sont conservés (corrections du chef comprises) et les
 *      nouveaux sont ajoutés. --reinitialiser recalcule les liens des familles de ce script.
 * 3. Affiche un rapport à relire : nombre d'aliments par famille, 10 exemples, les correspondances
 *    DOUTEUSES (gardées, à vérifier) et les aliments REJETÉS par une règle d'exclusion.
 * 4. Données de démonstration (si les comptes de démonstration existent) : exclusions de Lina,
 *    de M. Cherif et de Rachid. Ré-exécutable.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script s\'exécute uniquement en ligne de commande.');
}

require dirname(__DIR__) . '/app/demarrage.php';

use App\Core\Database;
use App\Models\Allergene;
use App\Models\PatientExclusion;
use App\Models\Utilisateur;

/**
 * Familles : nom => [type, synonymes, règles].
 * Règles (expressions régulières appliquées au nom SANS accents et en minuscules) :
 * - « inclure »  : l'aliment appartient à la famille s'il correspond…
 * - « exclure »  : … sauf s'il correspond aussi à cette règle (faux amis : « laitue » pour le lait) ;
 * - « douteux »  : gardé, mais signalé dans le rapport pour relecture.
 * « exclure_brut » est appliquée au nom en minuscules AVEC ses accents (pour distinguer
 * « pâté » de « pâte », que la suppression des accents confond).
 */
const FAMILLES = [
    'Gluten' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'blé, froment, orge, seigle, avoine, épeautre, kamut, céréales',
        'inclure' => '/\b(ble|bles|froment|orge|seigle|avoine|epeautre|kamut|triticale|boulgour|bulgur|semoule|couscous|frik|pain|pains|baguette|biscotte|brioche|croissant|viennoiserie|biscuit|biscuits|gateau|gateaux|tarte|tartelette|pizza|quiche|crepe|crepes|gaufre|gaufres|beignet|beignets|cracker|crackers|madeleine|cookie|cookies|chapelure|pane|panee|panes|panees|crouton|croutons|vermicelle|vermicelles|nouille|nouilles|spaghetti|macaroni|tagliatelle|tagliatelles|lasagne|lasagnes|ravioli|raviolis|tortellini|cannelloni|gnocchi|pates|pate feuilletee|pate brisee|pate sablee|pate a|muesli|cereales|biere|bieres|malt|seitan|feuille de brick|tlitli|berkoukes|rechta|rougag|azyme|hamburger|burger|sandwich|croque|wrap|tacos|samossa|samoussa|nem|nems|pain d.epice|financier|eclair|millefeuille|cake|muffin|brownie|donut|bretzel|cordon bleu)\b/',
        'exclure' => '/sans gluten|\briz\b|sarrasin|ble noir|\bmais\b|pomme de terre|pois chiche|soja|chataigne|quinoa|manioc|tapioca|\bmillet\b|pates? de fruits?|pate d.amande|pate a tartiner|pate de (foie|campagne|lapin|canard|porc|volaille)/',
        'exclure_brut' => '/pâté/u',
        // Un mot de céréale à gluten explicite l'emporte sur les exclusions (« pané soja et blé »).
        // (« blé noir » = sarrasin, sans gluten : jamais forcé.)
        'forcer' => '/\b(ble(?! noir)|bles|froment|orge|seigle|epeautre|kamut)\b/',
        'douteux' => '/\bavoine\b|\bbiere|\bmalt|cereales|muesli/',
    ],
    'Crustacés' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'crevette, crabe, homard, langouste, écrevisse, fruits de mer',
        'inclure' => '/crevette|crabe|homard|langouste|ecrevisse|gambas|crustace|tourteau|araignee de mer|bisque|surimi|fruits de mer|paella/',
        'exclure' => '/^$/',
        'douteux' => '/surimi|paella|fruits de mer/',
    ],
    'Œufs' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'œuf, oeuf, ovoproduits',
        'inclure' => '/\boeufs?\b|omelette|mayonnaise|meringue|\bflan\b|creme patissiere|creme anglaise|brioche|madeleine|quiche|genoise|crepe|gaufre|aioli|tiramisu|mousse au chocolat|pates aux oeufs|ile flottante|clafoutis|far breton|pain perdu|financier|eclair|chou a la creme|creme brulee|creme caramel|cordon bleu/',
        'exclure' => '/oeufs? de (lompe|saumon|cabillaud|poisson|truite|hareng|caille de mer)|sans oeuf|tarama/',
        'douteux' => '/brioche|madeleine|gaufre|crepe|financier/',
    ],
    'Poissons' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'poisson',
        'inclure' => '/poisson|cabillaud|\bcolin\b|merlu|saumon|\bthon\b|sardine|maquereau|hareng|anchois|truite|\bsole\b|\bbar\b|dorade|daurade|merlan|\blieu\b|eglefin|aiglefin|haddock|fletan|turbot|lotte|\braie\b|rouget|espadon|carpe|brochet|perche|tilapia|panga|limande|\bplie\b|carrelet|julienne|lingue|empereur|hoki|mulet|\bloup\b|sandre|anguille|esturgeon|caviar|oeufs? de lompe|tarama|surimi|bouillabaisse|brandade|morue|sprat|eperlan|capelan|grenadier|saint-pierre|sebaste|vivaneau|bonite|nuoc|harissa de poisson/',
        // Les œufs de poisson et le tarama sont du poisson (inclus ci-dessus) ; un « caviar » de légumes n'en est pas.
        'exclure' => '/caviar d.(aubergine|courgette|poivron)|caviar de (tomates?|legumes?|champignons?)/',
        'douteux' => '/surimi|nuoc/',
    ],
    'Arachides' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'arachide, cacahuète, cacahouète, cacahuètes',
        'inclure' => '/arachide|cacahu|cacahou/',
        'exclure' => '/^$/',
        'douteux' => '/huile/',
    ],
    'Soja' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'soya, tofu, tempeh, miso',
        'inclure' => '/soja|\bsoya\b|tofu|tempeh|\bmiso\b|edamame|tamari|shoyu|tonyu/',
        // Huile de soja entièrement raffinée : exemptée par l'annexe II du règlement 1169/2011.
        'exclure' => '/huile de soja/',
        'douteux' => '/lecithine/',
    ],
    'Lait' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'lactose, laitier, produits laitiers, protéines de lait, caséine',
        'inclure' => '/\blait\b|\blaits\b|lactose|laitier|laitiere|lacte|lactee|lactoserum|caseine|babeurre|beurre|\bcreme fraiche|creme liquide|creme epaisse|creme dessert|creme glacee|creme legere|fromage|fromages|yaourt|yogourt|yoghourt|kefir|\blben\b|\bleben\b|\bsmen\b|petit-suisse|faisselle|camembert|\bbrie\b|emmental|\bcomte\b|gruyere|roquefort|\bchevre\b|\bfeta\b|mozzarella|parmesan|ricotta|mascarpone|raclette|reblochon|cantal|\btomme\b|beaufort|munster|coulommiers|\bbleu\b|saint-nectaire|gouda|\bedam\b|mimolette|cheddar|cottage|ghee|glace|\bflan\b|riz au lait|chantilly|bechamel|gratin|cappuccino|milk|panna cotta|tiramisu|cheesecake|fondue|croque-monsieur|pizza|quiche|cordon bleu/',
        'exclure' => '/laitue|lait de coco|lait d.amande|lait de soja|lait de riz|lait d.avoine|lait vegetal|boisson vegetale|beurre de cacahu|beurre de cacao|beurre de karite|beurre d.arachide|beurre de noix|\bglace a l.eau|glacon|sorbet|glacage|glace royale|sucre glace/',
        // Un cordon bleu contient du fromage (ainsi que de l'œuf et de la chapelure : Œufs, Gluten) : sûr, pas douteux.
        'douteux' => '/\bglace\b|gratin|pizza|quiche|(?<!cordon )\bbleu\b|sans lactose|margarine/',
    ],
    'Fruits à coque' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'noix, amande, noisette, pistache, cajou, noix de pécan, macadamia',
        'inclure' => '/fruits? a coques?|amande|noisette|\bnoix\b|pistache|cajou|pecan|macadamia|noix du bresil|praline|nougat|frangipane|massepain|gianduja|pate a tartiner|calisson|financier/',
        // Faux amis : la noix de coco (famille à part), la noix de muscade (épice), la noix de
        // Saint-Jacques (mollusque), les « noix » de boucherie, l'« amande de mer » (coquillage).
        'exclure' => '/noix de coco|muscade|saint-jacques|noix de (veau|porc|boeuf|jambon|entrecote|beurre)|amande de mer|noix de cola|noix de ginkgo/',
        'douteux' => '/pate a tartiner|financier|nougat|praline/',
    ],
    'Céleri' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'céleri-rave, céleri branche',
        'inclure' => '/celeri/',
        'exclure' => '/^$/',
        'douteux' => '/^$/',
    ],
    'Moutarde' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'graines de moutarde',
        'inclure' => '/moutarde/',
        'exclure' => '/^$/',
        'douteux' => '/^$/',
    ],
    'Graines de sésame' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'sésame, tahini, tahin, halva',
        'inclure' => '/sesame|tahin|tahini|tahina|halva|halwa|houmous|hummus|gomasio/',
        'exclure' => '/sans sesame/',
        'douteux' => '/halva|halwa/',
    ],
    'Anhydride sulfureux et sulfites' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'sulfite, sulfites, SO2, E220',
        'inclure' => '/sulfit|\bvin\b|\bvins\b|vinaigre|champagne|cidre|\bporto\b|vermouth|\bmartini\b|sangria|abricot,? sec|abricots secs|raisin sec|raisins secs|fruit confit|fruits confits|cornichon/',
        'exclure' => '/sans sulfite/',
        'douteux' => '/cidre|raisin sec|raisins secs|cornichon|fruit confit|fruits confits/',
    ],
    'Lupin' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'farine de lupin',
        'inclure' => '/lupin/',
        'exclure' => '/^$/',
        'douteux' => '/^$/',
    ],
    'Mollusques' => [
        'type' => Allergene::TYPE_MAJEUR,
        'synonymes' => 'moule, huître, calmar, encornet, poulpe, escargot, fruits de mer',
        'inclure' => '/\bmoules?\b|huitre|calmar|calamar|encornet|seiche|poulpe|pieuvre|escargot|bulot|bigorneau|\bcoques?\b|palourde|praire|saint-jacques|petoncle|ormeau|\bclams?\b|telline|amande de mer|chipiron|supion|fruits de mer|paella/',
        'exclure' => '/a la coque|fruits? a coques?/',
        'exclure_brut' => '/moulé|moulu/u',
        'douteux' => '/fruits de mer|paella/',
    ],
    // ---- Familles courantes (hors règlement) ----
    'Noix de coco' => [
        'type' => Allergene::TYPE_COURANT,
        'synonymes' => 'coco, lait de coco, coprah',
        'inclure' => '/\bcoco\b|coprah/',
        'exclure' => '/haricot coco|haricots coco/',
        'douteux' => '/^$/',
    ],
    'Kiwi' => [
        'type' => Allergene::TYPE_COURANT,
        'synonymes' => 'kiwis',
        'inclure' => '/kiwi/',
        'exclure' => '/^$/',
        'douteux' => '/^$/',
    ],
    'Fraise' => [
        'type' => Allergene::TYPE_COURANT,
        'synonymes' => 'fraises',
        'inclure' => '/\bfraises?\b/',
        'exclure' => '/fraise de veau/',
        'douteux' => '/^$/',
    ],
    'Tomate' => [
        'type' => Allergene::TYPE_COURANT,
        'synonymes' => 'tomates, ketchup',
        'inclure' => '/tomate|ketchup|gaspacho|gazpacho|ratatouille/',
        'exclure' => '/sauf tomate/',
        'douteux' => '/ratatouille/',
    ],
];

/**
 * Exclusions de démonstration : e-mail du patient => [e-mail du déclarant, liste d'exclusions].
 * Chaque exclusion : [type, nom de la famille ou de l'aliment, niveau, précision].
 */
const EXCLUSIONS_DEMO = [
    'l.hamidi@patient.dz' => ['s.meziane@nutrition.dz', [
        [PatientExclusion::TYPE_FAMILLE, 'Arachides', PatientExclusion::NIVEAU_ALLERGIE, null],
        [PatientExclusion::TYPE_FAMILLE, 'Fruits à coque', PatientExclusion::NIVEAU_ALLERGIE, 'réaction sévère'],
    ]],
    // Déclarée par le patient lui-même (le dossier affiche « déclarée par le patient »).
    'm.cherif@patient.dz' => ['m.cherif@patient.dz', [
        [PatientExclusion::TYPE_FAMILLE, 'Lait', PatientExclusion::NIVEAU_INTOLERANCE, 'ballonnements avec le lait frais'],
    ]],
    'r.belkacem@patient.dz' => ['k.haddad@nutrition.dz', [
        [PatientExclusion::TYPE_ALIMENT, 'Navet, pelé, cru', PatientExclusion::NIVEAU_AVERSION, null],
    ]],
];

function afficher(string $texte = ''): void
{
    echo $texte, PHP_EOL;
}

function arreter(string $message): void
{
    fwrite(STDERR, 'ERREUR : ' . $message . PHP_EOL);
    exit(1);
}

/** « Crème brûlée, Œufs » → « creme brulee, oeufs » (comparaison sans accents ni majuscules). */
function normaliser(string $texte): string
{
    $texte = mb_strtolower($texte, 'UTF-8');
    // Table explicite (iconv « TRANSLIT » ne donne pas le même résultat sous Windows et sous Linux).
    return strtr($texte, [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae', '’' => "'",
    ]);
}

// ----------------------------------------------------------------------
// Vérifications
// ----------------------------------------------------------------------
$reinitialiser = in_array('--reinitialiser', $argv, true);
$db = Database::getConnexion();
$nbAliments = (int) $db->query('SELECT COUNT(*) FROM aliment')->fetchColumn();
if ($nbAliments < 1000) {
    arreter('La table des aliments contient seulement ' . $nbAliments . ' aliments : lancez d\'abord import_ciqual.php.');
}
afficher('Familles d\'allergènes — ' . $nbAliments . ' aliments analysés' . ($reinitialiser ? ' (liens recalculés)' : ''));
afficher(str_repeat('=', 78));

$aliments = $db->query('SELECT id, nom FROM aliment ORDER BY nom')->fetchAll();

$db->beginTransaction();
try {
    $rapport = [];
    foreach (FAMILLES as $nom => $regles) {
        // 1. Famille (créée ou mise à jour par son nom).
        $famille = Allergene::trouverParNom($nom) ?? new Allergene();
        $famille->setNom($nom);
        $famille->setType($regles['type']);
        $famille->setSynonymes($regles['synonymes']);
        $erreurs = $famille->valider();
        if ($erreurs !== []) {
            arreter($nom . ' : ' . implode(' ', $erreurs));
        }
        $famille->enregistrer();
        if ($reinitialiser) {
            $db->prepare('DELETE FROM allergene_aliment WHERE allergene_id = ?')->execute([$famille->getId()]);
        }

        // 2. Règles de mots-clés sur les noms d'aliments.
        $retenus = [];
        $douteux = [];
        $rejetes = [];
        foreach ($aliments as $a) {
            $normalise = normaliser($a['nom']);
            if (preg_match($regles['inclure'], $normalise) !== 1) {
                continue;
            }
            $brut = mb_strtolower($a['nom'], 'UTF-8');
            $exclu = preg_match($regles['exclure'], $normalise) === 1
                || (isset($regles['exclure_brut']) && preg_match($regles['exclure_brut'], $brut) === 1);
            $force = isset($regles['forcer']) && preg_match($regles['forcer'], $normalise) === 1
                && !str_contains($normalise, 'sans gluten');
            if ($exclu && !$force) {
                $rejetes[] = $a['nom'];
                continue;
            }
            $retenus[] = (int) $a['id'];
            if (preg_match($regles['douteux'], $normalise) === 1) {
                $douteux[] = $a['nom'];
            }
        }
        $ajoutes = $famille->ajouterAliments($retenus);
        $rapport[] = [$famille, count($retenus), $ajoutes, $douteux, $rejetes];
    }

    // 3. Rapport à relire.
    foreach ($rapport as [$famille, $nbRetenus, $ajoutes, $douteux, $rejetes]) {
        $exemples = array_slice(array_column($famille->getAliments(), 'nom'), 0, 10);
        $total = count($famille->getAliments());
        afficher();
        afficher(sprintf('%s (%s) : %d aliments (%d trouvés par les règles, %d nouveaux liens)',
            $famille->getNom(), $famille->getBadge(), $total, $nbRetenus, $ajoutes));
        afficher('  Exemples : ' . ($exemples === [] ? '—' : implode(' ; ', $exemples)));
        if ($douteux !== []) {
            afficher('  Douteux (gardés, à vérifier) [' . count($douteux) . '] : ' . implode(' ; ', array_slice($douteux, 0, 15))
                . (count($douteux) > 15 ? ' ; …' : ''));
        }
        if ($rejetes !== []) {
            afficher('  Rejetés par une règle d\'exclusion [' . count($rejetes) . '] : ' . implode(' ; ', array_slice($rejetes, 0, 15))
                . (count($rejetes) > 15 ? ' ; …' : ''));
        }
    }

    // 4. Exclusions de démonstration (seulement si les comptes de démonstration existent).
    afficher();
    afficher('Exclusions de démonstration');
    afficher(str_repeat('-', 78));
    foreach (EXCLUSIONS_DEMO as $emailPatient => [$emailDeclarant, $liste]) {
        $patient = Utilisateur::trouverParEmail($emailPatient);
        $declarant = Utilisateur::trouverParEmail($emailDeclarant);
        if ($patient === null || $declarant === null) {
            afficher('  ' . $emailPatient . ' : compte absent (installation sans --demo), ignoré.');
            continue;
        }
        $saisie = [];
        foreach ($liste as [$type, $nomElement, $niveau, $precision]) {
            if ($type === PatientExclusion::TYPE_FAMILLE) {
                $id = Allergene::trouverParNom($nomElement)?->getId();
            } else {
                $requete = $db->prepare('SELECT id FROM aliment WHERE nom = ?');
                $requete->execute([$nomElement]);
                $id = (int) $requete->fetchColumn();
            }
            if (!$id) {
                arreter('élément de démonstration introuvable : ' . $nomElement);
            }
            $saisie[] = ['type' => $type, 'id' => $id, 'niveau' => $niveau, 'precision' => $precision];
        }
        [$exclusions, $erreurs] = PatientExclusion::depuisSaisie($saisie);
        if ($erreurs !== []) {
            arreter($emailPatient . ' : ' . implode(' ', $erreurs));
        }
        PatientExclusion::synchroniser($patient->getId(), $exclusions, $declarant);
        afficher('  ' . $patient->getNomComplet() . ' : ' . implode(' ; ', array_map(
            fn (PatientExclusion $e) => $e->getLibelleNiveau() . ' ' . $e->getNom(),
            PatientExclusion::pourPatient($patient->getId())
        )));
    }

    $db->commit();
} catch (\Throwable $e) {
    $db->rollBack();
    arreter($e->getMessage());
}

afficher();
afficher('Terminé : ' . count(FAMILLES) . ' familles. Les liens se corrigent dans l\'application : Administration → Allergènes.');
