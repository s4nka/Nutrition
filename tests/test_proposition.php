<?php

/**
 * Tests de la phase 8C : proposition et acceptation des programmes (niveau modèle).
 *
 * - Cycle de vie : toutes les transitions permises (brouillon → proposé → actif / à revoir,
 *   proposé → brouillon, à revoir → proposé) et toutes les transitions interdites
 *   (le nutritionniste n'atteint jamais « actif » ; le patient n'accepte ni un brouillon,
 *   ni le programme d'un autre patient, ni une proposition retirée, ni un ancien tour).
 * - Lecture seule pendant la proposition ; RG11 (suppression) ; RG25 (une proposition à la fois).
 * - RG09 à l'acceptation ; RG24 (adhésion et suivi à partir de l'acceptation, valeurs calculées à la main).
 * - Avis : validation, instantanés conservés quand le repas signalé est retiré, recettes refusées.
 * - Tableaux de bord : programmes en attente de réponse et à revoir.
 * - Contrainte de la base : pas de programme actif sans date d'acceptation.
 *
 * Patients de test créés pour Karim ; tout se passe dans une transaction annulée à la fin.
 * Prérequis : installation complète (démonstration + recettes algériennes).
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_proposition.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\AvisRepas;
use App\Models\Programme;
use App\Models\Recette;
use App\Models\RetourProgramme;
use App\Models\SuiviRepas;
use App\Models\Utilisateur;

/** Date relative à aujourd'hui (AAAA-MM-JJ). */
function jour(int $decalage): string
{
    return (new DateTimeImmutable('today'))->modify(($decalage >= 0 ? '+' : '') . $decalage . ' days')->format('Y-m-d');
}

function donnees(string $titre, int $debut, int $fin): array
{
    return ['titre' => $titre, 'date_debut' => jour($debut), 'date_fin' => jour($fin), 'objectifs' => [], 'remarques' => ''];
}

function statutEnBase(PDO $db, int $id): ?string
{
    $q = $db->prepare('SELECT statut FROM programme WHERE id = ?');
    $q->execute([$id]);
    $s = $q->fetchColumn();
    return $s === false ? null : $s;
}

$db = Database::getConnexion();
$db->beginTransaction();

