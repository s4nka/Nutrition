<?php

/**
 * Programmes alimentaires de démonstration (cahier des charges §8.3) — ligne de commande.
 *
 * Utilisation : C:\wamp64\bin\php\php8.3.28\php.exe database/seed_programmes_demo.php
 * Prérequis   : installer.php --demo (comptes et patients), import_ciqual.php,
 *               puis seed_recettes_algeriennes.php (les repas utilisent ces recettes).
 *
 * Crée, par rapport à la date du jour :
 * - 3 programmes ACTIFS de 3 à 4 semaines, commencés il y a quelques jours
 *   (Yasmine Boudiaf, Rachid Belkacem, Mohamed Cherif) ;
 * - 1 BROUILLON pour Rachid, qui suivra son programme actif (pour montrer RG09 à l'activation) ;
 * - 2 programmes TERMINÉS dans le passé (Lina Hamidi, Fatima Zohra Mansouri).
 *
 * Les programmes et les repas sont créés avec les méthodes métier (creerProgramme(),
 * ajouterRepas(), activer()) : les règles RG08, RG09, RG14 et RG16 s'appliquent.
 * Seul le passage d'un programme passé à « terminé » est écrit directement en SQL :
 * activer() refuse (à juste titre) un programme dont la date de fin est dépassée.
 *
 * Suivi de démonstration (phase 6) : pour les jours passés des programmes actifs et terminés,
 * un suivi réaliste est enregistré (surtout « Réalisé », quelques « Partiellement » et « Non réalisé »,
 * quelques repas sans suivi, des commentaires en français). Aujourd'hui, seul le petit-déjeuner
 * peut être renseigné : le reste de la journée sert à la démonstration de l'espace patient.
 * Le tirage est pseudo-aléatoire mais REPRODUCTIBLE (graine fixe par programme).
 * Le suivi est enregistré avec SuiviRepas::enregistrer(), qui exige un programme actif (RG12) :
 * un programme terminé est donc marqué « terminé » seulement après son suivi.
 *
 * Ré-exécutable : les programmes de démonstration (mêmes patient et titre) sont d'abord supprimés.
 * Les menus sont des exemples plausibles, à faire valider par un professionnel.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script s\'exécute uniquement en ligne de commande.');
}

require dirname(__DIR__) . '/app/demarrage.php';

use App\Core\Database;
use App\Core\Format;
use App\Models\Nutritionniste;
use App\Models\Patient;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\RepasProgramme;
use App\Models\SuiviRepas;
use App\Models\Utilisateur;

// ----------------------------------------------------------------------
// 1. Menus types : une journée = type de repas => [[nom de la recette, portions], …]
//    Les journées d'un programme reprennent ces menus à tour de rôle.
// ----------------------------------------------------------------------

/** Perte de poids (Yasmine, environ 1 400 à 1 700 kcal par jour). */
const MENUS_LEGERS = [
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Chorba de légumes', 1], ['Poulet rôti et légumes', 1]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Salade de crudités', 1], ['Omelette aux légumes', 1]]],
    ['petit_dejeuner' => [['Lben et dattes', 1]], 'dejeuner' => [['Couscous aux légumes et à la viande', 1]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Chorba frik', 1], ['Salade de crudités', 1]]],
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Loubia (haricots blancs en sauce)', 1], ['Kesra (matlouâ)', 0.5]],
        'collation' => [['Lben et dattes', 1]], 'diner' => [['Sardines grillées', 1], ['Hmiss', 1]]],
    ['petit_dejeuner' => [['Baghrir', 1]], 'dejeuner' => [['Riz et poulet grillé', 1]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Harira', 1], ['Salade de crudités', 1]]],
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Tajine zitoune', 1], ['Kesra (matlouâ)', 0.5], ['Salade de crudités', 1]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Lentilles (adès)', 1]]],
    ['petit_dejeuner' => [['Msemen', 1]], 'dejeuner' => [['Dolma (légumes farcis)', 1], ['Kesra (matlouâ)', 0.5]],
        'collation' => [['Lben et dattes', 1]], 'diner' => [['Chorba de légumes', 1], ['Salade composée au thon', 1]]],
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Chakhchoukha', 1]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Chorba beida', 1], ['Salade méchouia', 1]]],
];

