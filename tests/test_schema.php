<?php

/**
 * Tests du schéma de la base (database/schema.sql).
 *
 * Le schéma est exécuté deux fois de suite dans une base temporaire
 * « nutrition_test_schema » (il doit être ré-exécutable), puis les contraintes
 * qui traduisent les règles de gestion sont vérifiées par des insertions.
 * La base temporaire est supprimée à la fin ; la base « nutrition » n'est pas touchée.
 * Lancement : C:\wamp64\bin\php\php8.3.28\php.exe tests/test_schema.php
 */

declare(strict_types=1);

require __DIR__ . '/outils.php';

const BASE_TEST = 'nutrition_test_schema';

$serveur = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$serveur->exec('DROP DATABASE IF EXISTS ' . BASE_TEST);
$serveur->exec('CREATE DATABASE ' . BASE_TEST . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$serveur->exec('USE ' . BASE_TEST);

/** Exécute schema.sql requête par requête (même découpage que l'installateur). */
function executerSchema(PDO $db): int
{
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
    $requetes = array_filter(array_map('trim', preg_split('/;\s*$/m', $sql)));
    foreach ($requetes as $requete) {
        $db->exec($requete);
    }
    return count($requetes);
}

/** La requête doit être refusée par la base. */
function refuse(PDO $db, string $description, string $sql): void
{
    try {
        $db->exec($sql);
        verifier($description, false, 'requête acceptée');
    } catch (PDOException $e) {
        verifier($description, true);
    }
}

try {
    section('Ré-exécution du schéma');
    executerSchema($serveur);
    verifier('deuxième exécution sans erreur', executerSchema($serveur) > 0);
    $tables = $serveur->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '" . BASE_TEST . "'")->fetchColumn();
    verifierEgal('20 tables (dont demande et affectation, phase 8A ; retour_programme et avis_repas, phase 8C ; allergene, allergene_aliment et patient_exclusion, phase 8D)', 20, (int) $tables);
    $nonInnodb = $serveur->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '" . BASE_TEST
        . "' AND (engine <> 'InnoDB' OR table_collation <> 'utf8mb4_unicode_ci')")->fetchColumn();
    verifierEgal('toutes en InnoDB / utf8mb4_unicode_ci', 0, (int) $nonInnodb);
    $cascades = $serveur->query("SELECT GROUP_CONCAT(constraint_name ORDER BY constraint_name) FROM information_schema.referential_constraints
        WHERE constraint_schema = '" . BASE_TEST . "' AND delete_rule = 'CASCADE'")->fetchColumn();
    verifierEgal('CASCADE seulement pour les lignes enfants', 'fk_aliment_nutriment_aliment,fk_allergene_aliment_aliment,fk_allergene_aliment_allergene,fk_avis_repas_retour,fk_ingredient_recette,'
        . 'fk_repas_programme_programme,fk_suivi_repas_repas_programme', $cascades);
    $setNull = $serveur->query("SELECT GROUP_CONCAT(constraint_name ORDER BY constraint_name) FROM information_schema.referential_constraints
        WHERE constraint_schema = '" . BASE_TEST . "' AND delete_rule = 'SET NULL'")->fetchColumn();
    verifierEgal('phase 8C : SET NULL pour les instantanés et les retours d\'un programme supprimé',
        'fk_avis_repas_recette,fk_avis_repas_repas_programme,fk_retour_programme_programme', $setNull);

    section('Jeu de données minimal');
    $serveur->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
    $serveur->exec("INSERT INTO utilisateur (id, nom, prenom, email, mot_de_passe, role) VALUES
        (1, 'A', 'A', 'n1@x.dz', 'h', 'nutritionniste'), (2, 'B', 'B', 'n2@x.dz', 'h', 'nutritionniste'), (3, 'P', 'P', 'p@x.dz', 'h', 'patient')");
    $serveur->exec('INSERT INTO nutritionniste (utilisateur_id) VALUES (1), (2)');
    $serveur->exec("INSERT INTO patient (utilisateur_id, nutritionniste_id, sexe, date_naissance) VALUES (3, 1, 'femme', '1990-01-01')");
    $serveur->exec("INSERT INTO categorie_aliment (id, nom) VALUES (1, 'Céréales')");
    $serveur->exec("INSERT INTO aliment (id, nom, categorie_id, source, code_ciqual) VALUES (1, 'Semoule', 1, 'ciqual', 9001), (2, 'Carotte', 1, 'ciqual', 20009)");
    $serveur->exec("INSERT INTO nutriment (id, code, nom, unite) VALUES (1, 'energie', 'Énergie', 'kcal'), (2, 'fibres', 'Fibres', 'g')");
    $serveur->exec('INSERT INTO aliment_nutriment VALUES (1, 1, 360), (1, 2, NULL), (2, 1, 0)');
    $serveur->exec("INSERT INTO categorie_recette (id, nom) VALUES (1, 'Plat principal'), (2, 'Pain / galette')");
    $serveur->exec("INSERT INTO recette (id, nom, categorie_id, nb_portions, auteur_id) VALUES (1, 'Couscous', 1, 2, 1), (2, 'Msemen', 2, 4, 2)");
    $serveur->exec('INSERT INTO ingredient (recette_id, aliment_id, quantite) VALUES (1, 1, 200), (2, 2, 100)');
    $serveur->exec("INSERT INTO programme (id, patient_id, nutritionniste_id, titre, date_debut, date_fin) VALUES (1, 3, 1, 'P1', '2026-12-01', '2026-12-07')");
    $serveur->exec("INSERT INTO repas_programme (id, programme_id, date_repas, type_repas, recette_id, nb_portions) VALUES (1, 1, '2026-12-02', 'dejeuner', 1, 1.5)");
    verifier('données de base insérées', true);

    section('Valeurs inconnues');
    $valeurs = $serveur->query('SELECT aliment_id, nutriment_id, valeur_pour_100 FROM aliment_nutriment ORDER BY aliment_id, nutriment_id')->fetchAll();
    verifier('NULL reste NULL (inconnu)', $valeurs[1]['valeur_pour_100'] === null);
    verifier('0 reste 0 (connu, nul)', $valeurs[2]['valeur_pour_100'] !== null && (float) $valeurs[2]['valeur_pour_100'] === 0.0);

    section('Contraintes des règles de gestion');
    refuse($serveur, 'RG02 : quantité nulle refusée', 'INSERT INTO ingredient (recette_id, aliment_id, quantite) VALUES (1, 2, 0)');
    refuse($serveur, 'RG02 : recette à 0 portion refusée', 'UPDATE recette SET nb_portions = 0 WHERE id = 1');
    refuse($serveur, 'RG03 : même aliment deux fois dans une recette refusé', 'INSERT INTO ingredient (recette_id, aliment_id, quantite) VALUES (1, 1, 50)');
    refuse($serveur, 'RG04 : aliment utilisé non supprimable', 'DELETE FROM aliment WHERE id = 1');
    refuse($serveur, 'RG05 : recette planifiée non supprimable', 'DELETE FROM recette WHERE id = 1');
    refuse($serveur, 'RG07 : patient rattaché à un non-nutritionniste refusé', 'UPDATE patient SET nutritionniste_id = 3 WHERE utilisateur_id = 3');
    refuse($serveur, 'RG08 : date de fin avant la date de début refusée', "UPDATE programme SET date_fin = '2026-11-30' WHERE id = 1");
    refuse($serveur, 'RG14 : 1,3 portion refusée', 'UPDATE repas_programme SET nb_portions = 1.3 WHERE id = 1');
    refuse($serveur, 'RG14 : 5,5 portions refusées', 'UPDATE repas_programme SET nb_portions = 5.5 WHERE id = 1');
    refuse($serveur, 'RG16 : même recette deux fois dans une case refusée',
        "INSERT INTO repas_programme (programme_id, date_repas, type_repas, recette_id) VALUES (1, '2026-12-02', 'dejeuner', 1)");
    $serveur->exec("INSERT INTO repas_programme (programme_id, date_repas, type_repas, recette_id) VALUES (1, '2026-12-02', 'dejeuner', 2)");
    verifier('RG16 : une autre recette dans la même case acceptée', true);
    $serveur->exec("INSERT INTO repas_programme (programme_id, date_repas, type_repas, recette_id) VALUES (1, '2026-12-02', 'diner', 1)");
    verifier('RG16 : la même recette dans une autre case acceptée', true);
    $serveur->exec("INSERT INTO repas_programme (programme_id, date_repas, type_repas, recette_id) VALUES (1, '2026-12-02', 'collation', 2)");
    verifier('catégorie descriptive : un « Pain / galette » planifié en collation', true);
    refuse($serveur, 'e-mail en double refusé', "INSERT INTO utilisateur (nom, prenom, email, mot_de_passe, role) VALUES ('X', 'Y', 'N1@x.dz', 'h', 'patient')");
    refuse($serveur, 'aliment Ciqual sans code refusé', "INSERT INTO aliment (nom, categorie_id, source) VALUES ('X', 1, 'ciqual')");
    $serveur->exec("INSERT INTO suivi_repas (repas_programme_id, statut) VALUES (1, 'realise')");
    refuse($serveur, 'un seul suivi par repas', "INSERT INTO suivi_repas (repas_programme_id, statut) VALUES (1, 'partiel')");

    section('Suppressions en cascade');
    $serveur->exec('DELETE FROM programme WHERE id = 1');
    verifierEgal('programme supprimé → ses repas et suivis aussi', 0,
        (int) $serveur->query('SELECT (SELECT COUNT(*) FROM repas_programme) + (SELECT COUNT(*) FROM suivi_repas)')->fetchColumn());
    $serveur->exec('DELETE FROM recette WHERE id = 2');
    verifierEgal('recette supprimée → ses ingrédients aussi', 0, (int) $serveur->query('SELECT COUNT(*) FROM ingredient WHERE recette_id = 2')->fetchColumn());
} finally {
    $serveur->exec('DROP DATABASE IF EXISTS ' . BASE_TEST);
}

resume();
