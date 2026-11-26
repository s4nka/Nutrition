<?php

/**
 * Tests des modèles Demande et Affectation (phase 8A) :
 * historique écrit à la création et à chaque réaffectation (les deux chemins),
 * RG18 (cloisonnement des demandes par patient), RG19, RG20, transactions
 * (annulation complète si une étape échoue), contraintes de la base.
 *
 * Les patients de test (@demande.test) sont supprimés au début et à la fin ;
 * les données de démonstration ne sont pas modifiées.
 * Prérequis : installer.php --demo.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_demande.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

use App\Core\Database;
use App\Models\Affectation;
use App\Models\Demande;
use App\Models\Patient;
use App\Models\Utilisateur;

$db = Database::getConnexion();
$chef = Utilisateur::trouverParEmail('chef@nutrition.dz');
$karim = Utilisateur::trouverParEmail('k.haddad@nutrition.dz');
$sarah = Utilisateur::trouverParEmail('s.meziane@nutrition.dz');

/** Supprime les patients de ce test et leurs lignes (seulement pour les tests : l'application ne supprime jamais un compte). */
function nettoyer(PDO $db): void
{
    $ids = "SELECT id FROM (SELECT id FROM utilisateur WHERE email LIKE '%@demande.test') AS t";
    $db->exec("DELETE FROM retour_programme WHERE patient_id IN ($ids)");   // phase 8C
    $db->exec("DELETE FROM affectation WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM demande WHERE patient_id IN ($ids)");
    $db->exec("DELETE FROM patient WHERE utilisateur_id IN ($ids)");
    $db->exec("DELETE FROM utilisateur WHERE id IN ($ids)");
}

/** Crée un patient de test suivi par $referent. */
function creerPatientTest(object $referent, string $email): Patient
{
    return $referent->creerPatient([
        'nom' => 'Test', 'prenom' => ucfirst(strtok($email, '@')), 'email' => $email, 'sexe' => 'homme',
        'date_naissance' => '1990-05-05', 'telephone' => null, 'taille_cm' => null, 'poids_kg' => null,
        'niveau_activite' => null, 'objectif' => null, 'allergies' => null, 'notes' => null,
    ], 'Provisoire1');
}

$compter = function (string $sql, array $parametres = []) use ($db): int {
    $requete = $db->prepare($sql);
    $requete->execute($parametres);
    return (int) $requete->fetchColumn();
};
$referentEnBase = fn (int $patientId): int => $compter('SELECT nutritionniste_id FROM patient WHERE utilisateur_id = ?', [$patientId]);
$nbAffectations = fn (int $patientId): int => $compter('SELECT COUNT(*) FROM affectation WHERE patient_id = ?', [$patientId]);
$motifValide = 'Je souhaite changer de nutritionniste pour des raisons d\'horaires.';

