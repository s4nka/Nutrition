<?php

/**
 * Tests du suivi des repas (phase 6) : RG12, RG13 (cas calculé à la main), taux par semaine,
 * repas non réalisés, commentaires, ingrédients ajustés à la portion du patient,
 * visibilité des programmes pour le patient, RG17 après un suivi.
 *
 * Aliments et recettes FICTIFS aux valeurs simples. Tout se passe dans une transaction
 * annulée à la fin : la base n'est pas modifiée. Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_suivi.php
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
use App\Models\SuiviRepas;
use App\Models\Utilisateur;

const TOLERANCE = 0.000001;

function verifierProche(string $description, float $attendu, float $obtenu): void
{
    verifier($description, abs($attendu - $obtenu) < TOLERANCE, 'attendu ' . $attendu . ', obtenu ' . $obtenu);
}

/** Date relative à aujourd'hui (AAAA-MM-JJ). */
function jour(int $decalage): string
{
    return (new DateTimeImmutable('today'))->modify(($decalage >= 0 ? '+' : '') . $decalage . ' days')->format('Y-m-d');
}

/** Enregistre un suivi comme le fait le contrôleur (statut, commentaire facultatif). */
function suivre(RepasProgramme $repas, Programme $programme, string $statut, ?string $commentaire = null): SuiviRepas
{
    $suivi = SuiviRepas::pour($repas, $statut);
    $suivi->setStatut($statut);
    if ($commentaire !== null) {
        $suivi->setCommentaire($commentaire);
    }
    $suivi->enregistrer($repas, $programme);
    return $suivi;
}

$db = Database::getConnexion();
$db->beginTransaction();

