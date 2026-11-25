<?php

/**
 * Installateur de l'application Nutrition (ligne de commande uniquement).
 *
 * Il crée la base si nécessaire, exécute schema.sql (toutes les tables sont
 * recréées), insère les données de base (nutriments, catégories de recettes)
 * et crée le compte du nutritionniste chef.
 *
 * Utilisation (depuis le dossier du projet) :
 *   C:\wamp64\bin\php\php8.3.28\php.exe database/installer.php [options]
 *
 * Options :
 *   --chef-nom=…  --chef-prenom=…  --chef-email=…  --chef-mdp=…
 *                  identité du chef (sinon elles sont demandées)
 *   --demo         crée aussi les comptes de démonstration (le chef de
 *                  démonstration remplace alors les options --chef-…),
 *                  l'historique des nutritionnistes et les demandes des patients
 *   --force        ne demande pas de confirmation avant d'effacer les données
 *   --base=nom     nom de la base (par défaut : celle de config.php)
 *   --aide         affiche cette aide
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ce script s\'exécute uniquement en ligne de commande.');
}

$options = getopt('', ['chef-nom:', 'chef-prenom:', 'chef-email:', 'chef-mdp:', 'demo', 'force', 'base:', 'aide']);

if (isset($options['aide'])) {
    $source = file_get_contents(__FILE__);
    preg_match('#/\*\*(.*?)\*/#s', $source, $bloc);
    echo preg_replace('/^ ?\* ?/m', '', trim($bloc[1])), "\n";
    exit(0);
}

// Le nom de la base doit être fixé avant le chargement de la configuration.
if (isset($options['base'])) {
    if (!preg_match('/^[a-z0-9_]{1,64}$/', $options['base'])) {
        fwrite(STDERR, "Nom de base invalide (lettres minuscules, chiffres et _ uniquement).\n");
        exit(1);
    }
    define('DB_NAME', $options['base']);
}

require dirname(__DIR__) . '/app/demarrage.php';

use App\Core\Database;
use App\Core\Validator;
use App\Models\Demande;
use App\Models\Inscription;
use App\Models\NutritionnisteChef;

/** Mot de passe des comptes de démonstration. */
const MOT_DE_PASSE_DEMO = 'Demo@2026';

/** Nutriments suivis (cahier des charges §4) : code, nom, unité, principal, ordre. */
const NUTRIMENTS = [
    ['energie', 'Énergie', 'kcal', 1, 1],
    ['proteines', 'Protéines', 'g', 1, 2],
    ['glucides', 'Glucides', 'g', 1, 3],
    ['sucres', 'dont sucres', 'g', 1, 4],
    ['lipides', 'Lipides', 'g', 1, 5],
    ['ags', 'dont acides gras saturés', 'g', 1, 6],
    ['fibres', 'Fibres alimentaires', 'g', 1, 7],
    ['sel', 'Sel', 'g', 1, 8],
    ['calcium', 'Calcium', 'mg', 0, 9],
    ['fer', 'Fer', 'mg', 0, 10],
    ['magnesium', 'Magnésium', 'mg', 0, 11],
    ['potassium', 'Potassium', 'mg', 0, 12],
    ['vit_c', 'Vitamine C', 'mg', 0, 13],
    ['vit_d', 'Vitamine D', 'µg', 0, 14],
];

/** Catégories de recettes (cahier des charges §3.3). Purement descriptives : elles ne limitent pas le type de repas. */
const CATEGORIES_RECETTES = [
    'Soupe', 'Plat principal', 'Entrée / salade', 'Pain / galette', 'Petit-déjeuner', 'Collation', 'Dessert', 'Boisson',
];

/** Comptes de démonstration (option --demo). */
const CHEF_DEMO = ['prenom' => 'Amina', 'nom' => 'Benali', 'email' => 'chef@nutrition.dz',
    'telephone' => '0550 12 34 56', 'specialite' => 'Nutrition clinique'];
const NUTRITIONNISTES_DEMO = [
    ['prenom' => 'Karim', 'nom' => 'Haddad', 'email' => 'k.haddad@nutrition.dz',
        'telephone' => '0661 23 45 67', 'specialite' => 'Nutrition sportive'],
    ['prenom' => 'Sarah', 'nom' => 'Meziane', 'email' => 's.meziane@nutrition.dz',
        'telephone' => '0770 34 56 78', 'specialite' => 'Diabète et maladies métaboliques'],
];