nettoyer($db);
try {
    // ==================================================================
    section('Historique : première affectation à la création du patient');
    // ==================================================================
    $alice = creerPatientTest($karim, 'alice@demande.test');
    $bruno = creerPatientTest($karim, 'bruno@demande.test');
    $historique = $alice->getHistoriqueAffectations();
    verifierEgal('une ligne d\'historique à la création', 1, count($historique));
    $premiere = $historique[0];
    verifier('première affectation : pas d\'ancien, nouveau = Karim, faite par Karim',
        $premiere->estPremiereAffectation() && $premiere->getNouveauNutritionnisteId() === $karim->getId()
        && $premiere->getEffectueeParId() === $karim->getId() && $premiere->getDemandeId() === null && $premiere->getNote() === null);
    verifierEgal('noms lus avec l\'historique', 'Karim Haddad', $premiere->getNouveauNom());
    $chefPatient = $chef->creerPatient(['nom' => 'Test', 'prenom' => 'Chef', 'email' => 'cree.par.chef@demande.test', 'sexe' => 'femme',
        'date_naissance' => '1985-01-01'], 'Provisoire1', $sarah);
    $h = $chefPatient->getHistoriqueAffectations()[0];
    verifier('patient créé par le chef pour Sarah : nouveau = Sarah, fait par le chef',
        $h->getNouveauNutritionnisteId() === $sarah->getId() && $h->getEffectueeParId() === $chef->getId());

    // ==================================================================
    section('Libellés');
    // ==================================================================
    verifierEgal('4 types (phase 8B : inscription)', ['changement_nutritionniste', 'signalement', 'autre', 'inscription'], array_keys(Demande::TYPES));
    verifierEgal('3 types au choix du patient', ['changement_nutritionniste', 'signalement', 'autre'], Demande::TYPES_PATIENT);
    verifierEgal('3 statuts', ['en_attente', 'acceptee', 'refusee'], array_keys(Demande::STATUTS));

    // ==================================================================
    section('RG19 : validation d\'une nouvelle demande');
    // ==================================================================
    $dixNeuf = str_repeat('a', 19);
    $vingt = str_repeat('a', 20);
    verifier('motif de 19 caractères → refusé', isset(Demande::valider($alice, Demande::TYPE_AUTRE, $dixNeuf, null)['motif']));
    verifierEgal('motif de 20 caractères exactement → accepté', [], Demande::valider($alice, Demande::TYPE_AUTRE, $vingt, null));
    verifier('espaces autour non comptés (19 + espaces → refusé)', isset(Demande::valider($alice, Demande::TYPE_AUTRE, "   $dixNeuf   ", null)['motif']));
    verifier('motif vide → refusé', isset(Demande::valider($alice, Demande::TYPE_AUTRE, '', null)['motif']));
    verifier('motif de 2 001 caractères → refusé', isset(Demande::valider($alice, Demande::TYPE_AUTRE, str_repeat('b', 2001), null)['motif']));
    verifier('type inconnu → refusé', isset(Demande::valider($alice, 'inconnu', $motifValide, null)['type']));
    verifier('type « inscription » : jamais choisi par le patient → refusé', isset(Demande::valider($alice, Demande::TYPE_INSCRIPTION, $motifValide, null)['type']));
    verifier('nutritionniste souhaité = l\'actuel → refusé',
        isset(Demande::valider($alice, Demande::TYPE_CHANGEMENT, $motifValide, $karim->getId())['nutritionniste_souhaite_id']));
    verifier('nutritionniste souhaité = un patient → refusé',
        isset(Demande::valider($alice, Demande::TYPE_CHANGEMENT, $motifValide, $bruno->getId())['nutritionniste_souhaite_id']));
    verifier('nutritionniste souhaité inexistant → refusé',
        isset(Demande::valider($alice, Demande::TYPE_CHANGEMENT, $motifValide, 999999)['nutritionniste_souhaite_id']));
    $sarah->modifierActif(false);
    verifier('nutritionniste souhaité désactivé → refusé',
        isset(Demande::valider($alice, Demande::TYPE_CHANGEMENT, $motifValide, $sarah->getId())['nutritionniste_souhaite_id']));
    $sarah->modifierActif(true);
    verifierEgal('Sarah (active, autre) → accepté', [], Demande::valider($alice, Demande::TYPE_CHANGEMENT, $motifValide, $sarah->getId()));
    verifierEgal('sans préférence → accepté', [], Demande::valider($alice, Demande::TYPE_CHANGEMENT, $motifValide, null));
    verifierEgal('le chef peut être souhaité (c\'est un nutritionniste)', [], Demande::valider($alice, Demande::TYPE_CHANGEMENT, $motifValide, $chef->getId()));

    $avant = $compter('SELECT COUNT(*) FROM demande');
    verifierException('creer() avec un motif trop court → exception', DomainException::class,
        fn () => Demande::creer($alice, Demande::TYPE_AUTRE, 'Trop court'));
    verifierEgal('… et rien n\'est enregistré', $avant, $compter('SELECT COUNT(*) FROM demande'));

    $changementAlice = Demande::creer($alice, Demande::TYPE_CHANGEMENT, "  $motifValide  ", $sarah->getId());
    verifier('demande de changement créée : en attente, motif nettoyé, souhait enregistré',
        $changementAlice->estEnAttente() && $changementAlice->getMotif() === $motifValide
        && $changementAlice->getNutritionnisteSouhaiteId() === $sarah->getId() && $changementAlice->getNutritionnisteSouhaiteNom() === 'Sarah Meziane');
    verifierEgal('libellé « En attente »', 'En attente', $changementAlice->getLibelleStatut());
    verifier('une 2e demande de changement en attente → refusée (validation)',
        isset(Demande::valider($alice, Demande::TYPE_CHANGEMENT, $motifValide, null)['type']));
    verifierException('… et par creer()', DomainException::class,
        fn () => Demande::creer($alice, Demande::TYPE_CHANGEMENT, $motifValide));
    verifierEgal('une seule demande de changement en attente en base', 1,
        $compter("SELECT COUNT(*) FROM demande WHERE patient_id = ? AND type = 'changement_nutritionniste' AND statut = 'en_attente'", [$alice->getId()]));
    $signalementAlice = Demande::creer($alice, Demande::TYPE_SIGNALEMENT, 'Le rendez-vous de mardi a été annulé sans prévenir.', $sarah->getId());
    verifier('un signalement reste possible pendant un changement en attente', $signalementAlice->estEnAttente());
    verifierEgal('le nutritionniste souhaité est ignoré pour un signalement', null, $signalementAlice->getNutritionnisteSouhaiteId());
    verifierEgal('trouverChangementEnAttente()', $changementAlice->getId(), Demande::trouverChangementEnAttente($alice->getId())?->getId());

    // ==================================================================
    section('RG18 : chaque patient ne reçoit que ses demandes');
    // ==================================================================
    $autreBruno = Demande::creer($bruno, Demande::TYPE_AUTRE, 'Puis-je avoir une copie de mon programme en papier ?');
    $idsAlice = array_map(fn (Demande $d) => $d->getId(), $alice->getDemandes());
    $idsBruno = array_map(fn (Demande $d) => $d->getId(), $bruno->getDemandes());
    verifier('Alice : ses 2 demandes, la plus récente en premier', $idsAlice === [$signalementAlice->getId(), $changementAlice->getId()]);
    verifier('la demande de Bruno n\'est pas dans celles d\'Alice', !in_array($autreBruno->getId(), $idsAlice, true));
    verifierEgal('Bruno : seulement la sienne', [$autreBruno->getId()], $idsBruno);

    // ==================================================================
    section('Liste du chef : en attente d\'abord, la plus ancienne en premier');
    // ==================================================================
    // Dates fixées pour un ordre certain : changement d'Alice le plus ancien.
    $db->prepare('UPDATE demande SET date_creation = ? WHERE id = ?')->execute(['2026-01-01 08:00:00', $changementAlice->getId()]);
    $db->prepare('UPDATE demande SET date_creation = ? WHERE id = ?')->execute(['2026-01-02 08:00:00', $signalementAlice->getId()]);
    $liste = Demande::rechercher(Demande::STATUT_EN_ATTENTE, null, 1, 200);
    $positions = array_flip(array_map(fn (Demande $d) => $d->getId(), $liste));
    verifier('la plus ancienne en attente est en tête', $liste[0]->getId() === $changementAlice->getId());
    verifier('… puis la suivante', $positions[$changementAlice->getId()] < $positions[$signalementAlice->getId()]);
    verifierEgal('filtre type « signalement » + en attente : uniquement des signalements', true,
        array_reduce(Demande::rechercher(Demande::STATUT_EN_ATTENTE, Demande::TYPE_SIGNALEMENT, 1, 200),
            fn (bool $ok, Demande $d) => $ok && $d->getType() === Demande::TYPE_SIGNALEMENT && $d->estEnAttente(), true));
    verifierEgal('compterEnAttente() = COUNT en base', $compter("SELECT COUNT(*) FROM demande WHERE statut = 'en_attente'"), Demande::compterEnAttente());
    verifierEgal('compterRecherche() = nombre de lignes de rechercher()', count(Demande::rechercher(null, Demande::TYPE_AUTRE, 1, 500)),
        Demande::compterRecherche(null, Demande::TYPE_AUTRE));
    verifierEgal('filtre inconnu ignoré (= aucun filtre)', Demande::compterRecherche(null, null), Demande::compterRecherche('nimporte', 'quoi'));
    $tous = Demande::rechercher(null, null, 1, 500);
    $dejaTraitee = false;
    $ordreOk = true;
    foreach ($tous as $d) {
        $dejaTraitee = $dejaTraitee || !$d->estEnAttente();
        $ordreOk = $ordreOk && !($dejaTraitee && $d->estEnAttente());
    }
    verifier('aucune demande en attente après une demande traitée', $ordreOk);

    // ==================================================================
    section('RG20 : refus');
    // ==================================================================
    verifierException('refus sans réponse → exception', DomainException::class, fn () => $chef->refuserDemande($autreBruno, '   '));
    verifier('… la demande reste en attente', Demande::trouverParId($autreBruno->getId())->estEnAttente());
    $chef->refuserDemande($autreBruno, 'Nous n\'imprimons pas les programmes, mais vous pouvez utiliser le bouton « Imprimer ».');
    $relue = Demande::trouverParId($autreBruno->getId());
    verifier('refusée : statut, réponse, chef et date enregistrés',
        $relue->getStatut() === Demande::STATUT_REFUSEE && str_starts_with((string) $relue->getReponse(), 'Nous n\'imprimons')
        && $relue->getTraiteeParId() === $chef->getId() && $relue->getTraiteeParNom() === 'Amina Benali' && $relue->getDateTraitement() !== null);
    verifier('l\'objet est mis à jour aussi', $autreBruno->getStatut() === Demande::STATUT_REFUSEE);
    verifierEgal('libellé « Refusée »', 'Refusée', $relue->getLibelleStatut());
    verifierException('refuser de nouveau → « déjà traitée »', DomainException::class, fn () => $chef->refuserDemande($relue, 'Encore'));
    verifierException('accepter une demande refusée → exception', DomainException::class, fn () => $chef->accepterDemande($relue, null));
    verifierException('réponse de plus de 2 000 caractères → refusée', DomainException::class,
        fn () => $chef->refuserDemande($signalementAlice, str_repeat('r', 2001)));
    verifier('… le signalement reste en attente', Demande::trouverParId($signalementAlice->getId())->estEnAttente());

    // ==================================================================
    section('RG20 : accepter un signalement (sans réaffectation)');
    // ==================================================================
    $affectationsAvant = $nbAffectations($alice->getId());
    $chef->accepterDemande($signalementAlice, $sarah, '');
    $relue = Demande::trouverParId($signalementAlice->getId());
    verifierEgal('signalement accepté → « Prise en compte »', 'Prise en compte', $relue->getLibelleStatut());
    verifierEgal('réponse facultative : vide → NULL', null, $relue->getReponse());
    verifierEgal('patient non réaffecté (le nutritionniste passé est ignoré)', $karim->getId(), $referentEnBase($alice->getId()));
    verifierEgal('aucune ligne d\'historique ajoutée', $affectationsAvant, $nbAffectations($alice->getId()));
    $autreAccepte = Demande::creer($bruno, Demande::TYPE_AUTRE, 'Pouvez-vous ajouter des recettes de poisson ?');
    $chef->accepterDemande($autreAccepte, null, 'Bonne idée, c\'est noté.');
    verifierEgal('« autre » acceptée → « Acceptée »', 'Acceptée', Demande::trouverParId($autreAccepte->getId())->getLibelleStatut());

    // ==================================================================
    section('RG20 : accepter un changement = réaffectation dans la même transaction');
    // ==================================================================
    verifierException('sans nouveau nutritionniste → exception', DomainException::class, fn () => $chef->accepterDemande($changementAlice, null));
    verifierException('nouveau = nutritionniste actuel → exception', DomainException::class, fn () => $chef->accepterDemande($changementAlice, $karim));
    $sarah->modifierActif(false);
    verifierException('nouveau désactivé → exception', DomainException::class,
        fn () => $chef->accepterDemande($changementAlice, Utilisateur::trouverParId($sarah->getId())));
    $sarah->modifierActif(true);
    verifier('… rien n\'a changé (en attente, Karim, 1 ligne d\'historique)',
        Demande::trouverParId($changementAlice->getId())->estEnAttente() && $referentEnBase($alice->getId()) === $karim->getId()
        && $nbAffectations($alice->getId()) === 1);

    $chef->accepterDemande($changementAlice, $sarah, 'C\'est noté : Mme Meziane vous contactera cette semaine.');
    $relue = Demande::trouverParId($changementAlice->getId());
    verifierEgal('demande acceptée', Demande::STATUT_ACCEPTEE, $relue->getStatut());
    verifierEgal('patient réaffecté à Sarah (en base)', $sarah->getId(), $referentEnBase($alice->getId()));
    $alice = Utilisateur::trouverParId($alice->getId());
    $historique = $alice->getHistoriqueAffectations();
    $derniere = end($historique);
    verifierEgal('2 lignes d\'historique', 2, count($historique));
    verifier('ligne : Karim → Sarah, faite par le chef, liée à la demande, sans note',
        $derniere->getAncienNutritionnisteId() === $karim->getId() && $derniere->getNouveauNutritionnisteId() === $sarah->getId()
        && $derniere->getEffectueeParId() === $chef->getId() && $derniere->getDemandeId() === $changementAlice->getId()
        && $derniere->getNote() === null && $derniere->getAncienNom() === 'Karim Haddad');
    verifierEgal('Affectation::pourDemande()', $derniere->getId(), Affectation::pourDemande($changementAlice->getId())?->getId());
    verifier('RG15 : Sarah a accès, Karim (ancien) n\'a plus accès, le chef garde l\'accès',
        $sarah->peutGererPatient($alice) && !$karim->peutGererPatient($alice) && $chef->peutGererPatient($alice));
    verifier('après acceptation, une nouvelle demande de changement est de nouveau possible',
        !isset(Demande::valider($alice, Demande::TYPE_CHANGEMENT, $motifValide, null)['type']));
    verifierException('accepter deux fois → « déjà traitée »', DomainException::class, fn () => $chef->accepterDemande($relue, $karim));
    verifierEgal('… toujours 2 lignes d\'historique', 2, $nbAffectations($alice->getId()));

    // ==================================================================
    section('Transaction : tout est annulé si une étape échoue');
    // ==================================================================
    // Bruno demande un changement ; le chef ouvre la page (objet chargé « en attente »)…
    $changementBruno = Demande::creer($bruno, Demande::TYPE_CHANGEMENT, $motifValide, $sarah->getId());
    $pageOuverte = Demande::trouverParId($changementBruno->getId());
    // … pendant ce temps, la demande est traitée ailleurs (autre onglet).
    $db->prepare("UPDATE demande SET statut = 'refusee', reponse = 'Traitée dans un autre onglet', traitee_par = ?, date_traitement = NOW() WHERE id = ?")
        ->execute([$chef->getId(), $changementBruno->getId()]);
    $affectationsAvant = $nbAffectations($bruno->getId());
    // Dans accepterDemande(), la réaffectation (UPDATE patient + INSERT affectation) réussit,
    // puis la mise à jour de la demande échoue : tout doit être annulé.
    verifierException('acceptation d\'une demande traitée entre-temps → exception', DomainException::class,
        fn () => $chef->accepterDemande($pageOuverte, $sarah));
    verifierEgal('ROLLBACK : Bruno est toujours suivi par Karim', $karim->getId(), $referentEnBase($bruno->getId()));
    verifierEgal('ROLLBACK : aucune ligne d\'historique ajoutée', $affectationsAvant, $nbAffectations($bruno->getId()));
    verifierEgal('ROLLBACK : la décision de l\'autre onglet est conservée (refusée)', Demande::STATUT_REFUSEE,
        Demande::trouverParId($changementBruno->getId())->getStatut());
    verifier('aucune transaction laissée ouverte', !$db->inTransaction());

    // ==================================================================
    section('Réaffectation directe par le chef (note interne)');
    // ==================================================================
    $bruno = Utilisateur::trouverParId($bruno->getId());
    verifierException('note de plus de 1 000 caractères → exception', DomainException::class,
        fn () => $chef->reaffecterPatient($bruno, $sarah, str_repeat('n', 1001)));
    verifierEgal('ROLLBACK : la réaffectation (déjà écrite) est annulée', $karim->getId(), $referentEnBase($bruno->getId()));
    verifierEgal('ROLLBACK : aucune ligne d\'historique', $affectationsAvant, $nbAffectations($bruno->getId()));
    $bruno = Utilisateur::trouverParId($bruno->getId());
    $affectation = $chef->reaffecterPatient($bruno, $sarah, '  Rééquilibrage de la charge de l\'équipe.  ');
    verifier('ligne écrite : Karim → Sarah, par le chef, sans demande, note nettoyée',
        $affectation->getAncienNutritionnisteId() === $karim->getId() && $affectation->getNouveauNutritionnisteId() === $sarah->getId()
        && $affectation->getEffectueeParId() === $chef->getId() && $affectation->getDemandeId() === null
        && $affectation->getNote() === 'Rééquilibrage de la charge de l\'équipe.');
    verifierEgal('patient réaffecté en base', $sarah->getId(), $referentEnBase($bruno->getId()));
    $bruno = Utilisateur::trouverParId($bruno->getId());
    $affectation = $chef->reaffecterPatient($bruno, $karim, '   ');
    verifierEgal('note vide → NULL', null, $affectation->getNote());
    verifierEgal('historique de Bruno : 3 lignes, dans l\'ordre chronologique',
        [null, $karim->getId(), $sarah->getId()],
        array_map(fn (Affectation $a) => $a->getAncienNutritionnisteId(), $bruno->getHistoriqueAffectations()));
    verifierException('réaffecter au même nutritionniste → refusé', DomainException::class,
        fn () => $chef->reaffecterPatient(Utilisateur::trouverParId($bruno->getId()), $karim));

    // ==================================================================
    section('Contraintes de la base (filets de sécurité)');
    // ==================================================================
    $refuse = function (string $description, string $sql, array $parametres) use ($db): void {
        try {
            $db->prepare($sql)->execute($parametres);
            verifier($description, false, 'insertion acceptée');
        } catch (PDOException $e) {
            verifier($description, true);
        }
    };
    $refuse('RG20 en base : demande refusée sans réponse → refusée',
        "INSERT INTO demande (patient_id, type, motif, statut, traitee_par, date_traitement) VALUES (?, 'autre', 'Motif de test assez long', 'refusee', ?, NOW())",
        [$bruno->getId(), $chef->getId()]);
    $refuse('demande en attente avec une date de traitement → refusée',
        "INSERT INTO demande (patient_id, type, motif, date_traitement) VALUES (?, 'autre', 'Motif de test assez long', NOW())", [$bruno->getId()]);
    $refuse('type inconnu → refusé', "INSERT INTO demande (patient_id, type, motif) VALUES (?, 'inconnu', 'Motif de test assez long')", [$bruno->getId()]);
    $refuse('demande d\'un patient inexistant → refusée (clé étrangère)',
        "INSERT INTO demande (patient_id, type, motif) VALUES (999999, 'autre', 'Motif de test assez long')", []);
    $refuse('deux affectations pour la même demande → refusé',
        'INSERT INTO affectation (patient_id, nouveau_nutritionniste_id, effectuee_par, demande_id) VALUES (?, ?, ?, ?)',
        [$alice->getId(), $karim->getId(), $chef->getId(), $changementAlice->getId()]);
    $refuse('affectation vers un utilisateur qui n\'est pas nutritionniste → refusée',
        'INSERT INTO affectation (patient_id, nouveau_nutritionniste_id, effectuee_par) VALUES (?, ?, ?)',
        [$alice->getId(), $bruno->getId(), $chef->getId()]);
    $refuse('patient avec une demande : suppression impossible (RESTRICT)', 'DELETE FROM patient WHERE utilisateur_id = ?', [$alice->getId()]);
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    $sarah->modifierActif(true);
    nettoyer($db);
}

verifierEgal('nettoyage : aucun patient de test restant', 0, $compter("SELECT COUNT(*) FROM utilisateur WHERE email LIKE '%@demande.test'"));
resume();