try {
    $karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $yasmine = Utilisateur::trouverParEmail('y.boudiaf@patient.dz');   // patiente de Karim
    $rachid = Utilisateur::trouverParEmail('r.belkacem@patient.dz');   // autre patient de Karim

    // ------------------------------------------------------------------
    // Données fictives
    //   Aliment A suivi : 100 kcal / 100 g ; Aliment B suivi : 50 kcal / 100 g
    //   « Plat test suivi » : 200 g de A + 100 g de B, pour 4 portions
    // ------------------------------------------------------------------
    $categorie = CategorieAliment::idParNomOuCreer('Catégorie test suivi');
    $aliments = [];
    foreach (['Aliment A suivi' => 100, 'Aliment B suivi' => 50] as $nom => $energie) {
        $a = new Aliment();
        $a->setNom($nom);
        $a->setCategorieId($categorie);
        $a->setRemarque('Aliment fictif pour test automatique.');
        $a->setCreePar($karim->getId());
        $a->setValeur('energie', (float) $energie);
        $a->enregistrer();
        $aliments[$nom] = $a;
    }
    $recette = new Recette();
    $recette->setNom('Plat test suivi');
    $recette->setCategorieId(CategorieRecette::trouverParNom('Plat principal')->getId());
    $recette->setNbPortions(4);
    $recette->setAuteurId($karim->getId());
    $recette->setIngredients([new Ingredient($aliments['Aliment A suivi'], 200.0), new Ingredient($aliments['Aliment B suivi'], 100.0, 1)]);
    $recette->enregistrer();
    $plat = Recette::trouverParId($recette->getId());

    // ==================================================================
    section('Ingrédients ajustés à la portion du patient (getIngredientsAjustes)');
    // ==================================================================
    // Recette pour 4 portions, patient 1,5 portion → facteur 1,5 / 4 = 0,375
    //   A : 200 × 0,375 = 75 g ; B : 100 × 0,375 = 37,5 g
    $repasEnMemoire = new RepasProgramme(0, jour(0), 'diner', $plat, 1.5);
    $ajustes = $repasEnMemoire->getIngredientsAjustes();
    verifierEgal('2 ingrédients', 2, count($ajustes));
    verifierProche('A : 200 g × 1,5 / 4 = 75 g', 75.0, $ajustes[0]->getQuantite());
    verifierProche('B : 100 g × 1,5 / 4 = 37,5 g', 37.5, $ajustes[1]->getQuantite());
    verifierEgal('… les aliments sont conservés', 'Aliment A suivi', $ajustes[0]->getAliment()->getNom());
    verifierProche('… la recette n\'est pas modifiée (200 g)', 200.0, $plat->getIngredients()[0]->getQuantite());
    // Cohérence avec le calcul du repas : (200 × 1 + 100 × 0,5) ÷ 4 × 1,5 = 250 ÷ 4 × 1,5 = 93,75 kcal
    $somme = array_reduce($ajustes, fn (float $t, Ingredient $i) => $t + $i->calculerApports()->get('energie'), 0.0);
    verifierProche('somme des apports des ingrédients ajustés = apports du repas (93,75 kcal)', 93.75, $somme);
    verifierProche('… = calculerApports() du repas', $repasEnMemoire->calculerApports()->get('energie'), $somme);

    // ==================================================================
    section('RG13 : formule du taux d\'adhésion');
    // ==================================================================
    verifierProche('10 prévus, 6 réalisés, 2 partiels → (6 + 0,5 × 2) ÷ 10 = 70 %', 0.70, Programme::tauxAdhesion(10, 6, 2));
    verifierProche('aucun repas prévu → 0 %', 0.0, Programme::tauxAdhesion(0, 0, 0));
    verifierProche('4 prévus, 4 réalisés → 100 %', 1.0, Programme::tauxAdhesion(4, 4, 0));
    verifierProche('3 prévus, 0 réalisé, 3 partiels → 50 %', 0.5, Programme::tauxAdhesion(3, 0, 3));

    // ------------------------------------------------------------------
    // Programme de Yasmine du jour −9 au jour +5 (15 jours, semaines : −9…−3 / −2…+4 / +5).
    // Un plat au déjeuner chaque jour du jour −9 au jour +3.
    // ------------------------------------------------------------------
    $p = $karim->creerProgramme($yasmine, ['titre' => 'Test suivi', 'date_debut' => jour(-9), 'date_fin' => jour(5), 'objectifs' => []]);
    for ($i = -9; $i <= 3; $i++) {
        $p->ajouterRepas(jour($i), 'dejeuner', $plat, 1.0);
    }
    $repasDu = function (int $i) use ($p): RepasProgramme {
        return $p->getRepasDuJour(jour($i))[0];
    };

    // ==================================================================
    section('RG12 : quand le patient peut-il renseigner un repas ?');
    // ==================================================================
    verifier('programme en brouillon : repas d\'hier non saisissable', !$repasDu(-1)->estSaisissable($p));
    verifierException('… enregistrer() refusé', DomainException::class, fn () => suivre($repasDu(-1), $p, 'realise'));
    $p = accepterPourTest($p);   // acceptation (phase 8C) ; l'ancien programme actif de Yasmine est terminé (RG09), annulé à la fin du test
    verifier('programme actif : repas d\'hier saisissable', $repasDu(-1)->estSaisissable($p));
    verifier('… repas d\'aujourd\'hui saisissable', $repasDu(0)->estSaisissable($p));
    verifier('… repas de demain NON saisissable', !$repasDu(1)->estSaisissable($p));
    verifierException('repas futur (demain) → refusé', DomainException::class, fn () => suivre($repasDu(1), $p, 'realise'));
    verifier('… avec un message qui donne la date', str_contains((string) $repasDu(1)->raisonNonSaisissable($p), 'prévu le'));
    verifierException('statut inconnu → refusé', DomainException::class, fn () => suivre($repasDu(-1), $p, 'mange'));
    verifierException('commentaire de plus de 500 caractères → refusé', DomainException::class,
        fn () => suivre($repasDu(-1), $p, 'realise', str_repeat('a', 501)));
    $nbSuivis = (int) $db->query('SELECT COUNT(*) FROM suivi_repas s JOIN repas_programme rp ON rp.id = s.repas_programme_id WHERE rp.programme_id = ' . $p->getId())->fetchColumn();
    verifierEgal('… aucun suivi enregistré par ces tentatives', 0, $nbSuivis);

    // ==================================================================
    section('RG13 : taux d\'adhésion calculé à la main');
    // ==================================================================
    verifierProche('10 repas prévus jusqu\'à aujourd\'hui, aucun suivi → 0 %', 0.0, $p->calculerTauxAdhesion());
    verifierEgal('… 10 prévus (les 3 repas futurs ne comptent pas)', 10, $p->getStatistiquesSuivi()['prevus']);

    // Jours −9 à 0 : R R R R P N R | R P (sans suivi)
    $statuts = [-9 => 'realise', -8 => 'realise', -7 => 'realise', -6 => 'realise', -5 => 'partiel', -4 => 'non_realise',
        -3 => 'realise', -2 => 'realise', -1 => 'partiel'];
    $commentaires = [-5 => 'Portion un peu trop copieuse', -4 => 'Remplacé par une salade'];
    foreach ($statuts as $i => $statut) {
        suivre($repasDu($i), $p, $statut, $commentaires[$i] ?? null);
    }
    // 10 prévus : 6 réalisés, 2 partiels, 1 non réalisé, 1 sans suivi (aujourd'hui)
    //   taux = (6 + 0,5 × 2) ÷ 10 = 7 ÷ 10 = 70 %
    $stats = $p->getStatistiquesSuivi();
    verifierEgal('comptes : 10 prévus, 6 réalisés, 2 partiels, 1 non réalisé, 1 sans suivi',
        ['prevus' => 10, 'realises' => 6, 'partiels' => 2, 'non_realises' => 1, 'sans_suivi' => 1],
        array_intersect_key($stats, array_flip(['prevus', 'realises', 'partiels', 'non_realises', 'sans_suivi'])));
    verifierProche('taux d\'adhésion = 70 %', 0.70, $p->calculerTauxAdhesion());
    // Semaine 1 (jours −9 à −3) : R R R R P N R → (5 + 0,5) ÷ 7 = 0,785714…
    verifierProche('semaine 1 : (5 + 0,5) ÷ 7 = 78,57 %', 5.5 / 7, $p->calculerTauxAdhesionSemaine(1));
    // Semaine 2 (jours −2 à +4), jusqu'à aujourd'hui : R P (sans suivi) → (1 + 0,5) ÷ 3 = 50 %
    verifierProche('semaine 2 (jusqu\'à aujourd\'hui) : (1 + 0,5) ÷ 3 = 50 %', 0.5, $p->calculerTauxAdhesionSemaine(2));
    verifierProche('semaine 3 (pas commencée) : 0 %', 0.0, $p->calculerTauxAdhesionSemaine(3));

    // Modification d'un suivi : une seule ligne par repas, le commentaire est conservé.
    $suiviModifie = suivre($repasDu(-5), $p, 'realise');
    $q = $db->prepare('SELECT COUNT(*) FROM suivi_repas WHERE repas_programme_id = ?');
    $q->execute([$repasDu(-5)->getId()]);
    verifierEgal('modifier un suivi : toujours une seule ligne (clé unique)', 1, (int) $q->fetchColumn());
    verifierEgal('… le commentaire déjà saisi est conservé', 'Portion un peu trop copieuse', $repasDu(-5)->getSuivi()?->getCommentaire());
    verifierEgal('… nouveau statut « Réalisé »', 'Réalisé', $suiviModifie->getLibelleStatut());
    verifierProche('… taux : (7 + 0,5 × 1) ÷ 10 = 75 %', 0.75, $p->calculerTauxAdhesion());
    suivre($repasDu(-5), $p, 'partiel', '');   // commentaire vidé
    verifier('un commentaire vide efface le commentaire', $repasDu(-5)->getSuivi()?->getCommentaire() === null);
    suivre($repasDu(-5), $p, 'partiel', 'Portion un peu trop copieuse');
    verifierProche('retour à 70 %', 0.70, $p->calculerTauxAdhesion());

    // ==================================================================
    section('Repas non réalisés et commentaires');
    // ==================================================================
    $nonRealises = $p->getRepasNonRealises();
    verifierEgal('2 repas non réalisés : aujourd\'hui (sans suivi) puis jour −4 (non réalisé)',
        [jour(0), jour(-4)], array_map(fn (RepasProgramme $r) => $r->getDateRepas(), $nonRealises));
    verifier('… le premier n\'a pas de suivi, le second est « Non réalisé »',
        $nonRealises[0]->getSuivi() === null && $nonRealises[1]->getSuivi()?->getStatut() === 'non_realise');
    // Dates de saisie fixées pour vérifier l'ordre (le plus récent d'abord).
    $db->prepare('UPDATE suivi_repas SET date_saisie = ? WHERE repas_programme_id = ?')->execute([jour(-4) . ' 21:00:00', $repasDu(-4)->getId()]);
    $db->prepare('UPDATE suivi_repas SET date_saisie = ? WHERE repas_programme_id = ?')->execute([jour(-5) . ' 14:00:00', $repasDu(-5)->getId()]);
    verifierEgal('commentaires du plus récent au plus ancien', ['Remplacé par une salade', 'Portion un peu trop copieuse'],
        array_map(fn (RepasProgramme $r) => $r->getSuivi()->getCommentaire(), $p->getCommentaires()));
    $derniers = SuiviRepas::derniersParPatient([$yasmine->getId(), $rachid->getId()]);
    verifier('dernier suivi par patient : présent pour Yasmine', isset($derniers[$yasmine->getId()]));

    // ==================================================================
    section('RG17 : un repas suivi est verrouillé pour le nutritionniste');
    // ==================================================================
    verifier('le repas d\'hier (suivi) est verrouillé', $repasDu(-1)->estVerrouille());
    verifier('le repas d\'aujourd\'hui (sans suivi) ne l\'est pas', !$repasDu(0)->estVerrouille());
    verifierException('le retirer → refusé', DomainException::class, fn () => $repasDu(-1)->retirer());

    // ==================================================================
    section('Visibilité pour le patient');
    // ==================================================================
    verifier('Yasmine peut consulter son programme actif', $yasmine->peutConsulterProgramme($p));
    verifier('Rachid ne peut pas consulter le programme de Yasmine', !$rachid->peutConsulterProgramme($p));
    $brouillon = $karim->creerProgramme($yasmine, ['titre' => 'Test brouillon suivi', 'date_debut' => jour(10), 'date_fin' => jour(20), 'objectifs' => []]);
    verifier('Yasmine ne voit pas un brouillon qui lui est destiné', !$yasmine->peutConsulterProgramme($brouillon));

    // ==================================================================
    section('RG12 : programme terminé');
    // ==================================================================
    $p->terminer();
    $termine = Programme::trouverParId($p->getId());
    verifierException('suivi d\'un programme terminé → refusé', DomainException::class, fn () => suivre($repasDu(0), $termine, 'realise'));
    verifier('… message « terminé »', str_contains((string) $repasDu(0)->raisonNonSaisissable($termine), 'terminé'));
    verifier('Yasmine peut encore consulter le programme terminé (historique)', $yasmine->peutConsulterProgramme($termine));
    verifierProche('le taux d\'un programme terminé reste calculé (70 %)', 0.70, $termine->calculerTauxAdhesion());

    // ==================================================================
    section('Programme sans aucun repas');
    // ==================================================================
    $vide = $karim->creerProgramme($rachid, ['titre' => 'Test vide', 'date_debut' => jour(-3), 'date_fin' => jour(3), 'objectifs' => []]);
    verifierProche('aucun repas planifié → taux 0 %', 0.0, $vide->calculerTauxAdhesion());
    verifierEgal('… aucun repas non réalisé', [], $vide->getRepasNonRealises());
} finally {
    $db->rollBack();
}

resume();
