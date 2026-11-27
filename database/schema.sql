-- ============================================================
-- Application « Nutrition » — schéma de la base de données
-- Cible : MySQL 8.4 (WAMP), moteur InnoDB, utf8mb4_unicode_ci
-- Référence : cahier des charges §6.4 et CLAUDE.md §4
--
-- Ce script est ré-exécutable : il supprime puis recrée toutes
-- les tables. ATTENTION : toutes les données sont effacées.
-- Il ne crée pas la base : il s'exécute dans la base courante
-- (mysql -u root nutrition < database/schema.sql).
--
-- Conventions :
--   * valeurs nutritionnelles DECIMAL(10,3) NULL : NULL = inconnue
--     (jamais confondue avec 0) ;
--   * quantités DECIMAL(8,2), portions planifiées DECIMAL(4,1) ;
--   * chaque clé étrangère a un ON DELETE explicite : RESTRICT par
--     défaut, CASCADE seulement pour les lignes « enfants » pures.
-- ============================================================

-- Mode strict pour cette session : une valeur invalide provoque
-- une erreur au lieu d'être tronquée silencieusement
-- (le serveur WAMP est configuré avec un sql_mode vide).
SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Suppression des tables (ordre inverse des dépendances)
-- ------------------------------------------------------------
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS patient_exclusion;
DROP TABLE IF EXISTS allergene_aliment;
DROP TABLE IF EXISTS allergene;
DROP TABLE IF EXISTS avis_repas;
DROP TABLE IF EXISTS retour_programme;
DROP TABLE IF EXISTS affectation;
DROP TABLE IF EXISTS demande;
DROP TABLE IF EXISTS suivi_repas;
DROP TABLE IF EXISTS repas_programme;
DROP TABLE IF EXISTS programme;
DROP TABLE IF EXISTS ingredient;
DROP TABLE IF EXISTS recette;
DROP TABLE IF EXISTS categorie_recette;
DROP TABLE IF EXISTS aliment_nutriment;
DROP TABLE IF EXISTS nutriment;
DROP TABLE IF EXISTS aliment;
DROP TABLE IF EXISTS categorie_aliment;
DROP TABLE IF EXISTS patient;
DROP TABLE IF EXISTS nutritionniste;
DROP TABLE IF EXISTS utilisateur;
SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- 1. UTILISATEURS (héritage : une table par classe)
-- ============================================================

