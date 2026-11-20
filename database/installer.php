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
 *                  démonstration remplace alors les options --chef-…)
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
        foreach (NUTRITIONNISTES_DEMO as $donnees) {
            $compte = $compteChef->ajouterNutritionniste($donnees, MOT_DE_PASSE_DEMO);
            afficher('Compte nutritionniste de démonstration créé : ' . $compte->getEmail());
        }
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    arreter('installation interrompue, données de base annulées : ' . $e->getMessage());
}

afficher('Installation terminée. Adresse : http://localhost/' . basename(RACINE) . '/');
