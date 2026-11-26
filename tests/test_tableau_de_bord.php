<?php

/**
 * Tests des tableaux de bord (phase 7, cahier §3.8) : classe TableauDeBord.
 *
 * 1. Périmètre (polymorphisme) : un nutritionniste ne compte que SES patients (RG15),
 *    le chef toute la clinique ; la somme du tableau « par nutritionniste » = la clinique.
 * 2. Cohérence avec Programme : l'adhérence calculée par la requête groupée de TableauDeBord
 *    est égale à la moyenne des Programme::calculerTauxAdhesion() des programmes actifs.
 * 3. Scénario calculé à la main : un patient de test avec un programme actif (5 repas prévus
 *    jusqu'à aujourd'hui, 2 réalisés, 1 partiel → 50 %), qui se termine dans 3 jours, et
 *    2 commentaires ; un second patient sans programme, avec un brouillon.
 * 4. Nombre de requêtes fixe (pas de requête par programme ni par patient).
 *
 * Tout se passe dans une transaction annulée à la fin : la base n'est pas modifiée.
 * Prérequis : installation complète de démonstration (jusqu'à seed_programmes_demo.php).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_tableau_de_bord.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\CategorieRecette;
use App\Models\Patient;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\SuiviRepas;
use App\Models\TableauDeBord;
use App\Models\Utilisateur;

const TOLERANCE = 0.000001;

function jour(int $decalage): string
{
    return (new DateTimeImmutable('today'))->modify(($decalage >= 0 ? '+' : '') . $decalage . ' days')->format('Y-m-d');
}

function proche(?float $a, ?float $b): bool
{
    return ($a === null && $b === null) || ($a !== null && $b !== null && abs($a - $b) < TOLERANCE);
}

/** Moyenne des taux RG13 des programmes actifs (de patients actifs) qui ont déjà des repas prévus, calculée programme par programme. */
function moyenneAttendue(PDO $db, ?int $nutritionnisteId): ?float
{
    $sql = "SELECT pr.id FROM programme pr JOIN patient pa ON pa.utilisateur_id = pr.patient_id
            JOIN utilisateur pu ON pu.id = pa.utilisateur_id WHERE pr.statut = 'actif' AND pu.actif = 1"
        . ($nutritionnisteId === null ? '' : ' AND pa.nutritionniste_id = ' . (int) $nutritionnisteId);
    $taux = [];
    foreach ($db->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $stats = Programme::trouverParId((int) $id)->getStatistiquesSuivi();
        if ($stats['prevus'] > 0) {
            $taux[] = $stats['taux'];
        }
    }
    return $taux === [] ? null : array_sum($taux) / count($taux);
}

function nbRequetes(PDO $db): int
{
    return (int) $db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];
}

$db = Database::getConnexion();
$db->beginTransaction();