/** Ancienneté des dossiers de démonstration (jours avant l'installation), avant le premier programme. */
const ANCIENNETE_DOSSIERS_DEMO = 60;

/**
 * Historique de démonstration (phase 8A) : patient => [premier nutritionniste, jours avant aujourd'hui, note du chef].
 * Le dossier est créé par ce premier nutritionniste, puis le chef le confie au référent de PATIENTS_DEMO
 * (réaffectation directe, avec une note interne).
 */
const PREMIER_REFERENT_DEMO = [
    'f.mansouri@patient.dz' => ['s.meziane@nutrition.dz', 45,
        'Rééquilibrage de la charge de l\'équipe : je reprends ce suivi. Patiente prévenue par téléphone.'],
];

/**
 * Demandes de démonstration (phase 8A) : patient => demande (dates en jours avant aujourd'hui).
 * « reponse » présente = demande déjà traitée (acceptée) par le chef.
 */
const DEMANDES_DEMO = [
    'r.belkacem@patient.dz' => [
        'type' => Demande::TYPE_CHANGEMENT, 'souhaite' => 's.meziane@nutrition.dz', 'il_y_a' => 2,
        'motif' => "Bonjour,\nLes consultations avec M. Haddad tombent presque toujours pendant mes entraînements du soir, "
            . "et nous avons du mal à nous comprendre sur mes objectifs de prise de masse. Je le remercie pour son travail, "
            . "mais je pense qu'un autre regard me ferait du bien. Serait-il possible d'être suivi par Mme Meziane, "
            . "qui consulte aussi le samedi ?\nMerci d'avance.",
    ],
    'm.cherif@patient.dz' => [
        'type' => Demande::TYPE_SIGNALEMENT, 'souhaite' => null, 'il_y_a' => 6, 'traitee_il_y_a' => 5,
        'motif' => "Sur la fiche de plusieurs repas, la quantité de semoule me paraît beaucoup plus grande que ce que je "
            . "mange d'habitude. Avec mon diabète, cela m'inquiète. J'ai essayé d'appeler le cabinet samedi, sans réponse.",
        'reponse' => "Merci pour votre message, M. Cherif. J'ai vérifié votre programme : les portions de féculents "
            . "correspondent à vos objectifs, mais Mme Meziane les reverra avec vous lors de votre prochaine consultation. "
            . "Le standard est fermé le samedi ; vous pouvez nous écrire ici à tout moment.",
    ],
];

/**
 * Inscription en ligne de démonstration (phase 8B) : une personne inscrite la veille, qui attend
 * que le chef lui attribue un nutritionniste (badge « Demandes » du chef, page d'attente du patient).
 */
const INSCRIPTION_DEMO = [
    'prenom' => 'Nadia', 'nom' => 'Saadi', 'email' => 'n.saadi@patient.dz', 'sexe' => 'femme',
    'date_naissance' => '1987-05-12', 'telephone' => '0552 98 76 54',
    'souhaite' => 's.meziane@nutrition.dz', 'il_y_a' => 1,
    'motif' => "Diabète gestationnel lors de ma dernière grossesse ; je voudrais apprendre à mieux équilibrer "
        . "les repas de toute la famille sans renoncer à nos plats traditionnels.",
];

