<?php

/**
 * Tests de la phase 8D : allergies et exclusions structurées (modèles, sans HTTP).
 *
 * - suggestions (accents, synonymes, familles d'abord, limite, éléments déjà choisis, données renvoyées) ;
 * - RG26 : une famille exclut tous ses aliments, d'après les liens ENREGISTRÉS (pas de mots-clés) ;
 * - conflitsPourRecettes() : une seule requête ; filtre de la recherche = calcul PHP ;
 * - saisie (champs cachés), synchronisation, droits du patient sur SES exclusions ;
 * - familles (validation, aperçu par mot-clé, ajout, suppression) ;
 * - contraintes de la base (CHECK, UNIQUE, RESTRICT) ;
 * - dossier créé avec ses exclusions, inscription en ligne avec exclusions (même transaction, ROLLBACK).
 * Données de démonstration requises (installation complète + seed_allergenes.php).
 * Les modifications sont faites dans une transaction annulée, ou nettoyées à la fin.
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Aliment;
use App\Models\Allergene;
use App\Models\ConflitExclusion;
use App\Models\Inscription;
use App\Models\PatientExclusion;
use App\Models\Recette;
use App\Models\Utilisateur;

$db = Database::getConnexion();

const DOMAINE_TEST = '@exclusion.test';

function nbRequetes(PDO $db): int
{
    return (int) $db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];
}

function nettoyer(PDO $db): void
{
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%" . DOMAINE_TEST . "') AS t";
    $db->exec("DELETE FROM patient_exclusion WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM affectation WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM demande WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($ids)");
    $db->exec("DELETE FROM demande WHERE adresse_ip = '198.51.100.8'");
}

/** Identifiant d'un aliment par son nom exact. */
function alimentId(PDO $db, string $nom): int
{
    $q = $db->prepare('SELECT id FROM aliment WHERE nom = ?');
    $q->execute([$nom]);
    $id = $q->fetchColumn();
    if ($id === false) {
        throw new RuntimeException("Aliment introuvable : $nom");
    }
    return (int) $id;
}

