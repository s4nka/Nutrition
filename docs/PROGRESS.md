# PROGRESS.md — Journal de bord du projet « Nutrition »

## Environnement

Vérifié le 20/11/2026 (phase 0).

| Élément | Valeur |
|---|---|
| Système | Windows 11 Pro, WampServer (dossier `C:\wamp64`) |
| Apache | 2.4.65 — répond sur `http://localhost/` (HTTP 200). URL de l'application : `http://localhost/nutrition/` |
| PHP utilisé par Apache | **8.3.28** (module `php8apache2_4.dll`, ini : `C:\wamp64\bin\apache\apache2.4.65\bin\php.ini`) |
| PHP en ligne de commande | **`C:\wamp64\bin\php\php8.3.28\php.exe`** — 8.3.28 (ini : `C:\wamp64\bin\php\php8.3.28\php.ini`). ⚠ Le `php` du PATH est une autre installation (PHP 8.4 via winget) : toujours utiliser le chemin complet. |
| Autres versions PHP présentes dans WAMP | 8.0.30, 8.1.33, 8.2.29, 8.4.15, 8.5.0 (non utilisées) |
| Extensions (CLI **et** Apache) | `pdo_mysql`, `mbstring`, `json`, `zip`, `fileinfo` : toutes activées |
| Base de données retenue | **MySQL 8.4.7**, port **3306**, utilisateur `root`, mot de passe vide, hôte `localhost` (127.0.0.1) |
| Client MySQL | `C:\wamp64\bin\mysql\mysql8.4.7\bin\mysql.exe` |
| MariaDB (non utilisée) | 11.4.9, port 3307 — `C:\wamp64\bin\mariadb\mariadb11.4.9\bin\mariadb.exe` (répond aussi en root sans mot de passe) |
| Jeu de caractères serveur | `utf8mb4` / `utf8mb4_unicode_ci` |
| `sql_mode` du serveur | **vide** (mode non strict) → le mode strict est activé par `schema.sql` et par la classe `Database` à chaque connexion |
| Fuseau horaire | PHP est en `UTC` par défaut → l'application fixe `Africa/Algiers` (`config/config.php`) et la connexion MySQL `+01:00` |
| Erreurs PHP (Apache) | `display_errors = 1`, `error_reporting = E_ALL` |
| Java | 25.0.2 (aucun `plantuml.jar` local, pas de Graphviz) |
| Rendu des diagrammes | API **kroki.io** via curl : `bash docs/uml/rendu.sh` (nécessite Internet) |
| Git | 2.54, dépôt initialisé en phase 1 (branche `main`) |
| Bibliothèques front (locales, `assets/vendor/`) | Bootstrap 5.3.3, Bootstrap Icons 1.11.3, Chart.js 4.4.1 (téléchargées depuis le registre npm) |

**Installation complète de la démonstration** (dans cet ordre ; chaque script a besoin du précédent) :
```
C:\wamp64\bin\php\php8.3.28\php.exe database/installer.php --demo --force
C:\wamp64\bin\php\php8.3.28\php.exe database/import_ciqual.php database/data/ciqual.csv
C:\wamp64\bin\php\php8.3.28\php.exe database/seed_recettes_algeriennes.php
C:\wamp64\bin\php\php8.3.28\php.exe database/seed_allergenes.php
C:\wamp64\bin\php\php8.3.28\php.exe database/seed_programmes_demo.php
```
(sans `--demo`, l'installateur demande l'identité du chef ou la lit dans `--chef-nom=… --chef-prenom=… --chef-email=… --chef-mdp=…`)

**Tests :** `C:\wamp64\bin\php\php8.3.28\php.exe tests/lancer_tests.php` (WAMP démarré, installation complète ci-dessus).

**État : VERSION DE BASE TERMINÉE (v1.0, phase 7, 25/11/2026).** Installation pas à pas : `README.md`.
**Phase 8A terminée (25/11/2026)** : demandes des patients au nutritionniste chef, historique des nutritionnistes.
**Phase 8B terminée (25/11/2026)** : page d'accueil publique (`http://localhost/nutrition/`) et inscription en ligne des patients (RG21 à RG23).
**Phase 8C terminée (26/11/2026) — v1.1** : le nutritionniste propose, le patient examine, signale des plats et accepte (seul chemin vers « actif ») ou demande des modifications (RG24, RG25).
**Phase 8D terminée (26/11/2026) — v1.2** : allergies et exclusions structurées (familles d'allergènes ou aliments, saisie par étiquettes, avertissements RG26 à RG28). Chaîne d'installation : installateur → Ciqual → recettes → **`seed_allergenes.php`** → programmes.
**Phase 8E terminée (26/11/2026) — v1.3** : design vivant, animations (toutes coupées si le système réduit les animations), mode sombre, série et bilan de la semaine pour le patient. Police Nunito locale (`assets/vendor/fonts/nunito/`). Aucune migration de base.
**Phase 8F terminée (27/11/2026) — v1.4** : page d'accueil interactive (démonstration sur les vraies recettes, calcul expliqué au défilement), aperçu des recettes, palette Ctrl+K, visite guidée du patient. Base existante : `ALTER TABLE utilisateur ADD COLUMN tour_vu_le DATETIME NULL AFTER derniere_connexion;`.

**Comptes de démonstration** (mot de passe pour tous : `Demo@2026`) :

| Rôle | Nom | E-mail |
|---|---|---|
| Nutritionniste chef | Dr Amina Benali | chef@nutrition.dz |
| Nutritionniste | Karim Haddad | k.haddad@nutrition.dz |
| Nutritionniste | Sarah Meziane | s.meziane@nutrition.dz |

Patients de démonstration (même mot de passe) : tableau de la phase 4. Leurs programmes : phase 5 ; leur suivi : phase 6. Leurs demandes et l'historique des nutritionnistes : phase 8A. Inscription en ligne en attente : Nadia Saadi, `n.saadi@patient.dz` (phase 8B). Phase 8C : Rachid a un programme **proposé**, Lina un programme **à revoir**. Phase 8D : Lina = allergie arachides + allergie fruits à coque (« réaction sévère »), M. Cherif = intolérance lait (déclarée par lui-même), Rachid = aversion « Navet, pelé, cru ».

---

## Phase 0 — Environnement, UML, schéma de la base — 20/11/2026

**Fait :**
- Vérification complète de l'environnement WAMP (tableau ci-dessus). Page `phpinfo` temporaire créée puis supprimée.
- 10 diagrammes UML (sources PlantUML en français, style commun) rendus en PNG et SVG dans `docs/uml/images/` : cas d'utilisation (global, chef, nutritionniste, patient), classes, 4 séquences (authentification, création de recette avec calcul des apports, élaboration d'un programme, suivi d'un repas + taux d'adhésion), activité (calcul des apports avec le cas NULL).
- `database/schema.sql` (13 tables, 16 clés étrangères, contraintes CHECK et UNIQUE pour RG02, RG03, RG08, RG14).
- `docs/modele_relationnel.md` : modèle relationnel textuel, explication des tables, RG01–RG14 avec leur lieu de contrôle.

**Fichiers principaux :** `docs/uml/*.puml`, `docs/uml/rendu.sh`, `docs/uml/images/*`, `database/schema.sql`, `docs/modele_relationnel.md`, `docs/PROGRESS.md`.