/** Prise de masse (Rachid, footballeur, environ 3 000 kcal par jour). */
const MENUS_PRISE_DE_MASSE = [
    ['petit_dejeuner' => [['Mesfouf', 1], ['Lben et dattes', 1]], 'dejeuner' => [['Couscous aux légumes et à la viande', 1.5], ['Salade de crudités', 1]],
        'collation' => [['Café au lait et kesra', 1], ['Fruits de saison', 1]], 'diner' => [['Riz et poulet grillé', 1], ['Lentilles (adès)', 1]]],
    ['petit_dejeuner' => [['Msemen', 1.5], ['Lben et dattes', 1]], 'dejeuner' => [['Rechta', 1.5]],
        'collation' => [['Fruits de saison', 1], ['Bourek à la viande', 1]], 'diner' => [['Poulet rôti et légumes', 1], ['Harira', 1]]],
    ['petit_dejeuner' => [['Café au lait et kesra', 1], ['Omelette aux légumes', 1]], 'dejeuner' => [['Berkoukes', 1.5], ['Salade de crudités', 1]],
        'collation' => [['Lben et dattes', 1], ['Fruits de saison', 1]], 'diner' => [['Tlitli au poulet', 1], ['Chorba frik', 1]]],
    ['petit_dejeuner' => [['Mhadjeb', 1.5], ['Lben et dattes', 1]], 'dejeuner' => [['Riz et poulet grillé', 1.5], ['Salade méchouia', 1]],
        'collation' => [['Fruits de saison', 1], ['Garantita (karantika)', 1]], 'diner' => [['Chtitha djaj', 1], ['Kesra (matlouâ)', 1], ['Lentilles (adès)', 1]]],
];

/** Rééquilibrage, diabète de type 2 (M. Cherif) : peu de sucres rapides, légumineuses et légumes. */
const MENUS_REEQUILIBRAGE = [
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Chorba de légumes', 1], ['Loubia (haricots blancs en sauce)', 1], ['Kesra (matlouâ)', 0.5]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Omelette aux légumes', 1], ['Salade de crudités', 1]]],
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Tajine zitoune', 1], ['Salade de crudités', 1], ['Kesra (matlouâ)', 0.5]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Lentilles (adès)', 1], ['Salade méchouia', 1]]],
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Sardines grillées', 1], ['Salade de crudités', 1], ['Kesra (matlouâ)', 0.5]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Chorba frik', 1], ['Hmiss', 1]]],
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Chtitha djaj', 1], ['Kesra (matlouâ)', 0.5], ['Salade de crudités', 1]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Harira', 1]]],
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Couscous aux légumes et à la viande', 1]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Chorba de légumes', 1], ['Salade composée au thon', 1]]],
];

/** Adolescente sportive (Lina, natation, environ 2 400 kcal) — aucune recette ne contient d'arachides ni de fruits à coque. */
const MENUS_SPORTIVE = [
    ['petit_dejeuner' => [['Café au lait et kesra', 1], ['Fruits de saison', 1]], 'dejeuner' => [['Couscous aux légumes et à la viande', 1], ['Salade de crudités', 1]],
        'collation' => [['Lben et dattes', 1], ['Msemen', 1]], 'diner' => [['Riz et poulet grillé', 1], ['Chorba de légumes', 1]]],
    ['petit_dejeuner' => [['Baghrir', 1.5], ['Lben et dattes', 1]], 'dejeuner' => [['Tlitli au poulet', 1]],
        'collation' => [['Fruits de saison', 1], ['Garantita (karantika)', 1]], 'diner' => [['Harira', 1], ['Omelette aux légumes', 1]]],
    ['petit_dejeuner' => [['Mesfouf', 1]], 'dejeuner' => [['Rechta', 1], ['Salade de crudités', 1]],
        'collation' => [['Lben et dattes', 1]], 'diner' => [['Poulet rôti et légumes', 1], ['Kesra (matlouâ)', 0.5]]],
];