try {
    $chef = Utilisateur::trouverParEmail('chef@nutrition.dz');
    $karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $sarah = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');

    // ==================================================================
    section('Périmètre : nutritionniste (ses patients) / chef (toute la clinique)');
    // ==================================================================
    $tbChef = $chef->getTableauDeBord();
    $tbKarim = $karim->getTableauDeBord();
    $tbSarah = $sarah->getTableauDeBord();
    verifier('chef : tableau de bord global (méthode redéfinie dans NutritionnisteChef)', $tbChef->estGlobal());
    verifier('nutritionniste : tableau de bord limité à ses patients', !$tbKarim->estGlobal());
    verifierEgal('Karim : patients actifs = compterPatients() (2 patients de démonstration)', $karim->compterPatients('', true), $tbKarim->compterPatientsActifs());
    // RG22 : une inscription en ligne sans nutritionniste n'est pas encore un patient « suivi ».
    verifierEgal('chef : patients actifs suivis de toute la clinique (sans les inscriptions en attente)',
        $chef->compterPatients('', true) - $chef->compterPatients('', true, Patient::SANS_NUTRITIONNISTE), $tbChef->compterPatientsActifs());
    verifierEgal('Karim : programmes actifs = ceux de ses patients', $karim->compterProgrammes('', 'actif', null), $tbKarim->compterProgrammesActifs());
    verifierEgal('chef : programmes actifs de toute la clinique', $chef->compterProgrammes('', 'actif', null), $tbChef->compterProgrammesActifs());

    $parNutritionniste = $tbChef->getStatistiquesParNutritionniste();
    verifierEgal('somme des patients par nutritionniste = patients de la clinique',
        $tbChef->compterPatientsActifs(), array_sum(array_column($parNutritionniste, 'patients')));
    verifierEgal('somme des programmes actifs par nutritionniste = programmes de la clinique',
        $tbChef->compterProgrammesActifs(), array_sum(array_column($parNutritionniste, 'programmes')));
    $ligneKarim = array_values(array_filter($parNutritionniste, fn (array $n) => $n['id'] === $karim->getId()))[0] ?? null;
    verifier('ligne de Karim = son propre tableau de bord (patients, programmes, adhérence)', $ligneKarim !== null
        && $ligneKarim['patients'] === $tbKarim->compterPatientsActifs()
        && $ligneKarim['programmes'] === $tbKarim->compterProgrammesActifs()
        && proche($ligneKarim['adhesion'], $tbKarim->calculerAdhesionMoyenne()));
    verifier('le chef figure en tête du tableau, marqué « chef »', ($parNutritionniste[0]['chef'] ?? false) && $parNutritionniste[0]['id'] === $chef->getId());

    // ==================================================================
    section('Adhérence : requête groupée = calcul programme par programme (RG13)');
    // ==================================================================
    foreach (['chef' => [$tbChef, null], 'Karim' => [$tbKarim, $karim->getId()], 'Sarah' => [$tbSarah, $sarah->getId()]] as $nom => [$tableau, $id]) {
        $attendu = moyenneAttendue($db, $id);
        $obtenu = $tableau->calculerAdhesionMoyenne();
        verifier("$nom : adhérence moyenne = moyenne des Programme::calculerTauxAdhesion() ("
            . ($obtenu === null ? '—' : round($obtenu * 100, 1) . ' %') . ')', proche($attendu, $obtenu),
            'attendu ' . var_export($attendu, true) . ', obtenu ' . var_export($obtenu, true));
    }
    verifierEgal('moyenneDesTaux() ignore les programmes sans repas prévu', 0.5,
        TableauDeBord::moyenneDesTaux([['prevus' => 4, 'taux' => 0.25], ['prevus' => 2, 'taux' => 0.75], ['prevus' => 0, 'taux' => 0.0]]));
    verifierEgal('moyenneDesTaux() sans programme mesurable → null (affiché « — »)', null, TableauDeBord::moyenneDesTaux([['prevus' => 0, 'taux' => 0.0]]));

    // ------------------------------------------------------------------
    // Scénario calculé à la main, pour Karim :
    //   « Patient Tableau » : programme actif du jour −4 au jour +3 (se termine dans 3 jours),
    //   un déjeuner par jour du jour −4 au jour +1 → 5 repas prévus jusqu'à aujourd'hui inclus.
    //   Suivis : J−4 réalisé, J−3 réalisé (commentaire), J−2 partiel (commentaire), J−1 non réalisé,
    //   aujourd'hui sans suivi → taux = (2 + 0,5 × 1) ÷ 5 = 50 %.
    //   « Patient Brouillon » : aucun programme actif, un brouillon.
    // ------------------------------------------------------------------
    $avant = [
        'patients' => $tbKarim->compterPatientsActifs(),
        'programmes' => $tbKarim->compterProgrammesActifs(),
        'commentaires' => $tbKarim->compterCommentairesRecents(),
        'commentairesChef' => $tbChef->compterCommentairesRecents(),
        'commentairesSarah' => $tbSarah->compterCommentairesRecents(),
    ];
    $donneesPatient = fn (string $nom, string $email) => [
        'nom' => $nom, 'prenom' => 'Patient', 'email' => $email, 'sexe' => 'femme',
        'date_naissance' => jour(-30 * 365), 'telephone' => '', 'taille_cm' => 165.0, 'poids_kg' => 60.0,
        'niveau_activite' => 'modere', 'objectif' => 'maintien', 'allergies' => '', 'notes' => '',
    ];
    $patient = $karim->creerPatient($donneesPatient('Tableau', 'tableau.test@exemple.dz'), 'Provisoire1');
    $sansProgramme = $karim->creerPatient($donneesPatient('Brouillon', 'brouillon.test@exemple.dz'), 'Provisoire1');
    $plat = Recette::trouverParNom('Chorba frik');

    $programme = $karim->creerProgramme($patient, ['titre' => 'Test tableau de bord', 'date_debut' => jour(-4), 'date_fin' => jour(3), 'objectifs' => []]);
    for ($i = -4; $i <= 1; $i++) {
        $programme->ajouterRepas(jour($i), 'dejeuner', $plat, 1.0);
    }
    $programme = accepterPourTest($programme);
    $brouillon = $karim->creerProgramme($sansProgramme, ['titre' => 'Brouillon test', 'date_debut' => jour(1), 'date_fin' => jour(10), 'objectifs' => []]);

    $suivis = [-4 => ['realise', null], -3 => ['realise', 'Très bon.'], -2 => ['partiel', 'Portion trop grande.'], -1 => ['non_realise', null]];
    foreach ($suivis as $i => [$statut, $commentaire]) {
        $repas = $programme->getRepasDuJour(jour($i))[0];
        $suivi = SuiviRepas::pour($repas, $statut);
        $suivi->setCommentaire($commentaire);
        $suivi->enregistrer($repas, $programme);
    }
    // Le commentaire du jour −2 est saisi « après » celui du jour −3 : on fixe les dates de saisie.
    $db->exec("UPDATE suivi_repas s JOIN repas_programme rp ON rp.id = s.repas_programme_id
               SET s.date_saisie = CASE WHEN rp.date_repas = '" . jour(-2) . "' THEN NOW() + INTERVAL 2 MINUTE ELSE NOW() + INTERVAL 1 MINUTE END
               WHERE rp.programme_id = " . (int) $programme->getId());

    // ==================================================================
    section('Scénario calculé à la main (Karim)');
    // ==================================================================
    $tb = $karim->getTableauDeBord();   // nouvel objet : les adhésions sont recalculées
    verifierEgal('patients actifs : +2', $avant['patients'] + 2, $tb->compterPatientsActifs());
    verifierEgal('programmes actifs : +1 (le brouillon ne compte pas)', $avant['programmes'] + 1, $tb->compterProgrammesActifs());
    verifierEgal('commentaires des 7 derniers jours : +2', $avant['commentaires'] + 2, $tb->compterCommentairesRecents());
    verifierEgal('… aussi pour le chef (+2)', $avant['commentairesChef'] + 2, $chef->getTableauDeBord()->compterCommentairesRecents());
    verifierEgal('… mais pas pour Sarah (autre périmètre)', $avant['commentairesSarah'], $sarah->getTableauDeBord()->compterCommentairesRecents());

    $fin = array_values(array_filter($tb->getProgrammesSeTerminant(), fn (array $p) => $p['id'] === $programme->getId()));
    verifierEgal('« se terminant dans les 7 jours » : le programme de test y figure', 1, count($fin));
    verifierEgal('… dans 3 jours', 3, $fin[0]['jours_restants'] ?? null);
    verifier('… taux d\'adhésion 50 % (5 prévus, 2 réalisés, 1 partiel)', proche(0.5, $fin[0]['taux'] ?? null));
    verifier('… = Programme::calculerTauxAdhesion()', proche($programme->calculerTauxAdhesion(), $fin[0]['taux'] ?? null));

    $derniers = $tb->getDerniersCommentaires();
    verifierEgal('derniers commentaires : le plus récent en premier', 'Portion trop grande.', $derniers[0]['commentaire'] ?? null);
    verifierEgal('… puis le précédent', 'Très bon.', $derniers[1]['commentaire'] ?? null);
    verifier('… avec le patient, le type de repas, la recette et le statut', ($derniers[0]['patient_nom'] ?? '') === 'Patient Tableau'
        && $derniers[0]['type_repas'] === 'dejeuner' && $derniers[0]['recette_nom'] === 'Chorba frik' && $derniers[0]['statut'] === 'partiel');
    verifier('au plus ' . TableauDeBord::NB_DERNIERS_COMMENTAIRES . ' commentaires', count($derniers) <= TableauDeBord::NB_DERNIERS_COMMENTAIRES);

    $sans = [];
    foreach ($tb->getPatientsSansProgrammeActif() as $p) {
        $sans[$p['id']] = $p;
    }
    verifier('« sans programme actif » : Patient Brouillon y figure', isset($sans[$sansProgramme->getId()]));
    verifierEgal('… avec son brouillon à reprendre', $brouillon->getId(), $sans[$sansProgramme->getId()]['brouillon_id'] ?? null);
    verifier('… Patient Tableau (programme actif) n\'y figure pas', !isset($sans[$patient->getId()]));
    verifier('… aucun patient de Sarah dans la liste de Karim', array_reduce(array_keys($sans),
        fn (bool $ok, int $id) => $ok && Utilisateur::trouverParId($id)->getNutritionnisteId() === $karim->getId(), true));

    $sansChef = array_column($chef->getTableauDeBord()->getPatientsSansProgrammeActif(), 'id');
    verifier('chef : Patient Brouillon figure aussi dans sa liste', in_array($sansProgramme->getId(), $sansChef, true));

    // Un patient désactivé sort des indicateurs (activité courante seulement).
    $sansProgramme->desactiver();
    verifierEgal('patient désactivé : il ne compte plus dans les patients actifs', $avant['patients'] + 1, $karim->getTableauDeBord()->compterPatientsActifs());

    // ==================================================================
    section('Nombre de requêtes (pas de « N+1 »)');
    // ==================================================================
    $avantRequetes = nbRequetes($db);
    $t = $chef->getTableauDeBord();
    $t->compterPatientsActifs();
    $t->compterProgrammesActifs();
    $t->calculerAdhesionMoyenne();
    $t->compterCommentairesRecents();
    $t->getProgrammesSeTerminant();
    $t->getDerniersCommentaires();
    $t->getPatientsSansProgrammeActif();
    $t->getStatistiquesParNutritionniste();
    $requetes = nbRequetes($db) - $avantRequetes - 1;
    verifier("tableau de bord complet du chef : $requetes requêtes (7 attendues, quel que soit le nombre de programmes)", $requetes === 7);
} finally {
    $db->rollBack();
}

resume();