-- Données communes à tous les utilisateurs (classe abstraite Utilisateur).
-- RG06 : un compte n'est jamais supprimé, seulement désactivé (actif = 0).
CREATE TABLE utilisateur (
    id                  INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    nom                 VARCHAR(100)     NOT NULL,
    prenom              VARCHAR(100)     NOT NULL,
    email               VARCHAR(190)     NOT NULL,
    mot_de_passe        VARCHAR(255)     NOT NULL COMMENT 'Haché avec password_hash()',
    role                ENUM('chef', 'nutritionniste', 'patient') NOT NULL,
    actif               TINYINT(1)       NOT NULL DEFAULT 1,
    date_creation       DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    derniere_connexion  DATETIME         NULL,
    tour_vu_le          DATETIME         NULL COMMENT 'Phase 8F : visite guidée de l''espace patient vue ou passée (NULL = à montrer)',
    PRIMARY KEY (id),
    UNIQUE KEY uq_utilisateur_email (email),
    KEY idx_utilisateur_role (role),
    CONSTRAINT chk_utilisateur_actif CHECK (actif IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Données propres aux nutritionnistes. Le chef ayant aussi le rôle
-- de nutritionniste (héritage), il possède également une ligne ici.
CREATE TABLE nutritionniste (
    utilisateur_id  INT UNSIGNED  NOT NULL,
    telephone       VARCHAR(20)   NULL,
    specialite      VARCHAR(150)  NULL,
    PRIMARY KEY (utilisateur_id),
    CONSTRAINT fk_nutritionniste_utilisateur
        FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Données propres aux patients.
-- RG07 : un patient est rattaché à au plus un nutritionniste (une seule colonne).
-- RG22 : NULL seulement pour une personne inscrite en ligne, tant que le chef ne lui
-- a pas attribué de nutritionniste (inscription en attente ou refusée).
CREATE TABLE patient (
    utilisateur_id     INT UNSIGNED  NOT NULL,
    nutritionniste_id  INT UNSIGNED  NULL COMMENT 'RG07 / RG22 : NULL seulement pendant une inscription en ligne en attente ou refusée',
    sexe               ENUM('homme', 'femme') NOT NULL,
    date_naissance     DATE          NOT NULL,
    telephone          VARCHAR(20)   NULL,
    taille_cm          DECIMAL(5,1)  NULL,
    poids_kg           DECIMAL(5,2)  NULL,
    niveau_activite    ENUM('sedentaire', 'leger', 'modere', 'tres_actif', 'extreme') NULL,
    objectif           ENUM('perte_poids', 'prise_masse', 'maintien', 'reequilibrage', 'autre') NULL,
    allergies          TEXT          NULL COMMENT 'Autres précisions sur les allergies (texte libre) ; les exclusions structurées sont dans patient_exclusion (phase 8D)',
    notes              TEXT          NULL COMMENT 'Notes du nutritionniste',
    date_consentement  DATETIME      NULL COMMENT 'Inscription en ligne : consentement (loi 18-07) ; NULL = dossier créé à la clinique',
    PRIMARY KEY (utilisateur_id),
    KEY idx_patient_nutritionniste (nutritionniste_id),
    CONSTRAINT fk_patient_utilisateur
        FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_patient_nutritionniste
        FOREIGN KEY (nutritionniste_id) REFERENCES nutritionniste (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_patient_taille CHECK (taille_cm IS NULL OR taille_cm BETWEEN 50 AND 250),
    CONSTRAINT chk_patient_poids  CHECK (poids_kg IS NULL OR poids_kg BETWEEN 2 AND 400)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 2. ALIMENTS ET NUTRIMENTS
-- ============================================================

-- Catégories d'aliments (groupes Ciqual + catégories ajoutées par le chef).
CREATE TABLE categorie_aliment (
    id   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    nom  VARCHAR(150)  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categorie_aliment_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Aliments : importés de Ciqual ou ajoutés par un nutritionniste.
-- RG01 : les valeurs sont exprimées pour 100 g ou 100 ml (colonne unite).
CREATE TABLE aliment (
    id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    nom            VARCHAR(255)  NOT NULL,
    categorie_id   INT UNSIGNED  NOT NULL,
    unite          ENUM('g', 'ml') NOT NULL DEFAULT 'g',
    source         ENUM('ciqual', 'personnalise') NOT NULL DEFAULT 'personnalise',
    code_ciqual    INT UNSIGNED  NULL COMMENT 'alim_code de Ciqual ; NULL pour un aliment personnalisé',
    remarque       TEXT          NULL COMMENT 'Origine des valeurs pour un aliment personnalisé',
    cree_par       INT UNSIGNED  NULL COMMENT 'NULL pour un aliment importé de Ciqual',
    date_creation  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_aliment_code_ciqual (code_ciqual),
    KEY idx_aliment_nom (nom),
    KEY idx_aliment_categorie (categorie_id),
    KEY idx_aliment_cree_par (cree_par),
    CONSTRAINT fk_aliment_categorie
        FOREIGN KEY (categorie_id) REFERENCES categorie_aliment (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_aliment_cree_par
        FOREIGN KEY (cree_par) REFERENCES nutritionniste (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    -- Un aliment Ciqual a toujours un code ; un aliment personnalisé n'en a pas.
    CONSTRAINT chk_aliment_source_code CHECK (
        (source = 'ciqual' AND code_ciqual IS NOT NULL)
        OR (source = 'personnalise' AND code_ciqual IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nutriments suivis (liste modifiable par le chef, cahier §4).
CREATE TABLE nutriment (
    id         INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    code       VARCHAR(30)      NOT NULL COMMENT 'Identifiant stable utilisé dans le code (energie, proteines…)',
    nom        VARCHAR(100)     NOT NULL,
    unite      VARCHAR(10)      NOT NULL COMMENT 'kcal, g, mg, µg',
    principal  TINYINT(1)       NOT NULL DEFAULT 0 COMMENT '1 = affiché partout, 0 = fiches détaillées',
    ordre      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_nutriment_code (code),
    CONSTRAINT chk_nutriment_principal CHECK (principal IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Valeur d'un nutriment pour 100 g/ml d'un aliment (classe d'association).
-- NULL = valeur inconnue ; l'absence de ligne a le même sens.
CREATE TABLE aliment_nutriment (
    aliment_id       INT UNSIGNED   NOT NULL,
    nutriment_id     INT UNSIGNED   NOT NULL,
    valeur_pour_100  DECIMAL(10,3)  NULL,
    PRIMARY KEY (aliment_id, nutriment_id),
    KEY idx_aliment_nutriment_nutriment (nutriment_id),
    CONSTRAINT fk_aliment_nutriment_aliment
        FOREIGN KEY (aliment_id) REFERENCES aliment (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_aliment_nutriment_nutriment
        FOREIGN KEY (nutriment_id) REFERENCES nutriment (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_aliment_nutriment_valeur CHECK (valeur_pour_100 IS NULL OR valeur_pour_100 >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. RECETTES
-- ============================================================

-- Catégories de recettes (soupe, plat principal, entrée/salade…).
CREATE TABLE categorie_recette (
    id   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    nom  VARCHAR(100)  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categorie_recette_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recettes de la bibliothèque partagée.
-- RG02 : au moins 1 portion (nb_portions entier de 1 à 50).
CREATE TABLE recette (
    id                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    nom                VARCHAR(150)      NOT NULL,
    categorie_id       INT UNSIGNED      NOT NULL,
    origine            ENUM('traditionnelle', 'moderne') NOT NULL DEFAULT 'traditionnelle',
    description        TEXT              NULL,
    instructions       TEXT              NULL COMMENT 'Étapes de préparation, une par ligne',
    nb_portions        TINYINT UNSIGNED  NOT NULL DEFAULT 1,
    temps_preparation  SMALLINT UNSIGNED NULL COMMENT 'En minutes',
    auteur_id          INT UNSIGNED      NOT NULL,
    date_creation      DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification  DATETIME          NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_recette_nom (nom),
    KEY idx_recette_categorie (categorie_id),
    KEY idx_recette_auteur (auteur_id),
    CONSTRAINT fk_recette_categorie
        FOREIGN KEY (categorie_id) REFERENCES categorie_recette (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_recette_auteur
        FOREIGN KEY (auteur_id) REFERENCES nutritionniste (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_recette_nb_portions CHECK (nb_portions BETWEEN 1 AND 50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ingrédients d'une recette (classe d'association Recette–Aliment).
-- RG02 : quantité strictement positive.
-- RG03 : un même aliment une seule fois par recette (clé unique).
-- RG04 : un aliment utilisé ne peut pas être supprimé (FK aliment en RESTRICT).
CREATE TABLE ingredient (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    recette_id  INT UNSIGNED      NOT NULL,
    aliment_id  INT UNSIGNED      NOT NULL,
    quantite    DECIMAL(8,2)      NOT NULL COMMENT 'En g ou ml, selon l''unité de l''aliment (RG01)',
    ordre       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ingredient_recette_aliment (recette_id, aliment_id),
    KEY idx_ingredient_aliment (aliment_id),
    CONSTRAINT fk_ingredient_recette
        FOREIGN KEY (recette_id) REFERENCES recette (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_ingredient_aliment
        FOREIGN KEY (aliment_id) REFERENCES aliment (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_ingredient_quantite CHECK (quantite > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. PROGRAMMES ET SUIVI
-- ============================================================

-- Programme alimentaire daté d'un patient.
-- nutritionniste_id = auteur du programme (« Élaboré par … »), conservé si le patient est réaffecté.
-- RG15 : il ne sert PAS à décider de l'accès ; l'accès dépend de patient.nutritionniste_id.
-- RG08 : date_fin >= date_debut (contrainte CHECK).
-- RG09 (un seul programme actif par patient) est garanti en PHP, dans une transaction.
CREATE TABLE programme (
    id                  INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    patient_id          INT UNSIGNED   NOT NULL,
    nutritionniste_id   INT UNSIGNED   NOT NULL,
    titre               VARCHAR(150)   NOT NULL,
    date_debut          DATE           NOT NULL,
    date_fin            DATE           NOT NULL,
    objectif_energie    DECIMAL(10,3)  NULL COMMENT 'kcal par jour',
    objectif_proteines  DECIMAL(10,3)  NULL COMMENT 'g par jour',
    objectif_glucides   DECIMAL(10,3)  NULL COMMENT 'g par jour',
    objectif_lipides    DECIMAL(10,3)  NULL COMMENT 'g par jour',
    statut              ENUM('brouillon', 'propose', 'a_revoir', 'actif', 'termine') NOT NULL DEFAULT 'brouillon',
    remarques           TEXT           NULL,
    date_creation       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_proposition    DATETIME       NULL COMMENT 'Phase 8C : dernière proposition au patient',
    date_acceptation    DATETIME       NULL COMMENT 'Phase 8C : acceptation par le patient (RG24)',
    numero_tour         TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Phase 8C : nombre de propositions faites',
    PRIMARY KEY (id),
    KEY idx_programme_patient_statut (patient_id, statut),
    KEY idx_programme_nutritionniste (nutritionniste_id),
    KEY idx_programme_statut_fin (statut, date_fin),
    CONSTRAINT fk_programme_patient
        FOREIGN KEY (patient_id) REFERENCES patient (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_programme_nutritionniste
        FOREIGN KEY (nutritionniste_id) REFERENCES nutritionniste (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_programme_dates CHECK (date_fin >= date_debut),
    CONSTRAINT chk_programme_objectifs CHECK (
        (objectif_energie IS NULL OR objectif_energie > 0)
        AND (objectif_proteines IS NULL OR objectif_proteines > 0)
        AND (objectif_glucides IS NULL OR objectif_glucides > 0)
        AND (objectif_lipides IS NULL OR objectif_lipides > 0)
    ),
    -- Phase 8C : un programme n'est actif (puis terminé) QUE s'il a été accepté par le patient.
    -- La base refuse donc un programme « actif » sans date d'acceptation, et l'inverse.
    CONSTRAINT chk_programme_acceptation CHECK ((statut IN ('actif', 'termine')) = (date_acceptation IS NOT NULL)),
    -- Un programme proposé ou à revoir a forcément été proposé au moins une fois.
    CONSTRAINT chk_programme_tour CHECK (statut NOT IN ('propose', 'a_revoir') OR (numero_tour > 0 AND date_proposition IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Repas planifié : une recette, un jour réel, un type de repas.
-- RG05 : une recette utilisée dans un programme ne peut pas être supprimée (FK RESTRICT).
-- RG08 (date dans les bornes du programme) est vérifiée en PHP.
-- RG14 : 0,5 <= nb_portions <= 5, par pas de 0,5 (contrainte CHECK).
-- RG16 : une recette au plus une fois par case (programme, date, type de repas) : clé unique.
--        Cette clé commence par (programme_id, date_repas) : elle sert aussi d'index
--        pour charger les repas d'un jour ou d'une semaine.
CREATE TABLE repas_programme (
    id            INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    programme_id  INT UNSIGNED   NOT NULL,
    date_repas    DATE           NOT NULL,
    type_repas    ENUM('petit_dejeuner', 'dejeuner', 'collation', 'diner') NOT NULL,
    recette_id    INT UNSIGNED   NOT NULL,
    nb_portions   DECIMAL(4,1)   NOT NULL DEFAULT 1.0,
    remarque      VARCHAR(255)   NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_repas_programme_case_recette (programme_id, date_repas, type_repas, recette_id),
    KEY idx_repas_programme_recette (recette_id),
    CONSTRAINT fk_repas_programme_programme
        FOREIGN KEY (programme_id) REFERENCES programme (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_repas_programme_recette
        FOREIGN KEY (recette_id) REFERENCES recette (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_repas_programme_portions CHECK (
        nb_portions BETWEEN 0.5 AND 5.0
        AND nb_portions * 2 = FLOOR(nb_portions * 2)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Suivi d'un repas planifié par le patient (au plus un suivi par repas).
-- RG12 (date passée ou du jour, programme actif) est vérifiée en PHP.
CREATE TABLE suivi_repas (
    id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    repas_programme_id  INT UNSIGNED  NOT NULL,
    statut              ENUM('realise', 'partiel', 'non_realise') NOT NULL,
    commentaire         VARCHAR(500)  NULL,
    date_saisie         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_suivi_repas_repas (repas_programme_id),
    CONSTRAINT fk_suivi_repas_repas_programme
        FOREIGN KEY (repas_programme_id) REFERENCES repas_programme (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. DEMANDES DES PATIENTS ET HISTORIQUE DES AFFECTATIONS (phase 8A)
-- ============================================================

-- Demande écrite par un patient au nutritionniste chef.
-- RG18 : confidentielle (seuls le patient et le chef la voient) : contrôlé en PHP.
-- RG19 (une seule demande de changement en attente, motif d'au moins 20 caractères)
-- est vérifiée en PHP : la longueur minimale dépend du type (motif facultatif pour une inscription).
-- RG20 : un refus porte toujours une réponse (contrainte CHECK ci-dessous).
-- Type « inscription » (phase 8B, RG22) : écrite dans la même transaction que le compte du
-- patient (qui existe donc déjà : patient_id reste NOT NULL) ; adresse_ip sert à RG23.
CREATE TABLE demande (
    id                          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    patient_id                  INT UNSIGNED  NOT NULL,
    type                        ENUM('changement_nutritionniste', 'signalement', 'autre', 'inscription') NOT NULL,
    motif                       TEXT          NOT NULL,
    nutritionniste_souhaite_id  INT UNSIGNED  NULL COMMENT 'Changement : nutritionniste souhaité (facultatif)',
    statut                      ENUM('en_attente', 'acceptee', 'refusee') NOT NULL DEFAULT 'en_attente',
    reponse                     TEXT          NULL COMMENT 'Réponse du chef au patient',
    traitee_par                 INT UNSIGNED  NULL,
    date_creation               DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_traitement             DATETIME      NULL,
    adresse_ip                  VARCHAR(45)   NULL COMMENT 'Inscription en ligne seulement : limite de 3 par heure et par adresse (RG23)',
    PRIMARY KEY (id),
    KEY idx_demande_patient (patient_id),
    KEY idx_demande_inscription_ip (type, adresse_ip, date_creation),
    KEY idx_demande_statut_date (statut, date_creation),
    KEY idx_demande_souhaite (nutritionniste_souhaite_id),
    KEY idx_demande_traitee_par (traitee_par),
    CONSTRAINT fk_demande_patient
        FOREIGN KEY (patient_id) REFERENCES patient (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_demande_souhaite
        FOREIGN KEY (nutritionniste_souhaite_id) REFERENCES nutritionniste (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_demande_traitee_par
        FOREIGN KEY (traitee_par) REFERENCES nutritionniste (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    -- Une demande en attente n'a pas de date de traitement ; une demande traitée en a une.
    -- (MySQL interdit d'utiliser dans un CHECK une colonne de clé étrangère « ON UPDATE CASCADE » :
    -- traitee_par est donc renseigné par le PHP, Demande::enregistrerTraitement().)
    CONSTRAINT chk_demande_traitement CHECK ((statut = 'en_attente') = (date_traitement IS NULL)),
    CONSTRAINT chk_demande_refus_reponse CHECK (statut <> 'refusee' OR reponse IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historique de « qui suit ce patient » : une ligne à la création du patient
-- (ancien_nutritionniste_id NULL), puis une ligne à CHAQUE réaffectation, écrite dans
-- la même transaction que la modification de patient.nutritionniste_id.
-- demande_id : la demande du patient à l'origine du changement (NULL = décision directe du chef).
-- note : note interne du chef, visible par le chef seulement (RG18).
CREATE TABLE affectation (
    id                          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    patient_id                  INT UNSIGNED  NOT NULL,
    ancien_nutritionniste_id    INT UNSIGNED  NULL,
    nouveau_nutritionniste_id   INT UNSIGNED  NOT NULL,
    date_affectation            DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    effectuee_par               INT UNSIGNED  NOT NULL,
    demande_id                  INT UNSIGNED  NULL,
    note                        TEXT          NULL,
    PRIMARY KEY (id),
    KEY idx_affectation_patient_date (patient_id, date_affectation),
    KEY idx_affectation_ancien (ancien_nutritionniste_id),
    KEY idx_affectation_nouveau (nouveau_nutritionniste_id),
    KEY idx_affectation_effectuee_par (effectuee_par),
    UNIQUE KEY uq_affectation_demande (demande_id),
    CONSTRAINT fk_affectation_patient
        FOREIGN KEY (patient_id) REFERENCES patient (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_affectation_ancien
        FOREIGN KEY (ancien_nutritionniste_id) REFERENCES nutritionniste (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_affectation_nouveau
        FOREIGN KEY (nouveau_nutritionniste_id) REFERENCES nutritionniste (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_affectation_effectuee_par
        FOREIGN KEY (effectuee_par) REFERENCES nutritionniste (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_affectation_demande
        FOREIGN KEY (demande_id) REFERENCES demande (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
    -- « ancien ≠ nouveau » est vérifié en PHP (NutritionnisteChef::verifierReaffectation()) :
    -- MySQL n'accepte pas de CHECK sur des colonnes de clé étrangère « ON UPDATE CASCADE ».
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 6. PROPOSITION ET ACCEPTATION DES PROGRAMMES (phase 8C)
-- ============================================================

-- Réponse du patient à une proposition (un « tour ») : acceptation ou demande de modifications.
-- patient_id : le retour est une information sur le patient (« il n'aime pas les navets ») ;
-- il est conservé même si le programme, jamais accepté, est supprimé ensuite (RG11) :
-- programme_id passe alors à NULL (ON DELETE SET NULL).
-- Une seule réponse par tour : UNIQUE(programme_id, numero_tour).
CREATE TABLE retour_programme (
    id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    patient_id    INT UNSIGNED  NOT NULL,
    programme_id  INT UNSIGNED  NULL,
    numero_tour   TINYINT UNSIGNED NOT NULL,
    decision      ENUM('accepte', 'modifications_demandees') NOT NULL,
    commentaire   TEXT          NULL COMMENT 'Commentaire général du patient',
    date_retour   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_retour_programme_tour (programme_id, numero_tour),
    KEY idx_retour_programme_patient (patient_id),
    CONSTRAINT fk_retour_programme_patient
        FOREIGN KEY (patient_id) REFERENCES patient (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_retour_programme_programme
        FOREIGN KEY (programme_id) REFERENCES programme (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- « Ce plat ne me convient pas » : un repas signalé par le patient dans un retour.
-- INSTANTANÉ (recette_id, recette_nom, date_repas, type_repas) : le nutritionniste peut retirer
-- le repas (repas_programme_id passe à NULL) sans perdre ce que le patient a dit.
-- recette_id passe à NULL si la recette est supprimée un jour : un avis ne bloque jamais RG05.
-- precision_motif (« precision » est un mot réservé de MySQL) : obligatoire pour le motif « autre ».
CREATE TABLE avis_repas (
    id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    retour_id           INT UNSIGNED  NOT NULL,
    repas_programme_id  INT UNSIGNED  NULL,
    recette_id          INT UNSIGNED  NULL,
    recette_nom         VARCHAR(150)  NOT NULL,
    date_repas          DATE          NOT NULL,
    type_repas          ENUM('petit_dejeuner', 'dejeuner', 'collation', 'diner') NOT NULL,
    motif               ENUM('n_aime_pas', 'allergie_intolerance', 'difficile_a_preparer', 'trop_copieux', 'autre') NOT NULL,
    precision_motif     VARCHAR(255)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_avis_repas_retour_repas (retour_id, repas_programme_id),
    KEY idx_avis_repas_repas (repas_programme_id),
    KEY idx_avis_repas_recette (recette_id),
    CONSTRAINT fk_avis_repas_retour
        FOREIGN KEY (retour_id) REFERENCES retour_programme (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_avis_repas_repas_programme
        FOREIGN KEY (repas_programme_id) REFERENCES repas_programme (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_avis_repas_recette
        FOREIGN KEY (recette_id) REFERENCES recette (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_avis_repas_precision CHECK (motif <> 'autre' OR precision_motif IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 7. ALLERGIES ET EXCLUSIONS STRUCTURÉES (phase 8D)
-- ============================================================

-- Famille d'allergènes : les 14 allergènes majeurs du règlement (UE) n° 1169/2011
-- (type « majeur ») et quelques familles courantes ajoutées par la clinique (« courant »).
-- synonymes : mots séparés par des virgules, utilisés SEULEMENT par la recherche
-- de suggestions (« cacahuète » trouve la famille « Arachides »).
CREATE TABLE allergene (
    id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    nom            VARCHAR(100)  NOT NULL,
    synonymes      VARCHAR(500)  NULL,
    type           ENUM('majeur', 'courant') NOT NULL DEFAULT 'courant',
    date_creation  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_allergene_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Aliments d'une famille (RG26). Les liens sont ENREGISTRÉS (pré-remplis par
-- database/seed_allergenes.php puis gérés par le chef) : aucun mot-clé n'est utilisé
-- pendant le fonctionnement de l'application. Lignes de liaison pures : CASCADE.
CREATE TABLE allergene_aliment (
    allergene_id  INT UNSIGNED  NOT NULL,
    aliment_id    INT UNSIGNED  NOT NULL,
    PRIMARY KEY (allergene_id, aliment_id),
    KEY idx_allergene_aliment_aliment (aliment_id),
    CONSTRAINT fk_allergene_aliment_allergene
        FOREIGN KEY (allergene_id) REFERENCES allergene (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_allergene_aliment_aliment
        FOREIGN KEY (aliment_id) REFERENCES aliment (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Exclusion d'un patient : une famille d'allergènes OU un aliment seul (exactement un des deux).
-- niveau : allergie (rouge), intolérance (orange), aversion (gris).
-- precision_exclusion : « precision » est un mot réservé de MySQL.
-- RG28 : données de santé (mêmes règles d'accès que le dossier du patient).
-- Une famille ou un aliment au plus une fois par patient : deux clés UNIQUE
-- (MySQL considère les NULL comme différents, la colonne vide ne gêne donc pas).
-- Les clés vers allergene et aliment sont en ON UPDATE RESTRICT (un identifiant ne change
-- jamais) : MySQL interdit un CHECK sur une colonne de clé étrangère « ON UPDATE CASCADE ».
-- ON DELETE RESTRICT : une famille ou un aliment exclu par un patient ne peut pas être supprimé.
CREATE TABLE patient_exclusion (
    id                   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    patient_id           INT UNSIGNED  NOT NULL,
    allergene_id         INT UNSIGNED  NULL,
    aliment_id           INT UNSIGNED  NULL,
    niveau               ENUM('allergie', 'intolerance', 'aversion') NOT NULL DEFAULT 'allergie',
    precision_exclusion  VARCHAR(150)  NULL,
    declaree_par         INT UNSIGNED  NOT NULL COMMENT 'Utilisateur qui a déclaré l''exclusion (le patient ou un nutritionniste)',
    date_ajout           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_patient_exclusion_allergene (patient_id, allergene_id),
    UNIQUE KEY uq_patient_exclusion_aliment (patient_id, aliment_id),
    KEY idx_patient_exclusion_allergene (allergene_id),
    KEY idx_patient_exclusion_aliment (aliment_id),
    KEY idx_patient_exclusion_declaree_par (declaree_par),
    CONSTRAINT fk_patient_exclusion_patient
        FOREIGN KEY (patient_id) REFERENCES patient (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_patient_exclusion_allergene
        FOREIGN KEY (allergene_id) REFERENCES allergene (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_patient_exclusion_aliment
        FOREIGN KEY (aliment_id) REFERENCES aliment (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_patient_exclusion_declaree_par
        FOREIGN KEY (declaree_par) REFERENCES utilisateur (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_patient_exclusion_un_element CHECK ((allergene_id IS NULL) <> (aliment_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
