<?php

/**
 * Tests des programmes alimentaires (phase 5) : RG08, RG09, RG10, RG11, RG14, RG15, RG16,
 * apports d'une journée (valeurs calculées à la main), comparaison aux objectifs
 * (seuils 10 % / 20 %), copie d'un jour et d'une semaine, vider un jour.
 *
 * Aliments et recettes FICTIFS aux valeurs simples (inventées pour le test).
 * Tout se passe dans une transaction annulée à la fin : la base n'est pas modifiée.
 * Prérequis : installer.php --demo. Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_programme.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Aliment;
use App\Models\CategorieAliment;
use App\Models\CategorieRecette;
use App\Models\Ingredient;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\RepasProgramme;
use App\Models\Utilisateur;

const TOLERANCE = 0.001;

function verifierValeur(string $description, ?float $attendu, ?float $obtenu): void
{
    verifier($description, $obtenu !== null && $attendu !== null && abs($obtenu - $attendu) < TOLERANCE,
        'attendu ' . var_export($attendu, true) . ', obtenu ' . var_export($obtenu, true));
}

/** Date relative à aujourd'hui (AAAA-MM-JJ). */
function jour(int $decalage): string
{
    return (new DateTimeImmutable('today'))->modify(($decalage >= 0 ? '+' : '') . $decalage . ' days')->format('Y-m-d');
}

/** Données d'un programme pour Programme::creer(). */
function donnees(string $titre, int $debut, int $fin, array $objectifs = []): array
{
    return ['titre' => $titre, 'date_debut' => jour($debut), 'date_fin' => jour($fin), 'objectifs' => $objectifs, 'remarques' => ''];
}

/** Nombre de repas d'un programme (éventuellement dans une case). */
function compterRepas(PDO $db, int $programmeId, string $condition = '1 = 1', array $parametres = []): int
{
    $requete = $db->prepare("SELECT COUNT(*) FROM repas_programme WHERE programme_id = ? AND $condition");
    $requete->execute(array_merge([$programmeId], $parametres));
    return (int) $requete->fetchColumn();
}

function statutEnBase(PDO $db, int $programmeId): ?string
{
    $requete = $db->prepare('SELECT statut FROM programme WHERE id = ?');
    $requete->execute([$programmeId]);
    $statut = $requete->fetchColumn();
    return $statut === false ? null : $statut;
}

$db = Database::getConnexion();
$db->beginTransaction();