/** Patients de démonstration (option --demo) : e-mail du nutritionniste référent => dossiers. */
const PATIENTS_DEMO = [
    'k.haddad@nutrition.dz' => [
        ['prenom' => 'Yasmine', 'nom' => 'Boudiaf', 'email' => 'y.boudiaf@patient.dz', 'sexe' => 'femme',
            'date_naissance' => '1992-03-14', 'telephone' => '0551 20 30 40', 'taille_cm' => 165.0, 'poids_kg' => 78.0,
            'niveau_activite' => 'modere', 'objectif' => 'perte_poids', 'allergies' => null,
            'notes' => 'Souhaite perdre 8 kg avant l\'été. Grignotage en fin de journée.'],
        ['prenom' => 'Rachid', 'nom' => 'Belkacem', 'email' => 'r.belkacem@patient.dz', 'sexe' => 'homme',
            'date_naissance' => '1998-11-30', 'telephone' => '0662 45 67 89', 'taille_cm' => 180.0, 'poids_kg' => 68.5,
            'niveau_activite' => 'tres_actif', 'objectif' => 'prise_masse', 'allergies' => null,
            'notes' => 'Football en club, 4 entraînements par semaine.'],
    ],
    's.meziane@nutrition.dz' => [
        ['prenom' => 'Mohamed', 'nom' => 'Cherif', 'email' => 'm.cherif@patient.dz', 'sexe' => 'homme',
            'date_naissance' => '1968-09-02', 'telephone' => '+213 771 23 45 67', 'taille_cm' => 172.0, 'poids_kg' => 88.5,
            'niveau_activite' => 'sedentaire', 'objectif' => 'reequilibrage', 'allergies' => null,
            'notes' => 'Diabète de type 2 traité par metformine. Limiter les sucres rapides.'],
        ['prenom' => 'Lina', 'nom' => 'Hamidi', 'email' => 'l.hamidi@patient.dz', 'sexe' => 'femme',
            'date_naissance' => '2009-06-21', 'telephone' => null, 'taille_cm' => 160.0, 'poids_kg' => 50.0,
            'niveau_activite' => 'tres_actif', 'objectif' => 'maintien',
            'allergies' => 'Arachides et fruits à coque (amandes, noisettes, noix). Allergie sévère : lire les étiquettes.',
            'notes' => 'Lycéenne, pratique la natation. Suivi en lien avec ses parents.'],
    ],
    'chef@nutrition.dz' => [
        ['prenom' => 'Fatima Zohra', 'nom' => 'Mansouri', 'email' => 'f.mansouri@patient.dz', 'sexe' => 'femme',
            'date_naissance' => '1955-01-10', 'telephone' => '0560 11 22 33', 'taille_cm' => 158.0, 'poids_kg' => 66.0,
            'niveau_activite' => 'leger', 'objectif' => 'maintien', 'allergies' => null,
            'notes' => 'Hypertension artérielle : réduire le sel. Aime cuisiner les plats traditionnels.'],
    ],
];

// ----------------------------------------------------------------------
// Petites fonctions d'affichage et de saisie
// ----------------------------------------------------------------------

function afficher(string $texte): void
{
    echo $texte, "\n";
}

function demander(string $question, string $parDefaut = ''): string
{
    echo $question, $parDefaut !== '' ? " [$parDefaut]" : '', ' : ';
    $reponse = trim((string) fgets(STDIN));
    return $reponse === '' ? $parDefaut : $reponse;
}

function arreter(string $message): void
{
    fwrite(STDERR, "ERREUR : $message\n");
    exit(1);
}

// ----------------------------------------------------------------------
// 1. Identité du chef (vérifiée avant de toucher à la base)
// ----------------------------------------------------------------------

$demo = isset($options['demo']);
afficher('=== Installation de ' . APP_NAME . ' — base « ' . DB_NAME . ' » ===');

if ($demo) {
    $chef = CHEF_DEMO;
    $motDePasseChef = MOT_DE_PASSE_DEMO;
    afficher('Mode démonstration : comptes de démonstration créés (mot de passe ' . MOT_DE_PASSE_DEMO . ').');
} else {
    $chef = [
        'prenom' => $options['chef-prenom'] ?? demander('Prénom du nutritionniste chef'),
        'nom' => $options['chef-nom'] ?? demander('Nom du nutritionniste chef'),
        'email' => $options['chef-email'] ?? demander('E-mail du chef (identifiant de connexion)'),
        'telephone' => null,
        'specialite' => null,
    ];
    if (isset($options['chef-mdp'])) {
        $motDePasseChef = $options['chef-mdp'];
    } else {
        afficher('(Attention : le mot de passe sera visible pendant la saisie.)');
        $motDePasseChef = demander('Mot de passe du chef (8 caractères minimum, une lettre et un chiffre)');
    }
}

$validation = (new Validator($chef + ['mot_de_passe' => $motDePasseChef]))
    ->obligatoire('prenom', 'Le prénom')
    ->obligatoire('nom', 'Le nom')
    ->obligatoire('email', "L'e-mail")->email('email')
    ->obligatoire('mot_de_passe', 'Le mot de passe')->motDePasse('mot_de_passe');
if (!$validation->estValide()) {
    arreter(implode(' ', $validation->getErreurs()));
}