/** Familles d'un aliment (noms, par ordre alphabétique), d'après les liens enregistrés. */
function famillesDe(PDO $db, string $nomAliment): array
{
    $q = $db->prepare('SELECT al.nom FROM allergene_aliment aa JOIN allergene al ON al.id = aa.allergene_id
                       JOIN aliment a ON a.id = aa.aliment_id WHERE a.nom = ? ORDER BY al.nom');
    $q->execute([$nomAliment]);
    return $q->fetchAll(PDO::FETCH_COLUMN);
}

function saisieInscription(array $remplacements = []): array
{
    static $n = 0;
    $n++;
    return $remplacements + [
        'prenom' => 'Ines', 'nom' => 'Exclusion', 'sexe' => 'femme', 'date_naissance' => '1991-02-03',
        'telephone' => '0552 00 11 22', 'email' => "inscrite$n" . DOMAINE_TEST,
        'mot_de_passe' => 'Secret123', 'mot_de_passe_confirmation' => 'Secret123',
        'nutritionniste_souhaite_id' => '', 'motif' => '', 'consentement' => '1', 'site_web' => '',
    ];
}

$lina = Utilisateur::trouverParEmail('l.hamidi@patient.dz');
$cherif = Utilisateur::trouverParEmail('m.cherif@patient.dz');
$rachid = Utilisateur::trouverParEmail('r.belkacem@patient.dz');
$yasmine = Utilisateur::trouverParEmail('y.boudiaf@patient.dz');
$karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
$sarah = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');
$arachides = Allergene::trouverParNom('Arachides');
$fruitsACoque = Allergene::trouverParNom('Fruits à coque');
$lait = Allergene::trouverParNom('Lait');
$collation = Recette::trouverParNom('Collation dattes, lben et amandes');
$cafeAuLait = Recette::trouverParNom('Café au lait et kesra');
$couscous = Recette::trouverParNom('Couscous aux légumes et à la viande');
$lbenDattes = Recette::trouverParNom('Lben et dattes');
$toutesRecettes = array_map('intval', $db->query('SELECT id FROM recette')->fetchAll(PDO::FETCH_COLUMN));

nettoyer($db);
try {
    // ==================================================================
    section('Données de démonstration (seed_allergenes.php)');
    // ==================================================================
    $familles = Allergene::lister();
    verifierEgal('18 familles (14 majeures + 4 courantes)', 18, count($familles));
    verifierEgal('14 allergènes majeurs', 14, count(array_filter($familles, fn (Allergene $f) => $f->estMajeur())));
    verifier('chaque famille a au moins un aliment', array_filter($familles, fn (Allergene $f) => $f->getNbAliments() === 0) === []);
    verifier('« Laitue » n\'est PAS dans la famille Lait (faux ami écarté)',
        !in_array('Laitue, crue', array_column($lait->getAliments(), 'nom'), true));
    verifier('« Noix de coco, chair, fraîche » n\'est PAS un fruit à coque',
        !in_array('Noix de coco, chair, fraîche', array_column($fruitsACoque->getAliments(), 'nom'), true));
    verifier('le smen et le lben (aliments personnalisés) sont dans la famille Lait',
        count(array_intersect(['Smen (beurre clarifié traditionnel)', 'Lben (lait fermenté)'], array_column($lait->getAliments(), 'nom'))) === 2);
    // Relecture du tableau du seed par l'étudiant (après la phase 8D).
    foreach (['Cordon bleu de volaille, préemballé', 'Pané soja, blé et fromage, type cordon bleu, préemballé'] as $cordonBleu) {
        verifier("cordon bleu « $cordonBleu » : Lait, Œufs et Gluten (fromage, œuf, chapelure)",
            array_intersect(['Gluten', 'Lait', 'Œufs'], famillesDe($db, $cordonBleu)) === ['Gluten', 'Lait', 'Œufs']);
    }
    foreach (['Oeufs de lompe ou oeufs de lump, semi-conserve', 'Oeufs de saumon du Pacifique, semi-conserve',
                 'Oeufs de cabillaud, fumés, semi-conserve', 'Oeufs de truite, semi-conserve',
                 'Tarama, aux oeufs de cabillaud, préemballé', 'Tarama, au saumon fumé, préemballé', 'Caviar, semi-conserve'] as $oeufsPoisson) {
        verifierEgal("œufs de poisson « $oeufsPoisson » : Poissons (et pas Œufs)", ['Poissons'], famillesDe($db, $oeufsPoisson));
    }
    verifier('« Caviar d\'aubergine » et « Caviar de tomates » (légumes) : pas dans Poissons',
        !in_array('Poissons', famillesDe($db, 'Caviar d\'aubergine, préemballé'), true)
        && !in_array('Poissons', famillesDe($db, 'Caviar de tomates'), true));
    $nomsLina = array_map(fn (PatientExclusion $e) => $e->getLibelleNiveau() . ' ' . $e->getNom() . ' ' . $e->getPrecision(), PatientExclusion::pourPatient($lina->getId()));
    verifierEgal('Lina : allergie arachides + allergie fruits à coque (réaction sévère)',
        ['Allergie Arachides ', 'Allergie Fruits à coque réaction sévère'], $nomsLina);
    $exclCherif = PatientExclusion::pourPatient($cherif->getId());
    verifier('M. Cherif : intolérance lait, déclarée par le patient lui-même',
        count($exclCherif) === 1 && $exclCherif[0]->getNiveau() === 'intolerance' && $exclCherif[0]->estDeclareeParLePatient()
        && $exclCherif[0]->getTexteDeclaration() === 'déclarée par le patient');
    $exclRachid = PatientExclusion::pourPatient($rachid->getId());
    verifier('Rachid : aversion « Navet, pelé, cru » (aliment seul), par Dr Karim Haddad',
        count($exclRachid) === 1 && !$exclRachid[0]->estFamille() && $exclRachid[0]->getNiveau() === 'aversion'
        && $exclRachid[0]->getTexteDeclaration() === 'par Dr Karim Haddad');

    // ==================================================================
    section('Suggestions de la saisie par étiquettes');
    // ==================================================================
    $s = PatientExclusion::suggestions('Arach');
    verifier('« Arach » → « Arachides » en premier, badge « Allergène majeur »',
        ($s[0]['nom'] ?? '') === 'Arachides' && $s[0]['type'] === 'allergene' && $s[0]['badge'] === 'Allergène majeur');
    verifier('« Arach » → puis des aliments (« Beurre de cacahuète ou pâte d\'arachide »)',
        in_array('Beurre de cacahuète ou pâte d\'arachide', array_column($s, 'nom'), true));
    verifier('familles avant aliments', array_search('aliment', array_column($s, 'type'), true) > array_search('allergene', array_column($s, 'type'), true));
    verifier('« cacahuete » (sans accent) → synonyme de « Arachides »', (PatientExclusion::suggestions('cacahuete')[0]['nom'] ?? '') === 'Arachides');
    verifier('« CACAHOUÈTE » (majuscules) → « Arachides »', (PatientExclusion::suggestions('CACAHOUÈTE')[0]['nom'] ?? '') === 'Arachides');
    verifier('« lactose » → famille Lait', (PatientExclusion::suggestions('lactose')[0]['nom'] ?? '') === 'Lait');
    verifier('« ble » → famille Gluten (synonyme « blé »)', in_array('Gluten', array_column(PatientExclusion::suggestions('ble'), 'nom'), true));
    verifier('« oeuf » → famille « Œufs »', (PatientExclusion::suggestions('oeuf')[0]['nom'] ?? '') === 'Œufs');
    verifier('« coco » → famille courante « Noix de coco », badge « Famille »',
        in_array(['type' => 'allergene', 'id' => Allergene::trouverParNom('Noix de coco')->getId(), 'nom' => 'Noix de coco', 'badge' => 'Famille'],
            PatientExclusion::suggestions('coco'), true));
    verifier('« navet » → l\'aliment « Navet, pelé, cru »', in_array('Navet, pelé, cru', array_column(PatientExclusion::suggestions('navet'), 'nom'), true));
    verifierEgal('1 lettre → aucune suggestion', [], PatientExclusion::suggestions('a'));
    verifierEgal('espaces seulement → aucune suggestion', [], PatientExclusion::suggestions('   '));
    verifier('« la » → 10 suggestions au plus', count(PatientExclusion::suggestions('la')) === 10);
    $sansArachides = PatientExclusion::suggestions('arach', ['allergene-' . $arachides->getId()]);
    verifier('famille déjà choisie → plus proposée', !in_array('Arachides', array_column($sansArachides, 'nom'), true) && $sansArachides !== []);
    $huile = alimentId($db, 'Huile d\'arachide');
    verifier('aliment déjà choisi → plus proposé',
        !in_array($huile, array_column(array_filter(PatientExclusion::suggestions('arach', ['aliment-' . $huile]), fn ($x) => $x['type'] === 'aliment'), 'id'), true));
    verifier('clés « exclus » invalides ignorées sans erreur', PatientExclusion::suggestions('arach', ['n\'importe quoi', 'aliment-0', 'allergene-x']) !== []);
    verifier('chaque suggestion = type, id, nom, badge (aucune valeur nutritionnelle)',
        array_filter(PatientExclusion::suggestions('lait'), fn ($x) => array_keys($x) !== ['type', 'id', 'nom', 'badge']) === []);
    verifier('« % » pris au pied de la lettre', PatientExclusion::suggestions('%%') === []);

    // ==================================================================
    section('RG26 : une famille exclut tous ses aliments (liens enregistrés)');
    // ==================================================================
    $c = PatientExclusion::conflitsDuPatient($lina->getId(), [$collation->getId()])[$collation->getId()] ?? [];
    verifier('Lina × « Collation dattes, lben et amandes » : l\'amande, par la famille « Fruits à coque »',
        count($c) === 1 && $c[0]->getAlimentNom() === 'Amande, émondée, sans sel ajouté' && $c[0]->estParFamille()
        && $c[0]->getExclusionNom() === 'Fruits à coque' && $c[0]->estAllergie());
    verifierEgal('texte du badge', 'Contient : Amande, émondée, sans sel ajouté (Fruits à coque) — allergie de Lina (réaction sévère)', $c[0]->getTexte() ?? '');
    verifierEgal('texte pour le patient', 'Ce plat contient « Fruits à coque » (Amande, émondée, sans sel ajouté) : parlez-en à votre nutritionniste.', $c[0]->getTextePatient());
    verifier('Lina × « Couscous » : aucun conflit', PatientExclusion::conflitsDuPatient($lina->getId(), [$couscous->getId()]) === []);
    $c = PatientExclusion::conflitsDuPatient($cherif->getId(), [$cafeAuLait->getId()])[$cafeAuLait->getId()] ?? [];
    verifier('M. Cherif × « Café au lait et kesra » : le lait, intolérance', count($c) === 1 && $c[0]->getNiveau() === 'intolerance'
        && $c[0]->getAlimentNom() === 'Lait demi-écrémé, UHT');
    $c = PatientExclusion::conflitsDuPatient($cherif->getId(), [$couscous->getId()])[$couscous->getId()] ?? [];
    verifier('M. Cherif × couscous : le beurre (famille Lait)', array_column(array_map(fn ($x) => ['n' => $x->getAlimentNom()], $c), 'n') === ['Beurre à 80% MG minimum, doux']);
    $c = PatientExclusion::conflitsDuPatient($rachid->getId(), [$couscous->getId()])[$couscous->getId()] ?? [];
    verifier('Rachid × couscous : le navet (aliment seul, pas par famille), aversion',
        count($c) === 1 && !$c[0]->estParFamille() && $c[0]->getNiveau() === 'aversion'
        && $c[0]->getTexte() === 'Contient : Navet, pelé, cru — aversion de Rachid');
    verifier('Yasmine (aucune exclusion) : aucun conflit', PatientExclusion::conflitsDuPatient($yasmine->getId(), $toutesRecettes) === []);
    verifier('niveau le plus grave : allergie > intolérance > aversion',
        ConflitExclusion::niveauLePlusGrave([
            new ConflitExclusion(1, 'A', 1, 1, 'x', 'x', false, 'aversion', null),
            new ConflitExclusion(1, 'A', 1, 2, 'y', 'y', false, 'allergie', null),
            new ConflitExclusion(1, 'A', 1, 3, 'z', 'z', false, 'intolerance', null),
        ]) === 'allergie' && ConflitExclusion::niveauLePlusGrave([]) === null);

    // ==================================================================
    section('Une seule requête pour tous les patients et toutes les recettes');
    // ==================================================================
    $patientsDemo = [$lina->getId(), $cherif->getId(), $rachid->getId(), $yasmine->getId()];
    $avant = nbRequetes($db);
    $tous = PatientExclusion::conflitsPourRecettes($patientsDemo, $toutesRecettes);
    $requetes = nbRequetes($db) - $avant - 1;
    verifierEgal('conflitsPourRecettes(4 patients, ' . count($toutesRecettes) . ' recettes) : 1 requête', 1, $requetes);
    verifier('résultat rangé par patient puis par recette', isset($tous[$lina->getId()][$collation->getId()], $tous[$rachid->getId()][$couscous->getId()]));

    // ==================================================================
    section('Filtre « Exclure les recettes… » = calcul PHP');
    // ==================================================================
    foreach ([$lina, $cherif, $rachid, $yasmine] as $p) {
        $sql = array_column(Recette::rechercherParCriteres(['exclure_patient_id' => $p->getId()], 'nom', 1, 1000), 'id');
        $attendu = array_values(array_diff($toutesRecettes, array_keys(PatientExclusion::conflitsDuPatient($p->getId(), $toutesRecettes))));
        sort($sql);
        sort($attendu);
        verifierEgal($p->getPrenom() . ' : recettes gardées par le filtre SQL = recettes sans conflit (PHP)', $attendu, $sql);
    }
    verifier('Lina : la collation aux amandes est écartée, le couscous gardé',
        !in_array($collation->getId(), array_column(Recette::rechercherParCriteres(['exclure_patient_id' => $lina->getId()], 'nom', 1, 1000), 'id'), true)
        && in_array($couscous->getId(), array_column(Recette::rechercherParCriteres(['exclure_patient_id' => $lina->getId()], 'nom', 1, 1000), 'id'), true));
    verifierEgal('compterParCriteres() suit le même filtre (Rachid : sans navet)',
        count(Recette::rechercherParCriteres(['exclure_patient_id' => $rachid->getId()], 'nom', 1, 1000)),
        Recette::compterParCriteres(['exclure_patient_id' => $rachid->getId()]));
    verifier('filtre combiné à un critère nutritionnel (énergie ≤ 400 kcal)',
        array_filter(Recette::rechercherParCriteres(['exclure_patient_id' => $cherif->getId(), 'energie_max' => 400.0], 'nom', 1, 1000),
            fn ($r) => $r['valeurs']['energie'] > 400 || isset(PatientExclusion::conflitsDuPatient($cherif->getId(), [$r['id']])[$r['id']])) === []);

    // ==================================================================
    section('Saisie : champs cachés du formulaire');
    // ==================================================================
    [$liste, $erreurs] = PatientExclusion::depuisSaisie([
        ['type' => 'allergene', 'id' => (string) $arachides->getId(), 'niveau' => 'allergie', 'precision' => '  choc   anaphylactique '],
        ['type' => 'aliment', 'id' => (string) alimentId($db, 'Navet, pelé, cru'), 'niveau' => 'aversion', 'precision' => ''],
        ['type' => 'allergene', 'id' => (string) $arachides->getId(), 'niveau' => 'aversion', 'precision' => ''],
    ]);
    verifier('2 exclusions lues (doublon ignoré), aucune erreur', count($liste) === 2 && $erreurs === []);
    verifier('noms relus en base, précision nettoyée, vide → null',
        $liste[0]->getNom() === 'Arachides' && $liste[0]->getPrecision() === 'choc anaphylactique' && $liste[1]->getPrecision() === null);
    verifier('pas de saisie → liste vide', PatientExclusion::depuisSaisie(null) === [[], []] && PatientExclusion::depuisSaisie('texte') === [[], []]);
    foreach ([
        'type inconnu' => ['type' => 'recette', 'id' => '1', 'niveau' => 'allergie'],
        'identifiant non numérique' => ['type' => 'aliment', 'id' => '1 OR 1=1', 'niveau' => 'allergie'],
        'identifiant négatif' => ['type' => 'aliment', 'id' => '-4', 'niveau' => 'allergie'],
        'niveau inconnu' => ['type' => 'aliment', 'id' => '1', 'niveau' => 'grave'],
        'précision de 151 caractères' => ['type' => 'aliment', 'id' => '1', 'niveau' => 'allergie', 'precision' => str_repeat('a', 151)],
        'aliment inexistant' => ['type' => 'aliment', 'id' => '99999999', 'niveau' => 'allergie'],
        'famille inexistante' => ['type' => 'allergene', 'id' => '99999', 'niveau' => 'allergie'],
        'ligne qui n\'est pas un tableau' => 'aliment-3',
    ] as $cas => $ligne) {
        [$l, $e] = PatientExclusion::depuisSaisie([$ligne]);
        verifier("refusé : $cas", $l === [] && $e !== []);
    }
    verifier('précision de 150 caractères acceptée', PatientExclusion::depuisSaisie([['type' => 'aliment', 'id' => '1', 'niveau' => 'allergie', 'precision' => str_repeat('é', 150)]])[1] === []);
    verifier('plus de ' . PatientExclusion::MAXIMUM . ' éléments refusés',
        PatientExclusion::depuisSaisie(array_fill(0, PatientExclusion::MAXIMUM + 1, ['type' => 'aliment', 'id' => '1', 'niveau' => 'allergie']))[1] !== []);
    verifier('clé « allergene-3 » découpée ; clé invalide → vide',
        PatientExclusion::decouperCle('allergene-3') === ['allergene', 3] && PatientExclusion::decouperCle('aliment-3; DROP') === ['', 0]);

    // ==================================================================
    // Les écritures suivantes sont annulées à la fin (transaction).
    // ==================================================================
    $db->beginTransaction();
    try {
        section('RG26 : les liens sont enregistrés (le chef les corrige)');
        $amande = alimentId($db, 'Amande, émondée, sans sel ajouté');
        $datte = alimentId($db, 'Datte, chair et peau, sans noyau, sèche');
        $fruitsACoque->retirerAliment($amande);
        verifier('amande retirée de la famille → plus de conflit pour Lina',
            PatientExclusion::conflitsDuPatient($lina->getId(), [$collation->getId()]) === []);
        verifier('la recherche par critères ne l\'exclut plus non plus',
            in_array($collation->getId(), array_column(Recette::rechercherParCriteres(['exclure_patient_id' => $lina->getId()], 'nom', 1, 1000), 'id'), true));
        verifier('ajouterAliment() : vrai puis faux (déjà présent)', $fruitsACoque->ajouterAliment($datte) && !$fruitsACoque->ajouterAliment($datte));
        verifier('datte ajoutée à la famille → « Lben et dattes » signalé pour Lina',
            isset(PatientExclusion::conflitsDuPatient($lina->getId(), [$lbenDattes->getId()])[$lbenDattes->getId()]));
        verifierException('ajouterAliment() d\'un aliment inexistant', \DomainException::class, fn () => $fruitsACoque->ajouterAliment(99999999));

        section('Familles : validation, aperçu par mot-clé, suppression');
        $f = new Allergene();
        $f->setNom('  ');
        $f->setType('majeur');
        verifier('nom obligatoire', isset($f->valider()['nom']));
        $f->setNom('lait');
        verifier('nom déjà pris (« lait » = « Lait », sans tenir compte de la casse)', str_contains($f->valider()['nom'] ?? '', 'Lait'));
        $f->setNom(str_repeat('x', 101));
        verifier('nom de plus de 100 caractères refusé', isset($f->valider()['nom']));
        $f->setNom('Sarrasin test 8D');
        $f->setType('inconnu');
        verifier('type inconnu refusé', isset($f->valider()['type']));
        $f->setType('courant');
        $f->setSynonymes(' blé noir ,, Blé noir, galette bretonne ');
        verifier('synonymes nettoyés et dédoublonnés', $f->getSynonymes() === 'blé noir, galette bretonne' && $f->valider() === []);
        $f->enregistrer();
        verifier('famille créée, trouvée par son synonyme', in_array('Sarrasin test 8D', array_column(PatientExclusion::suggestions('galette bret'), 'nom'), true));
        $apercu = $f->proposerAlimentsParMotCle('sarrasin, blé noir');
        verifier('aperçu par mot-clé : des aliments, rien d\'enregistré', $apercu !== [] && $f->compterAliments() === 0);
        verifier('aperçu : mots de moins de 2 lettres ignorés', $f->proposerAlimentsParMotCle('a, ,') === []);
        $ajoutes = $f->ajouterAliments(array_merge(array_column($apercu, 'id'), [99999999, -1]));
        verifierEgal('ajout des aliments cochés (identifiants inconnus ignorés)', count($apercu), $ajoutes);
        verifier('aperçu suivant : les aliments déjà dans la famille ne sont plus proposés', $f->proposerAlimentsParMotCle('sarrasin, blé noir') === []);
        verifier('recherche paginée dans la famille', count($f->getAliments('', 1, 2)) === min(2, $ajoutes) && $f->compterAliments('sarrasin') >= 1);
        $f->supprimer();
        verifier('famille sans patient supprimée (liens en cascade)', Allergene::trouverParNom('Sarrasin test 8D') === null
            && (int) $db->query('SELECT COUNT(*) FROM allergene_aliment WHERE allergene_id = ' . (int) $f->getId())->fetchColumn() === 0);
        verifierException('famille déclarée par un patient : suppression refusée', \DomainException::class, fn () => $arachides->supprimer());
        verifierException('aliment exclu par un patient : suppression refusée (RG04 étendue)', \DomainException::class,
            fn () => Aliment::trouverParId(alimentId($db, 'Navet, pelé, cru'))->supprimer());

        section('Contraintes de la base');
        verifierException('CHECK : ni famille ni aliment', PDOException::class, fn () => $db->exec(
            "INSERT INTO patient_exclusion (patient_id, niveau, declaree_par) VALUES ({$lina->getId()}, 'allergie', {$sarah->getId()})"));
        verifierException('CHECK : famille ET aliment', PDOException::class, fn () => $db->exec(
            "INSERT INTO patient_exclusion (patient_id, allergene_id, aliment_id, niveau, declaree_par)
             VALUES ({$lina->getId()}, {$lait->getId()}, $datte, 'allergie', {$sarah->getId()})"));
        verifierException('UNIQUE : la même famille deux fois pour un patient', PDOException::class, fn () => $db->exec(
            "INSERT INTO patient_exclusion (patient_id, allergene_id, niveau, declaree_par) VALUES ({$lina->getId()}, {$arachides->getId()}, 'aversion', {$sarah->getId()})"));
        verifierException('niveau hors liste refusé', PDOException::class, fn () => $db->exec(
            "INSERT INTO patient_exclusion (patient_id, aliment_id, niveau, declaree_par) VALUES ({$lina->getId()}, $datte, 'grave', {$sarah->getId()})"));

        section('Synchronisation (formulaire du dossier) et droits du patient');
        $kiwi = Allergene::trouverParNom('Kiwi');
        [$saisies] = PatientExclusion::depuisSaisie([
            ['type' => 'allergene', 'id' => (string) $arachides->getId(), 'niveau' => 'allergie', 'precision' => 'réaction modérée'],
            ['type' => 'allergene', 'id' => (string) $kiwi->getId(), 'niveau' => 'intolerance', 'precision' => ''],
        ]);
        $bilan = PatientExclusion::synchroniser($lina->getId(), $saisies, $sarah);
        verifierEgal('Sarah : 1 ajoutée (kiwi), 1 modifiée (arachides), 1 retirée (fruits à coque)', ['ajoutees' => 1, 'modifiees' => 1, 'retirees' => 1], $bilan);
        $apres = PatientExclusion::pourPatient($lina->getId());
        $arach = array_values(array_filter($apres, fn ($e) => $e->getNom() === 'Arachides'))[0];
        verifier('exclusion conservée : déclarant et date d\'ajout inchangés, précision mise à jour',
            $arach->getDeclareePar() === $sarah->getId() && $arach->getPrecision() === 'réaction modérée');
        verifierEgal('synchroniser deux fois la même saisie : aucun changement', ['ajoutees' => 0, 'modifiees' => 0, 'retirees' => 0],
            PatientExclusion::synchroniser($lina->getId(), $saisies, $sarah));

        // Le patient (« Mon compte ») : il ne touche qu'à CE QU'IL A DÉCLARÉ.
        [$saisieLina] = PatientExclusion::depuisSaisie([['type' => 'allergene', 'id' => (string) Allergene::trouverParNom('Fraise')->getId(), 'niveau' => 'aversion']]);
        $bilan = PatientExclusion::synchroniser($lina->getId(), $saisieLina, $lina, true);
        $noms = array_map(fn ($e) => $e->getNom(), PatientExclusion::pourPatient($lina->getId()));
        verifier('Lina ajoute « Fraise » ; celles de son nutritionniste (absentes du formulaire) sont conservées',
            $bilan === ['ajoutees' => 1, 'modifiees' => 0, 'retirees' => 0] && in_array('Arachides', $noms, true) && in_array('Kiwi', $noms, true) && in_array('Fraise', $noms, true));
        [$saisieModif] = PatientExclusion::depuisSaisie([['type' => 'allergene', 'id' => (string) $arachides->getId(), 'niveau' => 'aversion']]);
        PatientExclusion::synchroniser($lina->getId(), $saisieModif, $lina, true);
        $arach = array_values(array_filter(PatientExclusion::pourPatient($lina->getId()), fn ($e) => $e->getNom() === 'Arachides'))[0];
        verifier('Lina ne peut pas abaisser le niveau d\'une allergie déclarée par Sarah', $arach->getNiveau() === 'allergie');
        verifier('… et sa « Fraise », absente de ce formulaire, est retirée (c\'est la sienne)',
            !in_array('Fraise', array_map(fn ($e) => $e->getNom(), PatientExclusion::pourPatient($lina->getId())), true));
        $etiquettes = array_map(fn ($e) => $e->versEtiquette($lina->getId()), PatientExclusion::pourPatient($lina->getId()));
        verifier('étiquettes du patient : celles du nutritionniste sont verrouillées', array_filter($etiquettes, fn ($e) => !$e['verrouillee']) === []);
        verifier('étiquettes de l\'équipe : rien de verrouillé',
            array_filter(array_map(fn ($e) => $e->versEtiquette(), PatientExclusion::pourPatient($lina->getId())), fn ($e) => $e['verrouillee']) === []);
        verifier('patientsAvecExclusions() : Lina oui, Yasmine non (1 requête)',
            PatientExclusion::patientsAvecExclusions([$lina->getId(), $yasmine->getId()]) === [$lina->getId() => true]);

        section('Programme : repas en conflit (résumé avant la proposition)');
        $actifRachid = $rachid->getProgrammeActif();
        $enConflit = $actifRachid->getRepasEnConflit();
        verifier('programme actif de Rachid : des repas avec navet (couscous, rechta…)', $enConflit !== []
            && array_filter($enConflit, fn ($r) => $r['conflits'][0]->getAlimentNom() !== 'Navet, pelé, cru') === []);
        $avant = nbRequetes($db);
        $actifRachid->getRepasEnConflit();
        verifierEgal('getRepasEnConflit() : 2 requêtes pour tout le programme', 2, nbRequetes($db) - $avant - 1);
        verifierEgal('filtre par dates : aucune date → aucun repas', [], $actifRachid->getRepasEnConflit([]));
        verifier('Yasmine : aucun repas en conflit', $yasmine->getProgrammeActif()->getRepasEnConflit() === []);

        section('Dossier créé avec ses exclusions (même transaction)');
        [$saisieNouveau] = PatientExclusion::depuisSaisie([['type' => 'allergene', 'id' => (string) $lait->getId(), 'niveau' => 'intolerance']]);
        $nouveau = $karim->creerPatient(['nom' => 'Dossier', 'prenom' => 'Neuf', 'email' => 'neuf' . DOMAINE_TEST, 'sexe' => 'homme',
            'date_naissance' => '1980-01-01'], 'Secret123', null, $saisieNouveau);
        $e = PatientExclusion::pourPatient($nouveau->getId());
        verifier('dossier + intolérance lait déclarée par Karim', count($e) === 1 && $e[0]->getDeclareePar() === $karim->getId());
    } finally {
        $db->rollBack();
    }
    verifier('transaction annulée : Lina retrouve ses 2 allergies', count(PatientExclusion::pourPatient($lina->getId())) === 2);

    // ==================================================================
    section('Inscription en ligne avec allergies (même transaction, RG22)');
    // ==================================================================
    $donnees = saisieInscription(['exclusions' => [
        ['type' => 'allergene', 'id' => (string) $arachides->getId(), 'niveau' => 'allergie', 'precision' => 'depuis l\'enfance'],
        ['type' => 'aliment', 'id' => (string) alimentId($db, 'Navet, pelé, cru'), 'niveau' => 'aversion', 'precision' => ''],
    ], 'allergies' => 'Réaction même à l\'odeur.']);
    $inscription = new Inscription($donnees);
    verifierEgal('saisie valide', [], $inscription->valider(time() - 10, null));
    $inscrite = $inscription->enregistrer(null);
    $e = PatientExclusion::pourPatient($inscrite->getId());
    verifier('2 exclusions déclarées par la personne elle-même', count($e) === 2
        && array_filter($e, fn ($x) => $x->getDeclareePar() !== $inscrite->getId()) === [] && $e[0]->getTexteDeclaration() === 'déclarée par le patient');
    verifierEgal('« Autres précisions » enregistrées', 'Réaction même à l\'odeur.', Utilisateur::trouverParId($inscrite->getId())->getAllergies());
    $mauvaise = new Inscription(saisieInscription(['exclusions' => [['type' => 'aliment', 'id' => '99999999', 'niveau' => 'allergie']]]));
    verifier('étiquette inconnue → erreur « exclusions », rien enregistré', isset($mauvaise->valider(time() - 10, null)['exclusions']));
    verifier('étiquettes réaffichées après une erreur (noms relus en base)',
        array_column((new Inscription($donnees))->getEtiquettes(), 'nom') === ['Arachides', 'Navet, pelé, cru']);

    // ROLLBACK : le nutritionniste souhaité est désactivé entre la validation et l'enregistrement.
    $saisieRollback = saisieInscription(['nutritionniste_souhaite_id' => (string) $karim->getId(), 'email' => 'rollback' . DOMAINE_TEST,
        'exclusions' => [['type' => 'allergene', 'id' => (string) $lait->getId(), 'niveau' => 'allergie']]]);
    $inscriptionRollback = new Inscription($saisieRollback);
    verifierEgal('saisie valide (souhait : Karim)', [], $inscriptionRollback->valider(time() - 10, null));
    $db->prepare('UPDATE utilisateur SET actif = 0 WHERE id = ?')->execute([$karim->getId()]);
    try {
        verifierException('Karim désactivé entre-temps → l\'inscription échoue', \DomainException::class, fn () => $inscriptionRollback->enregistrer(null));
    } finally {
        $db->prepare('UPDATE utilisateur SET actif = 1 WHERE id = ?')->execute([$karim->getId()]);
    }
    verifier('ROLLBACK : ni compte ni exclusion', Utilisateur::trouverParEmail('rollback' . DOMAINE_TEST) === null
        && (int) $db->query("SELECT COUNT(*) FROM patient_exclusion e LEFT JOIN utilisateur u ON u.id = e.patient_id WHERE u.id IS NULL")->fetchColumn() === 0);
} finally {
    nettoyer($db);
}

resume();