try {
    $karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $sarah = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');
    $chef = Utilisateur::trouverParEmail('chef@nutrition.dz');
    $yasmine = Utilisateur::trouverParEmail('y.boudiaf@patient.dz');   // patiente de Karim

    // ------------------------------------------------------------------
    // Données fictives : 2 aliments, 2 recettes
    //   Aliment A test : 200 kcal, 10 g protéines, 30 g glucides, 5 g lipides pour 100 g
    //   Aliment B test : 100 kcal, 20 g protéines,  0 g glucides, 2 g lipides pour 100 g
    //   « Plat test programme »      = 300 g de A, 2 portions
    //       total 600 kcal / 30 g / 90 g / 15 g → par portion 300 kcal / 15 g / 45 g / 7,5 g
    //   « Collation test programme » = 100 g de B, 1 portion → 100 kcal / 20 g / 0 g / 2 g
    // ------------------------------------------------------------------
    $categorie = CategorieAliment::idParNomOuCreer('Catégorie test programme');
    $aliments = [];
    foreach (['Aliment A test' => [200, 10, 30, 5], 'Aliment B test' => [100, 20, 0, 2]] as $nom => [$e, $p, $g, $l]) {
        $a = new Aliment();
        $a->setNom($nom);
        $a->setCategorieId($categorie);
        $a->setRemarque('Aliment fictif pour test automatique.');
        $a->setCreePar($karim->getId());
        $a->setValeur('energie', (float) $e);
        $a->setValeur('proteines', (float) $p);
        $a->setValeur('glucides', (float) $g);
        $a->setValeur('lipides', (float) $l);
        $a->enregistrer();
        $aliments[$nom] = $a;
    }
    $recettes = [];
    foreach (['Plat test programme' => ['Aliment A test', 300, 2], 'Collation test programme' => ['Aliment B test', 100, 1]] as $nom => [$aliment, $quantite, $portions]) {
        $r = new Recette();
        $r->setNom($nom);
        $r->setCategorieId(CategorieRecette::trouverParNom('Plat principal')->getId());
        $r->setNbPortions($portions);
        $r->setAuteurId($karim->getId());
        $r->setIngredients([new Ingredient($aliments[$aliment], $quantite)]);
        $r->enregistrer();
        $recettes[$nom] = Recette::trouverParId($r->getId());
    }
    $plat = $recettes['Plat test programme'];
    $collation = $recettes['Collation test programme'];

    // ==================================================================
    section('RG08 : dates du programme');
    // ==================================================================
    verifierException('date de fin avant la date de début → refusée', DomainException::class,
        fn () => $karim->creerProgramme($yasmine, donnees('Test RG08', 5, 4)));
    $unJour = $karim->creerProgramme($yasmine, donnees('Test un seul jour', 3, 3));
    verifier('date de fin = date de début → acceptée (1 jour, 1 semaine)', $unJour->getNbJours() === 1 && $unJour->getNbSemaines() === 1);
    verifierException('programme de plus de 365 jours → refusé', DomainException::class,
        fn () => $karim->creerProgramme($yasmine, donnees('Test trop long', 0, 365)));
    verifierException('objectif nul ou négatif → refusé', DomainException::class,
        fn () => $karim->creerProgramme($yasmine, donnees('Test objectif', 0, 5, ['energie' => 0.0])));
    verifierException('RG15 : Sarah ne peut pas créer de programme pour la patiente de Karim', DomainException::class,
        fn () => $sarah->creerProgramme($yasmine, donnees('Test accès', 0, 5)));

    // Programme principal du test : 10 jours (semaine 1 complète, semaine 2 de 3 jours).
    $p = $karim->creerProgramme($yasmine, donnees('Test programme', 0, 9, ['energie' => 650.0, 'proteines' => 55.0, 'glucides' => 50.0]));
    verifierEgal('nouveau programme en brouillon', Programme::STATUT_BROUILLON, $p->getStatut());
    verifierEgal('auteur = nutritionniste qui le crée (« Élaboré par »)', $karim->getId(), $p->getAuteurId());
    verifierEgal('10 jours → 2 semaines', 2, $p->getNbSemaines());
    $semaines = $p->getSemaines();
    $d0 = new DateTimeImmutable(jour(0));
    verifierEgal('libellé de la semaine 1', 'Semaine 1 — du ' . $d0->format('d/m') . ' au ' . $d0->modify('+6 days')->format('d/m'), $semaines[1]['libelle']);
    verifierEgal('la semaine 2 (incomplète) s\'arrête à la date de fin', jour(9), $semaines[2]['fin']);
    verifierEgal('getJoursSemaine(2) : 7 dates, dont 4 après la fin', 4, count(array_filter($p->getJoursSemaine(2), fn ($d) => !$p->contientDate($d))));
    verifierEgal('numeroSemaineDe(jour 8) = 2', 2, $p->numeroSemaineDe(jour(8)));

    verifierException('repas avant la date de début → refusé', DomainException::class, fn () => $p->ajouterRepas(jour(-1), 'dejeuner', $plat, 1.0));
    verifierException('repas après la date de fin → refusé', DomainException::class, fn () => $p->ajouterRepas(jour(10), 'dejeuner', $plat, 1.0));
    verifierException('type de repas inconnu → refusé', DomainException::class, fn () => $p->ajouterRepas(jour(1), 'gouter', $plat, 1.0));

    // ==================================================================
    section('RG14 : portions entre 0,5 et 5, par pas de 0,5');
    // ==================================================================
    foreach ([0.0, 0.25, 1.3, 5.5, -1.0] as $mauvais) {
        verifierException("ajout avec $mauvais portion(s) → refusé", DomainException::class, fn () => $p->ajouterRepas(jour(5), 'diner', $plat, $mauvais));
    }
    verifier('0,5 ; 1 ; 2,5 et 5 sont valides', RepasProgramme::portionsValides(0.5) && RepasProgramme::portionsValides(1.0)
        && RepasProgramme::portionsValides(2.5) && RepasProgramme::portionsValides(5.0));
    verifierEgal('choix proposés : 0,5 à 5 (10 valeurs)', 10, count(RepasProgramme::choixPortions()));
    $r = $p->ajouterRepas(jour(5), 'diner', $plat, 0.5)['repas'];
    verifierException('modifierPortions(0,75) → refusé', DomainException::class, fn () => $r->modifierPortions(0.75));
    $r->modifierPortions(5.0);
    verifierEgal('modifierPortions(5) accepté', 5.0, RepasProgramme::trouverParId($r->getId())->getNbPortions());
    $r->modifierRemarque('  sans pain  ');
    verifierEgal('remarque enregistrée (espaces retirés)', 'sans pain', RepasProgramme::trouverParId($r->getId())->getRemarque());
    $r->retirer();
    verifier('retirer() supprime le repas', RepasProgramme::trouverParId($r->getId()) === null);

    // ==================================================================
    section('RG16 : une recette au plus une fois par case');
    // ==================================================================
    $res = $p->ajouterRepas(jour(6), 'dejeuner', $plat, 1.0);
    verifier('premier ajout : nouvelle ligne (pas de fusion)', !$res['fusion']);
    $res = $p->ajouterRepas(jour(6), 'dejeuner', $plat, 1.5);
    verifier('même recette dans la même case : fusion', $res['fusion'] && !$res['plafonne']);
    verifierEgal('… portions additionnées : 1 + 1,5 = 2,5', 2.5, $res['repas']->getNbPortions());
    verifierEgal('… une seule ligne dans la case', 1, compterRepas($db, $p->getId(), 'date_repas = ? AND type_repas = ?', [jour(6), 'dejeuner']));
    $res = $p->ajouterRepas(jour(6), 'dejeuner', $plat, 3.0);
    verifier('2,5 + 3 = 5,5 → plafonné à 5 (RG14), signalé', $res['plafonne'] && $res['repas']->getNbPortions() === 5.0);
    $p->ajouterRepas(jour(6), 'diner', $plat, 1.0);
    verifierEgal('même recette dans une AUTRE case : nouvelle ligne', 2, compterRepas($db, $p->getId(), 'date_repas = ?', [jour(6)]));
    try {
        $db->exec('SAVEPOINT avant_doublon');
        $db->prepare('INSERT INTO repas_programme (programme_id, date_repas, type_repas, recette_id, nb_portions) VALUES (?, ?, ?, ?, 1)')
            ->execute([$p->getId(), jour(6), 'dejeuner', $plat->getId()]);
        verifier('la base refuse aussi un doublon (clé unique)', false);
    } catch (PDOException $e) {
        $db->exec('ROLLBACK TO SAVEPOINT avant_doublon');
        verifier('la base refuse aussi un doublon (clé unique)', true);
    }

    // ==================================================================
    section('Apports d\'une journée (calculés à la main)');
    // ==================================================================
    // Jour 1 : « Plat » × 1,5 portion au déjeuner + « Collation » × 2 portions en collation.
    //   énergie   : 300 × 1,5 + 100 × 2 = 450 + 200 = 650 kcal
    //   protéines :  15 × 1,5 +  20 × 2 = 22,5 + 40 = 62,5 g
    //   glucides  :  45 × 1,5 +   0 × 2 = 67,5 g
    //   lipides   : 7,5 × 1,5 +   2 × 2 = 11,25 + 4 = 15,25 g
    $p->ajouterRepas(jour(1), 'dejeuner', $plat, 1.5);
    $p->ajouterRepas(jour(1), 'collation', $collation, 2.0);
    $apports = $p->calculerApportsJour(jour(1));
    verifierValeur('énergie du jour = 650 kcal', 650.0, $apports->get('energie'));
    verifierValeur('protéines du jour = 62,5 g', 62.5, $apports->get('proteines'));
    verifierValeur('glucides du jour = 67,5 g', 67.5, $apports->get('glucides'));
    verifierValeur('lipides du jour = 15,25 g', 15.25, $apports->get('lipides'));
    $repasDuJour = $p->getRepasDuJour(jour(1));
    verifierEgal('getRepasDuJour : 2 repas, dans l\'ordre des types', ['dejeuner', 'collation'], array_map(fn ($r) => $r->getTypeRepas(), $repasDuJour));
    verifierValeur('apports d\'un repas = portion × portions prévues (300 × 1,5)', 450.0, $repasDuJour[0]->calculerApports()->get('energie'));

    // ==================================================================
    section('Comparaison aux objectifs (vert ≤ 10 %, orange ≤ 20 %, rouge au-delà)');
    // ==================================================================
    verifierEgal('exactement 10 % au-dessus (110 / 100) → vert', Programme::NIVEAU_VERT, Programme::niveauEcart(110.0, 100.0));
    verifierEgal('exactement 10 % en dessous (90 / 100) → vert', Programme::NIVEAU_VERT, Programme::niveauEcart(90.0, 100.0));
    verifierEgal('10 % avec des décimales (2 200 / 2 000) → vert malgré l\'arrondi binaire', Programme::NIVEAU_VERT, Programme::niveauEcart(2200.0, 2000.0));
    verifierEgal('15 % (115 / 100) → orange', Programme::NIVEAU_ORANGE, Programme::niveauEcart(115.0, 100.0));
    verifierEgal('15 % en dessous (85 / 100) → orange', Programme::NIVEAU_ORANGE, Programme::niveauEcart(85.0, 100.0));
    verifierEgal('exactement 20 % (120 / 100) → orange', Programme::NIVEAU_ORANGE, Programme::niveauEcart(120.0, 100.0));
    verifierEgal('25 % (125 / 100) → rouge', Programme::NIVEAU_ROUGE, Programme::niveauEcart(125.0, 100.0));
    verifierEgal('25 % en dessous (75 / 100) → rouge', Programme::NIVEAU_ROUGE, Programme::niveauEcart(75.0, 100.0));
    verifierEgal('pas d\'objectif → neutre', Programme::NIVEAU_NEUTRE, Programme::niveauEcart(75.0, null));
    verifierEgal('valeur inconnue avec objectif → comptée 0 → rouge', Programme::NIVEAU_ROUGE, Programme::niveauEcart(null, 100.0));

    // Objectifs du programme : 650 kcal, 55 g de protéines, 50 g de glucides, lipides sans objectif.
    $c = $p->comparerAuxObjectifs(jour(1));
    verifierEgal('énergie 650 / 650 → vert', Programme::NIVEAU_VERT, $c['energie']['niveau']);
    verifierValeur('… ratio 1', 1.0, $c['energie']['ratio']);
    verifierEgal('protéines 62,5 / 55 (+13,6 %) → orange', Programme::NIVEAU_ORANGE, $c['proteines']['niveau']);
    verifierValeur('… écart 0,1364', 7.5 / 55, $c['proteines']['ecart']);
    verifierEgal('glucides 67,5 / 50 (+35 %) → rouge', Programme::NIVEAU_ROUGE, $c['glucides']['niveau']);
    verifierEgal('lipides sans objectif → neutre', Programme::NIVEAU_NEUTRE, $c['lipides']['niveau']);
    verifier('… mais la valeur est donnée (15,25 g)', abs($c['lipides']['valeur'] - 15.25) < TOLERANCE && $c['lipides']['ratio'] === null);
    verifierEgal('jour sans aucun repas → neutre', Programme::NIVEAU_NEUTRE, $p->comparerAuxObjectifs(jour(2))['energie']['niveau']);

    // ==================================================================
    section('Copier un jour : « ajouter » et « remplacer »');
    // ==================================================================
    // Jour 3 contient déjà : Collation × 1 en collation, Plat × 1 au dîner.
    $p->ajouterRepas(jour(3), 'collation', $collation, 1.0);
    $p->ajouterRepas(jour(3), 'diner', $plat, 1.0);
    $bilan = $p->copierJour(jour(1), [jour(3)], Programme::MODE_AJOUTER);
    verifierEgal('ajouter : 1 copié (plat du déjeuner), 1 doublon ignoré (collation, RG16)',
        ['copies' => 1, 'doublons' => 1, 'hors_dates' => 0, 'retires' => 0, 'verrouilles' => 0], $bilan);
    verifierEgal('… le jour 3 a maintenant 3 repas', 3, compterRepas($db, $p->getId(), 'date_repas = ?', [jour(3)]));
    $collationJour3 = array_values(array_filter($p->getRepasDuJour(jour(3)), fn ($r) => $r->getTypeRepas() === 'collation'))[0];
    verifierEgal('… la collation existante garde ses portions (1, non écrasée)', 1.0, $collationJour3->getNbPortions());

    $p->ajouterRepas(jour(4), 'petit_dejeuner', $collation, 1.0);
    $bilan = $p->copierJour(jour(1), [jour(4), jour(5)], Programme::MODE_REMPLACER);
    verifierEgal('remplacer vers 2 dates : 4 copiés, 1 retiré', ['copies' => 4, 'doublons' => 0, 'hors_dates' => 0, 'retires' => 1, 'verrouilles' => 0], $bilan);
    verifierEgal('… le jour 4 est une copie exacte du jour 1 (2 repas)', 2, compterRepas($db, $p->getId(), 'date_repas = ?', [jour(4)]));
    verifierEgal('… le petit-déjeuner du jour 4 a disparu', 0, compterRepas($db, $p->getId(), 'date_repas = ? AND type_repas = ?', [jour(4), 'petit_dejeuner']));
    verifierValeur('… et ses apports sont ceux du jour 1 (650 kcal)', 650.0, $p->calculerApportsJour(jour(4))->get('energie'));

    $bilan = $p->copierJour(jour(1), [jour(12), jour(1)], Programme::MODE_AJOUTER);
    verifierEgal('cible hors des dates : ignorée et comptée (2 repas) ; cible = source : ignorée', ['copies' => 0, 'doublons' => 0, 'hors_dates' => 2, 'retires' => 0, 'verrouilles' => 0], $bilan);
    verifierEgal('… aucun repas créé hors des dates du programme', 0, compterRepas($db, $p->getId(), 'date_repas NOT BETWEEN ? AND ?', [jour(0), jour(9)]));
    verifierException('mode inconnu → refusé', DomainException::class, fn () => $p->copierJour(jour(1), [jour(2)], 'fusionner'));

    // ==================================================================
    section('Copier une semaine (vers la dernière semaine, incomplète)');
    // ==================================================================
    $p->viderJour(jour(5));
    $p->viderJour(jour(6));
    // Semaine 1 : jours 0 à 6. Les jours 1, 3 et 4 ont des repas (2 + 3 + 2 = 7) ; on ajoute 1 repas au jour 0.
    $p->ajouterRepas(jour(0), 'petit_dejeuner', $collation, 1.0);
    $avant = compterRepas($db, $p->getId());
    // Semaine 2 : jours 7, 8, 9 seulement (les 4 jours suivants sont après la fin).
    //   jour 0 → jour 7 : 1 repas copié ; jour 1 → jour 8 : 2 copiés ; jour 2 → jour 9 : rien
    //   jours 3, 4 (5 repas) → jours 10, 11 : hors des dates, ignorés et comptés ; jours 5, 6 : vides.
    $bilan = $p->copierSemaine(1, 2, Programme::MODE_AJOUTER);
    verifierEgal('bilan : 3 copiés, 5 hors des dates', ['copies' => 3, 'doublons' => 0, 'hors_dates' => 5, 'retires' => 0, 'verrouilles' => 0], $bilan);
    verifierEgal('… 3 repas de plus au total', $avant + 3, compterRepas($db, $p->getId()));
    verifierEgal('… aucun repas après la date de fin (RG08)', 0, compterRepas($db, $p->getId(), 'date_repas > ?', [jour(9)]));
    $bilan = $p->copierSemaine(1, 2, Programme::MODE_AJOUTER);
    verifierEgal('même copie une 2e fois : 3 doublons ignorés (RG16)', ['copies' => 0, 'doublons' => 3, 'hors_dates' => 5, 'retires' => 0, 'verrouilles' => 0], $bilan);
    $bilan = $p->copierSemaine(1, 2, Programme::MODE_REMPLACER);
    verifierEgal('mode remplacer : 3 retirés puis 3 copiés', ['copies' => 3, 'doublons' => 0, 'hors_dates' => 5, 'retires' => 3, 'verrouilles' => 0], $bilan);
    verifierException('copier une semaine sur elle-même → refusé', DomainException::class, fn () => $p->copierSemaine(1, 1, Programme::MODE_AJOUTER));
    verifierException('semaine inexistante → refusé', DomainException::class, fn () => $p->copierSemaine(1, 3, Programme::MODE_AJOUTER));

    section('Vider un jour');
    verifierEgal('viderJour(jour 3) retire 3 repas', ['retires' => 3, 'verrouilles' => 0], $p->viderJour(jour(3)));
    verifierEgal('… le jour est vide', 0, compterRepas($db, $p->getId(), 'date_repas = ?', [jour(3)]));
    verifierException('vider une date hors du programme → refusé', DomainException::class, fn () => $p->viderJour(jour(20)));

    // ==================================================================
    section('RG17 : un repas déjà suivi par le patient est verrouillé');
    // ==================================================================
    // Jour 2 (vide jusqu'ici) : plat au déjeuner et collation en collation (suivis), collation au dîner (libre).
    $p->ajouterRepas(jour(2), 'dejeuner', $plat, 1.0);
    $p->ajouterRepas(jour(2), 'collation', $collation, 1.0);
    $p->ajouterRepas(jour(2), 'diner', $collation, 1.0);
    $parType = [];
    foreach ($p->getRepasDuJour(jour(2)) as $r) {
        $parType[$r->getTypeRepas()] = $r->getId();
    }
    // Suivis écrits directement en base : ce test ne porte que sur l'éditeur du nutritionniste.
    $ajoutSuivi = $db->prepare('INSERT INTO suivi_repas (repas_programme_id, statut, commentaire) VALUES (?, ?, ?)');
    $ajoutSuivi->execute([$parType['dejeuner'], 'realise', null]);
    $ajoutSuivi->execute([$parType['collation'], 'partiel', 'Portion trop grande']);
    $compterSuivis = function () use ($db, $parType): int {
        $q = $db->prepare('SELECT COUNT(*) FROM suivi_repas WHERE repas_programme_id IN (?, ?)');
        $q->execute([$parType['dejeuner'], $parType['collation']]);
        return (int) $q->fetchColumn();
    };

    $suivi = RepasProgramme::trouverParId($parType['dejeuner']);
    verifier('un repas avec un suivi est verrouillé', $suivi->estVerrouille());
    verifierEgal('… son suivi est chargé avec lui (Réalisé)', 'Réalisé', $suivi->getSuivi()?->getLibelleStatut());
    verifier('un repas sans suivi n\'est pas verrouillé', !RepasProgramme::trouverParId($parType['diner'])->estVerrouille());
    $suiviParLaSemaine = array_values(array_filter($p->getRepasSemaine(1), fn ($r) => $r->getId() === $parType['collation']))[0];
    verifierEgal('… le suivi est aussi chargé pour toute une semaine (Partiellement)', 'partiel', $suiviParLaSemaine->getSuivi()?->getStatut());

    verifierException('changer les portions d\'un repas suivi → refusé', DomainException::class, fn () => $suivi->modifierPortions(2.0));
    verifierException('changer sa remarque → refusé', DomainException::class, fn () => $suivi->modifierRemarque('Sans sel'));
    verifierException('le retirer → refusé', DomainException::class, fn () => $suivi->retirer());
    verifierException('ajouter la même recette dans sa case (RG16 : portions augmentées) → refusé', DomainException::class,
        fn () => $p->ajouterRepas(jour(2), 'dejeuner', $plat, 1.0));
    $relu = RepasProgramme::trouverParId($parType['dejeuner']);
    verifier('… le repas est toujours là, avec 1 portion et sans remarque', $relu !== null && $relu->getNbPortions() === 1.0 && $relu->getRemarque() === null);

    verifierEgal('vider le jour : 1 repas retiré, 2 repas suivis conservés', ['retires' => 1, 'verrouilles' => 2], $p->viderJour(jour(2)));
    verifierEgal('… il reste les 2 repas suivis', 2, compterRepas($db, $p->getId(), 'date_repas = ?', [jour(2)]));
    verifierEgal('… et leurs 2 suivis', 2, $compterSuivis());

    // Copie « remplacer » du jour 1 (plat au déjeuner, collation en collation) vers le jour 2 :
    // les 2 repas suivis restent ; le dîner libre ajouté est remplacé ; les 2 recettes du jour 1
    // sont déjà dans les cases suivies → ignorées (RG16).
    $p->ajouterRepas(jour(2), 'diner', $plat, 1.0);
    $bilan = $p->copierJour(jour(1), [jour(2)], Programme::MODE_REMPLACER);
    verifierEgal('copie « remplacer » vers un jour suivi : 1 retiré, 2 suivis conservés, 2 doublons',
        ['copies' => 0, 'doublons' => 2, 'hors_dates' => 0, 'retires' => 1, 'verrouilles' => 2], $bilan);
    verifierEgal('… les 2 suivis sont intacts', 2, $compterSuivis());
    verifierEgal('… les repas suivis gardent leurs portions (1 et 1)', [1.0, 1.0],
        array_map(fn ($r) => $r->getNbPortions(), $p->getRepasDuJour(jour(2))));

    // Remise à zéro du jour 2 pour la suite (suivis effacés directement, réservé au test).
    $db->prepare('DELETE FROM suivi_repas WHERE repas_programme_id IN (?, ?)')->execute([$parType['dejeuner'], $parType['collation']]);
    verifierEgal('sans suivi, le jour se vide de nouveau normalement', ['retires' => 2, 'verrouilles' => 0], $p->viderJour(jour(2)));

    // ==================================================================
    section('RG08 : modification des dates avec des repas planifiés');
    // ==================================================================
    // Repas aux jours 0, 1, 4, 7, 8. Raccourcir le programme à jours 0 → 6 exclurait les jours 7 et 8.
    $horsNouvellesDates = compterRepas($db, $p->getId(), 'date_repas > ?', [jour(6)]);
    try {
        $p->modifier(donnees('Test programme', 0, 6, ['energie' => 650.0]));
        verifier('raccourcir les dates en excluant des repas → refusé', false);
    } catch (DomainException $e) {
        verifier('raccourcir les dates en excluant des repas → refusé', true);
        verifier("… le message indique le nombre de repas ($horsNouvellesDates)", str_contains($e->getMessage(), $horsNouvellesDates . ' repas planifiés seraient'), $e->getMessage());
    }
    verifierEgal('… les dates en base sont inchangées', jour(9), Programme::trouverParId($p->getId())->getDateFin());
    $p->modifier(donnees('Test programme modifié', 0, 13, ['energie' => 700.0]));
    $relu = Programme::trouverParId($p->getId());
    verifier('allonger le programme → accepté (titre, date de fin, objectif)', $relu->getTitre() === 'Test programme modifié'
        && $relu->getDateFin() === jour(13) && $relu->getObjectif('energie') === 700.0 && $relu->getObjectif('proteines') === null);

    // ==================================================================
    section('RG09 : un seul programme actif par patient (à l\'acceptation, phase 8C)');
    // ==================================================================
    $premier = $karim->creerProgramme($yasmine, donnees('Test premier actif', 0, 5));
    $premier = accepterPourTest($premier);
    verifierEgal('acceptation par la patiente → actif', Programme::STATUT_ACTIF, statutEnBase($db, $premier->getId()));
    $concurrent = $p->getProgrammeActifConcurrent();
    verifier('getProgrammeActifConcurrent() annonce le programme qui sera terminé', $concurrent !== null && $concurrent->getId() === $premier->getId());
    $p->proposer();
    $termine = $p->accepter($yasmine, $p->getNumeroTour());
    verifier('accepter() renvoie le programme terminé', $termine !== null && $termine->getId() === $premier->getId());
    verifierEgal('… l\'ancien programme actif est terminé', Programme::STATUT_TERMINE, statutEnBase($db, $premier->getId()));
    verifierEgal('… le nouveau est actif', Programme::STATUT_ACTIF, statutEnBase($db, $p->getId()));
    $requete = $db->prepare('SELECT COUNT(*) FROM programme WHERE patient_id = ? AND statut = ?');
    $requete->execute([$yasmine->getId(), Programme::STATUT_ACTIF]);
    verifierEgal('… un seul programme actif pour la patiente', 1, (int) $requete->fetchColumn());
    verifierEgal('Patient::getProgrammeActif()', $p->getId(), $yasmine->getProgrammeActif()?->getId());
    verifier('Patient::getHistorique() contient l\'ancien', in_array($premier->getId(), array_map(fn ($x) => $x->getId(), $yasmine->getHistorique()), true));
    verifierException('accepter un programme déjà actif → refusé', DomainException::class, fn () => $p->accepter($yasmine, $p->getNumeroTour()));
    $passe = $karim->creerProgramme($yasmine, donnees('Test passé', -20, -1));
    $passe->ajouterRepas(jour(-5), 'diner', $plat, 1.0);
    verifierException('proposer un brouillon dont la date de fin est passée → refusé', DomainException::class, fn () => $passe->proposer());

    // ==================================================================
    section('RG10 : fin automatique des programmes dépassés');
    // ==================================================================
    $db->prepare('UPDATE programme SET statut = ?, date_acceptation = ? WHERE id = ?')->execute([Programme::STATUT_ACTIF, jour(-20), $passe->getId()]);   // simulation
    // Programme qui se termine aujourd'hui, pour un autre patient de Karim (Rachid).
    $rachid = Utilisateur::trouverParEmail('r.belkacem@patient.dz');
    $finAujourdhui = $karim->creerProgramme($rachid, donnees('Test fin aujourd\'hui', -5, 0));
    $finAujourdhui = accepterPourTest($finAujourdhui);
    $nb = Programme::mettreAJourStatuts();
    verifier('mettreAJourStatuts() termine au moins le programme dépassé', $nb >= 1);
    verifierEgal('… date de fin hier → terminé', Programme::STATUT_TERMINE, statutEnBase($db, $passe->getId()));
    verifierEgal('… date de fin aujourd\'hui → reste actif', Programme::STATUT_ACTIF, statutEnBase($db, $finAujourdhui->getId()));
    verifierEgal('… un brouillon dépassé reste un brouillon', Programme::STATUT_BROUILLON,
        statutEnBase($db, $karim->creerProgramme($yasmine, donnees('Test brouillon passé', -10, -2))->getId()));

    // ==================================================================
    section('RG11 et programme terminé (historique non modifiable)');
    // ==================================================================
    verifierException('supprimer un programme actif → refusé', DomainException::class, fn () => $p->supprimer());
    verifierException('supprimer un programme terminé → refusé', DomainException::class, fn () => Programme::trouverParId($premier->getId())->supprimer());
    $termineRelu = Programme::trouverParId($premier->getId());
    verifier('un programme terminé n\'est pas modifiable', !$termineRelu->estModifiable());
    verifierException('… ajout d\'un repas refusé', DomainException::class, fn () => $termineRelu->ajouterRepas(jour(1), 'diner', $plat, 1.0));
    verifierException('… modification des informations refusée', DomainException::class, fn () => $termineRelu->modifier(donnees('X', 0, 5)));
    verifierException('… copie refusée', DomainException::class, fn () => $termineRelu->copierJour(jour(1), [jour(2)], Programme::MODE_AJOUTER));
    verifierException('terminer un brouillon → refusé', DomainException::class, fn () => $unJour->terminer());
    $brouillon = $karim->creerProgramme($yasmine, donnees('Test brouillon à supprimer', 0, 3));
    $brouillon->ajouterRepas(jour(1), 'diner', $plat, 1.0);
    $idRepas = $brouillon->getRepasDuJour(jour(1))[0]->getId();
    $brouillon->supprimer();
    verifier('supprimer un brouillon → accepté', Programme::trouverParId($brouillon->getId()) === null);
    verifier('… ses repas sont supprimés en cascade', RepasProgramme::trouverParId($idRepas) === null);
    verifierException('RG05 : une recette planifiée ne peut pas être supprimée', DomainException::class, fn () => $plat->supprimer());

    // ==================================================================
    section('RG15 : accès par le nutritionniste ACTUEL du patient');
    // ==================================================================
    verifier('Karim (référent) gère le patient du programme', $karim->peutGererPatient($p->getPatient()));
    verifier('Sarah n\'y a pas accès', !$sarah->peutGererPatient($p->getPatient()));
    verifier('le chef a accès', $chef->peutGererPatient($p->getPatient()));
    $idsKarim = fn () => array_map(fn ($x) => $x->getId(), Utilisateur::trouverParId($karim->getId())->getProgrammes('Test', null, null, 1));
    verifier('la liste de Karim contient le programme', in_array($p->getId(), $idsKarim(), true));
    $chef->reaffecterPatient($yasmine, $sarah);
    $relu = Programme::trouverParId($p->getId());
    verifier('après réaffectation à Sarah : Sarah a accès', $sarah->peutGererPatient($relu->getPatient()));
    verifier('… Karim (auteur du programme) n\'a plus accès', !$karim->peutGererPatient($relu->getPatient()));
    verifierEgal('… l\'auteur reste Karim (« Élaboré par »)', $karim->getId(), $relu->getAuteurId());
    verifier('… le programme quitte la liste de Karim', !in_array($p->getId(), $idsKarim(), true));
    verifier('… et apparaît dans celle de Sarah', in_array($p->getId(), array_map(fn ($x) => $x->getId(), $sarah->getProgrammes('Test', null, null, 1)), true));
    verifier('le chef voit les programmes de toute la clinique', $chef->compterProgrammes('', null, null) >= $sarah->compterProgrammes('', null, null) + 1);

    // ==================================================================
    section('Recherche de recettes par apports par portion (fenêtre d\'ajout, phase 7 : rechercherParCriteres)');
    // ==================================================================
    $noms = fn (array $criteres) => array_map(fn (array $r) => $r['nom'],
        Recette::rechercherParCriteres(['texte' => 'test programme'] + $criteres, 'nom', 1, 30));
    verifierEgal('« test programme » sans filtre : 2 recettes, triées par nom',
        ['Collation test programme', 'Plat test programme'], $noms([]));
    verifierEgal('énergie max. 150 kcal/portion : seulement la collation (100 kcal)',
        ['Collation test programme'], $noms(['energie_max' => 150.0]));
    verifierEgal('énergie max. 300 kcal : les deux (300 inclus)', 2, count($noms(['energie_max' => 300.0])));
    verifierEgal('protéines min. 18 g/portion : seulement la collation (20 g)',
        ['Collation test programme'], $noms(['proteines_min' => 18.0]));
    verifierEgal('protéines min. 15 g : les deux (15 inclus)', 2, count($noms(['proteines_min' => 15.0])));
    verifierEgal('filtres combinés impossibles : aucune', [], $noms(['energie_max' => 150.0, 'proteines_min' => 25.0]));
} finally {
    $db->rollBack();
}

resume();