try {
    $karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
    $sarah = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');
    $chef = Utilisateur::trouverParEmail('chef@nutrition.dz');
    $rechta = Recette::trouverParNom('Rechta');
    $couscous = Recette::trouverParNom('Couscous aux légumes et à la viande');
    if ($rechta === null || $couscous === null) {
        echo "IGNORÉ : recettes algériennes absentes — lancez seed_recettes_algeriennes.php.\n";
        exit(1);
    }
    $nouveauPatient = fn (string $prenom) => $karim->creerPatient(['nom' => 'Proposition', 'prenom' => $prenom,
        'email' => strtolower($prenom) . '@proposition.test', 'sexe' => 'femme', 'date_naissance' => '1992-03-04'], 'Patient@2026');
    $amel = $nouveauPatient('Amel');
    $badr = $nouveauPatient('Badr');

    // Compteurs des tableaux de bord AVANT (les données de démonstration en contiennent déjà).
    $avantKarim = [$karim->getTableauDeBord()->compterProgrammesEnAttenteReponse(), $karim->getTableauDeBord()->compterProgrammesARevoir()];
    $avantChef = [$chef->getTableauDeBord()->compterProgrammesEnAttenteReponse(), $chef->getTableauDeBord()->compterProgrammesARevoir()];
    $avantSarah = [$sarah->getTableauDeBord()->compterProgrammesEnAttenteReponse(), $sarah->getTableauDeBord()->compterProgrammesARevoir()];

    // ==================================================================
    section('Brouillon → proposé (« Proposer au patient »)');
    // ==================================================================
    $p = $karim->creerProgramme($amel, donnees('Test proposition', 0, 13));
    verifier('nouveau programme : brouillon, tour 0, ni proposé ni accepté', $p->getStatut() === Programme::STATUT_BROUILLON
        && $p->getNumeroTour() === 0 && $p->getDateProposition() === null && !$p->estAccepte());
    verifier('… invisible pour le patient', !$amel->peutConsulterProgramme($p));
    verifierException('proposer sans aucun repas → refusé', DomainException::class, fn () => $p->proposer());
    $p->ajouterRepas(jour(0), 'dejeuner', $couscous, 1.0);
    $p->ajouterRepas(jour(2), 'dejeuner', $rechta, 1.0);
    $p->ajouterRepas(jour(3), 'diner', $rechta, 1.0);
    $p->proposer();
    verifier('proposer() → proposé, tour 1, date de proposition enregistrée', statutEnBase($db, $p->getId()) === Programme::STATUT_PROPOSE
        && $p->getNumeroTour() === 1 && $p->getDateProposition() !== null);
    verifier('… pas encore accepté (aucune date d\'acceptation)', !$p->estAccepte() && Programme::trouverParId($p->getId())->getDateAcceptation() === null);
    verifier('… visible pour le patient', $amel->peutConsulterProgramme($p));
    verifierEgal('… Patient::getProgrammeEnExamen() le renvoie', $p->getId(), $amel->getProgrammeEnExamen()?->getId());
    verifierException('proposer de nouveau un programme déjà proposé → refusé', DomainException::class, fn () => $p->proposer());

    // ==================================================================
    section('Lecture seule pendant la proposition');
    // ==================================================================
    verifier('estModifiable() faux', !$p->estModifiable());
    verifierException('ajout d\'un repas refusé', DomainException::class, fn () => $p->ajouterRepas(jour(1), 'diner', $couscous, 1.0));
    verifierException('modification des informations refusée', DomainException::class, fn () => $p->modifier(donnees('X', 0, 13)));
    verifierException('copie d\'un jour refusée', DomainException::class, fn () => $p->copierJour(jour(0), [jour(1)], Programme::MODE_AJOUTER));
    verifierException('copie d\'une semaine refusée', DomainException::class, fn () => $p->copierSemaine(1, 2, Programme::MODE_AJOUTER));
    verifierException('vider un jour refusé', DomainException::class, fn () => $p->viderJour(jour(0)));
    verifierException('… message : retirer d\'abord la proposition', DomainException::class, function () use ($p): void {
        try {
            $p->verifierModifiable();
        } catch (DomainException $e) {
            if (str_contains($e->getMessage(), 'retirez d\'abord la proposition')) {
                throw $e;
            }
        }
    });
    verifierException('RG11 : supprimer un programme proposé → refusé', DomainException::class, fn () => $p->supprimer());

    // ==================================================================
    section('RG25 : une seule proposition à la fois');
    // ==================================================================
    $autre = $karim->creerProgramme($amel, donnees('Test autre proposition', 20, 30));
    $autre->ajouterRepas(jour(20), 'dejeuner', $couscous, 1.0);
    verifier('raisonNonProposable() l\'explique', str_contains((string) $autre->raisonNonProposable(), 'attend déjà la réponse'));
    verifierException('proposer un 2e programme au même patient → refusé', DomainException::class, fn () => $autre->proposer());
    $passe = $karim->creerProgramme($badr, donnees('Test passé', -10, -1));
    $passe->ajouterRepas(jour(-3), 'dejeuner', $couscous, 1.0);
    verifierException('proposer un programme dont la date de fin est dépassée → refusé', DomainException::class, fn () => $passe->proposer());

    // ==================================================================
    section('Transitions interdites : le nutritionniste n\'atteint jamais « actif »');
    // ==================================================================
    verifier('la méthode activer() n\'existe plus', !method_exists(Programme::class, 'activer'));
    verifierException('base : un programme « actif » sans date d\'acceptation est refusé (CHECK)', PDOException::class,
        fn () => $db->prepare("UPDATE programme SET statut = 'actif' WHERE id = ?")->execute([$autre->getId()]));
    verifierEgal('… le brouillon est inchangé', Programme::STATUT_BROUILLON, statutEnBase($db, $autre->getId()));
    verifierException('le patient ne peut pas accepter un brouillon', DomainException::class, fn () => $autre->accepter($amel, 0));
    verifierException('un autre patient ne peut pas accepter la proposition', DomainException::class, fn () => $p->accepter($badr, $p->getNumeroTour()));
    verifierException('… ni demander des modifications', DomainException::class, fn () => $p->demanderModifications($badr, $p->getNumeroTour(), 'Non.', []));
    verifierEgal('… la proposition est inchangée', Programme::STATUT_PROPOSE, statutEnBase($db, $p->getId()));

    // ==================================================================
    section('Proposé → brouillon (« Retirer la proposition ») et nouveau tour');
    // ==================================================================
    $p->retirerProposition();
    verifierEgal('retirerProposition() → brouillon', Programme::STATUT_BROUILLON, statutEnBase($db, $p->getId()));
    verifier('… de nouveau modifiable, invisible pour le patient', $p->estModifiable() && !$amel->peutConsulterProgramme($p));
    verifierException('retirer une proposition déjà retirée → refusé', DomainException::class, fn () => $p->retirerProposition());
    $vieux = Programme::trouverParId($p->getId());
    verifierException('le patient ne peut pas accepter une proposition retirée', DomainException::class, fn () => $vieux->accepter($amel, 1));
    $p->proposer();
    verifierEgal('nouvelle proposition → tour 2', 2, $p->getNumeroTour());
    verifierException('accepter avec l\'ancien tour (page ouverte avant le retrait) → refusé', DomainException::class, fn () => $p->accepter($amel, 1));
    // Objet en mémoire périmé (statut lu avant le retrait) : la clause WHERE de la transaction refuse quand même.
    $perime = Programme::trouverParId($p->getId());
    $p->retirerProposition();
    $p->proposer();   // tour 3
    verifierException('objet périmé (tour 2) pendant le tour 3 → refusé', DomainException::class, fn () => $perime->accepter($amel, 2));
    verifierEgal('… toujours proposé, aucune réponse enregistrée', [Programme::STATUT_PROPOSE, 0],
        [statutEnBase($db, $p->getId()), count($p->getRetours())]);

    // ==================================================================
    section('Avis « Ce plat ne me convient pas » : validation');
    // ==================================================================
    $repasRechta = $p->getRepasDuJour(jour(2))[0];
    $repasRechta2 = $p->getRepasDuJour(jour(3))[0];
    $repasCouscous = $p->getRepasDuJour(jour(0))[0];
    verifierException('motif inconnu → refusé', DomainException::class, fn () => AvisRepas::depuisRepas($repasRechta, 'pas_faim', ''));
    verifierException('« Autre raison » sans précision → refusé', DomainException::class, fn () => AvisRepas::depuisRepas($repasRechta, AvisRepas::MOTIF_AUTRE, '  '));
    verifierException('précision de 256 caractères → refusée', DomainException::class,
        fn () => AvisRepas::depuisRepas($repasRechta, AvisRepas::MOTIF_N_AIME_PAS, str_repeat('a', 256)));
    $avisRechta = AvisRepas::depuisRepas($repasRechta, AvisRepas::MOTIF_N_AIME_PAS, 'Je n\'aime pas les navets');
    verifier('avis valide : instantané du repas (recette, nom, date, type)', $avisRechta->getRecetteId() === $rechta->getId()
        && $avisRechta->getRecetteNom() === 'Rechta' && $avisRechta->getDateRepas() === jour(2) && $avisRechta->getTypeRepas() === 'dejeuner');
    verifierEgal('… texte du motif', 'Je n\'aime pas ce plat : Je n\'aime pas les navets', $avisRechta->getTexteMotif());

    // ==================================================================
    section('Proposé → à revoir (« Demander des modifications »)');
    // ==================================================================
    verifierException('sans plat signalé ni commentaire → refusé', DomainException::class, fn () => $p->demanderModifications($amel, 3, '   ', []));
    verifierException('commentaire de 2 001 caractères → refusé', DomainException::class,
        fn () => $p->demanderModifications($amel, 3, str_repeat('x', 2001), []));
    $avisCouscous = AvisRepas::depuisRepas($repasCouscous, AvisRepas::MOTIF_TROP_COPIEUX, '');
    $commentaireXss = '<script>alert("x")</script> Moins de pain, s\'il vous plaît.';
    $p->demanderModifications($amel, 3, $commentaireXss, [$avisRechta, $avisCouscous]);
    verifierEgal('→ à revoir', Programme::STATUT_A_REVOIR, statutEnBase($db, $p->getId()));
    verifier('… pas accepté, toujours visible pour le patient', !$p->estAccepte() && $amel->peutConsulterProgramme($p));
    $retour = $p->getDernierRetour();
    verifier('réponse enregistrée : tour 3, « modifications demandées », commentaire tel quel', $retour !== null && $retour->getNumeroTour() === 3
        && $retour->getDecision() === RetourProgramme::DECISION_MODIFICATIONS && $retour->getCommentaire() === $commentaireXss);
    verifierEgal('… 2 avis', 2, count($retour->getAvis()));
    verifierEgal('… getAvisParRepas() : les 2 repas signalés', [$repasCouscous->getId(), $repasRechta->getId()],
        array_values(array_map(fn ($a) => $a->getRepasProgrammeId(), array_values($retour->getAvisParRepas()))));
    verifierException('répondre une 2e fois au même tour → refusé', DomainException::class, fn () => $p->accepter($amel, 3));
    verifier('à revoir : de nouveau modifiable', $p->estModifiable());
    verifierEgal('Patient::getProgrammeEnExamen() le renvoie encore', $p->getId(), $amel->getProgrammeEnExamen()?->getId());

    // ==================================================================
    section('Recettes refusées (badge « Déjà refusé par le patient »)');
    // ==================================================================
    $refusees = $amel->getRecettesRefusees();
    verifierEgal('rechta : « n\'aime pas »', 'n\'aime pas', $refusees[$rechta->getId()] ?? null);
    verifierEgal('couscous : « trop copieux »', 'trop copieux', $refusees[$couscous->getId()] ?? null);
    verifierEgal('l\'autre patient n\'a aucun refus', [], $badr->getRecettesRefusees());
    verifierEgal('« Plats refusés par le patient » : 2 lignes', 2, count($amel->getPlatsRefuses()));

    // ==================================================================
    section('Instantanés conservés quand le nutritionniste retire le plat signalé');
    // ==================================================================
    $repasRechta->retirer();
    $p->ajouterRepas(jour(2), 'dejeuner', $couscous, 0.5);   // remplacement
    $retour = $p->getDernierRetour();
    $avisRelu = array_values(array_filter($retour->getAvis(), fn ($a) => $a->getRecetteNom() === 'Rechta'))[0] ?? null;
    verifier('l\'avis existe toujours, repas « retiré depuis »', $avisRelu !== null && $avisRelu->estRepasRetire());
    verifier('… instantané intact (recette, nom, date, type, motif)', $avisRelu !== null && $avisRelu->getRecetteId() === $rechta->getId()
        && $avisRelu->getDateRepas() === jour(2) && $avisRelu->getTypeRepas() === 'dejeuner' && $avisRelu->getMotif() === AvisRepas::MOTIF_N_AIME_PAS);
    verifierEgal('… getAvisParRepas() ne renvoie plus que le couscous', [$repasCouscous->getId()], array_keys($retour->getAvisParRepas()));
    verifierEgal('… la recette reste dans les refus du patient', 'n\'aime pas', $amel->getRecettesRefusees()[$rechta->getId()] ?? null);

    // ==================================================================
    section('Tableaux de bord : en attente de réponse et à revoir');
    // ==================================================================
    $autreBadr = $karim->creerProgramme($badr, donnees('Test attente Badr', 1, 10));
    $autreBadr->ajouterRepas(jour(1), 'dejeuner', $couscous, 1.0);
    $autreBadr->proposer();
    $tbKarim = $karim->getTableauDeBord();
    verifierEgal('Karim : +1 en attente de réponse (Badr)', $avantKarim[0] + 1, $tbKarim->compterProgrammesEnAttenteReponse());
    verifierEgal('Karim : +1 à revoir (Amel)', $avantKarim[1] + 1, $tbKarim->compterProgrammesARevoir());
    verifier('… listes : Badr en attente, Amel à revoir', in_array($autreBadr->getId(), array_map(fn ($x) => $x->getId(), $tbKarim->getProgrammesEnAttenteReponse(50)), true)
        && in_array($p->getId(), array_map(fn ($x) => $x->getId(), $tbKarim->getProgrammesARevoir(50)), true));
    verifierEgal('chef (clinique) : +1 / +1', [$avantChef[0] + 1, $avantChef[1] + 1],
        [$chef->getTableauDeBord()->compterProgrammesEnAttenteReponse(), $chef->getTableauDeBord()->compterProgrammesARevoir()]);
    verifierEgal('Sarah : inchangé (ce ne sont pas ses patients)', $avantSarah,
        [$sarah->getTableauDeBord()->compterProgrammesEnAttenteReponse(), $sarah->getTableauDeBord()->compterProgrammesARevoir()]);

    // ==================================================================
    section('À revoir → proposé → actif ; RG09 à l\'acceptation');
    // ==================================================================
    $ancien = $karim->creerProgramme($amel, donnees('Test ancien actif', -6, 6));
    $ancien->ajouterRepas(jour(-1), 'dejeuner', $couscous, 1.0);
    $ancien = accepterPourTest($ancien);
    verifierEgal('programme actif existant pour Amel', Programme::STATUT_ACTIF, statutEnBase($db, $ancien->getId()));
    $p->proposer();
    verifierEgal('« Proposer à nouveau » → proposé, tour 4', [Programme::STATUT_PROPOSE, 4], [statutEnBase($db, $p->getId()), $p->getNumeroTour()]);
    verifierEgal('getProgrammeActifConcurrent() annonce l\'ancien (confirmation du patient)', $ancien->getId(), $p->getProgrammeActifConcurrent()?->getId());
    $avisInfo = AvisRepas::depuisRepas($p->getRepasDuJour(jour(3))[0], AvisRepas::MOTIF_DIFFICILE, '');
    $termine = $p->accepter($amel, 4, [$avisInfo]);
    verifierEgal('accepter() → actif', Programme::STATUT_ACTIF, statutEnBase($db, $p->getId()));
    verifier('… date d\'acceptation enregistrée (aujourd\'hui)', $p->estAccepte() && substr((string) $p->getDateAcceptation(), 0, 10) === jour(0));
    verifierEgal('RG09 : l\'ancien actif est terminé, dans la même transaction', [$ancien->getId(), Programme::STATUT_TERMINE],
        [$termine?->getId(), statutEnBase($db, $ancien->getId())]);
    $q = $db->prepare('SELECT COUNT(*) FROM programme WHERE patient_id = ? AND statut = ?');
    $q->execute([$amel->getId(), Programme::STATUT_ACTIF]);
    verifierEgal('… un seul programme actif', 1, (int) $q->fetchColumn());
    $retours = $p->getRetours();
    verifierEgal('historique : 2 réponses (tours 3 et 4)', [3, 4], array_keys($retours));
    verifier('… tour 4 « accepté » avec l\'avis transmis pour information', $retours[4]->estAcceptation() && count($retours[4]->getAvis()) === 1);
    verifier('Patient::getProgrammeEnExamen() : plus rien', $amel->getProgrammeEnExamen() === null);
    verifierException('accepter de nouveau → refusé', DomainException::class, fn () => $p->accepter($amel, 4));
    verifierException('retirer la proposition d\'un programme actif → refusé', DomainException::class, fn () => $p->retirerProposition());
    verifierException('RG11 : supprimer un programme accepté → refusé', DomainException::class, fn () => $p->supprimer());
    verifier('un programme actif reste modifiable (RG17 pour les repas suivis)', $p->estModifiable());

    // ==================================================================
    section('RG24 : adhésion et suivi à partir de l\'acceptation');
    // ==================================================================
    // Programme de Badr du jour −5 au jour +5, un déjeuner chaque jour ; accepté AUJOURD'HUI.
    $autreBadr->retirerProposition();
    $autreBadr->supprimer();
    $r24 = $karim->creerProgramme($badr, donnees('Test RG24', -5, 5));
    for ($i = -5; $i <= 5; $i++) {
        $r24->ajouterRepas(jour($i), 'dejeuner', $couscous, 1.0);
    }
    $r24->proposer();
    $r24->accepter($badr, $r24->getNumeroTour());
    verifierEgal('premier jour suivi = aujourd\'hui (acceptation après le début)', jour(0), $r24->getDebutSuivi());
    $stats = $r24->getStatistiquesSuivi();
    verifierEgal('avant tout suivi : 1 repas prévu (aujourd\'hui), pas les 5 jours précédents', 1, $stats['prevus']);
    $hier = $r24->getRepasDuJour(jour(-1))[0];
    $aujourdhui = $r24->getRepasDuJour(jour(0))[0];
    verifier('RG12 : repas d\'hier (avant l\'acceptation) non saisissable', !$hier->estSaisissable($r24)
        && str_contains((string) $hier->raisonNonSaisissable($r24), 'antérieur à l\'acceptation'));
    verifierException('… SuiviRepas::enregistrer() refusé', DomainException::class, function () use ($hier, $r24): void {
        SuiviRepas::pour($hier, SuiviRepas::STATUT_REALISE)->enregistrer($hier, $r24);
    });
    $s = SuiviRepas::pour($aujourdhui, SuiviRepas::STATUT_PARTIEL);
    $s->enregistrer($aujourdhui, $r24);
    verifierEgal('repas d\'aujourd\'hui partiel → (0 + 0,5 × 1) ÷ 1 = 50 %', 0.5, $r24->calculerTauxAdhesion());
    verifierEgal('repas non réalisés : aucun avant l\'acceptation', 0, count($r24->getRepasNonRealises()));
    // Acceptation ramenée au jour −2 : les jours −2, −1, 0 comptent (3 prévus).
    $db->prepare('UPDATE programme SET date_acceptation = ? WHERE id = ?')->execute([jour(-2) . ' 19:00:00', $r24->getId()]);
    $r24 = Programme::trouverParId($r24->getId());
    $hier = $r24->getRepasDuJour(jour(-1))[0];
    SuiviRepas::pour($hier, SuiviRepas::STATUT_REALISE)->enregistrer($hier, $r24);
    // Jours −2 (sans suivi), −1 (réalisé), 0 (partiel) : (1 + 0,5) ÷ 3 = 50 %.
    $stats = $r24->getStatistiquesSuivi();
    verifierEgal('acceptée au jour −2 : 3 prévus, 1 réalisé, 1 partiel, 1 sans suivi', [3, 1, 1, 1],
        [$stats['prevus'], $stats['realises'], $stats['partiels'], $stats['sans_suivi']]);
    verifierEgal('… taux = (1 + 0,5) ÷ 3 = 50 %', 0.5, round($r24->calculerTauxAdhesion(), 6));
    verifierEgal('… semaine 1 (jours −5 à +1) : mêmes 3 repas', 3, $r24->getStatistiquesSuivi(1)['prevus']);
    verifierEgal('… repas non réalisés : seulement le jour −2', [jour(-2)], array_map(fn ($r) => $r->getDateRepas(), $r24->getRepasNonRealises()));
    verifier('… repas du jour −3 toujours non saisissable', !$r24->getRepasDuJour(jour(-3))[0]->estSaisissable($r24));
    // Tableau de bord : la même règle (requête agrégée de TableauDeBord).
    $adhesionKarim = (fn () => $this->getAdhesionsProgrammesActifs())->call($karim->getTableauDeBord());
    verifierEgal('tableau de bord : 3 repas prévus pour ce programme (RG24)', 3, $adhesionKarim[$r24->getId()]['prevus'] ?? null);
    verifierEgal('programme jamais accepté : 0 prévu', 0, $autre->getStatistiquesSuivi()['prevus']);

    // ==================================================================
    section('RG10 et RG11 avec les nouveaux statuts');
    // ==================================================================
    $attente = $karim->creerProgramme($badr, donnees('Test RG10 proposé', 0, 0));
    $attente->ajouterRepas(jour(0), 'dejeuner', $couscous, 1.0);
    $attente->proposer();
    $db->prepare('UPDATE programme SET date_debut = ?, date_fin = ? WHERE id = ?')->execute([jour(-3), jour(-1), $attente->getId()]);
    $db->prepare('UPDATE repas_programme SET date_repas = ? WHERE programme_id = ?')->execute([jour(-2), $attente->getId()]);
    Programme::mettreAJourStatuts();
    verifierEgal('RG10 ne touche pas un programme proposé dépassé', Programme::STATUT_PROPOSE, statutEnBase($db, $attente->getId()));
    $attente = Programme::trouverParId($attente->getId());
    verifierException('… le patient ne peut plus l\'accepter (date de fin dépassée)', DomainException::class, fn () => $attente->accepter($badr, $attente->getNumeroTour()));

    // Programme à revoir supprimé : les retours du patient sont conservés (programme_id NULL).
    $aSupprimer = $karim->creerProgramme($badr, donnees('Test à revoir supprimé', 30, 40));
    $aSupprimer->ajouterRepas(jour(30), 'diner', $rechta, 1.0);
    $attente->retirerProposition();
    $aSupprimer->proposer();
    $aSupprimer->demanderModifications($badr, 1, null, [AvisRepas::depuisRepas($aSupprimer->getRepasDuJour(jour(30))[0], AvisRepas::MOTIF_AUTRE, 'Je jeûne le lundi')]);
    $aSupprimer->supprimer();
    verifier('RG11 : un programme à revoir peut être supprimé', Programme::trouverParId($aSupprimer->getId()) === null);
    $plats = $badr->getPlatsRefuses();
    verifier('… son avis reste dans « Plats refusés par le patient » (programme supprimé)', count($plats) === 1
        && $plats[0]['programme_titre'] === null && $plats[0]['avis']->getTexteMotif() === 'Autre raison : Je jeûne le lundi');
} finally {
    $db->rollBack();
}

resume();