// ----------------------------------------------------------------------
// 2. Création de la base et confirmation
// ----------------------------------------------------------------------

try {
    $serveur = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    arreter('connexion à MySQL impossible (' . $e->getMessage() . '). WAMP est-il démarré ?');
}

// Le nom de la base a été vérifié (lettres, chiffres, _) : il peut être placé dans la requête.
$serveur->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

$nbTables = (int) $serveur->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $serveur->quote(DB_NAME)
)->fetchColumn();

if ($nbTables > 0 && !isset($options['force'])) {
    afficher("ATTENTION : la base « " . DB_NAME . " » contient déjà $nbTables table(s).");
    afficher('Toutes ses données (comptes, aliments, recettes, programmes…) vont être EFFACÉES.');
    if (mb_strtolower(demander('Continuer ? (oui/non)', 'non')) !== 'oui') {
        afficher('Installation annulée. Aucune donnée n\'a été modifiée.');
        exit(0);
    }
}

// ----------------------------------------------------------------------
// 3. Schéma : exécution de schema.sql, requête par requête
// ----------------------------------------------------------------------

$db = Database::getConnexion();
$sql = file_get_contents(__DIR__ . '/schema.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql);           // retire les commentaires SQL
$requetes = array_filter(array_map('trim', preg_split('/;\s*$/m', $sql)));
foreach ($requetes as $requete) {
    $db->exec($requete);
}
afficher('Schéma créé : ' . count($requetes) . ' instructions exécutées.');

// ----------------------------------------------------------------------
// 4. Données de base et comptes, dans une seule transaction
// ----------------------------------------------------------------------

$db->beginTransaction();
try {
    $insertion = $db->prepare('INSERT INTO nutriment (code, nom, unite, principal, ordre) VALUES (?, ?, ?, ?, ?)');
    foreach (NUTRIMENTS as $nutriment) {
        $insertion->execute($nutriment);
    }
    afficher(count(NUTRIMENTS) . ' nutriments insérés.');

    $insertion = $db->prepare('INSERT INTO categorie_recette (nom) VALUES (?)');
    foreach (CATEGORIES_RECETTES as $categorie) {
        $insertion->execute([$categorie]);
    }
    afficher(count(CATEGORIES_RECETTES) . ' catégories de recettes insérées.');

    // Le compte chef est créé avec la classe métier (mot de passe haché, tables utilisateur + nutritionniste).
    $compteChef = new NutritionnisteChef();
    $compteChef->setPrenom($chef['prenom']);
    $compteChef->setNom($chef['nom']);
    $compteChef->setEmail($chef['email']);
    $compteChef->setTelephone($chef['telephone']);
    $compteChef->setSpecialite($chef['specialite']);
    $compteChef->enregistrer($motDePasseChef);
    afficher('Compte chef créé : ' . $compteChef->getEmail());

    if ($demo) {
        $referents = [$compteChef->getEmail() => $compteChef];
        foreach (NUTRITIONNISTES_DEMO as $donnees) {
            $compte = $compteChef->ajouterNutritionniste($donnees, MOT_DE_PASSE_DEMO);
            $referents[$compte->getEmail()] = $compte;
            afficher('Compte nutritionniste de démonstration créé : ' . $compte->getEmail());
        }
        // Dates de démonstration (les méthodes métier écrivent « maintenant ») : on vieillit
        // ensuite les lignes avec ces requêtes, réservées à l'installateur.
        $ilYA = fn (int $jours, string $heure): string => (new DateTimeImmutable('today'))
            ->modify("-$jours days")->format('Y-m-d') . ' ' . $heure;
        $vieillirDossier = $db->prepare('UPDATE utilisateur SET date_creation = ? WHERE id = ?');
        $vieillirAffectation = $db->prepare('UPDATE affectation SET date_affectation = ? WHERE id = ?');
        // Les comptes de l'équipe existent avant les dossiers des patients.
        foreach ($referents as $compte) {
            $vieillirDossier->execute([$ilYA(ANCIENNETE_DOSSIERS_DEMO + 30, '08:30:00'), $compte->getId()]);
        }

        // Chaque patient est créé par son nutritionniste (méthode métier creerPatient()), ce qui
        // écrit aussi la première ligne de son historique (affectation).
        $patientsDemo = [];
        foreach (PATIENTS_DEMO as $emailReferent => $patients) {
            foreach ($patients as $donnees) {
                [$emailCreateur, $joursReaffectation, $note] = PREMIER_REFERENT_DEMO[$donnees['email']] ?? [$emailReferent, null, null];
                $patient = $referents[$emailCreateur]->creerPatient($donnees, MOT_DE_PASSE_DEMO);
                $vieillirDossier->execute([$ilYA(ANCIENNETE_DOSSIERS_DEMO, '10:00:00'), $patient->getId()]);
                foreach ($patient->getHistoriqueAffectations() as $affectation) {
                    $vieillirAffectation->execute([$ilYA(ANCIENNETE_DOSSIERS_DEMO, '10:00:00'), $affectation->getId()]);
                }
                if ($joursReaffectation !== null) {
                    // Réaffectation directe par le chef (avec une note interne), plus tard.
                    $affectation = $compteChef->reaffecterPatient($patient, $referents[$emailReferent], $note);
                    $vieillirAffectation->execute([$ilYA($joursReaffectation, '09:30:00'), $affectation->getId()]);
                }
                $patientsDemo[$patient->getEmail()] = $patient;
                afficher('Patient de démonstration créé : ' . $patient->getEmail() . ' (suivi par ' . $emailReferent . ')');
            }
        }

        // Demandes des patients au chef (méthodes métier, puis dates de démonstration).
        $vieillirDemande = $db->prepare('UPDATE demande SET date_creation = ?, date_traitement = ? WHERE id = ?');
        foreach (DEMANDES_DEMO as $email => $d) {
            $souhaiteId = $d['souhaite'] === null ? null : $referents[$d['souhaite']]->getId();
            $demande = Demande::creer($patientsDemo[$email], $d['type'], $d['motif'], $souhaiteId);
            $dateTraitement = null;
            if (isset($d['reponse'])) {
                $compteChef->accepterDemande($demande, null, $d['reponse']);
                $dateTraitement = $ilYA($d['traitee_il_y_a'], '11:15:00');
            }
            $vieillirDemande->execute([$ilYA($d['il_y_a'], '18:40:00'), $dateTraitement, $demande->getId()]);
            afficher('Demande de démonstration : ' . $email . ' (' . Demande::TYPES[$d['type']] . ', '
                . ($dateTraitement === null ? 'en attente' : 'traitée') . ')');
        }

        // Inscription en ligne en attente (même chemin que le formulaire public : Inscription::valider()
        // puis enregistrer()). Pas d'adresse IP : la démonstration ne compte pas dans la limite RG23.
        $d = INSCRIPTION_DEMO;
        $inscription = new Inscription([
            'prenom' => $d['prenom'], 'nom' => $d['nom'], 'email' => $d['email'], 'sexe' => $d['sexe'],
            'date_naissance' => $d['date_naissance'], 'telephone' => $d['telephone'],
            'mot_de_passe' => MOT_DE_PASSE_DEMO, 'mot_de_passe_confirmation' => MOT_DE_PASSE_DEMO,
            'nutritionniste_souhaite_id' => (string) $referents[$d['souhaite']]->getId(),
            'motif' => $d['motif'], 'consentement' => '1',
        ]);
        $erreurs = $inscription->valider(time() - 60, null);
        if ($erreurs !== []) {
            throw new RuntimeException('inscription de démonstration invalide : ' . implode(' ', $erreurs));
        }
        $inscrit = $inscription->enregistrer(null);
        $vieillirDossier->execute([$ilYA($d['il_y_a'], '20:15:00'), $inscrit->getId()]);
        $db->prepare('UPDATE patient SET date_consentement = ? WHERE utilisateur_id = ?')
            ->execute([$ilYA($d['il_y_a'], '20:15:00'), $inscrit->getId()]);
        $db->prepare("UPDATE demande SET date_creation = ? WHERE patient_id = ? AND type = 'inscription'")
            ->execute([$ilYA($d['il_y_a'], '20:15:00'), $inscrit->getId()]);
        afficher('Inscription en ligne de démonstration (en attente) : ' . $inscrit->getEmail());
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    arreter('installation interrompue, données de base annulées : ' . $e->getMessage());
}

afficher('Installation terminée. Adresse : http://localhost/' . basename(RACINE) . '/');