/** Maintien, hypertension (Mme Mansouri) : plats traditionnels, portions modérées. */
const MENUS_MAINTIEN = [
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Chorba de légumes', 1], ['Poulet rôti et légumes', 1]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Lentilles (adès)', 1]]],
    ['petit_dejeuner' => [['Lben et dattes', 1]], 'dejeuner' => [['Dolma (légumes farcis)', 1], ['Kesra (matlouâ)', 0.5]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Chorba frik', 1], ['Salade de crudités', 1]]],
    ['petit_dejeuner' => [['Café au lait et kesra', 1]], 'dejeuner' => [['Mtewem', 1]],
        'collation' => [['Fruits de saison', 1]], 'diner' => [['Chorba beida', 1], ['Salade méchouia', 1]]],
];

// ----------------------------------------------------------------------
// 2. Programmes : dates relatives à aujourd'hui (décalage du début en jours, durée en jours)
//    « remplir » = nombre de jours garnis à partir du début (null = tous).
// ----------------------------------------------------------------------
const PROGRAMMES_DEMO = [
    ['patient' => 'y.boudiaf@patient.dz', 'titre' => 'Perte de poids progressive', 'debut' => -5, 'duree' => 28, 'remplir' => 21,
        'statut' => 'actif', 'menus' => MENUS_LEGERS,
        'objectifs' => ['energie' => 1600, 'proteines' => 80, 'glucides' => 180, 'lipides' => 60],
        'remarques' => 'Objectif : −0,5 kg par semaine. Collation de 16 h pour éviter le grignotage du soir. La semaine 4 reste à préparer (copie de la semaine 3).'],
    ['patient' => 'r.belkacem@patient.dz', 'titre' => 'Prise de masse — saison de football', 'debut' => -3, 'duree' => 21, 'remplir' => null,
        'statut' => 'actif', 'menus' => MENUS_PRISE_DE_MASSE,
        'objectifs' => ['energie' => 3000, 'proteines' => 150, 'glucides' => 380, 'lipides' => 95],
        'remarques' => 'Collation glucidique 1 h 30 avant l\'entraînement. Bien s\'hydrater.'],
    ['patient' => 'r.belkacem@patient.dz', 'titre' => 'Programme d\'intersaison', 'debut' => 18, 'duree' => 14, 'remplir' => 7,
        'statut' => 'brouillon', 'menus' => MENUS_PRISE_DE_MASSE,
        'objectifs' => ['energie' => 2800, 'proteines' => 140, 'glucides' => 340, 'lipides' => 90],
        'remarques' => 'À activer à la fin de la saison (le programme actuel sera alors terminé).'],
    ['patient' => 'm.cherif@patient.dz', 'titre' => 'Rééquilibrage — diabète de type 2', 'debut' => -8, 'duree' => 28, 'remplir' => null,
        'statut' => 'actif', 'menus' => MENUS_REEQUILIBRAGE,
        'objectifs' => ['energie' => 1700, 'proteines' => 80, 'glucides' => 190, 'lipides' => 60],
        'remarques' => 'Répartir les féculents sur les repas, privilégier les légumineuses. Pas de boissons sucrées.'],
    ['patient' => 'l.hamidi@patient.dz', 'titre' => 'Préparation aux compétitions de natation', 'debut' => -42, 'duree' => 28, 'remplir' => null,
        'statut' => 'termine', 'menus' => MENUS_SPORTIVE,
        'objectifs' => ['energie' => 2400, 'proteines' => 95, 'glucides' => 320, 'lipides' => 80],
        'remarques' => 'Allergie aux arachides et fruits à coque : aucune recette n\'en contient.'],
    ['patient' => 'f.mansouri@patient.dz', 'titre' => 'Maintien et réduction du sel', 'debut' => -35, 'duree' => 14, 'remplir' => null,
        'statut' => 'termine', 'menus' => MENUS_MAINTIEN,
        'objectifs' => ['energie' => 1700, 'proteines' => 70, 'glucides' => 200, 'lipides' => 60],
        'remarques' => 'Pas de sel ajouté à table ; épices et herbes à la place.'],
];

// ----------------------------------------------------------------------
// 3. Suivi de démonstration : commentaires possibles selon le statut
// ----------------------------------------------------------------------
const COMMENTAIRES_DEMO = [
    'realise' => ['Très bon, toute la famille a aimé.', 'Préparé avec moins d\'huile.', 'Parfait, bien rassasié(e).'],
    'partiel' => ['Portion un peu trop copieuse.', 'J\'ai laissé la moitié du pain.', 'Pas eu le temps de tout finir.'],
    'non_realise' => ['Remplacé par une salade.', 'Repas pris à l\'extérieur.', 'Pas faim ce soir.'],
];

/** Heure de saisie plausible selon le type de repas (pour des dates de saisie réalistes). */
const HEURES_SAISIE = ['petit_dejeuner' => '09:10:00', 'dejeuner' => '14:05:00', 'collation' => '17:30:00', 'diner' => '21:40:00'];

/**
 * Remplit le suivi des jours passés d'un programme ACTIF (voir l'en-tête du fichier).
 * @return array<string, int> nombre de suivis par statut, repas laissés sans suivi, commentaires
 */
function remplirSuivi(PDO $db, Programme $programme, DateTimeImmutable $aujourdhui): array
{
    mt_srand(crc32($programme->getTitre()));   // même tirage à chaque exécution
    $comptes = ['realise' => 0, 'partiel' => 0, 'non_realise' => 0, 'sans' => 0, 'commentaires' => 0];
    $datation = $db->prepare('UPDATE suivi_repas SET date_saisie = ? WHERE repas_programme_id = ?');
    $fin = min($aujourdhui->format('Y-m-d'), $programme->getDateFin());
    foreach (RepasProgramme::trouverParProgramme($programme->getId(), $programme->getDateDebut(), $fin) as $repas) {
        $estAujourdhui = $repas->getDateRepas() === $aujourdhui->format('Y-m-d');
        if ($estAujourdhui && $repas->getTypeRepas() !== 'petit_dejeuner') {
            continue;   // le reste de la journée est laissé au patient (démonstration)
        }
        $tirage = mt_rand(1, 100);
        $statut = match (true) {
            $tirage <= 74 => SuiviRepas::STATUT_REALISE,
            $tirage <= 86 => SuiviRepas::STATUT_PARTIEL,
            $tirage <= 94 => SuiviRepas::STATUT_NON_REALISE,
            default => null,   // le patient a oublié de renseigner ce repas
        };
        if ($statut === null) {
            $comptes['sans']++;
            continue;
        }
        $suivi = SuiviRepas::pour($repas, $statut);
        // Un commentaire pour environ 1 repas partiel ou non réalisé sur 2, et 1 réalisé sur 15.
        if (mt_rand(1, 100) <= ($statut === SuiviRepas::STATUT_REALISE ? 7 : 50)) {
            $choix = COMMENTAIRES_DEMO[$statut];
            $suivi->setCommentaire($choix[mt_rand(0, count($choix) - 1)]);
            $comptes['commentaires']++;
        }
        $suivi->enregistrer($repas, $programme);
        $datation->execute([$repas->getDateRepas() . ' ' . HEURES_SAISIE[$repas->getTypeRepas()], $repas->getId()]);
        $comptes[$statut]++;
    }
    return $comptes;
}

// ----------------------------------------------------------------------
// 4. Création
// ----------------------------------------------------------------------

function afficher(string $texte): void
{
    echo $texte, PHP_EOL;
}

function arreter(string $message): never
{
    fwrite(STDERR, 'Erreur : ' . $message . PHP_EOL);
    exit(1);
}

/** Recette par son nom exact (mise en cache) ; arrêt si elle n'existe pas. */
function recette(string $nom): Recette
{
    static $cache = [];
    if (!isset($cache[$nom])) {
        $cache[$nom] = Recette::trouverParNom($nom) ?? arreter("recette « $nom » introuvable. Lancez d'abord seed_recettes_algeriennes.php.");
    }
    return $cache[$nom];
}

$db = Database::getConnexion();
$aujourdhui = new DateTimeImmutable('today');
afficher('=== Programmes de démonstration (' . Format::date($aujourdhui) . ') ===');

$db->beginTransaction();
try {
    foreach (PROGRAMMES_DEMO as $d) {
        $patient = Utilisateur::trouverParEmail($d['patient']);
        if (!$patient instanceof Patient) {
            arreter('patient ' . $d['patient'] . ' introuvable. Lancez d\'abord installer.php --demo.');
        }
        $nutritionniste = $patient->getNutritionniste();
        if (!$nutritionniste instanceof Nutritionniste) {
            arreter('nutritionniste de ' . $d['patient'] . ' introuvable.');
        }

        // Ré-exécution : on retire l'ancienne version de ce programme de démonstration
        // (les repas suivent par ON DELETE CASCADE). Réservé aux données de démonstration.
        $db->prepare('DELETE FROM programme WHERE patient_id = ? AND titre = ?')->execute([$patient->getId(), $d['titre']]);

        $debut = $aujourdhui->modify(($d['debut'] >= 0 ? '+' : '') . $d['debut'] . ' days');
        $fin = $debut->modify('+' . ($d['duree'] - 1) . ' days');
        $programme = $nutritionniste->creerProgramme($patient, [
            'titre' => $d['titre'],
            'date_debut' => $debut->format('Y-m-d'),
            'date_fin' => $fin->format('Y-m-d'),
            'objectifs' => $d['objectifs'],
            'remarques' => $d['remarques'],
        ]);

        // Repas : les menus types sont repris à tour de rôle, jour après jour.
        $nbRepas = 0;
        $nbJours = $d['remplir'] ?? $d['duree'];
        for ($i = 0; $i < $nbJours; $i++) {
            $menu = $d['menus'][$i % count($d['menus'])];
            $date = $debut->modify("+$i days")->format('Y-m-d');
            foreach ($menu as $type => $plats) {
                foreach ($plats as [$nom, $portions]) {
                    $programme->ajouterRepas($date, $type, recette($nom), (float) $portions);
                    $nbRepas++;
                }
            }
        }

        $suivi = null;
        if ($d['statut'] === Programme::STATUT_ACTIF) {
            $programme->activer();   // RG09
            $suivi = remplirSuivi($db, $programme, $aujourdhui);
        } elseif ($d['statut'] === Programme::STATUT_TERMINE) {
            // Programme mené à son terme dans le passé (voir l'en-tête du fichier) : il est
            // actif le temps d'enregistrer son suivi (RG12), puis passe à « terminé ».
            $db->prepare('UPDATE programme SET statut = ? WHERE id = ?')->execute([Programme::STATUT_ACTIF, $programme->getId()]);
            $programme = Programme::trouverParId($programme->getId());
            $suivi = remplirSuivi($db, $programme, $aujourdhui);
            $db->prepare('UPDATE programme SET statut = ? WHERE id = ?')->execute([Programme::STATUT_TERMINE, $programme->getId()]);
        }
        afficher(sprintf('%-22s « %s » : %s, du %s au %s, %d repas', $patient->getNomComplet(), $d['titre'],
            Programme::STATUTS[$d['statut']], Format::date($debut), Format::date($fin), $nbRepas));
        if ($suivi !== null) {
            afficher(sprintf('%22s   suivi : %d réalisés, %d partiels, %d non réalisés, %d sans suivi, %d commentaires — adhésion %s',
                '', $suivi['realise'], $suivi['partiel'], $suivi['non_realise'], $suivi['sans'], $suivi['commentaires'],
                Format::pourcentage($programme->calculerTauxAdhesion())));
        }
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    arreter('création interrompue, rien n\'a été enregistré : ' . $e->getMessage());
}
afficher('Terminé.');