**Décisions prises / écarts par rapport au cahier :**
1. SGBD : MySQL 8.4.7 sur le port 3306 (celui configuré par défaut dans WAMP) plutôt que MariaDB.
2. Héritage en base : une table par classe (`utilisateur` + `nutritionniste` / `patient`, clé primaire = clé étrangère). Le chef a aussi une ligne dans `nutritionniste`.
3. `patient.nutritionniste_id`, `recette.auteur_id`, `aliment.cree_par` et `programme.nutritionniste_id` référencent `nutritionniste(utilisateur_id)` (et non `utilisateur(id)`) : la base garantit ainsi que seul un nutritionniste ou le chef peut être auteur ou référent. Les valeurs restent des identifiants d'utilisateur.
4. `aliment.cree_par` est NULL pour les aliments importés de Ciqual.
5. `recette.nb_portions` est un entier (TINYINT, 1 à 50) comme demandé pour la phase 3 ; seules les portions planifiées (`repas_programme.nb_portions`) sont en DECIMAL(4,1).
6. Valeur nutritionnelle inconnue : NULL **ou** ligne absente dans `aliment_nutriment` (même sens), pour qu'un nouveau nutriment ajouté par le chef soit « inconnu » pour tous les aliments sans insertion massive.
7. Les tables « filles » d'héritage (`nutritionniste`, `patient`) sont en ON DELETE RESTRICT (et non CASCADE), puisque les comptes ne sont jamais supprimés (RG06).
8. Valeurs des ENUM : `sexe` (homme, femme), `niveau_activite` (sedentaire, leger, modere, tres_actif, extreme — libellés de la phase 4 ; modifié en phase 1), `objectif` (perte_poids, prise_masse, maintien, reequilibrage, autre). Les libellés français seront des constantes PHP.
9. Contraintes ajoutées en base (en plus du cahier) : `code_ciqual` unique ; cohérence `source`/`code_ciqual` ; valeurs nutritionnelles ≥ 0 ; objectifs > 0 ; taille 50–250 cm et poids 2–400 kg (bornes de la phase 4).
10. RG09 (un seul programme actif) garanti en PHP dans une transaction, pas par une contrainte (une colonne générée + index unique serait possible, mais moins simple à expliquer).
11. `programme.nutritionniste_id` = auteur du programme ; l'accès aux programmes se fait par le nutritionniste **actuel** du patient (voir questions).
12. Diagramme de classes : `role` n'est pas un attribut, il est donné par la méthode polymorphe `getRole()` (colonne `role` en base pour reconstruire le bon objet dans `Utilisateur::depuisLigne()`). `Nutritionniste::peutGererPatient()` est redéfinie dans `NutritionnisteChef` (toujours vrai) : héritage utilisé pour de vrai.
13. Fuseau horaire : `Africa/Algiers` (PHP est en UTC par défaut ; important pour « aujourd'hui » dans RG10, RG12, RG13).

**Tests effectués :**
- Rendu des 10 diagrammes via kroki.io : 20 images, aucune erreur de syntaxe, chaque image relue visuellement.
- `schema.sql` exécuté **deux fois de suite** sur une base `nutrition_test` neuve : OK ; 13 tables InnoDB `utf8mb4_unicode_ci`, 16 FK avec les bonnes règles ON DELETE.
- Contraintes vérifiées par insertion : RG02 (quantité 0, 0 portion), RG03, RG04, RG05, RG08, RG14 (1,3 et 5,5 portions), suivi unique, e-mail unique, aliment Ciqual sans code, patient rattaché à un non-nutritionniste → tous refusés ; NULL reste NULL et 0 reste 0 ; CASCADE programme → repas → suivis et recette → ingrédients : OK. Base `nutrition_test` supprimée ensuite.

**À tester manuellement par l'étudiant :** relire les diagrammes dans `docs/uml/images/` et `docs/modele_relationnel.md`, répondre aux questions de fin de phase 0.

**Reste à faire / problèmes connus :**
- Questions ouvertes (catégorie « Pains et galettes », accès aux programmes après réaffectation, même recette deux fois dans une case) — à trancher avant la phase 1.
- Le rendu des diagrammes nécessite Internet (kroki.io). Pour un rendu hors ligne : installer `plantuml.jar` (+ Graphviz).
- Les `.htaccess` de protection des dossiers seront créés en phase 1.

---

## Phase 0 (suite) — Corrections après relecture des diagrammes — 20/11/2026

**Fait :**
1. `sequence_elaboration_programme` et `sequence_suivi_repas` : nouveau participant « Nutritionniste (utilisateur connecté) » <<Model>>. `peutGererPatient()` et `creerProgramme()` lui sont envoyés par le contrôleur (avec flèche de retour), au lieu d'appels à soi-même. `creerProgramme()` appelle `Programme::creer()`, qui fait l'INSERT. Le contrôle de propriété est aussi explicite avant l'ajout d'un repas et avant l'activation. Numérotation automatique continue (1–56 et 1–35).
2. Cas d'utilisation détaillés (chef, nutritionniste, patient) : suppression du cas « S'authentifier » et de tous les <<include>> vers lui. Ajout d'une note « Précondition : l'acteur est authentifié (cas « S'authentifier » du diagramme global). ». « S'authentifier », « Se déconnecter » et « Changer son mot de passe » ne figurent plus que dans le diagramme global (paquetage Authentification). « Changer son mot de passe » a donc aussi été retiré du diagramme du patient.
3. Tous les diagrammes de cas d'utilisation : associations acteur–cas en traits simples (`--`). Flèches conservées uniquement pour <<include>>, <<extend>> et la généralisation des acteurs.
4. « Importer la table Ciqual » retiré des diagrammes global et chef. Cahier des charges §3.2 précisé : l'import est fait à l'installation, en ligne de commande, et ne fait pas partie des cas d'utilisation.
5. Diagramme global : le chef est placé sous le nutritionniste, et la généralisation est un trait vertical bien visible, à l'écart des associations.
6. `classes.puml` : ajout de `Programme::calculerTauxAdhesionSemaine(numero : int) : float`, et de `{static} Programme::creer(patient, auteur, donnees) : Programme` (méthode appelée par `Nutritionniste::creerProgramme()` dans la séquence corrigée).

**Fichiers modifiés :** les 4 `cas_utilisation_*.puml`, `classes.puml`, `sequence_elaboration_programme.puml`, `sequence_suivi_repas.puml`, toutes les images de `docs/uml/images/`, `docs/CAHIER_DES_CHARGES.md` (§3.2).

**Décisions prises / écarts :**
- Dans les diagrammes détaillés, les flèches <<extend>> sont écrites `base <.. extension` : c'est la même flèche (de l'extension vers le cas de base), mais le cas de base est alors placé à gauche, près de l'acteur, ce qui évite les longues lignes qui faisaient le tour du diagramme.
- Dans `sequence_suivi_repas`, la partie nutritionniste est à droite du diagramme : le participant « utilisateur connecté » est donc placé juste à droite de `ProgrammeController` (et non entre le contrôleur et les modèles, qui sont à sa gauche), pour éviter que ses flèches traversent les vues et la base.

**Tests effectués :**
- Rendu des 10 diagrammes (20 images) via `rendu.sh` : aucune erreur.
- Relecture visuelle des 7 images dont la source a changé (4 cas d'utilisation, classes, 2 séquences). Les 3 autres (authentification, création de recette, activité) ont des sources inchangées et ont été rendues de nouveau à l'identique.
- Vérification de cohérence par script : tous les attributs des 13 classes persistantes correspondent à une colonne de `schema.sql`, et toutes les méthodes de modèles appelées dans les 4 séquences sont déclarées dans le diagramme de classes. `schema.sql` n'a pas changé : il reste conforme.

**Reste à faire / problèmes connus :** les 3 questions de la phase 0 (catégorie « Pains et galettes », accès aux programmes après réaffectation, même recette deux fois dans une case) attendent toujours une réponse.

---

## Phase 1 — Squelette MVC, noyau, authentification, gestion des nutritionnistes — 20/11/2026

**Fait :**
- Dépôt git, `.gitignore`, arborescence du cahier §6.2, `.htaccess` « Require all denied » dans `app/`, `config/`, `database/`, `docs/`, `tests/`, `logs/`. Le `.htaccess` racine interdit aussi le listage des dossiers, les fichiers `.md`, `.sql`, `.sh`, `.puml`, `.log`, les fichiers cachés et le dossier `.git` (404).
- Bibliothèques locales dans `assets/vendor/` (aucun CDN), avec leurs licences.
- Noyau (`app/Core/`) : `Database` (singleton PDO, mode strict, fuseau +01:00), `Model` (requêtes préparées, liaison des entiers pour LIMIT), `Router` (tableau explicite des routes avec rôles, 403/404), `Controller` (render, redirect, json, requireRole, requirePost avec CSRF, pages d'erreur), `Auth` (session sécurisée, régénération à la connexion, expiration après 60 min, compte désactivé déconnecté à la requête suivante), `Csrf` (champ caché + en-tête X-CSRF-Token), `Validator` (obligatoire, e-mail, longueurs, nombre virgule/point, intervalle, date, ordre des dates, liste, unicité, téléphone, mot de passe, confirmation), `Flash`, `Format` ; fonctions `e()`, `url()`, `asset()`.
- Démarrage commun `app/demarrage.php` (config, autoload, gestion des erreurs : affichées en `dev`, journalisées dans `logs/` avec page 500 en français en `prod`).
- Modèles : `Utilisateur` (abstraite, fabrique `depuisLigne()`, `seConnecter()`, `changerMotDePasse()`…), `Nutritionniste`, `NutritionnisteChef` (redéfinit `getRole()`, `getLibelleRole()`, `peutGererPatient()`, `peutModifierContenuDe()` ; gère les comptes), `Patient` (lecture et constantes, la gestion arrive en phase 4).
- `database/installer.php` (CLI uniquement) : création de la base, `schema.sql`, 14 nutriments, 7 catégories de recettes, compte chef, option `--demo`, confirmation avant effacement sauf `--force`, option `--base=`.
- Pages : connexion, déconnexion (POST + CSRF), Mon compte (infos + mot de passe), tableau de bord (chiffres réels : nutritionnistes actifs / désactivés pour le chef), gestion des nutritionnistes par le chef (liste avec recherche, filtre d'état et pagination, fiche, ajout, modification, activation / désactivation avec confirmation), espace patient « Aujourd'hui » (état vide), pages 403 / 404 / 405 / 500.
- Gabarits : équipe (menu latéral fixe, repliable sur mobile), patient (mobile d'abord, navigation en bas), connexion (carte centrée). Identité visuelle par variables CSS (`assets/css/app.css`), logo SVG simple, JavaScript sans bibliothèque (`assets/js/app.js` : fenêtre de confirmation, affichage du mot de passe).

**Fichiers principaux :** `index.php`, `config/config.php`, `app/demarrage.php`, `app/Core/*`, `app/Models/{Utilisateur,Nutritionniste,NutritionnisteChef,Patient}.php`, `app/Controllers/*`, `app/Views/**`, `assets/css/app.css`, `assets/js/app.js`, `database/installer.php`, `tests/*`.

**Décisions prises / écarts par rapport au cahier :**
1. **Schéma modifié** : valeurs de `patient.niveau_activite` renommées en `sedentaire, leger, modere, tres_actif, extreme`, pour que chaque code corresponde à son libellé (avant : `actif` signifiait « Très actif »). Aucune donnée n'existait encore.
2. `app/demarrage.php` (non listé au §6.2) regroupe le démarrage commun à `index.php`, à l'installateur et aux tests ; `app/Core/fonctions.php` contient `e()`, `url()`, `asset()`.
3. Jeton CSRF absent ou faux → page 403 « Le formulaire a expiré… » (réponse JSON 403 pour fetch()). Une action POST appelée en GET → 405.
4. La liste « Nutritionnistes » ne montre que les comptes de rôle `nutritionniste` (le chef n'y figure pas et ne peut pas être désactivé, ni par lui-même ni par l'URL : sa fiche y renvoie 404).
5. Le chef fixe un mot de passe provisoire (avec confirmation) à la création d'un nutritionniste ; il n'est jamais réaffiché.
6. Les e-mails sont enregistrés en minuscules ; la connexion est insensible à la casse.
7. Contre la devinette d'e-mails : si l'e-mail n'existe pas, on calcule quand même un hachage (même temps de réponse), et le message reste générique.
8. Catégories de recettes : les 7 du §3.3. La question « Pains et galettes » de la phase 0 reste ouverte (aucun impact avant la phase 3).
9. `Nutritionniste::enregistrer()` rejoint une transaction déjà ouverte (installateur, tests) au lieu d'en ouvrir une seconde.
10. `Programme::mettreAJourStatuts()` (RG10, appelée à la connexion dans le diagramme de séquence) sera branchée en phase 5, quand la classe Programme existera.

**Tests effectués :**
- `php -l` sur les 46 fichiers PHP : aucune erreur.
- `installer.php --demo --force` sur la base `nutrition` : OK ; réinstallation complète dans une base neuve `nutrition_test_install` (13 tables, chef, 14 nutriments) puis suppression ; refus d'un mot de passe faible avant toute écriture ; réponse « non » à la confirmation → rien n'est effacé ; `database/installer.php` appelé par le web → 403.
- `tests/lancer_tests.php` : **198 OK, 0 ÉCHEC** (test_format 29, test_validator 45, test_auth 56, test_http 68).
  - test_auth : hachage, fabrique (bonne sous-classe pour chaque rôle), polymorphisme des droits, création / connexion / mauvais mot de passe / e-mail inconnu, désactivation (connexion refusée) et réactivation, le chef ne peut pas se désactiver, changement de mot de passe, recherche et pagination, expiration de session à 60 min. Le tout dans une transaction annulée.
  - test_http (curl contre Apache) : page de connexion 200, cookie HttpOnly + SameSite=Lax, aucune ressource externe, pages protégées → redirection vers la connexion, POST sans jeton ou avec un faux jeton → 403, message générique, identifiant de session régénéré, toutes les pages du chef 200 sans avertissement PHP, nutritionniste sur une page du chef → 403 (même en POST avec jeton valide), patient sur les pages de l'équipe → 403, XSS échappé dans le formulaire réaffiché, compte désactivé pendant sa session → déconnecté, déconnexion GET → 405.
- Accès direct aux dossiers protégés : `app/`, `config/`, `docs/`, `logs/`, `CLAUDE.md` → 403 ; `.git/config` → 404 ; polices Bootstrap Icons servies (200).
- Contrôle visuel dans le navigateur : connexion, tableau de bord, liste, fiche, fenêtre de confirmation, formulaire avec erreurs ; à 375 px : tableau de bord, menu repliable, espace patient.
- Relecture : toutes les sorties passent par `e()` (ou par des fonctions qui échappent), tous les formulaires POST ont leur jeton, toutes les actions qui modifient des données appellent `requirePost()`, aucune donnée saisie concaténée dans du SQL, aucun texte anglais dans l'interface.

**À tester manuellement par l'étudiant :** voir la liste de contrôle donnée en fin de phase 1 (connexion des trois rôles, gestion d'un nutritionniste, désactivation, mot de passe, affichage mobile).

**Reste à faire / problèmes connus :**
- Questions de la phase 0 encore ouvertes (catégorie « Pains et galettes », accès aux programmes après réaffectation, même recette deux fois dans une case).
- Pas de limitation du nombre d'essais de connexion (non demandée par le cahier ; évolution possible).
- L'expiration de session est testée en simulant l'heure de dernière activité, pas en attendant réellement 60 minutes.

---

## Phase 1 (suite) — Réponses aux questions de la phase 0 : catégories, RG15, RG16 — 20/11/2026

**Fait :**
1. **Catégorie « Pain / galette »** : les catégories de recettes sont maintenant Soupe, Plat principal, Entrée / salade, Pain / galette, Petit-déjeuner, Collation, Dessert, Boisson (installateur mis à jour, base réinstallée avec `--demo`). La catégorie est descriptive : elle ne limite jamais le type de repas où la recette est planifiée.
2. **RG15** (nouvelle règle) : l'accès aux données d'un patient dépend de son nutritionniste **actuel** (`patient.nutritionniste_id`), jamais de `programme.nutritionniste_id`, qui reste l'auteur du programme (« Élaboré par … »). Après réaffectation, l'ancien nutritionniste reçoit 403 ; le chef accède à tout. Déjà respectée par `Nutritionniste::peutGererPatient()` (docblock complété) ; les contrôleurs de programmes (phase 5) appelleront `peutGererPatient($programme->getPatient())`.
3. **RG16** (nouvelle règle) : une recette au plus une fois par case. Clé unique `uq_repas_programme_case_recette (programme_id, date_repas, type_repas, recette_id)` dans `schema.sql` ; elle remplace l'index `(programme_id, date_repas)`, dont elle commence par les mêmes colonnes. Le comportement (ajout → portions additionnées, plafonnées à 5, toast « Portions mises à jour : N portions » ; copie « ajouter » → recette ignorée et comptée) sera codé en phase 5 dans `Programme::ajouterRepas()`, `copierJour()`, `copierSemaine()`.
4. Documents mis à jour : cahier des charges (§3.3, §3.5, §3.6, §3.9 avec RG15 et RG16, §6.4), `modele_relationnel.md` (tables, schéma textuel, RG15 et RG16 avec leur lieu de contrôle).
5. UML mis à jour et rendu de nouveau (20 images, les 4 modifiées relues) : `classes.puml` (méthodes `Programme::getPatient()` et `getAuteur()`, note RG15/RG16), `sequence_elaboration_programme.puml` (RG16 : alternative « recette déjà dans la case → UPDATE des portions », toast ; note RG15), `sequence_suivi_repas.puml` (note RG15), `cas_utilisation_chef.puml` (note RG15 sur la réaffectation).

**Fichiers modifiés :** `docs/CAHIER_DES_CHARGES.md`, `docs/modele_relationnel.md`, `database/schema.sql`, `database/installer.php`, `docs/uml/*.puml` (4) et `docs/uml/images/*`, `app/Models/Nutritionniste.php` (commentaire), `tests/test_auth.php`, nouveau `tests/test_schema.php`.

**Décisions prises / écarts :**
- La clé unique RG16 sert aussi d'index pour charger un jour ou une semaine (pas d'index en double).
- `CLAUDE.md` mentionne encore « RG01–RG14 » : c'est votre fichier d'instructions, je ne l'ai pas modifié. Les règles de référence sont désormais RG01–RG16 (cahier §3.9).

**Tests effectués :**
- `php -l` sur les 47 fichiers PHP : aucune erreur.
- Nouveau `tests/test_schema.php` (25 vérifications) : `schema.sql` exécuté deux fois dans une base temporaire, 13 tables InnoDB / utf8mb4, CASCADE seulement sur les 4 relations enfants, NULL ≠ 0, contraintes RG02, RG03, RG04, RG05, RG07, RG08, RG14, **RG16** (même recette deux fois dans une case refusée ; autre recette dans la case, même recette dans une autre case et « Pain / galette » en collation acceptés), e-mail unique, suivi unique, cascades. Base temporaire supprimée.
- `test_auth.php` : + 4 vérifications RG15 (avant réaffectation : pas d'accès ; après : accès pour le nouveau, perte d'accès pour l'ancien, le chef garde l'accès).
- `tests/lancer_tests.php` : **227 OK, 0 ÉCHEC** (auth 60, format 29, http 68, schema 25, validator 45).
- Installateur `--demo --force` : 8 catégories en base, accents corrects (vérifiés en hexadécimal UTF-8).
- Relecture (échappement, CSRF, `requirePost()`, SQL, textes anglais) : rien à signaler.

**Reste à faire / problèmes connus :** plus de question ouverte. RG15 sera contrôlée de bout en bout (HTTP 403 après réaffectation) en phase 4, quand la réaffectation et les dossiers patients existeront ; RG16 côté PHP en phase 5.

---

## Phase 2 — Aliments, nutriments, import Ciqual — 20/11/2026 (import réel en attente du fichier)

**Fait :**
- Modèles : `Nutriment` (liste ordonnée, principaux / secondaires, ajout avec valeur NULL pour chaque aliment existant, code non modifiable), `CategorieAliment` (liste avec nombre d'aliments, création, renommage, suppression seulement si vide), `Aliment` (valeurs `code => float|null`, recherche paginée insensible aux accents, recherche rapide pour l'auto-complétion, `enregistrer()` aliment + valeurs dans une transaction, `estUtilise()`, `getRecettesUtilisatrices()`, `supprimer()` avec RG04 et la liste des recettes, `peutEtreModifiePar()`, `getValeur()`), `ImportCiqual` (lecture et import de la table Ciqual).
- `Model::enTransaction()` : une seule méthode pour « tout ou rien », qui rejoint une transaction déjà ouverte (installateur, import, tests). `Nutritionniste::enregistrer()` l'utilise désormais.
- `database/import_ciqual.php` (CLI) : détection de l'encodage (UTF-8 avec ou sans BOM, Windows-1252 converti) et du séparateur (; , tabulation), association des colonnes par mots de l'en-tête (sans accents ni majuscules) affichée avant tout import, arrêt avec la liste des en-têtes candidats si une colonne manque ou est ambiguë, lecture des valeurs (« - »/vide → NULL, « traces » → 0, « < x » → 0, virgule), `--simulation` (association, 5 aliments d'exemple, comptes, rien d'écrit), import réel en une transaction avec mise à jour par code Ciqual, catégories créées depuis les groupes, progression et bilan.
- Écrans (nutritionnistes et chef) : liste des aliments (recherche, filtres catégorie et source, pagination, énergie / protéines / glucides / lipides pour 100 g ou 100 ml, « — » avec info-bulle), fiche (nutriments principaux puis minéraux et vitamines, origine, créateur, recettes qui l'utilisent), ajout / modification (une saisie par nutriment, vide = inconnue, virgule acceptée), suppression avec confirmation et RG04.
- Point d'accès JSON `aliments/recherche-json?q=…` (2 caractères minimum, 15 résultats au plus : id, nom, unite, categorie, energie, energie_texte). Les routes `…-json` répondent en JSON 401 / 403 au lieu de rediriger.
- Chef : « Nutriments suivis » (liste, ajout, modification du nom, de l'unité, de l'ordre et de l'affichage principal / secondaire) et « Catégories d'aliments » (liste, ajout, renommage dans une fenêtre, suppression si vide).
- Menu latéral : « Aliments » pour l'équipe ; groupe « Administration » (Nutritionnistes, Nutriments suivis, Catégories d'aliments) pour le chef ; « Mon espace ».
- Aides de formulaire communes `classeChamp()`, `erreurChamp()`, `decritErreur()` (les deux formulaires de la phase 1 les utilisent aussi) ; variable `$scripts` du gabarit pour les JS propres à une page (`assets/js/aliment-form.js`).

**Fichiers principaux :** `app/Models/{Aliment,Nutriment,CategorieAliment,ImportCiqual}.php`, `app/Controllers/{Aliment,Nutriment,CategorieAliment}Controller.php`, `app/Views/{aliments,nutriments,categories-aliments}/*`, `database/import_ciqual.php`, `tests/{test_aliment,test_ciqual_parsing,test_http_aliments,navigateur}.php`.

**Décisions prises / écarts :**
1. Chaque aliment a une ligne par nutriment dans `aliment_nutriment` (NULL si inconnue) : `Aliment::enregistrer()` les écrit toutes, et l'ajout d'un nutriment insère NULL pour tous les aliments. Une ligne absente reste lue comme « inconnue » (sécurité).
2. Pour un aliment personnalisé, la remarque (« Origine des valeurs ») est obligatoire : on doit savoir d'où viennent les valeurs.
3. L'unité (g / ml) d'un aliment déjà utilisé dans une recette ne peut plus changer (les quantités des recettes sont exprimées dans cette unité, RG01). Un aliment Ciqual est toujours pour 100 g.
4. Le chef peut supprimer un aliment Ciqual non utilisé (un nouvel import le recréerait).
5. Pas de suppression de nutriment (non demandée ; elle effacerait des données de tous les aliments).
6. Import : les valeurs sont écrites avec `REPLACE INTO` ; les nutriments ajoutés par le chef et absents de Ciqual ne sont pas touchés ; un groupe vide devient la catégorie « Non classé ».
7. La classe `ImportCiqual` est dans `app/Models/` (elle écrit en base) ; le script CLI ne fait qu'afficher.
8. Dans la fiche aliment, les recettes qui l'utilisent sont listées sans lien (les fiches recettes arrivent en phase 3).

**Tests effectués :**
- `php -l` sur les 65 fichiers PHP : aucune erreur.
- `tests/lancer_tests.php` : **389 OK, 0 ÉCHEC** (8 scripts).
  - `test_ciqual_parsing.php` (56) : « - », vide, « traces », « < 0,5 », « 12,5 », « 0 », « 3,10 » avec espaces, valeurs non reconnues, chaîne Windows-1252, BOM, séparateurs, association des colonnes (kcal et non kJ, N x facteur de Jones et non N x 6,25, sucres et non fructose, AG saturés et non mono-insaturés), colonne manquante ou ambiguë → arrêt avec candidats, lecture d'un fichier d'essai Windows-1252, import d'essai deux fois (mise à jour sans doublon) dans une transaction annulée.
  - `test_aliment.php` (48) : NULL reste NULL et 0 reste 0, 14 lignes par aliment, remplacement des valeurs, droits (créateur, collègue, chef, Ciqual), recherche sans accents, recherche rapide, RG04 avec message citant la recette, cascade des valeurs, catégorie non vide, nouveau nutriment → NULL partout.
  - `test_http_aliments.php` (58) : liste, recherche « semoule » (et « SÉMOULE DE BLE »), filtres, fiche, nutritionniste qui modifie un aliment Ciqual ou celui d'une collègue → 403 (GET et POST), ajout avec erreurs puis valide (virgule), RG04 via l'interface, unité verrouillée, JSON (champs, 2 caractères, 15 max, 401 sans session), paramètres du chef, nutritionniste sur les paramètres → 403.
- Contrôle visuel : liste, fiche, formulaire (largeur réduite), menu avec le groupe « Administration ».
- Relecture : échappement, CSRF, `requirePost()`, SQL (les seules concaténations sont des clauses construites à partir de textes fixes et de marqueurs), textes anglais : rien à signaler.

**Pas encore fait (en attente du fichier Ciqual) :**
- Simulation puis import réel de la table Ciqual 2025 : le fichier `database/data/ciqual.csv` n'est pas présent sur la machine.
- Mesure des temps de réponse avec ~3 500 aliments (le test est prêt : il s'exécute automatiquement dans `test_http_aliments.php` dès que la base contient plus de 1 000 aliments).

### Phase 2 — Fichier Ciqual 2025 et choix de la colonne d'énergie — 20/11/2026

- **Fichier** : ciqual.anses.fr étant en maintenance (HTTP 503), la table a été téléchargée (avec l'accord de l'étudiant) depuis recherche.data.gouv.fr, où l'Anses la publie : « Table de composition nutritionnelle des aliments Ciqual 2025 », DOI 10.57745/RDMHWY, fichier `Table Ciqual 2025_FR_2025_11_03.xlsx` (1,5 Mo, MD5 `0d9758ce23f3f13dd63a005bc1bb4f2c`). Converti en `database/data/ciqual.csv` (UTF-8, « ; », 3 484 aliments) par un petit script PHP hors projet. Le dossier `database/data/` n'est pas versionné.
- **Particularité de la table 2025** : ses en-têtes et certains noms contiennent des retours à la ligne à la place des « / » (« kcal⏎100 g »). L'import remet les en-têtes, les noms d'aliments et les groupes sur une seule ligne ; la première lettre des groupes est mise en majuscule (« Viandes, oeufs, poissons »).
- **Décision de l'étudiant (énergie)** : colonne « Energie, N x facteur Jones, avec fibres (kcal/100 g) », et non « Règlement UE N° 1169/2011 ». Reportée au cahier des charges §8.1. Vérification sur le fichier : les deux colonnes ont exactement les mêmes 143 valeurs inconnues (4 %), et quand les deux sont connues l'écart médian est 0 kcal (90e centile 1,4 kcal, maximum 31 kcal).
- **Simulation** : 17 colonnes associées, 3 484 aliments, 0 ligne ignorée, 12 catégories (dont « Non classé » pour 1 aliment sans groupe), 6 770 valeurs inconnues sur 48 776, 0 avertissement.
- `tests/test_ciqual_parsing.php` : 61 OK (format d'en-tête 2025, colonne Jones en kcal et jamais en kJ, noms remis sur une ligne).
- **Import réel : en attente de l'accord de l'étudiant.**

### Phase 2 — Import réel de la table Ciqual 2025 — 20/11/2026

- Import réel (accord de l'étudiant) : **3 484 aliments créés, 12 catégories, 0 avertissement, 4,2 s**. Vérifié en base : 3 484 aliments Ciqual pour 100 g, codes uniques, sans créateur ; 48 776 valeurs (14 par aliment) dont 6 770 inconnues (NULL) et 6 845 égales à 0 ; aucun nom sur plusieurs lignes ; valeurs contrôlées sur 2 aliments (Saucisse végétale au tofu : 223 kcal, 13,4 g de protéines ; Myrtille surgelée : énergie inconnue, comme dans la source).
- Second import : 0 créé, 3 484 mis à jour, aucun doublon.
- Temps de réponse avec ~3 500 aliments : liste 46 ms, recherche « pomme » 21 ms, page 100 : 46 ms, JSON « semoule » 29 ms, JSON « pois chiche » 8 ms (seuil du test : 500 ms).
- Correction d'un test : l'URL « q=pois chiche » n'était pas encodée (le test plantait avant son nettoyage ; les données fictives restantes sont effacées au lancement suivant).
- `tests/lancer_tests.php` : **399 OK, 0 ÉCHEC** (8 scripts).
- Rappel : pour réimporter, `C:\wamp64\bin\php\php8.3.28\php.exe database/import_ciqual.php database/data/ciqual.csv` (le fichier n'est pas versionné ; `installer.php --force` vide la base, il faut alors relancer l'import).

---

## Phase 3 — Recettes, calcul des apports, bibliothèque de plats algériens — 20/11/2026

**Fait :**
- **Objet-valeur `ApportsNutritionnels`** (immuable : chaque opération renvoie un nouvel objet, pour qu'un calcul dérivé — une portion — ne puisse jamais modifier le total) : `vide()`, `depuisAliment(Aliment, quantité)` (valeur × quantité / 100), `ajouter()`, `multiplier()`, `diviser()` (refuse ≤ 0), `get()`, `estComplet(?code)`, `getIngredientsIncomplets(?code)`, `getIncompletsParNutriment()`.
- **Modèles** `CategorieRecette`, `Ingredient` (aliment + quantité, sans SQL : lu et écrit par la recette), `Recette` : recherche paginée avec filtres, `calculerApports()`, `calculerApportsParPortion()`, `calculerContributions()`, `valider()` (RG02, RG03, portions 1–50), `enregistrer()` recette + ingrédients en une transaction (liste remplacée en modification), `dupliquer()` (« (copie) », auteur = celui qui duplique), `supprimer()` avec RG05 (contrôle sur `repas_programme`), `peutEtreModifieePar()`, `getEtapes()`.
- **Performance** : une recette et tous ses ingrédients avec toutes leurs valeurs = **4 requêtes** (mesuré dans le test) ; une page de 20 recettes = 5 requêtes (`Aliment::trouverParIds()`).
- **Écrans** : liste des recettes en cartes (recherche, catégorie, origine, « Mes recettes / Toutes », pagination, apports par portion) ; fiche (en-tête, ingrédients avec la contribution de chacun, apports « Recette entière » / « Par portion », minéraux et vitamines repliables, « Estimation incomplète » avec les ingrédients concernés, étapes numérotées, Modifier / Dupliquer / Supprimer selon les droits) ; formulaire avec lignes dynamiques (`assets/js/recette-form.js` : auto-complétion clavier et souris sur `aliments/recherche-json`, unité g/ml affichée, ajout et retrait de lignes, totaux en direct 400 ms après la saisie via `recettes/calcul-json`, calculés par le serveur avec les mêmes classes). Menu « Recettes ». La fiche aliment donne maintenant le lien vers les recettes qui l'utilisent.
- **`database/seed_recettes_algeriennes.php`** : 34 recettes (§8.2), auteur = chef, ré-exécutable (mise à jour par nom), 68 aliments Ciqual référencés par code avec vérification du nom exact (arrêt sinon), rapport de vraisemblance.

**Aliments personnalisés créés par le script** (valeurs COPIÉES de l'aliment Ciqual indiqué, jamais saisies à la main ; remarque « Valeurs reprises de : … (Ciqual 2025, code …) — approximation ») :

| Aliment personnalisé | Valeurs reprises de (Ciqual 2025) |
|---|---|
| Smen (beurre clarifié traditionnel) | Huile de beurre ou beurre concentré (16401) |
| Ras el hanout (mélange d'épices) | Curry, poudre (11005) |
| Lben (lait fermenté) | Lait fermenté à boire ou lait ribot, nature, au lait entier (19805) |
| Vermicelle (cheveux d'ange), sec, cru | Pâtes sèches, standard, crues (9810) |
| Tlitli (pâtes en grains), sec, cru | Pâtes sèches, standard, crues (9810) |
| Berkoukes (plombs de pâte), sec, cru | Pâtes sèches, standard, crues (9810) |
| Rechta (nouilles fines), sèche, crue | Pâtes sèches, standard, crues (9810) |
| Rougag (galette fine séchée pour chakhchoukha) | Pain azyme, préemballé (7114) |

Présents dans Ciqual 2025 et utilisés directement : frik (51510), feuille de brick (51550), graine de couscous précuite (9681). Les seuls vermicelles de Ciqual sont de riz ou de soja, d'où le vermicelle de blé personnalisé.

**Rapport de vraisemblance (par portion)** — « ! » = hors de la fourchette demandée :

| | Recette | Catégorie | kcal | Prot. g | Gluc. g | Lip. g |
|---|---|---|---|---|---|---|
| | Chorba frik | Soupe | 273 | 14,1 | 20,9 | 13,3 |
| | Harira | Soupe | 289 | 15,8 | 30,5 | 10,1 |
| | Chorba beida | Soupe | 273 | 17,4 | 18,0 | 13,8 |
| | Chorba de légumes | Soupe | 164 | 3,9 | 22,3 | 5,5 |
| | Lentilles (adès) | Soupe | 266 | 14,2 | 32,5 | 6,3 |
| | Couscous aux légumes et à la viande | Plat principal | 718 | 32,5 | 92,3 | 21,9 |
| | Rechta | Plat principal | 727 | 33,6 | 85,1 | 26,4 |
| | Chakhchoukha | Plat principal | 649 | 28,9 | 76,6 | 23,4 |
| | Berkoukes | Plat principal | 588 | 27,1 | 79,4 | 16,3 |
| | Tlitli au poulet | Plat principal | 672 | 33,0 | 71,5 | 27,0 |
| ! | Dolma (légumes farcis) | Plat principal | 324 | 18,5 | 19,7 | 18,1 |
| | Tajine zitoune | Plat principal | 396 | 22,4 | 7,2 | 29,7 |
| | Chtitha djaj | Plat principal | 414 | 27,5 | 11,6 | 27,7 |
| | Mtewem | Plat principal | 401 | 30,5 | 9,8 | 26,1 |
| ! | Loubia (haricots blancs en sauce) | Plat principal | 313 | 16,8 | 34,6 | 9,4 |
| | Dobara | Plat principal | 450 | 23,7 | 45,5 | 15,1 |
| ! | Sardines grillées | Plat principal | 321 | 29,8 | 1,3 | 21,5 |
| | Poulet rôti et légumes | Plat principal | 554 | 33,1 | 30,1 | 31,4 |
| | Salade méchouia | Entrée / salade | 151 | 5,0 | 8,1 | 10,1 |
| | Hmiss | Entrée / salade | 126 | 2,0 | 10,6 | 7,5 |
| | Salade de crudités | Entrée / salade | 127 | 1,9 | 7,0 | 9,4 |
| | Bourek à la viande | Entrée / salade | 316 | 13,9 | 21,7 | 18,9 |
| | Garantita (karantika) | Entrée / salade | 190 | 7,9 | 14,8 | 10,3 |
| | Kesra (matlouâ) | Pain / galette | 244 | 7,5 | 44,9 | 3,3 |
| | Mhadjeb | Pain / galette | 374 | 8,1 | 49,7 | 14,9 |
| | Msemen | Pain / galette | 325 | 6,5 | 45,8 | 12,4 |
| | Baghrir | Pain / galette | 297 | 7,7 | 54,1 | 5,0 |
| | Lben et dattes | Collation | 276 | 9,4 | 37,3 | 8,1 |
| | Café au lait et kesra | Petit-déjeuner | 359 | 12,5 | 62,6 | 6,1 |
| | Mesfouf | Petit-déjeuner | 473 | 13,2 | 78,1 | 11,0 |
| | Fruits de saison | Collation | 154 | 2,0 | 31,2 | 0,3 |
| ! | Omelette aux légumes (moderne) | Plat principal | 318 | 20,6 | 6,6 | 22,6 |
| ! | Salade composée au thon (moderne) | Entrée / salade | 391 | 28,6 | 20,5 | 20,4 |
| | Riz et poulet grillé (moderne) | Plat principal | 547 | 41,9 | 61,7 | 13,2 |

Les 4 macronutriments sont complets pour les 34 recettes. **5 recettes à faire vérifier** (les quantités n'ont pas été ajustées pour entrer dans les fourchettes) : dolma, loubia et sardines se mangent avec du pain, non compté dans la recette ; l'omelette (3 œufs par personne) est un plat léger ; la salade au thon est une salade-repas complète.

**Décisions prises / écarts :**
1. Valeurs inconnues suivies **nutriment par nutriment** (`estComplet('energie')`) : sinon presque toutes les recettes seraient « incomplètes » à cause de la vitamine D. Si aucune valeur n'est connue pour un nutriment, le résultat reste inconnu (« — ») au lieu d'un 0 trompeur. La fiche n'affiche l'avertissement que pour les nutriments principaux ; les secondaires incomplets sont signalés dans leur section.
2. Dans le seed, l'eau de cuisson n'est pas un ingrédient (énergie nulle ; l'eau du robinet ajouterait seulement un peu de calcium) : elle est indiquée dans les étapes. Les quantités sont des estimations standard d'une recette familiale, à faire valider par un professionnel.
3. « Café au lait et kesra » : une recette ne peut pas contenir une autre recette ; la part de kesra est représentée par 1/8 des ingrédients de la recette « Kesra (matlouâ) » (expliqué dans la recette).
4. « Dupliquer » ouvre directement le formulaire de modification de la copie. La suppression refusée (RG05) indique le nombre de repas et de programmes concernés, sans nommer les patients (confidentialité).
5. `ApportsNutritionnels::estComplet()` et `getIngredientsIncomplets()` acceptent un code de nutriment facultatif (compatible avec le diagramme de classes).
6. Le seed n'est pas lancé par `installer.php` (il dépend de l'import Ciqual). Ordre d'installation complet : `installer.php --demo --force`, puis `import_ciqual.php database/data/ciqual.csv`, puis `seed_recettes_algeriennes.php`.

**Tests effectués :**
- Chaîne complète sur une base vidée : `installer.php --demo --force` → `import_ciqual.php` (3 484 aliments, 0 avertissement) → `seed_recettes_algeriennes.php` (34 recettes créées) ; seed relancé : 0 créée, 34 mises à jour, aucun doublon.
- `php -l` sur les 76 fichiers PHP : aucune erreur.
- `tests/lancer_tests.php` : **525 OK, 0 ÉCHEC** (10 scripts), dont :
  - `test_calcul.php` (76) : opérations de `ApportsNutritionnels` (addition, multiplication, division, inconnues, division par 0 refusée, immuabilité) ; **exemple du couscous** (semoule 200 g, carottes 100 g, courgettes 100 g, pois chiches 50 g, viande 150 g, 2 portions) avec 5 aliments fictifs et des résultats calculés à la main (énergie 1 320 kcal / 660 kcal par portion, protéines 63,5 / 31,75 g, glucides 176 / 88 g, lipides 36,25 / 18,125 g, fibres incomplètes à cause de la viande) ; contributions ; RG02, RG03, RG05 ; duplication ; droits ; nombre de requêtes.
  - `test_http_recettes.php` (47) : erreurs de formulaire (RG02, RG03 avec le nom de l'aliment, ligne sans aliment, quantité invalide), création avec virgule, fiche (valeurs affichées vérifiées à la main), calcul en direct (JSON, sans jeton → 403, sans session → 401), collègue → 403 mais duplication possible, « Mes recettes », modification, RG05 via l'interface.
  - `test_format.php` : + 3 vérifications de `Format::quantite()`.
- Contrôle visuel : liste en cartes, fiche du couscous (contributions vérifiées : semoule 345 × 6 = 2 070 kcal), auto-complétion au clavier, totaux en direct (345 × 2 = 690 kcal, ÷ 4 = 173 kcal).
- Relecture : échappement, CSRF, `requirePost()`, contrôles de propriété, SQL, textes anglais : rien à signaler.

**À tester manuellement par l'étudiant :** voir la liste de contrôle de fin de phase 3.

**Reste à faire / problèmes connus :** faire valider par un professionnel les quantités des 34 recettes, en priorité les 5 signalées.

---

## Phase 4 — Dossiers patients — 21/11/2026

**Fait :**
- **Modèle `Patient` complété** : tous les champs du §6.4, constantes avec libellés français (`SEXES`, `NIVEAUX_ACTIVITE` : sédentaire, légèrement actif, modérément actif, très actif, extrêmement actif ; `OBJECTIFS` ; `CATEGORIES_IMC` de l'OMS), `rechercher()` / `compterRecherche()`, `creer()` (lignes `utilisateur` + `patient` dans une transaction), `modifier()`, `modifierInformations()`, `desactiver()` / `reactiver()` (RG06), `reinitialiserMotDePasse()`, `reaffecter()` (RG07), `getAge()`, `calculerImc()`, `getCategorieImc()`, `getNutritionniste()`.
- **Cloisonnement dans le modèle** : `Nutritionniste::getPatients()` / `compterPatients()` imposent l'identifiant du nutritionniste ; `NutritionnisteChef` les redéfinit (tous les patients, filtre facultatif). `Nutritionniste::creerPatient()` rattache toujours le patient à son créateur ; le chef peut choisir le référent. `NutritionnisteChef::reaffecterPatient()` refuse un compte désactivé ou le même nutritionniste.
- `Utilisateur::genererMotDePasse()` : mot de passe provisoire lisible (4 syllabes + 2 chiffres, sans l/o/0/1, `random_int()`), utilisé par le bouton « Générer » (via `patients/mot-de-passe-json`) et par la réinitialisation.
- **Écrans** : « Mes patients » / « Tous les patients » (recherche, filtre de compte actif / désactivé / tous, filtre par nutritionniste pour le chef, pagination ; colonnes nom, âge, objectif, nutritionniste (chef), programme actif et dernier suivi affichés « — »), création (identité, santé et nutrition, connexion avec « Générer », référent pour le chef), **page d'identifiants affichée une seule fois** (mot de passe gardé en session puis effacé, page non mise en cache, bouton « Copier »), dossier (identité avec âge, IMC à 0,1 avec la catégorie OMS, informations nutritionnelles, allergies dans un encadré d'alerte, notes, « Programme actif » et « Historique des programmes » en état vide), modification, désactivation / réactivation et réinitialisation du mot de passe (fenêtres de confirmation), réaffectation par le chef (fenêtre avec le choix d'un nutritionniste actif).
- **Accès** : chaque action sur un dossier passe par `PatientController::trouverPatient()` : 404 si ce n'est pas un patient, 403 si le patient est suivi par un autre nutritionniste (RG15). La réaffectation est réservée au chef par le routeur.
- Tableau de bord : nombre réel de patients actifs (les siens pour un nutritionniste, ceux de la clinique pour le chef), raccourcis « Nouveau patient » et « Nouvelle recette ». Menu « Mes patients » / « Tous les patients ».
- Diagramme de classes mis à jour (méthodes réellement implémentées) et rendu de nouveau.

**Patients de démonstration** (`installer.php --demo`, mot de passe `Demo@2026`) :

| Patient | E-mail | Âge | Profil | Nutritionniste |
|---|---|---|---|---|
| Yasmine Boudiaf | y.boudiaf@patient.dz | 34 ans | femme, 165 cm, 78 kg, modérément active, perte de poids | Karim Haddad |
| Rachid Belkacem | r.belkacem@patient.dz | 27 ans | homme, 180 cm, 68,5 kg, footballeur, prise de masse | Karim Haddad |
| Mohamed Cherif | m.cherif@patient.dz | 58 ans | homme, 172 cm, 88,5 kg, sédentaire, diabète de type 2, rééquilibrage | Sarah Meziane |
| Lina Hamidi | l.hamidi@patient.dz | 17 ans | femme, 160 cm, 50 kg, nageuse, **allergie aux arachides et fruits à coque** | Sarah Meziane |
| Fatima Zohra Mansouri | f.mansouri@patient.dz | 71 ans | femme, 158 cm, 66 kg, hypertension, maintien | Dr Amina Benali (chef) |

**Fichiers principaux :** `app/Models/Patient.php`, `app/Models/{Utilisateur,Nutritionniste,NutritionnisteChef}.php`, `app/Controllers/PatientController.php`, `app/Views/patients/*`, `assets/js/patient-form.js`, `assets/js/app.js` (copie), `database/installer.php`, `tests/test_patient.php`, `tests/test_http_patients.php`.

**Décisions prises / écarts :**
1. Le mot de passe provisoire n'est jamais placé dans une URL ni dans une page obtenue par POST : il est gardé une fois en session, la page « Identifiants » l'affiche puis l'efface (actualiser la page ne le montre plus).
2. Le formulaire de création n'a pas de confirmation du mot de passe : il est généré ou saisi, puis affiché en clair sur la page d'identifiants.
3. Le chef choisit le nutritionniste référent à la création (par défaut lui-même). Un nutritionniste crée toujours pour lui-même.
4. IMC : la classification OMS ne concerne que les adultes. Avant 18 ans, la catégorie est remplacée par « à interpréter avec les courbes de croissance ».
5. Par défaut, la liste n'affiche que les comptes actifs (filtre « Compte »).
6. L'e-mail du patient est obligatoire : c'est son identifiant de connexion.

**Tests effectués :**
- Chaîne complète : `installer.php --demo --force` (5 patients créés par leur nutritionniste), `import_ciqual.php`, `seed_recettes_algeriennes.php`.
- `php -l` sur les 83 fichiers PHP : aucune erreur.
- `tests/lancer_tests.php` : **636 OK, 0 ÉCHEC** (12 scripts), dont :
  - `test_patient.php` (48) : e-mail en double → rien d'écrit ; **ROLLBACK** : la ligne `patient` refusée par la base (taille 300 cm) annule aussi la ligne `utilisateur` déjà insérée ; cloisonnement (Karim ne reçoit que ses 2 patients, filtre forcé ignoré, le chef voit les 5) ; création, modification ; réaffectation (le nouveau a accès, l'ancien le perd) et ses refus ; désactivation ; mot de passe réinitialisé ; 200 mots de passe générés conformes et différents ; IMC (78 ÷ 1,65² = 28,65 → surpoids), seuils OMS 18,5 / 25 / 30 / 35 / 40, mineur.
  - `test_http_patients.php` (63) : liste (ses patients uniquement, filtre forcé ignoré), **son patient → 200, patient d'une collègue (URL modifiée) → 403** (voir, modifier, désactiver, réinitialiser), réaffectation par un nutritionniste → 403, erreurs du formulaire (e-mail, date future, âge > 120 ans, taille, poids, téléphone, mot de passe), création avec un mot de passe généré, identifiants affichés une seule fois (non mis en cache), réinitialisation, désactivation, réaffectation par le chef puis **ancien nutritionniste → 403 et nouvelle → 200 (RG15 de bout en bout)**, **compte patient sur les pages de l'équipe → 403**.
- Contrôle visuel : tableau de bord, dossier de Lina (allergies, IMC d'une mineure), formulaire avec « Générer ».
- Relecture : échappement, CSRF (4 formulaires POST sur le dossier), `requirePost()` sur toutes les actions qui modifient, contrôles de propriété, SQL, textes anglais : rien à signaler.

**À tester manuellement par l'étudiant :** voir la liste de contrôle de fin de phase 4.

**Reste à faire / problèmes connus :** les colonnes « Programme actif » et « Dernier suivi » et les sections du dossier seront remplies en phases 5 et 6.

---

## Phase 5 — Programmes alimentaires : grille, objectifs, copies, activation — 21/11/2026

**Fait :**
- **Modèles** :
  - `Programme` : statuts et libellés, `creer()`, `modifier()` (RG08 : refus avec le nombre de repas qui sortiraient des nouvelles dates), semaines de 7 jours (`getSemaines()` → « Semaine 1 — du 16/11 au 22/11 », `getJoursSemaine()`, `numeroSemaineDe()`), `getRepasDuJour()`, `getRepasSemaine()` (une requête pour les repas, puis toutes les recettes d'un coup), `calculerApportsJour()`, `comparerAuxObjectifs()` / `comparerApports()` / `niveauEcart()` (vert ≤ 10 %, orange ≤ 20 %, rouge au-delà, neutre sans objectif), `ajouterRepas()` (RG16 : portions additionnées, plafonnées à 5), `copierJour()` et `copierSemaine()` (modes remplacer / ajouter ; bilan : copiés, doublons RG16 ignorés, repas hors dates ignorés, repas remplacés), `viderJour()`, `getProgrammeActifConcurrent()` + `activer()` (RG09, transaction avec `SELECT … FOR UPDATE`), `terminer()`, `supprimer()` (RG11), `mettreAJourStatuts()` (RG10).
  - `RepasProgramme` : `TYPES` (Petit-déjeuner, Déjeuner, Collation, Dîner), `portionsValides()` (RG14), `choixPortions()`, `calculerApports()` = apports d'une portion × portions prévues, `modifierPortions()`, `modifierRemarque()`, `retirer()`.
  - `Nutritionniste::creerProgramme()`, `getProgrammes()` / `compterProgrammes()` (redéfinies dans `NutritionnisteChef`) ; `Patient::getProgrammes()`, `getProgrammeActif()`, `getHistorique()` ; `Recette::trouverParIds()` et `Recette::rechercherParApports()` (requête agrégée : énergie max. et protéines min. par portion).
  - L'ajout (RG16), les copies et l'activation sont faits dans des transactions.
- **RG15 partout** : chaque action de `ProgrammeController` (pages, activation, 8 points d'accès JSON) passe par `trouverProgramme()` ou `trouverRepas()`, qui appellent `peutGererPatient($programme->getPatient())`, jamais `programme.nutritionniste_id`. Les listes filtrent sur le nutritionniste ACTUEL du patient. « Élaboré par … » sur l'éditeur, la liste des programmes et le dossier.
- **RG10 branchée** à la connexion (`AuthController`, comme dans le diagramme de séquence) et à l'affichage du tableau de bord.
- **Éditeur** (`programmes/voir` + `assets/js/programme-editeur.js`) : en-tête (patient, période, statut, objectifs, remarques, allergies, boutons selon le statut), navigation par semaine (boutons + liste ; l'adresse garde la semaine), grille 7 jours × 4 types de repas sur grand écran (≥ 1 200 px) et une carte par jour sur écran étroit, jours après la fin hachurés, « Aujourd'hui » mis en évidence. Dans chaque case : recettes (nom → fiche, portions, kcal, remarque) avec un menu Modifier les portions / Ajouter une remarque / Retirer ; bouton « + » → fenêtre de recherche (nom, catégorie, énergie max. et protéines min. par portion, nombre de portions). Totaux du jour avec barres colorées et info-bulle (valeur, objectif, %). Menu du jour : Copier vers… (une ou plusieurs dates, mode), Vider. « Copier cette semaine vers… ». Messages en toasts, sans rechargement. Le serveur renvoie la semaine déjà mise en forme : le JavaScript ne fait aucun calcul et insère les textes avec `textContent`.
- **Pages** : liste « Programmes » (recherche patient ou titre, filtre statut, filtre patient depuis un lien, pagination, état vide), formulaire des informations (création depuis le dossier patient, modification), activation avec une fenêtre qui nomme le programme qui sera terminé, dossier patient (programme actif, brouillons, historique avec « Consulter »), colonne « Programme actif » de la liste des patients, entrée de menu « Programmes ».
- **Données de démonstration** (`database/seed_programmes_demo.php`) : 3 programmes actifs (Yasmine 4 semaines, la 4e laissée vide pour montrer la copie de semaine ; Rachid 3 semaines ; M. Cherif 4 semaines), 1 brouillon pour Rachid (pour montrer RG09), 2 programmes terminés (Lina, Mme Mansouri) : 793 repas, menus algériens variés avec petits-déjeuners et collations, aucune recette avec arachides ou fruits à coque pour Lina.
- Diagramme de classes mis à jour (méthodes réellement écrites) et rendu de nouveau.

**Fichiers principaux :** `app/Models/{Programme,RepasProgramme}.php`, `app/Controllers/ProgrammeController.php`, `app/Views/programmes/{liste,formulaire,voir}.php`, `assets/js/programme-editeur.js`, `assets/css/app.css` (section 11), `database/seed_programmes_demo.php`, `tests/{test_programme,test_http_programmes}.php`. Modifiés : `Recette`, `Nutritionniste`, `NutritionnisteChef`, `Patient`, `PatientController`, `AuthController`, `TableauDeBordController`, `Router`, `fonctions.php`, `app.js`, vues du dossier et de la liste des patients, gabarit de l'équipe, `docs/uml/classes.puml`.

**Décisions prises / écarts par rapport au cahier :**
1. **Programmes de démonstration dans un script séparé** (`seed_programmes_demo.php`) et non dans `installer.php --demo` comme demandé : l'installateur s'exécute avant l'import Ciqual et les recettes, il ne peut donc pas planifier de repas. Ordre d'installation mis à jour (en haut de ce fichier et cahier §8.3). Le passage d'un programme passé à « terminé » y est écrit en SQL, car `activer()` refuse un programme dont la date de fin est dépassée.
2. Couleurs : écart relatif arrondi à 6 décimales avant la comparaison (sinon 2 200 / 2 000 donne 10,000000000000009 % → orange). Un jour sans aucun repas est « neutre » (les jours pas encore préparés ne sont pas tout rouges). Reporté au cahier §3.6.
3. Un programme **terminé** est en lecture seule (informations et grille). Seul un brouillon peut être activé, et pas si sa date de fin est passée.
4. Activation : le formulaire renvoie l'identifiant du programme annoncé dans la fenêtre de confirmation ; si la situation a changé entre-temps, l'activation est refusée et redemandée.
5. Durée maximale d'un programme : 365 jours. Semaines de 7 jours à partir de la date de début (non alignées sur le lundi), comme demandé.
6. Mode de copie par défaut : « ajouter » (rien n'est effacé sans le choisir). Une date cible égale à la date source est ignorée.
7. Totaux du jour : la valeur est affichée ; l'objectif et le pourcentage sont dans l'info-bulle (les objectifs sont rappelés dans l'en-tête), pour rester lisible dans une colonne étroite.
8. Diagramme de classes adapté au code : dates passées en texte `AAAA-MM-JJ` (le format de `<input type="date">`), `ajouterRepas()` renvoie le repas et l'indication de fusion RG16, `copierJour()` / `copierSemaine()` renvoient le bilan.
9. `asset()` ajoute `?v=date de modification` : sans cela, le navigateur gardait l'ancienne feuille de style après une mise à jour (constaté pendant le contrôle visuel).
10. `app.js` : une confirmation annulée ne peut plus être envoyée par une confirmation suivante (la fenêtre est partagée avec l'éditeur).

**Tests effectués :**
- Chaîne complète sur une base vidée : `installer.php --demo --force` → `import_ciqual.php` (3 484 aliments, 0 avertissement) → `seed_recettes_algeriennes.php` (34 recettes) → `seed_programmes_demo.php` (6 programmes) ; ce dernier relancé : même résultat, aucun doublon.
- `php -l` sur les 92 fichiers PHP : aucune erreur.
- `tests/lancer_tests.php` : **818 OK, 0 ÉCHEC** (14 scripts), dont :
  - `test_programme.php` (121) : RG08 (création, repas hors dates, modification des dates refusée avec le nombre de repas et dates inchangées), RG14 (0, 0,25, 1,3, 5,5 et −1 refusés), RG16 (1 + 1,5 = 2,5, plafond à 5, une seule ligne, clé unique en base), apports d'une journée calculés à la main (650 kcal, 62,5 g, 67,5 g, 15,25 g), seuils exactement 10 %, 15 %, 20 % et 25 % (au-dessus et en dessous) et 2 200 / 2 000, copie d'un jour (ajouter, remplacer, date hors programme), copie de semaine vers la dernière semaine incomplète (5 repas hors dates ignorés, aucun repas après la fin), vider un jour, RG09, RG10, RG11, programme terminé non modifiable, RG05, RG15 après réaffectation, recherche par apports par portion.
  - `test_http_programmes.php` (61) : RG10 à la connexion ; formulaire (RG08, nombre avec virgule) ; éditeur ; points d'accès JSON (sans en-tête CSRF → 403, faux jeton → 403, RG16 « Portions mises à jour : 2,5 portions », RG14 et RG08 → 422, copies, vider, retirer, GET sur une action → 405) ; **une autre nutritionniste sur les 8 points d'accès JSON, l'éditeur et l'activation → 403, programme inchangé** ; chef → 200 ; sans session → 401 ; compte patient → 403 ; activation avec une confirmation obsolète refusée puis confirmée (RG09) ; RG11 ; dossier, listes et filtres ; lecture seule d'un programme terminé.
  - `test_http_patients.php` : la vérification « sections vides » de la phase 4 est remplacée par la présence des vraies sections.
- Contrôle visuel (navigateur intégré) : liste, éditeur à 1 440 px et à 375 px, ajout d'une recette déjà présente (toast RG16, totaux mis à jour), copie de la semaine 3 vers la semaine 4 (39 repas). Aucune erreur dans la console.
- Relecture : toutes les sorties passent par `e()` (ou `textContent` en JavaScript), 4 formulaires POST avec jeton, 11 actions avec `requirePost()`, contrôle RG15 sur chaque action, SQL uniquement avec des marqueurs (les clauses sont construites à partir de textes fixes), aucun texte anglais dans l'interface.

**À tester manuellement par l'étudiant :** voir la liste de contrôle de fin de phase 5.

**Reste à faire / problèmes connus :**
- ~~Retirer, vider ou remplacer un repas supprime aussi son suivi~~ → tranché : **RG17** (ci-dessous).
- Phase 6 : espace patient, suivi des repas, taux d'adhésion, colonne « Dernier suivi ». Phase 7 : recherche par tous les critères du §3.4 (la fenêtre d'ajout n'a que l'énergie et les protéines), tableaux de bord.

---

## Phase 5 (suite) — RG17 : repas déjà suivis verrouillés — 21/11/2026

**Décision de l'étudiant** (point ouvert de la phase 5) : un repas planifié qui a déjà un suivi est **verrouillé**. Reportée au cahier des charges (§3.6 et RG17 au §3.9) et dans `modele_relationnel.md`.

**Fait :**
- `SuiviRepas` (constantes des statuts, libellés, couleurs, icônes ; construit depuis une jointure). `RepasProgramme` charge son suivi dans la même requête (LEFT JOIN `suivi_repas`), `getSuivi()`, `estVerrouille()`, `verifierNonVerrouille()` ; `modifierPortions()`, `modifierRemarque()` et `retirer()` refusent un repas verrouillé.
- `Programme::ajouterRepas()` : la fusion RG16 (portions augmentées) est refusée si le repas de la case est suivi. `viderJour()` et la copie en mode « remplacer » passent par `retirerRepasNonSuivis()` : seuls les repas sans suivi sont effacés (`DELETE … LEFT JOIN … WHERE s.id IS NULL`), les autres sont comptés. `viderJour()` renvoie maintenant `['retires', 'verrouilles']` ; le bilan des copies a une clé `verrouilles`.
- Contrôleur : 422 avec un message en français pour les points d'accès appelés sur un repas verrouillé ; messages « 2 repas déjà suivis conservés » (toast orange) après « Vider ce jour » et les copies.
- Éditeur : repas verrouillé affiché avec un cadenas, la couleur et le libellé de son statut, sans menu ; « Vider ce jour » désactivé s'il ne reste que des repas suivis, et la confirmation annonce ceux qui seront conservés ; légende et textes d'aide des fenêtres de copie complétés.

**Tests effectués :** `php -l` OK ; `tests/lancer_tests.php` : **842 OK, 0 ÉCHEC** (14 scripts), dont `test_programme.php` +16 (suivi chargé seul et pour une semaine, portions / remarque / retrait / fusion RG16 refusés, vider = 1 retiré + 2 conservés, copie « remplacer » = 1 retiré, 2 conservés, 2 doublons, suivis intacts) et `test_http_programmes.php` +8 (semaine-json indique le verrou, 422 sur modifier / retirer / rajouter, messages de bilan, suivi intact).

---

## Phase 6 — Espace patient, suivi des repas, historique — 21/11/2026

**Fait :**
- **Modèles** :
  - `SuiviRepas` : statuts (Réalisé, Partiellement, Non réalisé) avec libellés, couleurs et icônes ; `pour()` (suivi existant ou nouveau), `setStatut()`, `setCommentaire()` (500 caractères au plus, vide = aucun), `enregistrer(repas, programme)` (INSERT … ON DUPLICATE KEY UPDATE : une ligne par repas ; **RG12** vérifiée ici), `derniersParPatient()` (une requête).
  - `RepasProgramme` : `getIngredientsAjustes()` (quantité × portions prévues ÷ portions de la recette), `estSaisissable(programme)` / `raisonNonSaisissable()` (RG12, message en français), `ICONES` des types de repas.
  - `Programme` : `getStatistiquesSuivi(?semaine)` (une requête agrégée : prévus, réalisés, partiels, non réalisés, sans suivi, taux), `calculerTauxAdhesion()`, `calculerTauxAdhesionSemaine()`, `tauxAdhesion()` (formule **RG13** seule), `getRepasNonRealises()`, `getCommentaires()`, `estVisiblePourPatient()`.
  - `Patient::peutConsulterProgramme()` : le programme est à lui et n'est pas un brouillon. Toutes les pages et le point d'accès du patient passent par là.
  - `Format::portions()` et `Format::pourcentage()` (le contrôleur des programmes utilise désormais `Format::portions()`).
- **Espace patient** (mobile d'abord, vérifié à 375 px) : navigation du bas « Aujourd'hui / Mon programme / Historique / Mon compte » ; **Aujourd'hui** (date en français, « Ma journée » : repas renseignés N / M + apports prévus comparés aux objectifs, une carte par type de repas avec 3 grands boutons et « Ajouter un commentaire » en fenêtre, jours suivants) ; **Mon programme** (navigation par semaine en liens, statut de chaque repas, « À venir » pour les repas futurs) ; **fiche d'un repas** (portions recommandées, ingrédients ajustés à sa portion, apports de sa portion, minéraux et vitamines repliables, étapes, suivi) ; **Historique** (programmes terminés avec leur taux, consultation en lecture seule). « Mon compte » affichait déjà le nutritionniste et son e-mail.
- `SuiviController::enregistrerJson()` (route `suivi/enregistrer-json`, patient uniquement, POST + jeton CSRF) et `assets/js/suivi-patient.js` (fetch, mise à jour de la carte et du compteur sans rechargement, textes insérés avec `textContent`).
- **Côté nutritionniste** : onglets « Grille des repas / Suivi du patient » sur le programme ; page `programmes/suivi` (taux d'adhésion en grand + anneau Chart.js, barres par semaine, commentaires du plus récent au plus ancien, repas non réalisés, calendrier jours × repas coloré, état vide pour un brouillon) avec `assets/js/programme-suivi.js` (Chart.js local) ; dossier patient : taux du programme actif et de chaque programme de l'historique, liens « Voir le suivi » ; liste des patients : colonne « Dernier suivi » remplie.
- **Données de démonstration** : `seed_programmes_demo.php` enregistre le suivi des jours passés (tirage reproductible) : Yasmine 71 %, Rachid 59 %, M. Cherif 75 %, Lina 80 % (35 commentaires), Mme Mansouri 84 %.
- UML : `classes.puml` et `sequence_suivi_repas.puml` mis à jour (méthodes réellement écrites) et rendus de nouveau.

**Fichiers principaux :** `app/Models/{SuiviRepas,RepasProgramme,Programme,Patient}.php`, `app/Controllers/{EspacePatientController,SuiviController,ProgrammeController,PatientController}.php`, `app/Views/patient/*`, `app/Views/programmes/{suivi,_onglets}.php`, `app/Views/layouts/patient.php`, `assets/js/{suivi-patient,programme-suivi}.js`, `assets/css/app.css` (section 12), `database/seed_programmes_demo.php`, `tests/{test_suivi,test_http_suivi}.php`.

**Décisions prises / écarts par rapport au cahier :**
1. Suivi de démonstration écrit par `seed_programmes_demo.php` (et non `installer.php --demo`), pour la même raison qu'en phase 5. Pour un programme terminé, le script le laisse actif le temps d'enregistrer son suivi (RG12), puis le passe à « terminé ».
2. « Progression du jour » = apports **prévus** comparés aux objectifs + compteur de repas renseignés. Aucun apport « consommé » n'est calculé (ce serait une règle nouvelle, non demandée). Reporté au cahier §3.7.
3. RG13 appliquée à la lettre : les repas d'aujourd'hui sans suivi comptent déjà comme non réalisés (le taux baisse le matin puis remonte quand le patient renseigne ses repas) et figurent dans « Repas non réalisés ». Voir la question ci-dessous.
4. Le patient renseigne ses repas sur « Aujourd'hui » ou sur la fiche du repas (les jours passés : depuis « Mon programme » → fiche). Un simple bouton de statut garde le commentaire déjà saisi ; la fenêtre « commentaire » demande aussi le statut (une ligne de suivi a toujours un statut).
5. Le patient ne peut pas « effacer » un suivi (non demandé) ; il peut le modifier tant que le programme est actif (RG12).
6. `getCommentaires()` renvoie les repas (avec leur suivi) et non les seuls suivis : la page a besoin de la date, du type de repas et de la recette. Diagramme de classes mis à jour.
7. `estSaisissable()` reçoit le programme (il faut son statut pour RG12) ; messages distincts pour un brouillon, un programme terminé et un repas futur.

**Tests effectués :**
- Chaîne complète sur une base vidée : `installer.php --demo --force` → `import_ciqual.php` (3 484 aliments) → `seed_recettes_algeriennes.php` (34 recettes) → `seed_programmes_demo.php` (6 programmes, suivis) ; relancé : mêmes chiffres (tirage reproductible).
- `php -l` sur tous les fichiers PHP (103) : aucune erreur.
- `tests/lancer_tests.php` : **951 OK, 0 ÉCHEC** (16 scripts), dont :
  - `test_suivi.php` (50) : ingrédients ajustés (recette 4 portions, patient 1,5 → 75 g et 37,5 g ; somme = apports du repas 93,75 kcal), formule RG13, **cas calculé à la main : 10 prévus, 6 réalisés, 2 partiels, 1 non réalisé, 1 sans suivi → 70 %**, semaine 1 = 5,5 ÷ 7, semaine 2 = 50 %, 0 % sans repas, RG12 (brouillon, repas futur, programme terminé, statut inconnu, commentaire trop long), une seule ligne par repas et commentaire conservé, repas non réalisés et commentaires dans l'ordre, visibilité (autre patient, brouillon), RG17 après un suivi.
  - `test_http_suivi.php` (52) : pages du patient sans erreur PHP, quantité ajustée affichée, suivi sans jeton / faux jeton → 403, repas de demain → 422, GET → 405, **patient A sur le repas, le programme ou le POST de suivi du patient B → 403**, son brouillon → 403, nutritionniste sur les pages du patient → 403, onglet « Suivi » (40 % calculé à la main, Chart.js local, aucune ressource externe), autre nutritionniste → 403, chef → 200, « Dernier suivi », commentaire `<script>` échappé partout, programme terminé en lecture seule (422 au suivi).
  - `test_format.php` : + 7 (portions, pourcentages).
- Contrôle visuel (navigateur intégré) : Aujourd'hui, Mon programme et fiche d'un repas à 375 px ; enregistrement d'un statut et d'un commentaire (carte et compteur mis à jour sans rechargement) ; éditeur avec repas verrouillés (RG17) ; onglet « Suivi » (graphiques, listes, calendrier). Corrigés pendant le contrôle : débordement horizontal de la page dû aux textes « visually-hidden » du calendrier, statuts tronqués dans les listes, libellés de la navigation du patient.
- Relecture : toutes les sorties passent par `e()` (ou `textContent`), le point d'accès exige POST + jeton, contrôle de propriété patient sur chaque page et sur le POST, RG15 sur l'onglet « Suivi », SQL uniquement avec des marqueurs, aucun texte anglais.

**À tester manuellement par l'étudiant :** voir la liste de contrôle de fin de phase 6.

**Reste à faire / problèmes connus :**
- ~~Question sur les repas du jour sans suivi~~ → **décision de l'étudiant : RG13 est gardée telle quelle** (les repas du jour sans suivi comptent comme non réalisés, « jusqu'à aujourd'hui inclus » ; le taux peut donc baisser en début de journée). Rien à changer dans le code.
- Phase 7 : recherche par tous les critères, tableaux de bord (derniers commentaires, adhésion moyenne), finitions.

---

## Phase 7 — Recherche par critères, tableaux de bord, finitions — 23/11/2026 → 25/11/2026 — VERSION DE BASE TERMINÉE (v1.0)

**Interruption :** l'ordinateur a redémarré au milieu de la phase (23/11), alors que la recherche, les tableaux de bord et leurs tests étaient écrits mais pas encore validés ni commités (dernier commit : phase 6). Reprise le 25/11 : `php -l` sur tous les fichiers modifiés (aucune erreur), suite complète (2 vérifications obsolètes corrigées, voir « Tests »), commit « Phase 7 (partielle) », puis fin de la phase. WAMP était arrêté après le redémarrage ; l'étudiant l'a relancé (les services ne peuvent pas être démarrés sans droits administrateur).

**Fait :**
- **Recherche par critères (§3.4)** :
  - `Recette::rechercherParCriteres(criteres, tri, page)` : UNE requête SQL qui calcule les apports par portion de chaque recette (une ligne par ingrédient × nutriment, puis `SUM(CASE WHEN n.code = … THEN valeur × quantité / 100 END) / nb_portions` : pivot par agrégation conditionnelle), compte les valeurs connues (estimation incomplète), filtre avec `HAVING` seulement pour les critères saisis, trie (liste blanche `ORDRES_SQL`) et pagine. Requête commentée étape par étape (`requeteCriteres()`). `compterParCriteres()` (table dérivée) et `normaliserCriteres()` (virgule, nombres positifs, énergie min. ≤ max.).
  - Page **« Rechercher un repas »** (`recherche/repas`, menu latéral) : nom, catégorie, origine, tri (nom, énergie croissante / décroissante, protéines décroissantes), 8 critères par portion avec erreurs sous les champs ; tableau des 7 valeurs par portion, colonnes filtrées en ambre avec le rappel du critère (« ≤ 600 kcal »), « * » pour une estimation incomplète, pagination, état vide ; actions « Voir » et **« Ajouter au programme… »** (fenêtre : programme brouillon ou actif de SES patients, date limitée aux dates du programme, type de repas, portions ; envoi à `programmes/ajouter-repas-json`, le point d'accès de l'éditeur : RG08, RG14, RG15, RG16 contrôlés au même endroit ; toast avec lien « Ouvrir le programme » à la bonne semaine).
  - Fenêtre « Ajouter une recette » de l'éditeur : même méthode, « Plus de critères par portion » (repliable), lien « Recherche avancée » (programme présélectionné).
  - `Recette::rechercherParApports()` (phase 5) supprimée, remplacée par `rechercherParCriteres()` (test de la phase 5 adapté).
- **Tableaux de bord (§3.8)** : nouvelle classe `TableauDeBord` (périmètre = patients d'un nutritionniste ou toute la clinique), obtenue par `Nutritionniste::getTableauDeBord()`, **redéfinie dans `NutritionnisteChef`** (polymorphisme). Indicateurs : patients actifs, programmes actifs, adhérence moyenne des programmes actifs, commentaires des 7 derniers jours ; listes « Programmes se terminant dans les 7 jours » (échéance, adhésion), « Derniers commentaires des patients » (lien vers l'onglet Suivi), « Patients sans programme actif » (« Créer un programme » ou « Reprendre le brouillon ») ; actions rapides. Chef : « Activité par nutritionniste » (tableau + diagramme en barres Chart.js local, `assets/js/tableau-de-bord.js`). **7 requêtes en tout**, quel que soit le nombre de programmes (adhésion de tous les programmes actifs en une requête groupée, formule RG13 de `Programme::tauxAdhesion()`).
- **Finitions** :
  - Fiche recette : bouton **« Imprimer »** (`data-imprimer`, `app.js`) et feuille de style d'impression (`app.css` §14 : sans menu, barre du haut, fil d'Ariane ni boutons ; minéraux et vitamines dépliés ; en-tête « Nutrition — Fiche recette » avec logo et date).
  - **États de chargement** sur toutes les actions `fetch()` : éditeur (bouton désactivé avec indicateur sur Ajouter / portions / copies ; grille grisée `aria-busy` pendant retirer, vider, changer de semaine), recherche (« Recherche… » avec indicateur, message si échec), espace patient (indicateur sur le bouton de statut cliqué), « Générer » du mot de passe, totaux en direct de la recette (tableau grisé pendant le calcul). Messages d'erreur en français si le serveur ne répond pas.
  - **Responsive** vérifié à 375, 768 et 1 280 px (largeur de page mesurée sur les pages de l'équipe, du chef et du patient). Deux débordements corrigés à 375 px : le tableau masqué (texte alternatif du graphique) de l'onglet Suivi (un `<table class="visually-hidden">` ignore la largeur de 1 px → placé dans un `div` masqué) ; les textes `visually-hidden` des boutons d'un tableau défilant sortaient de la zone de défilement (`.table-responsive { position: relative; }`, correction globale).
  - Titres, fil d'Ariane, menu actif, textes français : vérifiés automatiquement par le nouveau `tests/test_http_pages.php` (42 pages). Aucun mot anglais dans l'interface ni dans les messages JavaScript.
  - Logo SVG original (assiette + feuille + grain d'épice, couleurs de l'application, phase 1) : icône d'onglet et bandeau du tableau de bord.
- **README.md** (français) : présentation, fonctionnalités, technologies, installation pas à pas sur un WAMP neuf (dossier, `config.local.php`, installateur, import Ciqual avec conversion du xlsx en CSV, recettes, programmes), comptes de démonstration, structure, tests.
- Cahier des charges (§3.4, §3.8, §6.3) et diagramme de classes (`TableauDeBord`, nouvelles méthodes de `Recette`, `Nutritionniste`, `NutritionnisteChef`) mis à jour et rendus de nouveau.

**Fichiers principaux :** `app/Models/{Recette,TableauDeBord,Programme,Nutritionniste,NutritionnisteChef}.php`, `app/Controllers/{RechercheController,TableauDeBordController,ProgrammeController}.php`, `app/Views/recherche/repas.php`, `app/Views/tableau-de-bord/index.php`, `app/Views/recettes/voir.php`, `app/Views/programmes/{voir,suivi}.php`, `assets/js/{recherche-repas,tableau-de-bord,programme-editeur,suivi-patient,recette-form,patient-form,app}.js`, `assets/css/app.css` (§13, §14), `README.md`, `tests/{test_recherche,test_tableau_de_bord,test_http_recherche,test_http_pages}.php`.

**Décisions prises / écarts par rapport au cahier** (reportées au cahier §3.4 et §3.8) :
1. Critères : bornes incluses ; une valeur **inconnue** ne satisfait aucun critère ; une estimation incomplète est filtrée sur sa valeur partielle et marquée « * ».
2. Adhérence moyenne = moyenne des taux RG13 des programmes actifs (chaque programme compte autant) ; les programmes sans aucun repas prévu jusqu'à aujourd'hui sont laissés de côté (leur 0 % ferait baisser la moyenne sans raison) ; « — » s'il n'y a rien à mesurer.
3. Tableaux de bord : seuls les comptes patients **actifs** sont comptés ; le tableau du chef liste les nutritionnistes actifs, et un compte désactivé seulement s'il suit encore des patients actifs ; regroupement par nutritionniste ACTUEL du patient (RG15).
4. « Ajouter au programme… » : programmes brouillons ou actifs des patients actifs ; un identifiant de programme d'un collègue passé dans l'URL est ignoré.
5. Nouvelle classe `TableauDeBord` (non persistante) ; `rechercherParCriteres()` renvoie des lignes (tableaux) et non des objets `Recette`, pour ne pas recharger tous les ingrédients.
6. Le tableau de résultats de la recherche reste un tableau défilant sur mobile (`.table-responsive`) : 7 valeurs à comparer d'une ligne à l'autre.
7. `tests/navigateur.php` : l'adresse testée suit le nom du dossier du projet (`http://localhost/<dossier>/`), ce qui a permis de tester une seconde installation.
8. Pas de `favicon.ico` : l'icône SVG suffit aux navigateurs actuels.

**Tests effectués :**
- `php -l` sur les 110 fichiers PHP : aucune erreur.
- Après la reprise, 2 vérifications obsolètes corrigées (le code était juste) : `test_http.php` cherchait l'ancien texte « Nutritionnistes actifs » du tableau de bord du chef (désormais vérifié avec le nombre lu en base) ; `test_http_recherche.php` comparait « ≤ 600 kcal » sans l'espace insécable de `Format::valeur()`.
- `tests/lancer_tests.php` sur la base de travail : **1 123 OK, 0 ÉCHEC** (20 scripts), dont les nouveaux :
  - `test_recherche.php` (43) : **SQL = PHP à 0,01 près pour les 34 recettes × 7 nutriments (238 valeurs)**, « estimation incomplète » identique, couscous 718,19 kcal par portion ; 1 seule requête ; 3 recettes fictives calculées à la main : chaque critère avec ses bornes, valeur inconnue, combinaisons, catégorie, origine, 4 tris, tri piégé (« DROP TABLE ») → tri par nom, pagination, `%` pris au pied de la lettre ; lecture des critères.
  - `test_tableau_de_bord.php` (35) : périmètres (Karim, Sarah, chef), sommes par nutritionniste = clinique, adhérence = moyenne des `Programme::calculerTauxAdhesion()`, scénario à la main (5 repas prévus, 2 réalisés, 1 partiel → 50 %, fin dans 3 jours, 2 commentaires dans l'ordre, patient avec brouillon), patient désactivé exclu, **7 requêtes**.
  - `test_http_recherche.php` (52) : page, résultats et tri, mise en évidence, erreurs de saisie, état vide, XSS, programmes proposés = ceux de SES patients, programme d'une collègue ignoré puis 403 à l'ajout, ajout réel et RG08, critères de la fenêtre de l'éditeur (422 si invalide), patient → 403, sans session → connexion, tableaux de bord (contenu, chiffres, graphique local et ses données).
  - `test_http_pages.php` (42) : toutes les pages principales des 3 rôles (200, titre « … — Nutrition », un seul menu actif, fil d'Ariane, aucune ressource externe, aucun mot anglais), connexion, 404 et 403 en français.
- **Installation à neuf en suivant le README** dans un nouveau dossier (`www/nutrition_v1test`, clone du dépôt) et une nouvelle base (`nutrition_v1test`, via `config.local.php`) : installateur `--demo` (1,2 s), simulation puis import Ciqual (3 484 aliments, 12 catégories, 0 avertissement, 3,7 s), 34 recettes, programmes de démonstration (6 programmes, 361 suivis) ; **suite complète sur cette installation : 1 123 OK, 0 ÉCHEC** (tests HTTP contre `http://localhost/nutrition_v1test/`). Dossier et base de test supprimés ensuite.
- Navigateur intégré : tableaux de bord du chef et du nutritionniste, recherche avec critères et erreur de saisie, « Ajouter au programme… » de bout en bout (ajout dans un brouillon puis retrait du repas de test), mesures responsive.
- Relecture du diff : toutes les valeurs affichées passent par `e()` (ou `textContent` en JavaScript), l'ajout passe par un point d'accès POST avec jeton CSRF et contrôle RG15, SQL uniquement avec des marqueurs (colonnes, opérateurs et tris pris dans des listes blanches), aucun texte anglais.

**À tester manuellement par l'étudiant :** scénario complet donné en fin de phase 7 (chef → nutritionniste → patient → recette → programme d'une semaine → activation → suivi par le patient → adhérence), et l'aperçu avant impression d'une fiche recette.

**Reste à faire / problèmes connus :**
- Version de base terminée. Suite au choix de l'étudiant : évolutions du cahier §9 (phase 8), puis `database/nutrition_demo.sql` et préparation de la soutenance (phase 9).
- La version imprimée de la fiche recette n'a été vérifiée que par relecture de la feuille de style (aucun aperçu d'impression automatisable ici).
- Les quantités des recettes du seed restent à faire valider par un professionnel (5 signalées en phase 3).
- `docs/comptes_demo.txt` (fichier de l'étudiant) n'est volontairement pas versionné.

---

## Phase 8A — Demandes des patients au nutritionniste chef — 25/11/2026

Demande de l'encadrante. Conception validée par l'étudiant avant le code, avec les choix par défaut : note interne visible par le chef seulement ; « Demandes » en 5e entrée de la navigation du patient (repli dans « Mon compte » prévu si trop étroit : inutile, vérifié à 375 et 320 px) ; une réaffectation passée ajoutée aux données de démonstration ; pas d'annulation d'une demande par le patient.

**Fait :**
- **Base** : tables `demande` et `affectation` (15 tables, 24 clés étrangères ; les nouvelles en RESTRICT). CHECK : refus ⇒ réponse (RG20) ; « en attente » ⇔ pas de date de traitement. `affectation.demande_id` unique.
- **Modèles** :
  - `Demande` : constantes et libellés (types, statuts, « Prise en compte » pour un signalement accepté), `valider()` / `creer()` (RG19, dans une transaction), `enregistrerTraitement()` (UPDATE … `WHERE statut = 'en_attente'` : une demande déjà traitée, par exemple dans un autre onglet, lève une exception), `pourPatient()`, `trouverChangementEnAttente()`, `rechercher()` / `compterRecherche()` (en attente d'abord, la plus ancienne en premier), `compterEnAttente()`.
  - `Affectation` : `enregistrer()`, `pourPatient()`, `pourDemande()`, `estPremiereAffectation()`.
  - `Patient::creer()` écrit la première ligne d'historique (même transaction) ; `Patient::reaffecter()` fait l'UPDATE **et** écrit l'affectation dans une transaction : aucun chemin ne change de nutritionniste sans trace. `getDemandes()`, `getHistoriqueAffectations()`.
  - `NutritionnisteChef` : `reaffecterPatient(patient, nouveau, note)` renvoie l'affectation ; `accepterDemande()` (changement : réaffectation + historique + décision dans UNE transaction) ; `refuserDemande()` (réponse obligatoire) ; contrôles communs dans `verifierReaffectation()`.
- **Contrôleur** `DemandeController` et 7 routes : `patient/demandes`, `patient/nouvelle-demande`, `patient/envoyer-demande` (patient) ; `demandes/liste`, `demandes/voir`, `demandes/accepter`, `demandes/refuser` (chef). RG18 assurée par le routeur (aucune de ces routes pour les nutritionnistes) et par `Demande::pourPatient()`.
- **Écrans** :
  - Patient : « Mes demandes » (cartes, statut, réponse du chef, état vide) et « Nouvelle demande » (types en grandes cartes, nutritionniste souhaité seulement pour un changement, « Et ensuite ? », compteur de caractères `assets/js/demande-form.js`, type « changement » grisé s'il y en a déjà un en attente) ; lien depuis « Mon compte ».
  - Chef : menu « Demandes » avec badge (calculé dans `Controller::render()`), liste filtrable, page d'une demande (patient, nutritionniste actuel, message, demandes précédentes, historique ; « Accepter et réaffecter » avec le souhait présélectionné, « Accepter », « Refuser » ; fenêtres de confirmation), indicateur « Demandes en attente » sur le tableau de bord.
  - Dossier patient : « Historique des nutritionnistes » (chef et nutritionniste actuel ; note interne et lien « Suite à une demande du patient » pour le chef seulement), « Demandes du patient » (chef), bandeau si une demande de changement est en attente ; « Réaffecter » demande une note interne facultative.
- **Démonstration** (`installer.php --demo`) : Rachid a une demande de changement en attente (vers Sarah Meziane) ; M. Cherif a un signalement « Prise en compte » avec la réponse du chef ; Mme Mansouri a été créée par Sarah puis confiée au chef (réaffectation directe avec note, 45 jours avant l'installation). Dossiers des patients datés de 60 jours avant l'installation, comptes de l'équipe de 90 jours (cohérence de l'historique).
- **UML** : cas d'utilisation patient, chef et global ; diagramme de classes (`Demande`, `Affectation`, associations, nouvelles méthodes) ; nouvelle séquence `sequence_demande_changement.puml` (envoi par le patient, acceptation avec la transaction et le cas ROLLBACK). Images rendues de nouveau.
- Cahier des charges (§2, §3.5, §3.9 RG18–RG20, nouveau §3.10, §6.3, §6.4, §10), `modele_relationnel.md`, README.

**Fichiers principaux :** `database/schema.sql`, `database/installer.php`, `app/Models/{Demande,Affectation,Patient,Nutritionniste,NutritionnisteChef}.php`, `app/Controllers/{DemandeController,PatientController}.php`, `app/Core/{Router,Controller}.php`, `app/Views/demandes/*`, `app/Views/patient/{demandes,nouvelle_demande}.php`, `app/Views/patients/voir.php`, `app/Views/layouts/*`, `app/Views/tableau-de-bord/index.php`, `app/Views/compte/index.php`, `assets/css/app.css` (§15), `assets/js/demande-form.js`, `tests/{test_demande,test_http_demandes}.php`, `docs/uml/*`.

**Décisions prises / écarts par rapport au cahier :**
1. Colonne ajoutée : `affectation.note` (note interne du chef, visible par lui seul).
2. MySQL refuse un CHECK sur une colonne de clé étrangère « ON UPDATE CASCADE » : `traitee_par` (demande) et « ancien ≠ nouveau » (affectation) sont donc vérifiés en PHP seulement.
3. La longueur minimale du motif (20) est vérifiée en PHP et non en base : le motif de l'inscription (phase 8B) sera facultatif. `patient_id` reste NOT NULL (l'inscription créera d'abord le patient) ; 8B n'aura qu'à ajouter `inscription` à l'ENUM `type`.
4. Un nutritionniste ne voit même pas qu'une réaffectation vient d'une demande (RG18 au sens strict) : historique = date, ancien → nouveau, « par Amina Benali ».
5. Une réaffectation directe pendant qu'une demande de changement est en attente laisse la demande en attente (le chef est prévenu dans le dossier et dans la fenêtre).
6. Formulaire du patient invalide : réponse 422 avec la saisie conservée.
7. Plusieurs signalements / autres demandes peuvent être en attente en même temps (RG19 ne limite que le changement).

**Tests effectués :**
- `php -l` sur les 119 fichiers PHP : aucune erreur.
- `schema.sql` exécuté deux fois de suite sur une base neuve : 15 tables, 24 clés étrangères. Chaîne complète `installer.php --demo --force` → import Ciqual (0 avertissement) → 34 recettes → programmes de démonstration : OK.
- `tests/lancer_tests.php` : **1 291 OK, 0 ÉCHEC** (22 scripts ; 1 123 avant la phase), dont :
  - `test_demande.php` (87) : première affectation (création par un nutritionniste et par le chef), RG19 (19 / 20 caractères, espaces, 2 001, type inconnu, souhait = actuel / patient / inexistant / désactivé, chef souhaitable, 2e changement refusé, signalement possible en parallèle, souhait ignoré hors changement), RG18 (chacun ses demandes), ordre de la liste du chef et filtres, RG20 (refus sans réponse, double traitement, réponse trop longue), signalement accepté (« Prise en compte », pas de réaffectation), changement accepté (réaffectation, ligne d'historique liée à la demande, RG15), **ROLLBACK** si la demande a été traitée entre-temps (patient inchangé, aucune ligne d'historique, décision de l'autre onglet conservée) et si la note interne est trop longue (réaffectation directe annulée), réaffectation directe (note, ordre chronologique), contraintes de la base.
  - `test_http_demandes.php` (77) : données de démonstration, formulaire (405, sans jeton / faux jeton → 403, 422 avec messages et saisie conservée), XSS dans le motif, la réponse et la note (échappés partout), patient A / patient B, **Karim (actuel puis ancien) et Sarah (souhaitée puis nouvelle) → 403 sur les 7 adresses des demandes**, dossier vu par un nutritionniste sans motif / réponse / note / origine, badge et indicateur du chef, filtres, présélection du souhait, refus (réponse obligatoire), acceptation de bout en bout (réaffectation, historique, RG15), double acceptation, réaffectation directe avec note (ligne écrite, note invisible pour le nutritionniste), bandeau « demande en attente ».
  - `test_http_pages.php` : + 4 pages (titre, menu actif, fil d'Ariane, aucun mot anglais, aucune ressource externe). `test_schema.php` : 15 tables. Nettoyage des tests HTTP existants adapté (lignes d'historique des patients de test).
- Navigateur intégré : « Mes demandes » et « Nouvelle demande » à 375 et 320 px (5 entrées de navigation, aucun défilement horizontal), page d'une demande et fenêtre de confirmation (annulée), tableau de bord du chef, historique du dossier de Mme Mansouri. Corrigés pendant le contrôle : type indisponible pas assez visible (style grisé ajouté), mention « (RG15) » retirée d'un texte d'aide.
- Relecture du diff : toutes les valeurs affichées passent par `e()` (les autres `<?=` n'affichent que des textes fixes), 3 actions POST avec `requirePost()` + jeton, SQL uniquement avec des marqueurs, aucun texte anglais.

**À tester manuellement par l'étudiant :** liste de contrôle donnée en fin de phase 8A.

**Reste à faire / problèmes connus :**
- Phase 8B : page d'accueil publique et inscription en ligne (type `inscription`, `patient.nutritionniste_id` NULL tant que l'inscription n'est pas validée). → faite, voir ci-dessous.
- Une base créée avant la phase 8A doit être réinstallée (chaîne complète ci-dessus) : aucun script de migration.

---

## Phase 8B — Page d'accueil publique et inscription en ligne — 25/11/2026

Demande de l'encadrante. Conception validée par l'étudiant avant le code, avec les choix par défaut : téléphone obligatoire à l'inscription (seul moyen de contacter la personne sans serveur de courrier) ; colonne `patient.date_consentement` (preuve du consentement, loi 18-07) ; une personne en attente (ou refusée) lit « Mes demandes » mais n'écrit pas de nouvelle demande ; adresse IP dans `demande.adresse_ip` plutôt qu'une table à part.

**Fait :**
- **Base** : `patient.nutritionniste_id` NULL permis (RG07 modifiée, RG22) ; `patient.date_consentement` ; `demande.type` + `inscription` ; `demande.adresse_ip` et index (`type`, `adresse_ip`, `date_creation`). Toujours 15 tables, 24 clés étrangères.
- **Modèles** :
  - Nouvelle classe non persistante `Inscription` : `valider()` (RG23 d'abord : champ piège, 3 s, 3 par heure et par IP ; puis champs, RG21, e-mail unique, mot de passe et confirmation, souhait, consentement) et `enregistrer()` (RG22 : `Patient::inscrire()` + `Demande::creerInscription()` dans une transaction ; exige une validation réussie).
  - `Patient` : `LEFT JOIN` sur le nutritionniste (sinon les inscrits disparaissaient aussi chez le chef), statut de la dernière inscription lu avec le patient (sous-requête), `SANS_NUTRITIONNISTE` (filtre du chef), `inscrire()`, `estEnAttenteAffectation()`, `estInscriptionEnAttente()`, `estInscriptionRefusee()`, `getDemandeInscription()`.
  - `Demande` : `TYPE_INSCRIPTION`, `TYPES_PATIENT` (les 3 types au choix du patient), `creerInscription()` (revérifie le souhait : garde-fou), `compterInscriptionsRecentes()`, `trouverInscription()`, `compterEnAttente(?type)`, `estInscription()`, `attribueUnNutritionniste()` ; `valider()` refuse toute demande d'un patient sans nutritionniste.
  - `Nutritionniste::peutGererPatient()` : faux si le patient n'a pas de nutritionniste (le chef garde l'accès). `NutritionnisteChef::accepterDemande()` traite l'inscription comme un changement (affectation + historique + décision, une transaction) ; `reaffecterPatient()` refuse pendant une inscription en attente. `Programme::creer()` refuse un patient sans nutritionniste (même pour le chef). `TableauDeBord` (chef) ne compte que les patients qui ont un nutritionniste.
- **Contrôleurs et routes** : `AccueilController` (`accueil/index`), `InscriptionController` (`inscription/formulaire`, `inscription/enregistrer`, heure d'affichage en session), `patient/bienvenue` ; `Auth::routeAccueil()` : visiteur → accueil, patient sans nutritionniste → page d'attente. `EspacePatientController` renvoie vers la page d'attente, `SuiviController` répond 403, `DemandeController` (nouvelle demande refusée, validation d'une inscription), `PatientController` (filtre « aucun »), `ProgrammeController::creer()` (renvoi vers le dossier), `TableauDeBordController` (« dont N inscriptions »).
- **Écrans** : nouveau gabarit `layouts/public.php` (barre collante, ancres, pied de page) ; page d'accueil (hero avec illustration en formes CSS, 4 services, 3 étapes, équipe active, horaires et contact) ; formulaire d'inscription ; page « Bienvenue » (attente ou refus) ; navigation du patient réduite à 3 entrées pendant l'attente ; « Mes demandes » et « Mon compte » adaptés ; connexion : « Pas encore de compte ? S'inscrire » et « Retour à l'accueil » ; chef : badge « Inscription », page de la demande (« Valider l'inscription », motif, consentement), filtre « En attente d'affectation », dossier (« Traiter l'inscription » / « Affecter », « À compléter lors de la première consultation », consentement daté, pas de « Nouveau programme »). `head.php` : meta description facultative. `app.css` §16.
- **Démonstration** : Nadia Saadi (`n.saadi@patient.dz`), inscrite la veille, en attente, souhait Sarah Meziane (créée par `Inscription::valider()` + `enregistrer()`, sans adresse IP).
- **UML** : cas d'utilisation global (acteur « Visiteur », « Valider une inscription ») et chef ; diagramme de classes (`Inscription`, nouvelles méthodes, multiplicité 0..1 de « suit ») ; nouvelle séquence `sequence_inscription.puml` (avec le ROLLBACK). Images rendues de nouveau.
- Cahier des charges (§2, §3.9 RG07 et RG21–RG23, §3.10, nouveau §3.11, §6.3, §6.4, §10), `modele_relationnel.md`, README.

**Fichiers principaux :** `database/schema.sql`, `database/installer.php`, `config/config.php`, `app/Models/{Inscription,Patient,Utilisateur,Demande,Nutritionniste,NutritionnisteChef,Programme,TableauDeBord}.php`, `app/Controllers/{AccueilController,InscriptionController,EspacePatientController,SuiviController,DemandeController,PatientController,ProgrammeController,TableauDeBordController}.php`, `app/Core/{Auth,Router}.php`, `app/Views/layouts/{public,patient}.php`, `app/Views/accueil/index.php`, `app/Views/inscription/formulaire.php`, `app/Views/patient/{bienvenue,demandes,nouvelle_demande}.php`, `app/Views/{demandes,patients}/*`, `app/Views/compte/index.php`, `app/Views/auth/connexion.php`, `assets/css/app.css`, `tests/{test_inscription,test_http_inscription}.php`, `docs/uml/*`.

**Décisions prises / écarts par rapport au cahier :**
1. Colonnes ajoutées : `patient.date_consentement`, `demande.adresse_ip` (choix validés). Constantes ajoutées : `CLINIQUE_ADRESSE`, `CLINIQUE_TELEPHONE`, `CLINIQUE_EMAIL`, `CLINIQUE_HORAIRES` (valeurs fictives).
2. Seules les inscriptions **réussies** comptent dans la limite RG23 (comptage sur `demande`). Les contrôles anti-abus passent avant les champs et donnent un message général (un robot n'apprend pas quel champ est faux).
3. L'heure d'affichage du formulaire est gardée en **session** (un champ caché pourrait être modifié) ; elle est renouvelée à chaque réaffichage du formulaire.
4. Après un refus, le chef peut encore affecter directement la personne (il revient sur sa décision) ; pendant l'attente, il doit passer par la demande d'inscription (sinon elle resterait ouverte).
5. Dans l'historique des nutritionnistes, la première ligne d'un inscrit en ligne s'affiche « Inscription en ligne validée : suivi(e) par … » (au lieu de « Dossier créé »), y compris pour le nutritionniste : c'est la vérité du dossier ; ni le motif ni la réponse ne sont montrés (RG18 respectée sur le contenu).
6. « À compléter lors de la première consultation » s'affiche pour toute information de santé vide (taille, poids, activité, objectif, allergies), dans tous les dossiers, pas seulement ceux des inscrits.
7. Les tableaux de bord ne comptent pas les personnes en attente d'affectation comme patients ; le chef les voit dans l'indicateur des demandes (« dont N inscriptions »).
8. Le flash « Bienvenue, … ! » après l'inscription s'ajoute au titre « Bienvenue, … ! » de la page d'attente (comme après une connexion) : redondance mineure gardée par cohérence.

**Tests effectués :**
- `php -l` sur les 128 fichiers PHP : aucune erreur.
- Chaîne complète `installer.php --demo --force` → import Ciqual (0 avertissement) → 34 recettes → programmes de démonstration : OK (`schema.sql` exécuté sur une base neuve).
- `tests/lancer_tests.php` : **1 463 OK, 0 ÉCHEC** (24 scripts ; 1 291 avant la phase), dont :
  - `test_inscription.php` (86) : RG23 (piège, 2 s refusé / 3 s accepté, heure inconnue, 3 par heure et par IP, autre IP libre, inscription de plus d'une heure non comptée), RG21 (veille et jour des 18 ans, date future, 120 ans, 31/02), chaque champ obligatoire, téléphone, e-mail (y compris insensible à la casse), mot de passe, confirmation, consentement, souhait (patient, non numérique, chef accepté), motif, `getValeurs()` sans mot de passe, `enregistrer()` sans validation ; création (patient sans nutritionniste, consentement daté, demande avec souhait, motif et IP, aucune affectation) ; **ROLLBACK** (nutritionniste souhaité désactivé entre la validation et l'enregistrement : aucun compte) ; RG15 (Karim, Sarah, chef), pas de programme, pas de demande, pas d'affectation directe ; validation (historique lié à la demande, double validation refusée, programme possible ensuite) ; refus (réponse obligatoire, compte conservé, affectation directe possible ensuite) ; base (colonne NULL, ENUM).
  - `test_http_inscription.php` (82) : accueil (200, titre, meta, un h1, 4 sections, équipe active seulement, aucun e-mail ni téléphone de l'équipe, coordonnées de la clinique, aucune ressource externe ni photo), redirection des connectés, liens de la page de connexion ; formulaire (405, sans jeton 403, trop vite, piège, RG21, consentement, saisie conservée sans mot de passe, e-mail déjà utilisé) ; inscription réussie (connexion automatique, page d'attente, navigation réduite, 5 adresses redirigées, suivi JSON 403, demande refusée, « Mes demandes », « Mon compte ») ; limite de 3 par heure ; chef (badge, filtre, tableau de bord, dossier, programme impossible, présélection du souhait) ; Karim et Sarah : 403 et absents des listes ; validation (le patient voit « Aujourd'hui » avec l'état vide, historique chez Sarah) ; refus (réponse obligatoire, page d'attente avec la réponse) ; XSS échappé.
  - Tests existants adaptés : 4 types de demande (+ `TYPES_PATIENT`), adresse de base → accueil, 6 patients de démonstration (dont l'inscription en attente), tableau de bord du chef sans les inscriptions en attente.
- Navigateur intégré : accueil à 1 280 px et 375 px (aucun défilement horizontal), page d'attente de Nadia Saadi à 375 px (3 entrées de navigation). Corrigé pendant le contrôle : titre des sections caché par la barre collante après un clic sur une ancre (`scroll-margin-top`).
- Relecture du diff : toutes les valeurs affichées passent par `e()` (les autres `<?=` n'affichent que des textes fixes), le seul nouveau formulaire POST a son jeton et `requirePost()`, SQL uniquement avec des marqueurs, aucun texte anglais.

**À tester manuellement par l'étudiant :** liste de contrôle donnée en fin de phase 8B.

**Reste à faire / problèmes connus :**
- Une base créée avant la phase 8B doit être réinstallée (chaîne complète ci-dessus) : aucun script de migration.
- Pas de récupération de mot de passe en ligne (pas de serveur de courrier) : la personne appelle la clinique.
- Pendant une démonstration, au plus 3 inscriptions par heure depuis le même ordinateur (RG23) ; pour en refaire, réinstaller la base ou attendre une heure.

---

## Phase 8C — Proposition et acceptation des programmes — 25/11/2026 → 26/11/2026 — v1.1

Demande de l'encadrante : le nutritionniste **propose** le programme, le patient l'examine, peut signaler les plats qui ne lui conviennent pas et doit l'**accepter** pour qu'il devienne actif. Conception (statuts, transitions, tables, règles, écrans, UML) validée par l'étudiant avant le code, avec les choix par défaut : un programme actif reste modifiable (RG17) ; signalements gardés en session jusqu'à la réponse ; plats signalés puis programme accepté = avis transmis « pour information » ; une seule proposition à la fois (RG25) ; `retour_programme.patient_id` ajouté et `programme_id` en SET NULL ; le chef propose et retire comme un nutritionniste, mais n'accepte jamais.

**Fait :**
- **Base** : `programme.statut` + `propose`, `a_revoir` ; colonnes `date_proposition`, `date_acceptation`, `numero_tour` ; CHECK « actif ou terminé ⇔ date d'acceptation » (aucun programme actif sans acceptation, même en SQL) et « proposé / à revoir ⇒ au moins un tour » ; tables `retour_programme` (UNIQUE(programme_id, numero_tour)) et `avis_repas` (instantané de la recette, du nom, de la date et du type de repas ; CHECK précision obligatoire pour `autre`). **17 tables.**
- **Modèles** :
  - `Programme` : `activer()` **supprimée** ; `raisonNonProposable()`, `proposer()` (verrou `FOR UPDATE`, RG25), `retirerProposition()`, `accepter(Patient, tour, avis)` (seul chemin vers « actif » ; RG09 dans la même transaction), `demanderModifications(Patient, tour, commentaire, avis)`, `getRetours()`, `getDernierRetour()`, `estAccepte()`, `estSupprimable()` (RG11), `getDebutSuivi()` (RG24) ; lecture seule pendant la proposition (`estModifiable()` / `verifierModifiable()`) ; statistiques de suivi et repas non réalisés à partir de l'acceptation (RG13 + RG24) ; `parStatutPourReferent()` / `compterParStatutPourReferent()`.
  - Nouveaux : `RetourProgramme` (`enregistrer()` dans la transaction de la réponse, `pourProgramme()`, `getAvisParRepas()`) et `AvisRepas` (`depuisRepas()`, `erreurMotif()`, `pourPatient()`, `recettesRefuseesPar()`).
  - `RepasProgramme::raisonNonSaisissable()` (RG12 + RG24), `Patient::getProgrammeEnExamen()`, `getRecettesRefusees()`, `getPlatsRefuses()`, `TableauDeBord` (2 compteurs, 2 listes ; adhésion RG24 dans la requête agrégée).
- **Routes** : `programmes/activer` supprimée ; `programmes/proposer`, `programmes/retirer-proposition` (équipe) ; `patient/programme-propose`, `patient/signaler-repas-json`, `patient/annuler-signalement-json`, `patient/accepter-programme`, `patient/demander-modifications` (patient, nouveau `PropositionController`). Toutes les actions en POST + jeton CSRF, contrôle de propriété dans le contrôleur et revérification dans le modèle.
- **Écrans** :
  - Patient : bandeau sur « Aujourd'hui » et « Mon programme » ; page « Programme proposé » (explication, objectifs, semaines, repas avec apports et lien vers la fiche, « Ce plat ne me convient pas » en fenêtre, plats marqués, résumé, « Accepter le programme » avec une confirmation qui nomme le programme qui sera terminé, « Demander des modifications ») ; lecture seule une fois la demande envoyée ; fiche d'un repas sans suivi ; badge « Avant l'acceptation » (RG24).
  - Nutritionniste : boutons selon le statut, bandeau d'état, plats signalés mis en évidence dans la grille (raison en info-bulle), panneau « Retours du patient » (« repas retiré depuis »), « Historique des propositions » ; badge « Déjà refusé par le patient : … » dans la fenêtre d'ajout et dans « Ajouter au programme… » ; dossier : « Plats refusés par le patient », section « En préparation » avec les 3 statuts ; tableaux de bord : « Programmes en attente de réponse » et « Programmes à revoir » ; onglet « Suivi » d'un programme non accepté : état vide ; calendrier : « Avant l'acceptation ».
  - `assets/js/programme-propose.js` (fetch, `textContent`), `programme-editeur.js` et `recherche-repas.js` complétés ; `app.css` §17.
- **Démonstration** : programmes actifs et terminés proposés puis acceptés (tour 1, acceptation = date de début) ; « Programme d'intersaison » de Rachid **proposé** (RG09 démontrable : son programme actuel sera terminé) ; nouveau programme de Lina **à revoir** (rechta : « Je n'aime pas les navets », couscous : trop copieux, commentaire général). Le script reste ré-exécutable (il supprime aussi les réponses de ses programmes).
- **UML** : nouveaux `etats_programme.puml` (diagramme d'états-transitions, gardes et acteur de chaque transition) et `sequence_acceptation_programme.puml` ; `sequence_elaboration_programme.puml` (l'activation est remplacée par la proposition) ; cas d'utilisation patient, nutritionniste et global ; diagramme de classes. Images rendues de nouveau (kroki.io) et relues.
- **Documents** : cahier des charges (§2, §3.4, §3.5, §3.6, nouveau §3.6 bis, §3.7, §3.9 RG09–RG13 modifiées, RG24 et RG25, §6.3, §6.4, §10), `modele_relationnel.md`, README.

**Fichiers principaux :** `database/schema.sql`, `database/seed_programmes_demo.php`, `app/Models/{Programme,RetourProgramme,AvisRepas,RepasProgramme,Patient,TableauDeBord}.php`, `app/Controllers/{PropositionController,ProgrammeController,EspacePatientController,PatientController,RechercheController,TableauDeBordController}.php`, `app/Core/Router.php`, `app/Views/patient/{programme_propose,_bandeau_proposition,aujourdhui,programme,repas,_repas}.php`, `app/Views/programmes/{voir,suivi}.php`, `app/Views/patients/voir.php`, `app/Views/tableau-de-bord/index.php`, `app/Views/recherche/repas.php`, `assets/js/{programme-propose,programme-editeur,recherche-repas}.js`, `assets/css/app.css`, `tests/{test_proposition,test_http_proposition,outils}.php`, `docs/uml/*`.

**Décisions prises / écarts par rapport à la demande :**
1. Colonne ajoutée `retour_programme.patient_id` et `programme_id` en ON DELETE SET NULL (choix validé) : un retour est une information sur le patient, il survit à la suppression d'un programme jamais accepté. `avis_repas.recette_id` en SET NULL : un avis ne bloque jamais RG05.
2. Colonne `precision_motif` (et non `precision`, mot réservé de MySQL).
3. Nouvelle règle **RG25** (une seule proposition à la fois ; réponse au tour lu ; une réponse par tour), en plus de RG24.
4. Le tour est vérifié deux fois : avant la transaction (message clair) et dans l'UPDATE (`WHERE statut = 'propose' AND numero_tour = ?`) : si le nutritionniste retire ou repropose pendant que le patient répond, rien n'est écrit.
5. Une proposition dont la date de fin est dépassée n'est pas terminée par RG10 (elle n'a jamais été active) ; le patient ne peut plus l'accepter, le nutritionniste la retire et change les dates.
6. Un programme sans repas ne peut pas être proposé (« Proposer au patient » désactivé, raison en info-bulle et sous l'en-tête).
7. Tests : les anciens tests qui activaient un programme passent maintenant par l'acceptation du patient, avec l'outil `accepterPourTest()` (étape « proposé » écrite directement, acceptation ramenée au début du programme pour garder les valeurs calculées à la main) ; `test_schema` attend 17 tables, la cascade `fk_avis_repas_retour` et les 3 SET NULL.
8. Contrôle visuel : bouton « Ce plat ne me convient pas » d'abord en jaune Bootstrap, contraste insuffisant → texte brun foncé (#7A4F12) ; dates des résumés en minuscules (« du dimanche 13 décembre 2026 », côté patient et dans « Retours du patient ») ; « 2 000 caractères ».
9. `seed_programmes_demo.php` supprime maintenant **tous** les anciens programmes de démonstration avant d'en recréer : relancé alors que le programme d'intersaison de Rachid était encore « proposé », il échouait sur RG25 en reproposant son programme actif (corrigé, relancé deux fois de suite sans erreur).
10. Le 25/11 à 16 h 23, le programme de Lina a été proposé de nouveau puis accepté depuis l'interface (2 réponses cohérentes en base) — sans doute un essai manuel ; les données de démonstration ont été remises en place par le script.

**Tests effectués :**
- `php -l` sur les 40 fichiers PHP créés ou modifiés : aucune erreur.
- `schema.sql` exécuté deux fois sur une base neuve ; chaîne complète `installer.php --demo --force` → import Ciqual → 34 recettes → programmes de démonstration (7 programmes : 3 actifs, 1 proposé, 1 à revoir, 2 terminés ; adhésions inchangées : 71 %, 59 %, 75 %, 80 %, 84 %) ; script de démonstration relancé : mêmes comptes (6 réponses, 2 avis).
- `tests/lancer_tests.php` : **1 645 OK, 0 ÉCHEC** (26 scripts ; 1 463 avant la phase), dont :
  - `test_proposition.php` (93) : toutes les transitions permises et interdites (brouillon vide, date dépassée, double proposition, RG25, `activer()` absente, CHECK de la base, brouillon / autre patient / proposition retirée / tour périmé / objet périmé refusés, double réponse), lecture seule (ajout, informations, copies, vider, suppression), validation des avis, demande de modifications (commentaire tel quel, 2 avis), recettes refusées, instantané conservé après le retrait du repas, tableaux de bord (Karim, chef, Sarah), RG09 à l'acceptation (ancien terminé, un seul actif, avis « pour information »), **RG24 calculé à la main** (accepté aujourd'hui : 1 prévu ; acceptation ramenée au jour −2 : 3 prévus, 1 réalisé, 1 partiel, 1 sans suivi → 50 % ; semaine 1 ; repas non réalisés ; tableau de bord), RG10 et RG11 (réponse conservée après suppression).
  - `test_http_proposition.php` (85) : scénario complet par HTTP (proposer → signaler → demander des modifications → retours → remplacer le plat → proposer à nouveau → tour périmé refusé → accepter) ; 405 / 403 (sans jeton, faux jeton) sur les nouvelles routes ; `programmes/activer` → 404 ; Sarah, Beta (autre patiente) et Karim sur les routes du patient → 403 ; 401 sans session ; lecture seule (422) ; XSS échappé (précision, commentaire) ; badge dans `recettes-json` et « Rechercher un repas » ; dossier ; tableau de bord ; liste filtrée « À revoir ».
- Navigateur intégré (375 px) : bandeau de Rachid, page « Programme proposé », fenêtre de signalement, plat marqué sans rechargement, section « Ma réponse » avec l'avertissement RG09 ; aucune erreur dans la console, aucun défilement horizontal. Éditeur de Sarah (programme de Lina à revoir) : bandeau « À revoir », bouton « Proposer à nouveau », panneau « Retours du patient », couscous et rechta mis en évidence dans la grille avec leur raison, badge « Déjà refusé par le patient : n'aime pas » dans la fenêtre « Ajouter une recette ».
- Suite complète relancée après les dernières corrections : **1 645 OK, 0 ÉCHEC**.

**À tester manuellement par l'étudiant :** liste de contrôle donnée en fin de phase 8C (scénario complet : proposer → signaler et demander des modifications → remplacer et proposer de nouveau → accepter).

**Reste à faire / problèmes connus :**
- Une base créée avant la phase 8C doit être réinstallée (chaîne complète) : aucun script de migration.
- Les signalements en cours sont gardés en session : ils sont perdus si le patient se déconnecte ou après 60 minutes d'inactivité avant d'avoir répondu (choix validé).

---

## Phase 8D — Allergies et exclusions structurées — 26/11/2026 — v1.2

Évolution n° 3 du cahier §9, étendue à la demande de l'étudiant. Conception (tables, classes, points d'accès, écrans, règles, UML) validée avant le code, avec les choix par défaut : règles numérotées **RG26–RG28** (RG25 existait déjà) ; colonne `precision_exclusion` (« precision » est un mot réservé) ; le patient ne modifie dans « Mon compte » que les exclusions qu'il a déclarées ; démonstration Lina / M. Cherif / Rachid, plus une 35e recette « Collation dattes, lben et amandes » (aucune recette ne contenait de fruits à coque ni d'arachides) ; le filtre « Exclure… » écarte les trois niveaux ; une copie n'est jamais bloquée (le bilan l'annonce) ; avant une proposition avec une allergie, case « J'ai vérifié ces repas » obligatoire.

**Fait :**
- **Base** (20 tables) : `allergene` (nom unique, synonymes, type `majeur` / `courant`), `allergene_aliment` (liaison, CASCADE), `patient_exclusion` (famille OU aliment : CHECK `chk_patient_exclusion_un_element` ; UNIQUE par patient et par élément ; niveau ; précision ; déclarant ; date). Les FK vers `allergene` et `aliment` sont en ON UPDATE RESTRICT pour que MySQL accepte le CHECK. `patient.allergies` reste (« Autres précisions (texte libre) »).
- **Modèles** :
  - `Allergene` : liste, validation (nom unique sans tenir compte de la casse ni des accents), enregistrement, aliments paginés et filtrés, ajout (un ou plusieurs, `INSERT … SELECT` : identifiant inconnu ignoré), retrait, aperçu par mot-clé (rien n'est écrit), suppression refusée si un patient l'a déclarée.
  - `PatientExclusion` : `suggestions()` (familles par nom ou synonyme, puis aliments, 10 au plus, éléments choisis exclus), `depuisSaisie()` (champs cachés vérifiés, noms relus en base), `synchroniser()` (ajout / modification / retrait dans une transaction ; mode « seulement les siennes » pour le patient), **`conflitsPourRecettes(patients, recettes)` en une requête** et la constante `SQL_RECETTES_EXCLUES` (même jointure, pour le filtre), `patientsAvecExclusions()` (liste des patients, une requête).
  - `ConflitExclusion` (non persistante) : textes équipe (« Contient : Amande, émondée, sans sel ajouté (Fruits à coque) — allergie de Lina (réaction sévère) ») et patient (« Ce plat contient « Lait » (…) : parlez-en à votre nutritionniste. »), niveau le plus grave.
  - `Patient::getExclusions()`, `definirExclusions()` (écrites dans la transaction de `creer()` / `modifier()`), `Programme::getRepasEnConflit()` (2 requêtes), `Recette::rechercherParCriteres()` (critère `exclure_patient_id`, posé par le contrôleur après le contrôle d'accès), `Inscription` (exclusions et « Autres précisions » dans la transaction de RG22), `Aliment::supprimer()` (refus si un patient l'exclut).
- **Composant** `assets/js/saisie-etiquettes.js` (combobox / listbox ARIA, `aria-activedescendant`, ↑ ↓ Entrée Échap, Retour arrière, petite fenêtre niveau + précision, ✕ avec « Annuler » 5 s, champs cachés ; textes en `textContent`). Fragments `partials/saisie_etiquettes.php` (champs cachés écrits aussi par le serveur : sans JavaScript, rien n'est supprimé), `partials/exclusions_lecture.php`, `partials/modal_allergie.php`.
- **Routes** : `exclusions/suggestions-json` (connecté, ou visiteur qui a ouvert l'inscription), `compte/exclusions` (patient, POST), `programmes/conflits-json`, `allergenes/*` (11 routes, chef).
- **Écrans** : formulaire et dossier du patient, liste des patients (icône), formulaire et éditeur de programme (encadré), inscription en ligne (section facultative), « Mon compte » du patient (étiquettes du nutritionniste verrouillées), Administration → Allergènes (liste avec recherche, formulaire, fiche avec ajout par auto-complétion, aperçu par mot-clé à cocher, liste paginée). `assets/js/allergene-famille.js`.
- **RG27** : badges dans la grille et la fenêtre d'ajout ; case « Exclure les recettes contenant les exclusions de ce patient » (cochée par défaut) ; **409** de `programmes/ajouter-repas-json` pour une allergie sans `confirmer_allergie=1`, fenêtre rouge (`assets/js/confirmation-allergie.js`) ; « Rechercher un repas » (filtre et badge quand un programme est choisi, avertissement et fenêtre rouge dans « Ajouter au programme… ») ; fiche recette `recettes/voir&id=…&patient=…` (ingrédients en cause) ; bilan des copies ; fenêtre de proposition avec le tableau des repas en conflit (`assets/js/programme-proposition.js`), contrôle serveur de `confirmer_conflits` ; côté patient, avertissement sur les cartes et la fiche d'un repas, et dans un programme proposé.
- `Controller::json()` encode désormais avec `JSON_HEX_TAG | JSON_HEX_AMP` (défense en profondeur).
- **UML** : diagramme de classes (3 classes, associations, note RG26–RG28) ; cas d'utilisation chef, patient, nutritionniste et global ; nouvelle séquence `sequence_ajout_repas_allergie.puml`. Images rendues (kroki.io) et relues.
- **Documents** : cahier des charges v1.2 (§2, §3.5, §3.9 RG26–RG28, nouveau §3.12, §6.3, §6.4, §8.2, §8.3, §9, §10), `modele_relationnel.md`, README.

**Fichiers principaux :** `database/schema.sql`, `database/seed_allergenes.php` (nouveau), `database/seed_recettes_algeriennes.php`, `database/installer.php`, `app/Models/{Allergene,PatientExclusion,ConflitExclusion}.php` (nouveaux), `app/Models/{Patient,Programme,Recette,Aliment,Inscription,Nutritionniste,NutritionnisteChef}.php`, `app/Controllers/{AllergeneController,ExclusionController}.php` (nouveaux), `app/Controllers/{PatientController,CompteController,InscriptionController,ProgrammeController,RechercheController,RecetteController,EspacePatientController,PropositionController}.php`, `app/Core/{Router,Controller}.php`, `app/Views/allergenes/*`, `app/Views/partials/{saisie_etiquettes,exclusions_lecture,modal_allergie}.php`, vues patients, programmes, recherche, recettes, compte, inscription, patient, layouts, `assets/js/{saisie-etiquettes,allergene-famille,confirmation-allergie,programme-proposition}.js` (nouveaux), `assets/js/{programme-editeur,recherche-repas}.js`, `assets/css/app.css` (§18), `tests/{test_exclusion,test_http_exclusions}.php` (nouveaux), `docs/uml/*`.

**Décisions prises / écarts par rapport à la demande :**
1. Règles RG26 (famille → aliments), RG27 (avertir, confirmer une allergie), RG28 (données de santé) au lieu de RG25–RG27 (déjà pris).
2. La confirmation d'allergie est vérifiée par le **serveur** (409), pas seulement par le JavaScript ; idem pour la proposition (`confirmer_conflits`). Une intolérance ou une aversion n'exige pas de confirmation : le message est un avertissement.
3. Le point d'accès des suggestions est « public » pour le routeur (le formulaire d'inscription l'utilise), mais le contrôleur exige une session connectée ou l'ouverture du formulaire d'inscription (heure d'affichage en session, RG23) ; sinon 401. Les données renvoyées (noms d'aliments et de familles) ne sont pas personnelles.
4. Le patient ne peut ni retirer ni modifier une exclusion déclarée par l'équipe (verrouillée dans « Mon compte ») ; l'équipe peut modifier celles du patient (le déclarant d'origine est conservé).
5. Les liens famille → aliments du seed ne sont recalculés qu'avec `--reinitialiser` : relancé sans option, le script garde les corrections du chef.
6. Lina : son texte libre devient « Lire les étiquettes : traces possibles dans les pâtisseries et les biscuits. » (les allergies elles-mêmes sont désormais structurées).
7. Le lien vers une fiche recette depuis la grille porte `&patient=…` : la fiche montre alors les exclusions du patient (403 si le nutritionniste ne le suit pas).
8. Pendant le contrôle du seed, corrigés : la suppression des accents par `iconv` ne fonctionnait pas sous Windows (0 aliment pour le céleri) → table de correspondance explicite ; « maigre » (poisson) attirait l'agneau maigre, « martini » la Martinique, « coque » les « fruits à coque » (mollusques), « sauf tomate » la tomate, « Gressin (sans sésame) » le sésame ; un mot de céréale à gluten explicite (« pané soja et **blé** ») l'emporte sur les exclusions (riz, soja…), sauf « blé noir ».

**Relecture du seed (`seed_allergenes.php`, base complète, 3 492 aliments) — à vérifier par l'étudiant :**

| Famille | Aliments | Exemples | Douteux gardés (à vérifier) | Rejetés par une règle |
|---|---|---|---|---|
| Gluten (majeur) | 589 | Semoule de blé dur ; Graine de couscous ; Frik ; Farine T55 ; Feuille de brick ; Rechta, Tlitli, Berkoukes, Vermicelle, Rougag (personnalisés) ; cordons bleus (chapelure) | 85 : avoine, bières, malt, mueslis, céréales du petit déjeuner | 42 : riz, maïs, pomme de terre, pois chiche, soja, « sans gluten », pâtés, pâtes de fruits |
| Crustacés (majeur) | 48 | crevettes, crabe, homard, langouste | 16 : « fruits de mer », surimi, paella | — |
| Œufs (majeur) | 151 | Oeuf cru, dur, poché ; omelettes ; mayonnaise ; brioches ; cordons bleus | 56 : brioches, madeleines, gaufres, crêpes, financiers | 5 : œufs de poisson (lompe, saumon, cabillaud, truite), tarama — ils sont dans **Poissons** |
| Poissons (majeur) | 281 | anchois, sardine, thon, saumon, cabillaud ; œufs de lompe, de saumon, de cabillaud, de truite ; taramas ; caviar | 6 : surimi, nuoc-mâm | 2 : « Caviar d'aubergine », « Caviar de tomates » (légumes) |
| Arachides (majeur) | 15 | cacahuètes, beurre de cacahuète | 2 : huile d'arachide, sardine à l'huile d'arachide | — |
| Soja (majeur) | 68 | boissons au soja, tofu, desserts au soja | — | 1 : huile de soja (raffinée, exemptée par l'annexe II) |
| Lait (majeur) | 557 | lait, beurre, fromages, yaourts, crèmes, smen, lben ; cordons bleus (fromage) | 61 : glaces, gratins, pizzas, fromages « bleus » | 9 : laitue, lait de coco, beurre de cacao / de cacahuète / de karité, glace à l'eau, sucre glace |
| Fruits à coque (majeur) | 92 | amandes, noisettes, noix, pistaches, cajou, baklava | 7 : nougats, praliné, pâtes à tartiner, financier | 15 : noix de coco, muscade, noix de Saint-Jacques |
| Céleri (majeur) | 11 | céleri branche, céleri-rave, rémoulade | — | — |
| Moutarde (majeur) | 7 | moutarde, sauces à la moutarde | — | — |
| Graines de sésame (majeur) | 10 | sésame, tahin, houmous, gressins au sésame | 1 : halva | 1 : gressin « sans sésame » |
| Sulfites (majeur) | 46 | vins, vinaigre, champagne, câpres au vinaigre, raisin sec | 18 : cidres, cornichons, fruits confits, raisins secs | — |
| Lupin (majeur) | 1 | Lupin, graine, sec | — | — |
| Mollusques (majeur) | 50 | moules, huîtres, calmars, bulots, escargots | 12 : « fruits de mer », paella | 20 : « fruits à coque », œuf à la coque |
| Noix de coco (courante) | 18 | chair, lait, eau, huile de coco | — | 1 : haricot coco |
| Kiwi (courante) | 1 | Kiwi, chair sans peau, cru | — | — |
| Fraise (courante) | 12 | fraise crue, confiture, coulis de fruits rouges | — | — |
| Tomate (courante) | 62 | tomates, concentré, ketchup, sauces tomate | 2 : ratatouilles | 1 : « Légumes farcis (sauf tomate) » |

Les 72 aliments utilisés par les 35 recettes ont été contrôlés un par un : semoule, couscous, frik, farine, brick, pâtes personnalisées → Gluten ; lait, beurre, smen, lben → Lait ; œuf → Œufs ; sardine, thon → Poissons ; amande → Fruits à coque ; céleri → Céleri ; raisin sec, vinaigre → Sulfites ; tomates → Tomate ; aucun lien pour les légumes, viandes, épices, légumineuses et la farine de pois chiche. Les catégories « douteuses » restent dans les familles : c'est la solution prudente pour une allergie. Le chef les retire dans « Allergènes » si besoin.

**Tests effectués :**
- `php -l` sur tous les fichiers PHP créés ou modifiés : aucune erreur ; syntaxe des 15 fichiers JavaScript vérifiée (node).
- `schema.sql` exécuté deux fois sur une base neuve (20 tables) ; **chaîne complète sur une base réinstallée** : `installer.php --demo --force` → import Ciqual (0 avertissement) → 35 recettes → 18 familles et exclusions de démonstration → programmes.
- `tests/lancer_tests.php` : **1 838 OK, 0 ÉCHEC** (28 scripts ; 1 645 avant la phase), dont :
  - `test_exclusion.php` (105) : données de démonstration (faux amis écartés), suggestions (accents, majuscules, synonymes, « oeuf » → « Œufs », familles d'abord, 10 au plus, 1 lettre, éléments choisis, clés invalides, champs renvoyés, « % »), RG26 (Lina × collation : amande par « Fruits à coque » ; Cherif × café au lait et couscous ; Rachid × couscous : navet seul ; textes exacts), **une requête** pour 4 patients × 35 recettes, **filtre SQL = calcul PHP pour chaque patient**, saisie (8 cas refusés, 150 / 151 caractères, 61 éléments), liens enregistrés (retirer l'amande supprime le conflit, ajouter la datte en crée un), familles (validation, aperçu, ajout, pagination, suppression), contraintes (CHECK ×2, UNIQUE, ENUM, RESTRICT), synchronisation et droits du patient, `getRepasEnConflit()` (2 requêtes), dossier créé avec ses exclusions, inscription avec exclusions et **ROLLBACK** (ni compte ni exclusion).
  - `test_http_exclusions.php` (88) : suggestions (401 visiteur, 200 après le formulaire d'inscription, patient, nutritionniste, paramètres piégés, aucune donnée de patient ni nutritionnelle), formulaire du dossier (champs cachés, enregistrement, sans composant → intact, erreur → message, faux jeton → 403), XSS dans la précision et le nom d'une famille (dossier, formulaire, liste, JSON), **RG28** (Karim sur Lina : dossier, POST, fiche recette → 403 ; chef autorisé), « Mon compte » (ajout, exclusions du nutritionniste conservées et non modifiables, 422, CSRF, 405, nutritionniste → 403), éditeur (badge, filtre, **409 sans confirmation**, ajout confirmé, grille, Karim → 403, résumé, proposition refusée sans la case puis acceptée), fiche recette en contexte, recherche (case cochée par défaut, badge, `data-conflits`), côté patient, familles par le chef (rôles, CSRF, 422, aperçu, ajout, retrait, renommage, suppression refusée / acceptée), inscription en ligne avec allergie.
  - Tests existants adaptés : `test_schema` (20 tables, 2 CASCADE de plus), `test_http_patients` (encadré « Allergies et aliments à éviter » + « Autres précisions »).
- **Navigateur intégré** : « Mon compte » de Lina à **375 px** — suggestions « lai » (badges, option active), ↓ + Entrée (étiquette, champs cachés, niveau allergie, focus rendu au champ), clic sur l'étiquette (fenêtre dans l'écran), Intolérance + précision + Échap (champs cachés à jour, focus sur l'étiquette), ✕ puis « Annuler » (rétablie avec son niveau), Retour arrière (retire la dernière étiquette non verrouillée), Échap ferme la liste ; étiquettes de Sarah verrouillées ; aucun défilement horizontal, aucune erreur dans la console ; rien n'a été enregistré. Éditeur de Sarah (programme de Lina) : case décochée → collation aux amandes avec badge rouge et bouton rouge ; « Ajouter » → **fenêtre rouge** (plat, aliment, allergie) ; « Ne pas ajouter » → retour à la fenêtre d'ajout, aucun repas ajouté (vérifié en base).
- Relecture du diff : toutes les valeurs affichées passent par `e()` (les autres `<?=` n'affichent que des textes fixes ou des entiers), JavaScript en `textContent`, tous les nouveaux formulaires POST ont leur jeton et `requirePost()`, SQL uniquement avec des marqueurs, aucun texte anglais.

**À tester manuellement par l'étudiant :** liste de contrôle donnée en fin de phase 8D.

**Reste à faire / problèmes connus :**
- Relire le tableau du seed ci-dessus (surtout les « douteux » du gluten et du lait) et corriger dans Administration → Allergènes si besoin.
- Une base créée avant la phase 8D doit être réinstallée (chaîne complète, avec `seed_allergenes.php`) : aucun script de migration.
- Le composant d'étiquettes a été vérifié dans le navigateur intégré (Chromium) ; les autres navigateurs n'ont pas été testés.
- Phase 8E (design vivant et animations) : restylera aussi les étiquettes.

### Phase 8D (suite) — Corrections après relecture du tableau du seed — 26/11/2026

**Fait :**
1. **Cordon bleu** → Lait, Œufs et Gluten (fromage, œuf, chapelure), pour « Cordon bleu de volaille, préemballé » et « Pané soja, blé et fromage, type cordon bleu, préemballé ». Cause : la règle d'exclusion « cordon bleu » ajoutée à la famille Lait (pour ne pas confondre avec le fromage « bleu ») les écartait, et aucun mot-clé ne les rattachait au gluten ni aux œufs. Règle corrigée dans `seed_allergenes.php` : « cordon bleu » ajouté aux règles d'inclusion de Gluten, Œufs et Lait, retiré des exclusions du Lait, et non signalé comme douteux.
2. **Œufs de poisson et tarama** : déjà liés à Poissons (et pas à Œufs) — vérifié, aucune correction nécessaire.
3. **Trouvé pendant la vérification** : « Caviar d'aubergine, préemballé » et « Caviar de tomates » (tartinades de légumes) étaient liés à Poissons par le mot « caviar ». Règle d'exclusion ajoutée à Poissons (caviars de légumes).
4. **Base actuelle** : `seed_allergenes.php` relancé **sans** `--reinitialiser` (les corrections faites dans l'application sont conservées ; 5 liens ajoutés), puis les 2 liens « caviar de légumes » retirés de Poissons par un petit script ponctuel (`Allergene::retirerAliment()`).

**Tests effectués :** `test_exclusion.php` : + 10 vérifications (2 cordons bleus → Lait, Œufs, Gluten ; 4 œufs de poisson, 2 taramas et le caviar → Poissons seulement ; caviars de légumes hors de Poissons) → 115 OK. **Chaîne complète sur une base réinstallée** (installateur → Ciqual → 35 recettes → 18 familles → programmes) : la correction tient sans intervention manuelle. `tests/lancer_tests.php` : **1 848 OK, 0 ÉCHEC** (28 scripts).


## Phase 8E — Design vivant, animations et mode sombre — 26/11/2026 — v1.3

En deux temps : direction visuelle sur 3 pages (accueil, « Aujourd'hui », tableau de bord) avec captures, validée par l'étudiant, puis déploiement partout. Charte complète : cahier §6.5.

**Fait :**
- **Jetons de design** (`app.css` §1) : palette (vert, safran, couleurs des 4 types de repas, statuts), dégradés, rayons, 4 ombres, durées et courbes du mouvement. Police **Nunito** variable en local (`assets/vendor/fonts/nunito/`, licence `OFL.txt`, 2 sous-ensembles woff2 = 75 Ko, `font-display: swap`, préchargée). Couleurs codées en dur remplacées par des jetons (surfaces, fonds teintés, textes).
- **Mode sombre** (évolution n° 10 du §9) : `assets/js/theme.js` dans `<head>` (pas de flash), suit le système par défaut, bouton lune / soleil dans les 4 gabarits (`partials/bouton_theme.php`), choix mémorisé dans `localStorage` (try/catch), événement `nutrition:theme` → graphiques redessinés (`assets/js/graphiques.js`, commun aux deux fichiers Chart.js). Bloc `:root[data-bs-theme="dark"]` (§1 bis) + ajustements (§19.7). Tous les textes vérifiés AA dans les deux thèmes (calcul des contrastes).
- **Animations globales** (`app.css` §19, `assets/js/animations.js`) : entrée de page en cascade, lignes de tableau, boutons (montée, enfoncement, onde), champs (anneau de focus), étiquettes flottantes (connexion), fenêtres, toasts avec barre de temps restant, messages flash, zones repliables, indicateur d'onglets qui glisse (onglets du programme), pilule du menu actif, fond animé de la connexion, squelettes de chargement (fenêtre « Ajouter une recette »), voile scintillant sur la grille, **20 états vides** avec une illustration SVG originale (`partials/illustration_vide.php` : assiette, tajine, calendrier, enveloppe, loupe, panier, personnes, feuille, verre de thé).
- **Accueil public** : taches qui dérivent, titre ligne par ligne, assiette de couscous en SVG original (`partials/illustrations/assiette_couscous.php`), compteurs animés **réels** (35 recettes, 3 492 aliments, 3 nutritionnistes : `AccueilController`), apparition au défilement, cartes inclinables, barre qui se resserre sans décaler la page, défilement doux.
- **Espace patient** : salutation selon l'heure (`Format::salutation()`), anneau « Ma journée » et message encourageant, cartes colorées par type de repas, coche dessinée + lueur au marquage, **confettis** (`assets/js/celebration.js`, canvas, < 1 s) quand la journée est complète, **série** (`Patient::calculerSerie()` / `compterSerie()`), **« Cette semaine »** (`Programme::getBilanSemaine()`), **petit mot du jour** (`Encouragement`, 20 messages), mises à jour sans recharger (le JSON de `suivi/enregistrer-json` renvoie aussi `nb_faits`, `serie`, `semaine`). « Mon programme » et programme proposé : titres de repas colorés ; badge « Signalé » qui se balance.
- **Équipe** : bandeau illustré, indicateurs animés (2 par ligne sur téléphone), graphiques aux couleurs de la charte (barres en dégradé qui montent l'une après l'autre), grille du programme (repas ajouté / modifié qui « éclate », repas retiré qui s'efface, barres de totaux en `scaleX` qui glissent vers la nouvelle valeur), demandes en attente mises en évidence (point qui respire), badges de statut qui rebondissent après une action réussie.

**Fichiers principaux :** `assets/css/app.css` (§0, §1, §1 bis, §19), `assets/js/{animations,theme,celebration,graphiques}.js` (nouveaux), `assets/js/{suivi-patient,programme-editeur,programme-propose,programme-suivi,tableau-de-bord}.js`, `app/Models/Encouragement.php` (nouveau), `app/Models/{Patient,Programme,SuiviRepas}.php`, `app/Core/Format.php`, `app/Controllers/{Accueil,EspacePatient,Suivi,Programme,TableauDeBord}Controller.php`, `app/Views/partials/{head,bouton_theme,illustration_vide}.php`, `app/Views/partials/illustrations/assiette_couscous.php`, les 4 gabarits, `accueil/index`, `patient/{aujourdhui,programme,programme_propose}`, `tableau-de-bord/index`, `auth/connexion`, `demandes/liste`, `programmes/_onglets`, `recettes/liste` et les 20 vues à état vide, `docs/uml/classes.puml` (+ images), `docs/captures/`.

**Décisions prises / écarts :**
1. **Journée complète** = tous les repas « Réalisé » ou « Partiellement » (confettis). Tous renseignés avec un « Non réalisé » : « Journée renseignée, merci ! », sans confettis.
2. **Série** : programmes acceptés (actifs ou terminés), à partir du début de suivi (RG24) ; continue d'un programme au suivant ; jours sans repas ignorés ; aujourd'hui compte seulement s'il est complet et ne casse jamais la série. Série nulle : « Nouvelle série à partir d'aujourd'hui ! ».
3. **« Cette semaine »** = semaine du programme ; dénominateur = tous les repas à suivre de la semaine (la barre se remplit au fil des jours).
4. Exceptions à « transform et opacity seulement » (sans recalcul de mise en page) : trait des petits SVG (`stroke-dashoffset` : anneau, coche), anneau de focus (`box-shadow`, 150 ms), hauteur des zones repliables (animation de Bootstrap).
5. Les animations d'entrée utilisent `animation-fill-mode: backwards` : aucune transformation ne reste après l'animation (sinon les éléments `position: fixed` des descendants, comme les fenêtres, seraient mal placés).
6. Le menu latéral de l'équipe n'a pas de mode « replié en icônes » sur grand écran (il aurait fallu animer sa largeur, donc la mise en page) : la « fermeture douce » est celle du panneau mobile ; l'élément actif a une pilule animée.
7. Les squelettes remplacent les indicateurs de chargement des listes chargées par `fetch()` (fenêtre « Ajouter une recette ») et la grille ; les petits indicateurs dans les boutons (« Ajout… ») sont gardés : c'est un retour sur le bouton cliqué.
8. Petit téléphone (≤ 420 px) : la barre publique n'affiche que le logo (le nom reste lu par les lecteurs d'écran) pour laisser place au bouton de thème.

**Tests effectués :**
- `php -l` sur tous les fichiers PHP créés ou modifiés, `node --check` sur les 19 fichiers JavaScript : aucune erreur.
- `tests/lancer_tests.php` : **1 895 OK, 0 ÉCHEC** (30 scripts ; 1 848 avant la phase). **Aucun test existant n'a dû être adapté** (le balisage vérifié a été conservé). Ajouts : `test_serie.php` (21 : calcul pur — trous, jours partiels, jours sans repas, aujourd'hui incomplet, jours futurs ; en base — programme terminé puis actif, acceptation tardive RG24, brouillon ignoré, autre patient non touché ; bilan de la semaine), `test_encouragement.php` (13 : 20 messages distincts, aucun mot sur le poids, les calories ou le régime, un par jour, cycle de 20 jours, `estFait()`), `test_format.php` (+7 : salutation aux heures limites), `test_http_suivi.php` (+5 : anneau, message, salutation, petit mot, cartes série et semaine, `nb_faits` / `serie` / `semaine` dans le JSON), `test_http_inscription.php` (+1 : compteurs de l'accueil = nombres en base).
- **Navigateur intégré** (le panneau était signalé « masqué » : les animations y sont gelées ; pour les captures, elles ont été amenées à leur état final par script) :
  - Yasmine, 375 px : 5 repas marqués « Réalisé » → anneau 1/6 → 6/6, messages successifs, coche dessinée, « Journée complète, bravo ! », canvas des confettis créé, série 2 → 3, semaine 28 → 33 ; aucune erreur dans la console ; ses suivis du jour ont ensuite été remis exactement comme avant.
  - Grille : programme brouillon temporaire (supprimé ensuite) → squelettes pendant la recherche, repas ajouté qui « éclate » (seul le nouveau), repas retiré qui s'efface ; sur le vrai programme, barres de totaux qui glissent jusqu'à leur valeur. Indicateur d'onglets qui glisse de « Grille » à « Suivi ».
  - Mode sombre : suit le système (le panneau était en sombre), corrigés en cours de route : bouton « Réalisé » actif, bouton « Déconnexion », texte du bandeau du tableau de bord.
  - **320 px** : aucun défilement horizontal sur l'accueil, l'inscription, la connexion et les pages du patient (la barre publique débordait de 27 px après l'ajout du bouton de thème : corrigé). 375 et 1 280 px vérifiés.
  - Clavier : lien d'évitement en premier, contour safran de 3 px visible (bouton de thème compris), libellés des champs flottants bien reliés.
  - Aucune ressource externe (test existant), poids de l'accueil ≈ 760 Ko non compressés (Bootstrap + icônes ≈ 470 Ko, Nunito 75 Ko, app.css 114 Ko).
- **Non vérifié automatiquement** : `prefers-reduced-motion` (l'outil ne sait pas l'émuler ; règles relues : §19.9 coupe animations et transitions, et le JavaScript ne lance ni compteurs, ni apparitions, ni confettis, ni ondes) → à tester à la main (liste ci-dessous). L'animation du badge « Signalé » n'a pas été déclenchée en vrai (pour ne pas modifier les réponses de Rachid).

**Captures** (`docs/captures/`, pour le mémoire) : accueil (sombre 1 280 / 375, clair 375), connexion (clair, sombre), « Aujourd'hui » (clair et sombre 375, sombre 1 280, journée complète), « Mon programme », programme proposé, tableau de bord du chef (clair 1 280, sombre 1 280 avec le graphique, sombre 375), grille du programme, onglet « Suivi » (sombre), demandes, recettes (sombre), état vide. Captures de l'étape 1 : `docs/captures/8e-etape1/`.

**À tester manuellement par l'étudiant :** liste de contrôle donnée en fin de phase 8E.

**Reste à faire / problèmes connus :**
- Tester le mouvement réduit dans Windows et dans un deuxième navigateur (Firefox, Edge).
- La barre de temps des toasts continue après un survol alors que Bootstrap relance le délai complet : décalage possible de quelques secondes (sans effet sur le message).
- Les illustrations SVG gardent leurs couleurs en mode sombre (légèrement assombries par un filtre).


## Phase 8F — Page d'accueil interactive et effets produit — 27/11/2026 — v1.4

En deux temps : la page d'accueil (montrée avec 22 captures, validée par l'étudiant), puis les effets dans l'application. Charte : cahier §6.5 (tableau « Phase 8F »), page d'accueil : §3.11.

**Fait :**
- **Page d'accueil** (`app/Views/accueil/index.php`, `assets/js/accueil.js`, `app.css` §20) :
  - démonstration « Composez votre assiette » : 5 plats proposés avec illustration + liste des 35 recettes, 0,5 à 3 portions, énergie / protéines / glucides / lipides animés, anneau de la part des kcal ; valeurs de départ écrites par le serveur (sans JavaScript, le couscous à 1 portion reste lisible) ;
  - titre dont la fin change (couscous… chorba… rechta…), décoratif (`aria-hidden`) ; maillage de dégradés ; lumière qui suit la souris ;
  - « Du plat aux chiffres » : la vraie recette du couscous (14 ingrédients, 4 309 kcal ÷ 6 = 718 kcal par portion), 4 étapes sur une scène fixe au défilement (≥ 992 px), liste simple sur téléphone et en mouvement réduit ;
  - « Ce que fait l'application » : 7 miniatures animées en HTML/CSS ; « 35 plats analysés » : 2 bandeaux défilants ; téléphone et ordinateur dessinés en CSS ; « Nos services » (gardé), « Comment ça marche » (ligne qui relie les étapes), équipe (cartes qui se retournent), 8 questions fréquentes, horaires et contact, appel final. Aucun avis, note ni témoignage.
- **Données** : `App\Models\Vitrine` (plats, résumé d'une recette, détail du calcul, répartition des macronutriments, regroupement des ingrédients), `App\Models\IllustrationPlat`, `App\Core\CacheFichier` (cache JSON de 10 minutes dans `cache/`, protégé par `.htaccess`, ignoré par git, clés versionnées). Point d'accès public **`accueil/plats-json`** (GET).
- **11 illustrations SVG originales** (`assets/img/plats/`, moins de 3 Ko chacune) : couscous, chorba, rechta, chakhchoukha, msemen, kesra, tajine, lben et dattes, salade, poisson, fruits.
- **Dans l'application** (`app.css` §21) :
  - fondu entre les pages (**View Transitions**, `@view-transition`), amélioration progressive, coupé en mouvement réduit ; les transitions abandonnées sont ignorées sans erreur (`theme.js`) ;
  - **aperçu d'une recette** (`assets/js/apercu-recette.js`, `recettes/apercu-json`) au survol ou au focus des liens vers une fiche (grille des programmes, recherche, listes), 300 ms, une requête par recette ;
  - **palette de commandes** (`assets/js/palette.js`, `recherche/palette-json`) : Ctrl+K / Cmd+K ou bouton de la barre du haut ; pages du menu (selon le rôle), patients (RG15), recettes, aliments ;
  - **visite guidée du patient** (`assets/js/visite-guidee.js`, `partials/visite_guidee.php`, `compte/tour-vu-json`) : 4 étapes, une seule fois ; colonne **`utilisateur.tour_vu_le`** ;
  - illustrations sur les cartes de recettes et de repas du patient ; lumière qui suit la souris sur les indicateurs et raccourcis des tableaux de bord ; compteur animé du taux d'adhésion (onglet « Suivi »).
- **Corrigé en passant (8E)** : la police Nunito était téléchargée deux fois (préchargement avec `?v=…`, feuille de style sans) ; la ligne `<link rel="preload">` utilise maintenant exactement la même adresse.
- **Documents** : cahier v1.4 (§3.11, §6.3, §6.4, §6.5), `modele_relationnel.md`, diagramme de classes (Vitrine, IllustrationPlat, visite guidée) rendu.

**Fichiers principaux :** `app/Models/{Vitrine,IllustrationPlat}.php`, `app/Core/CacheFichier.php` (nouveaux), `app/Models/Utilisateur.php`, `app/Controllers/{Accueil,Compte,Recette,Recherche,EspacePatient}Controller.php`, `app/Core/Router.php`, `app/Views/accueil/index.php`, `app/Views/layouts/{public,patient,nutritionniste}.php`, `app/Views/partials/{head,visite_guidee}.php`, `app/Views/{recettes/liste,patient/_repas,programmes/suivi}.php`, `assets/js/{accueil,apercu-recette,palette,visite-guidee}.js` (nouveaux), `assets/js/{animations,theme}.js`, `assets/css/app.css` (§20, §21), `assets/img/plats/*.svg`, `database/schema.sql`, `tests/{test_vitrine,test_http_effets}.php` (nouveaux).

**Décisions prises / écarts :**
1. Le point d'accès public expose toute la **bibliothèque partagée** (35 recettes) : nom, catégorie, origine, portions et apports par portion ; jamais l'auteur ni une donnée de patient (vérifié par les tests).
2. Anneau des macronutriments : part des kcal calculée **par le serveur** avec les coefficients d'Atwater (4 / 4 / 9) ; « Estimation incomplète » seulement si l'un des 4 nutriments montrés manque.
3. Question « Combien coûte un suivi ? » : aucun prix inventé ; la réponse renvoie vers la clinique (à compléter par elle si elle le souhaite).
4. La section « Nos services » est gardée (contenu de la clinique, différent des fonctionnalités) : le test existant qui compte ses 4 cartes passe sans modification.
5. Grille « bento » : 7 cartes sur 2 rangées de 4 (une carte large), plutôt qu'une carte haute qui laissait une carte seule.
6. Aperçu des recettes : pas sur les cartes de la liste des recettes (lien étiré sur toute la carte, qui affiche déjà ces valeurs) ; partout ailleurs, tout lien vers une fiche recette.
7. Palette : les pages viennent du menu de l'utilisateur (le chef voit aussi l'administration) ; patients, recettes, aliments : 5 résultats au plus par groupe, 2 lettres au moins.
8. Visite guidée : seulement sur « Aujourd'hui », jamais pendant l'attente d'un nutritionniste ; les étapes dont l'élément est absent sont sautées ; la première date est gardée (`COALESCE`).
9. **Base existante** : la colonne `tour_vu_le` a été ajoutée à la base de démonstration par `ALTER TABLE utilisateur ADD COLUMN tour_vu_le DATETIME NULL AFTER derniere_connexion;` (aucune donnée perdue) ; une installation neuve la crée par `schema.sql`. Les patients de démonstration verront la visite à leur prochaine connexion.

**Tests effectués :**
- `php -l` sur tous les fichiers PHP modifiés, `node --check` sur les 23 fichiers JavaScript : aucune erreur.
- `tests/lancer_tests.php` : **1 979 OK, 0 ÉCHEC** (32 scripts ; 1 895 avant la phase). Aucun test existant n'a été modifié. Nouveaux :
  - `test_vitrine.php` (54) : choix des illustrations (accents, catégorie, chemin jamais construit avec un texte libre, 11 fichiers de moins de 3 Ko), répartition calculée à la main (P 10 g, G 20 g, L 10 g → 19,0 / 38,1 / 42,9 %), valeurs inconnues → pas de part inventée, regroupement, valeurs = `Recette::calculerApportsParPortion()`, somme des contributions = total = 6 × portion, cache (un seul calcul, recalcul, suppression, `.htaccess`), point d'accès (200, mêmes données, aucune donnée personnelle, POST → 405), page d'accueil (5 puces, 35 + 1 options, valeurs de départ, calcul du couscous, bandeau doublé caché aux lecteurs d'écran, 8 questions, aucun témoignage, aucune ressource externe, un seul h1) ;
  - `test_http_effets.php` (30) : aperçu (mêmes valeurs que `Vitrine::resume()`, 404, patient → 403, visiteur sans données), palette (**RG15** : Karim ne trouve pas la patiente de Sarah, le chef si ; recettes ; aliments ; aucune adresse e-mail ; 1 lettre → vide ; patient → 403 ; pages selon le rôle), illustrations, visite guidée (présente puis absente, pas sur « Mon programme », CSRF → 403, GET → 405, nutritionniste → 403, date gardée au 2e envoi ; valeur de Yasmine remise à la fin).
- **Navigateur intégré** (panneau signalé « masqué » : animations figées, états finaux amenés par script pour les captures) : démonstration (changement de plat, 2 portions), 4 étapes du défilement, palette (Ctrl+K, « cous » → recette puis aliments, option active, focus dans le champ), aperçu dans la grille et la recherche (ouverture au focus, Échap), visite guidée à 375 px (étapes 1 et 2, sans la fermer : rien n'a été enregistré, vérifié en base), illustrations des repas. **Aucun défilement horizontal** à 320, 375 et 1 280 px (corrigé : le tableau du calcul élargissait la page à 472 px sur téléphone). **Décalage de mise en page** mesuré sur l'accueil : CLS = 0,001 ; toutes les images ont leurs dimensions. Clair et sombre vérifiés.
- **Poids de la page d'accueil** (non compressé) : ≈ 900 Ko — HTML 101 Ko, Bootstrap + icônes ≈ 470 Ko, app.css 160 Ko, Nunito 39 Ko (une seule fois maintenant), 11 illustrations ≈ 17 Ko, données JSON 10 Ko.
- **Non vérifié** : le mouvement réduit (non simulable par l'outil ; règles relues : §20.9, §21.1, §21.9 et les tests `prefers-reduced-motion` du JavaScript) ; l'animation des miniatures et du mot qui change en temps réel (panneau masqué) ; Lighthouse (pas d'outil en ligne de commande : mesures faites à la main ci-dessus).

**Captures** : `docs/captures/8f-etape1/` (22 : page d'accueil complète, clair et sombre, 1 280 et 375 px) ; dans `docs/captures/`, les anciennes captures de l'accueil sont remplacées (`accueil-clair-1280`, `accueil-sombre-1280`, `accueil-clair-375`, `accueil-sombre-375`, `accueil-calcul-clair-1280`, `accueil-fonctionnalites-clair-1280`) et 3 nouvelles : `palette-commandes-clair-1280`, `patient-visite-guidee-375`, `patient-repas-illustres-375`.

**À tester manuellement par l'étudiant :** liste de contrôle donnée en fin de phase 8F.

**Reste à faire / problèmes connus :**
- Le commit `12f96cc` (fait à la main pendant la phase) s'appelle « Phase 8D » mais contient la phase 8F, étape 1 : nom laissé tel quel (déjà publié sur GitHub).
- Pas de capture de l'aperçu d'une recette (le panneau masqué figeait la transition de page au moment de la capture).
- Les transitions entre pages n'existent que dans les navigateurs qui connaissent l'API (Chrome, Edge récents) ; les autres gardent l'entrée de page de la phase 8E.

---

## Déploiement — Préparation de la mise en ligne sur InfinityFree — 02/12/2026

**Fait :**
- Données de démonstration refaites le 02/12/2026 (installation complète, 5 scripts) : programmes actifs jusqu'aux 19, 21 et 24/12/2026.
- **Compatibilité MariaDB** : deux requêtes propres à MySQL 8 corrigées, sans changer leur résultat :
  1. `SuiviRepas::enregistrer()` : `VALUES (…) AS nouveau ON DUPLICATE KEY UPDATE` (MySQL ≥ 8.0.19) → les valeurs sont données une seconde fois en paramètres ;
  2. `Recette::rechercherParCriteres()` : `ORDER BY energie IS NULL` sur une somme est refusé par MariaDB (erreur 1247) → la requête agrégée devient une table dérivée, puis on trie ses colonnes.
- `deploiement/` : `LISEZMOI.md` (guide pas à pas et comptes à donner), `config.local.exemple.php`, `site/` (copie de `index.php`, `.htaccess`, `app/`, `assets/`, `config/`, `cache/`, `logs/`), `nutrition.sql` (1 261 117 octets, **non versionnée**), `.htaccess` (dossier interdit au web).
- `.gitignore` : `config.local.php` dans tout le dépôt, `deploiement/*.sql`, journaux et cache de la copie.

**Fichiers principaux :** `app/Models/{SuiviRepas,Recette}.php`, `config/config.php` (commentaires), `deploiement/*`, `.gitignore`, `README.md`, `docs/CAHIER_DES_CHARGES.md` (§6.1, §6.2).

**Décisions prises / écarts :**
1. `config/config.php` lisait déjà `config.local.php` (constantes `DB_*`, `ENV`) : seuls ses commentaires ont changé.
2. D'après le forum officiel d'InfinityFree, l'offre gratuite utilise **PHP 8.4** (annonce du 20/11/2026, pas de choix) et **MariaDB 11.4**, et non PHP 8.3 et MariaDB 10.4 : l'application a donc été testée aussi avec PHP 8.4.
3. `deploiement/site/` est une copie : après une modification du code, il faut la refaire.

**Tests effectués :**
- `tests/lancer_tests.php` (PHP 8.3, MySQL 8.4) : 1 979 OK, 0 ÉCHEC après le rafraîchissement, et de nouveau après les corrections.
- Même suite sur une copie du projet branchée sur **MariaDB 11.4.9** : avant la 2e correction, 3 scripts en échec (recherche par critères) ; après, **1 979 OK, 0 ÉCHEC**.
- `nutrition.sql` : aucune construction interdite (`utf8mb4_0900`, `/*!…*/`, `DEFINER`, `CREATE DATABASE`, `USE`…) ; importée deux fois de suite dans MariaDB 11.4.9 : 20 tables, mêmes nombres de lignes que MySQL, 35 clés étrangères, 17 contraintes CHECK.
- Copie `deploiement/site/` installée à part, en mode `prod`, avec un utilisateur MariaDB limité à sa base et la base importée : tests HTTP, vitrine, recherche et suivi, **978 OK, 0 ÉCHEC** avec Apache / PHP 8.3, et de même avec PHP 8.4 (serveur intégré, site à la racine). `.htaccess` : `app/`, `config/`, `cache/`, `logs/` → 403. Mauvais mot de passe de base → page 500 en français, sans détail technique.
- Bases, utilisateur et dossiers d'essai supprimés.
- **Non vérifié** : MariaDB **10.4** elle-même (pas installée ; syntaxe relue seulement) ; les `.htaccess` et l'import phpMyAdmin sur le vrai serveur InfinityFree.

**À tester manuellement par l'étudiant :** étapes 1 à 5 de `deploiement/LISEZMOI.md`.

**Reste à faire / problèmes connus :**
- Les programmes actifs se terminent entre le 19 et le 24/12/2026 : refaire la base en ligne ensuite (LISEZMOI, §7).
- Si la même copie est passée de PHP 8.3 à 8.4, un apport de la page d'accueil peut différer de 0,01 (`round()` a changé en PHP 8.4) : sans effet sur les valeurs affichées à 0 ou 1 décimale, sauf cas limite.
