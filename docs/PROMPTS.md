# PROMPTS.md — Prompts de réalisation du projet « Nutrition »

How to use this file:

1. Create the project folder in WAMP, e.g. `C:\wamp64\www\nutrition`.
2. Put **`CLAUDE.md`** at the root of that folder, and **`CAHIER_DES_CHARGES.md`** + **`PROMPTS.md`** in a `docs/` subfolder.
3. Start WAMP (icon green), open a terminal in the project folder, launch Claude Code.
4. Paste **one prompt at a time**, starting with the kick-off prompt. Wait until the phase is finished, test it yourself in the browser with the checklist Claude gives you, then move on.
5. For a new Claude Code session in the middle of the project, use the **resume prompt** (end of file).

Each prompt is self-contained. Copy everything inside the grey block.

---

## ▶ Kick-off prompt + Phase 0 — Environment check, UML, database schema

```
Read CLAUDE.md, then docs/CAHIER_DES_CHARGES.md entirely and carefully. This is the specification of my end-of-semester project. Everything you build must follow it.

PHASE 0 — no application code yet. Goals: check the environment, produce the UML diagrams and the database schema, so I can validate the design before we code.

1. ENVIRONMENT CHECK
   - Find the PHP CLI and MySQL/MariaDB CLI inside C:\wamp64\bin (they may not be on PATH). Report the exact versions and paths.
   - Check that Apache answers on http://localhost/ (curl).
   - Check which DB server is used (MySQL on 3306 or MariaDB on 3307) and that you can connect as root with an empty password.
   - Check that the PHP extensions pdo_mysql, mbstring, json, zip and fileinfo are enabled for the CLI and for Apache (compare `php -m` and a temporary phpinfo page — delete the temporary page afterwards).
   - Create docs/PROGRESS.md with an "Environnement" section containing all of this.
   If something is missing or broken, stop and tell me exactly what to do in WAMP to fix it.

2. UML DIAGRAMS (PlantUML sources, all labels in French) in docs/uml/:
   - cas_utilisation_global.puml: actors Nutritionniste chef, Nutritionniste, Patient. Show that the chef generalizes Nutritionniste (actor inheritance). Group the use cases in packages by module (Authentification, Aliments, Recettes, Patients, Programmes, Suivi, Administration).
   - cas_utilisation_chef.puml, cas_utilisation_nutritionniste.puml, cas_utilisation_patient.puml: detailed per actor, with <<include>> (e.g. « S'authentifier ») and <<extend>> where meaningful. Don't overuse them.
   - classes.puml: the business classes of spec §6.3 with attributes (types, visibility) and the main methods, inheritance Utilisateur (abstract) → Nutritionniste → NutritionnisteChef and Utilisateur → Patient, associations with multiplicities, the association class Ingredient (Recette–Aliment, with quantite) and the AlimentNutriment association (valeur_pour_100), plus ApportsNutritionnels as a value class. No technical classes (Router, Database…) in this diagram.
   - sequence_authentification.puml
   - sequence_creation_recette.puml (including the calculation of the intakes)
   - sequence_elaboration_programme.puml (create program, add a recipe to a day/meal, check daily totals vs objectives, activate)
   - sequence_suivi_repas.puml (patient marks a meal as done; nutritionist consults the adherence rate)
   - activite_calcul_apports.puml (activity diagram of the calculation in spec §5, including the NULL / incomplete case)
   Use the participants View / Controller / Model / Database in the sequence diagrams (MVC), with real method names you will later implement.
   Render every diagram to PNG and SVG in docs/uml/images/: use a local plantuml.jar if Java is available, otherwise the kroki.io API via curl (POST the source). If neither works, tell me.
   Check each rendered image: no PlantUML syntax error image, readable layout (use `left to right direction` or `skinparam` when a diagram is too wide). Use a sober, consistent style (skinparam), the same on all diagrams.

3. DATABASE SCHEMA
   - Write database/schema.sql following spec §6.4 and the database rules in CLAUDE.md §4 (FKs with explicit ON DELETE, indexes, DECIMAL types, NULL = unknown, utf8mb4, re-runnable).
   - Write docs/modele_relationnel.md: the relational model in textual form (TABLE(#pk, champ, champ*fk…)) with a short explanation of each table, and the list of business rules RG01–RG14 with where each one is enforced (DB constraint and/or PHP class + method).
   - Test: create a database `nutrition_test`, run schema.sql twice in a row (it must be re-runnable), list the tables, then drop nutrition_test.

4. CONSISTENCY CHECK
   Verify that the class diagram, schema.sql and the spec match: same names, same relationships, same multiplicities. List anything you had to decide that the spec didn't say.

When finished: give me a summary, the list of files, the decisions you made, and the questions you have. Do NOT start Phase 1. I will review the diagrams first.
```

---

## ▶ Phase 1 — MVC skeleton, core, authentication, chef manages nutritionists

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. We start PHASE 1. Follow the UML and schema validated in phase 0 (docs/uml/, database/schema.sql).

GOAL: a working, secure application skeleton where users can log in, with the chef able to manage the nutritionist accounts. Everything else comes later, but the base must be solid because every other phase builds on it.

1. SETUP
   - git init, a .gitignore (config/config.local.php if you use one, logs, temporary files). First commit after the skeleton works.
   - Download into assets/vendor/: Bootstrap 5.3 (bootstrap.min.css, bootstrap.bundle.min.js), Bootstrap Icons (css + fonts folder, check that icon fonts load with the relative paths), Chart.js 4 (chart.umd.min.js, for later). No CDN anywhere.
   - Folder structure exactly as in spec §6.2 and CLAUDE.md §2, with the .htaccess files denying access to app/, config/, database/, docs/, tests/.

2. CORE (app/Core/) — every class documented in French:
   - Database (PDO singleton, options of CLAUDE.md §2).
   - Router (explicit routes array with allowed roles, dispatch, 404/403).
   - Controller (abstract: render(view, data, layout), redirect(route, params), requireRole(), requirePost(), json(data, status), getter for the logged user).
   - Model (abstract: shared access to PDO, small helpers like fetch/fetchAll with parameters — keep it simple).
   - Auth (login, logout, current user, role checks, session hardening and 60-min inactivity timeout of CLAUDE.md §5).
   - Csrf (token generation, hidden field helper, verification for forms and for fetch() via an X-CSRF-Token header).
   - Validator (required, email, min/max length, numeric with comma or dot, number range, date, date order, in-list, unique in table). Error messages in French.
   - Flash (success / error / warning / info messages, displayed once).
   - Format (French number formatting, units, dates jj/mm/aaaa, French day and month names, age from birth date, "—" for null).
   - A global helper e() for escaping, and a url(route, params) helper.

3. MODELS: Utilisateur (abstract), Nutritionniste, NutritionnisteChef, Patient — only what this phase needs (finders, login checks, create/update, activate/deactivate, change password). Respect the inheritance of the class diagram. Building the right object subclass from a DB row should happen in one clear factory method (e.g. Utilisateur::depuisLigne()).

4. INSTALLATION
   - database/installer.php: CLI only (refuse to run from the web). It creates the `nutrition` database if needed, runs schema.sql, inserts base data (nutriments of spec §4, recipe categories, the program statuses if they're in a table), and creates the chef account. It asks for the chef's name/email/password interactively, or takes them as options. Add a `--demo` option that also creates the demo accounts below. Make it re-runnable (it warns that it will erase the data and asks for confirmation unless --force).
   - Demo accounts (password for all: Demo@2026), Algerian names:
     chef: Dr Amina Benali — chef@nutrition.dz
     nutritionists: Karim Haddad — k.haddad@nutrition.dz ; Sarah Meziane — s.meziane@nutrition.dz
     (patients come in phase 4)
   - config/config.php with DB params, APP_NAME = 'Nutrition', ENV.

5. FEATURES
   - Connexion page (centered card, app name, tagline « Votre suivi nutritionnel, plat par plat »), generic error message, deactivated account refused. After login: redirect per role (chef & nutritionist → tableau de bord, patient → Aujourd'hui).
   - Déconnexion (POST + CSRF).
   - Mon compte: see my info, change my password (current password required, new password min 8 chars with at least one letter and one digit, confirmation).
   - Chef only — Nutritionnistes: list (search by name/email, status filter, pagination), add, edit, activate/deactivate (cannot deactivate himself), view. Validation: unique email, required fields.
   - Layouts of CLAUDE.md §6: nutritionist/chef layout with sidebar (menu items for future modules may be shown but must be hidden until the module exists — no dead links), patient mobile layout, login layout. Visual identity of CLAUDE.md §6 (custom CSS variables over Bootstrap, not default Bootstrap look).
   - Tableau de bord (chef & nutritionist): a welcome block and only real figures available now (e.g. number of active nutritionists for the chef). No fake numbers.
   - Patient "Aujourd'hui" page: for now a proper empty state ("Votre nutritionniste ne vous a pas encore attribué de programme.") — it becomes real in phase 6.
   - 403 and 404 pages in French, in the right layout.

6. TESTS (tests/, plain PHP CLI scripts printing OK/ÉCHEC and a final summary)
   - tests/test_format.php, tests/test_validator.php (comma decimals, ranges, dates, emails…).
   - tests/test_auth.php: password hashing/verification, deactivated user refused, factory returns the right subclass.
   - A tests/lancer_tests.php that runs all test files and prints a global summary.
   - curl checks: login page 200; a protected page without session → redirect to login; nutritionist trying a chef page → 403; POST without CSRF token → refused; correct login → dashboard 200 with no PHP warning in the HTML.

Then follow CLAUDE.md §8 (verification), update docs/PROGRESS.md, commit, and give me the manual test checklist in French. Stop after phase 1.
```

---

## ▶ Phase 2 — Foods, nutrients, Ciqual import

**Before this phase (you, the student):** download the **Ciqual 2025** table from https://ciqual.anses.fr (download/"téléchargement" section, French Excel version). Open it in Excel or LibreOffice and **save it as CSV UTF-8** (`Fichier → Enregistrer sous → CSV UTF-8 (délimité par des virgules)`). Put it in `database/data/ciqual.csv` (Claude will add this folder to .gitignore).

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. We start PHASE 2: foods, nutrients and the Ciqual import (spec §3.2, §4, RG01, RG04).

1. MODELS: Nutriment, CategorieAliment, Aliment (with its nutrient values loaded as code => float|null). Aliment methods: finders with search/filter/pagination, enregistrer() (food + all its values in one transaction), supprimer() (enforces RG04 with a clear French message listing the recipes that use it, as soon as recipes exist — the check must already be written against the `ingredient` table), estUtilise(), getValeur(code), peutEtreModifiePar(Utilisateur).

2. CIQUAL IMPORT — database/import_ciqual.php (CLI only):
   - Usage: php database/import_ciqual.php database/data/ciqual.csv [--simulation]
   - Auto-detect the delimiter (; or , or tab) and the encoding (UTF-8 with/without BOM, or Windows-1252 → convert to UTF-8).
   - Map the CSV columns by matching header keywords, case- and accent-insensitive, and PRINT the mapping found before importing:
     code ← "alim_code" ; nom ← "alim_nom_fr" ; catégorie ← "alim_grp_nom_fr" (food group) ;
     energie ← the column containing "Energie" + "1169/2011" + "kcal" (Règlement UE N° 1169/2011 kcal/100 g) ;
     proteines ← "Protéines, N x facteur de Jones" ; glucides ← "Glucides" (g/100 g, not the sugars) ; sucres ← "Sucres" (total sugars, not individual sugars) ; lipides ← "Lipides" ; ags ← "AG saturés" ; fibres ← "Fibres alimentaires" ; sel ← "Sel chlorure de sodium" ; calcium, fer, magnesium, potassium, vit_c ("Vitamine C"), vit_d ("Vitamine D").
     If a nutrient column is not found or matches several columns, stop and print the candidate headers so I can decide. Never guess silently.
   - Value parsing: "-" or empty → NULL (unknown); "traces" → 0; "< x" (e.g. "< 0,5") → 0 ; decimal comma → dot. Anything else unparseable → NULL + counted in a warnings report.
   - --simulation: print the mapping, 5 sample foods with their parsed values, and the counts. Write nothing.
   - Real import: in a transaction, upsert by code_ciqual (re-running the import updates instead of duplicating), source = 'ciqual', unite = 'g', categories created from the food groups. Print progress and a final report (foods inserted/updated, categories, warnings). Expect about 3 484 foods.
   - Run it with --simulation first and show me the output before the real import.

3. FEATURES (nutritionist & chef)
   - Aliments list: search by name (accent-insensitive thanks to utf8mb4_unicode_ci), filter by category and source, pagination, main nutrients columns (énergie, protéines, glucides, lipides) per 100 g/ml with units, "—" for unknown.
   - Fiche aliment: all nutrients grouped (principaux / secondaires), source, Ciqual code, remarque, created by, recipes using it (later).
   - Add / edit food: name, category, unit (g or ml), remarque (explains where the values come from for a custom food), one input per nutrient (empty = unknown, accepts comma). Ciqual foods can only be edited by the chef. A nutritionist edits/deletes only the custom foods he created.
   - Delete with confirmation modal + RG04.
   - JSON endpoint aliments/recherche-json?q=… (min 2 chars, max 15 results, id, nom, unite, catégorie, energie) for the recipe autocomplete of phase 3. Same auth rules.
   - Chef only — Nutriments: list, edit name / unit / display order / principal-secondaire, add a new nutrient (existing foods get NULL for it). Code is immutable once created. Catégories d'aliments: list, add, rename, delete only if empty.
   - Add the Aliments menu entry (and the chef's Paramètres entries) to the sidebar.

4. TESTS
   - tests/test_ciqual_parsing.php: "-", "traces", "< 0,5", "12,5", "0", "", " 3,10 " and a Windows-1252 string.
   - tests/test_aliment.php: create a custom food with some NULL values, reload it, check NULL stays NULL and 0 stays 0; RG04 once a recipe row references it (insert directly in DB in the test, then clean up).
   - curl: list, search "semoule", fiche, a nutritionist editing a Ciqual food → 403.
   - Check performance: the list and the JSON search must answer quickly with ~3 500 foods (indexes).

Then CLAUDE.md §8, update PROGRESS.md, commit, manual test checklist in French. Stop after phase 2.
```

---

## ▶ Phase 3 — Recipes, nutritional calculation, Algerian dishes library

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. We start PHASE 3: recipes and the calculation of nutritional intakes (spec §3.3, §5, RG01–RG03, RG05). This is the heart of the project — the calculation must be exact and clearly coded.

1. VALUE OBJECT ApportsNutritionnels (app/Models/ApportsNutritionnels.php)
   - Holds code_nutriment => float|null and the list of incomplete ingredients (names).
   - ajouter(ApportsNutritionnels): self, multiplier(float): self, diviser(float): self (refuse division by ≤ 0), get(code): ?float, estComplet(): bool, getIngredientsIncomplets(): array. Immutable style (methods return a new object) — explain why in the docblock.
   - Static factory depuisAliment(Aliment, float quantite) applying valeur × quantite / 100 with the NULL rule of spec §5.

2. MODELS: CategorieRecette, Recette, Ingredient.
   - Recette: properties of spec §6.4, getIngredients(), calculerApports(): ApportsNutritionnels (sum of ingredients), calculerApportsParPortion(), calculerContributions() (per ingredient, for the detail table), enregistrer() saving recipe + ingredients in one transaction (replace the ingredient list on update), dupliquer(Utilisateur $auteur): Recette (name suffixed « (copie) »), supprimer() with RG05, peutEtreModifieePar().
   - Validation: RG02, RG03 (same food twice → error message naming the food), quantity > 0 with comma accepted, nb_portions integer 1–50, temps_preparation optional integer.
   - Performance: loading a recipe's intakes must not do one query per ingredient per nutrient. Load all needed aliment_nutriment rows in one query (IN list or JOIN).

3. FEATURES
   - Recettes list: search, filters (category, origin, author « mes recettes / toutes »), cards or table showing per-portion énergie, protéines, glucides, lipides, the number of portions, the author.
   - Recipe form: general info + dynamic ingredient rows (assets/js/recette-form.js): autocomplete on foods using aliments/recherche-json, the unit (g/ml) shown next to the quantity from the chosen food, add/remove rows, keyboard-friendly. Live totals: debounce 400 ms, POST the current rows to recettes/calcul-json (CSRF header) which uses the SAME PHP classes (no nutrient math in JavaScript) and returns total + per portion + incomplete list; show them in a side panel. A reminder near the quantities: « Quantités en poids cru (partie comestible) ».
   - Fiche recette: header (name, category, origin, portions, time, author), ingredient table with quantity and contribution of each ingredient (énergie, protéines, glucides, lipides), nutrient table with « Recette entière » and « Par portion » columns (principal nutrients first, secondary below in a collapsible section), « Estimation incomplète » warning listing the ingredients concerned, preparation steps (numbered, one per line in the textarea), buttons Modifier / Dupliquer / Supprimer according to rights.
   - Delete with confirmation + RG05 message (the check runs against repas_programme even though programs come in phase 5).
   - Add the Recettes menu entry.

4. AUTOMATED TESTS — tests/test_calcul.php (critical)
   - Pure unit tests of ApportsNutritionnels with hand-made values: addition, multiplication, division, NULL propagation (incomplete flag + names), division by 0 refused.
   - The spec's couscous example: create in the test 5 custom foods with fixed, simple values you choose (e.g. semoule énergie 360 kcal/100 g, etc.), the recipe (200/100/100/50/150 g, 2 portions), and assert total and per-portion values against numbers computed BY HAND and written as literals in the test (with a comment showing the manual computation). Tolerance 0.001. Clean up afterwards.
   - RG02, RG03, RG05 tests.

5. ALGERIAN DISHES LIBRARY — database/seed_recettes_algeriennes.php (CLI, re-runnable: updates recipes with the same name instead of duplicating; author = the chef account)
   - About 30 recipes from spec §8.2, each with: realistic ingredient quantities for a home recipe, the number of portions, category, origin = traditionnelle (moderne for the last three), short description, preparation steps in French (5–10 steps), preparation time.
   - Ingredients must reference real foods: QUERY the aliment table to choose the best Ciqual match for each ingredient (prefer raw / « cru(e) » entries for meat, vegetables, legumes, grains; dry legumes as dry weight; oil as oil; spices in small realistic quantities). Reference them by exact Ciqual name or code in the script, and fail loudly if a name isn't found.
   - For typical ingredients missing from Ciqual (e.g. frik, feuilles de dioul/brick if absent, rechta noodles, rougag/galette for chakhchoukha, smen, ras el hanout if absent…): create a custom food (source = personnalise) whose values are copied from the closest Ciqual food, with a remarque like « Valeurs reprises de : Blé dur précuit, cru (Ciqual 2025) — approximation ». List every one of them in PROGRESS.md.
   - NEVER type nutrient values from memory.
   - After seeding, print a sanity report: per recipe, per-portion énergie / protéines / glucides / lipides. Flag anything outside these ranges for me to review: soups 100–450 kcal, main dishes 350–950 kcal, salads/starters 40–350 kcal, breads/galettes 100–450 kcal per portion, breakfasts/snacks 100–500 kcal. Show me the report.

Then CLAUDE.md §8, update PROGRESS.md (including the list of custom foods and the sanity report), commit, manual test checklist in French. Stop after phase 3.
```

---

## ▶ Phase 4 — Patient files

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. We start PHASE 4: patient files (spec §3.5, RG06, RG07, access rules of §2).

1. MODEL Patient (complete it): all fields of spec §6.4, getAge(), getNutritionniste(), finders scoped by nutritionist (a nutritionist only ever gets his own patients — put this scoping in the model, not only in the controller), creer() inserting utilisateur + patient in one transaction, modifier(), desactiver()/reactiver(), reinitialiserMotDePasse(), reaffecter(Nutritionniste) (chef only). Constants for sexe, niveau_activite (sédentaire, légèrement actif, modérément actif, très actif, extrêmement actif) and objectif (spec §3.5) with French labels.

2. VALIDATION: unique email, names required, birth date in the past and age between 1 and 120, height 50–250 cm, weight 2–400 kg (comma accepted), phone optional in an Algerian-friendly format (digits, spaces, +213 accepted), temporary password rules as in Mon compte.

3. FEATURES
   - Nutritionist: « Mes patients » list (search, active/inactive filter, pagination, columns: nom, âge, objectif, programme actif (later), dernier suivi (later) — show « — » for now, no fake data).
   - Create patient: personal info, health/nutrition info (taille, poids, activité, objectif, allergies / aliments à éviter, notes), login (email + temporary password, with a « Générer » button creating a readable random password shown once). After creation, a confirmation page showing the credentials to give to the patient (with a « Copier » button) — this is the only time the password is shown.
   - Dossier patient page: identity card (with computed age and IMC = poids / taille², shown with 1 decimal and the WHO category label — this is simple display, not a feature from §9), nutrition info, allergies highlighted in a warning box if not empty, notes, sections « Programme actif » and « Historique des programmes » showing proper empty states for now.
   - Edit, deactivate/reactivate (confirmation), reset password (generates a new temporary one, shown once).
   - Chef: « Tous les patients » list with a nutritionist filter, and « Réaffecter » on the patient file (choose another active nutritionist, confirmation).
   - Access: a nutritionist opening another nutritionist's patient (URL tampering) → 403. Test it.
   - Add the Patients menu entry.

4. DEMO DATA: extend installer.php --demo with 5 patients spread between the two nutritionists and the chef, Algerian names, varied profiles (ages, objectives, one with allergies), same password Demo@2026. List them in PROGRESS.md.

5. TESTS: tests/test_patient.php (creation transaction rollback on duplicate email, scoping by nutritionist, reaffecter, age and IMC), curl access tests (own patient 200, other's patient 403, patient account on nutritionist pages 403).

Then CLAUDE.md §8, update PROGRESS.md, commit, manual test checklist in French. Stop after phase 4.
```

---

## ▶ Phase 5 — Meal programs (the program builder)

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. We start PHASE 5: meal programs (spec §3.6, RG08–RG11, RG14). The program builder is the screen the jury will remember — it must be clear, fast and pleasant.

1. MODELS
   - Programme: properties of spec §6.4, constants for statuses with French labels, creer(), modifier() (changing dates is refused if planned meals would fall outside the new range — say how many), getSemaines() (7-day blocks starting from date_debut: « Semaine 1 — du 07/12 au 13/12 »), getRepasDuJour(date), getRepasSemaine(n) (one query), calculerApportsJour(date): ApportsNutritionnels, comparerAuxObjectifs(date) (per objective: value, target, ratio, level vert/orange/rouge — vert if within ±10 %, orange within ±20 %, rouge beyond; no target → neutral), copierJour(source, cibles[], mode remplacer|ajouter), copierSemaine(n, semaineCible, mode), viderJour(date), activer() (RG09 — returns the program that will be terminated so the controller can ask for confirmation), terminer(), supprimer() (RG11), and a static mettreAJourStatuts() applying RG10, called on login and on dashboard load.
   - RepasProgramme: date, type (constants petit_dejeuner, dejeuner, collation, diner with French labels, in this order), recette, nb_portions (RG14), remarque; calculerApports() = recipe per portion × nb_portions.
   - All copy/clear/activate operations in transactions. Copies never create meals outside the program dates (skip and report them).

2. FEATURES
   - From the patient file: « Nouveau programme » (titre, dates, objectifs journaliers énergie/protéines/glucides/lipides — all optional numbers, remarques). Also a global « Programmes » page listing the nutritionist's programs (filters: statut, patient), the chef sees all.
   - PROGRAM EDITOR (assets/js/programme-editeur.js + JSON endpoints, CSRF header, ownership checks on every endpoint):
     · Header: patient name, program title, dates, status badge, buttons Activer / Terminer / Modifier les infos / Supprimer (according to status).
     · Week navigation (Semaine précédente / suivante, select of weeks).
     · Grid: columns = the 7 days of the week (French day name + jj/mm), rows = the 4 meal types. Days outside the program are greyed out. On mobile/narrow screens, switch to one day per card, stacked.
     · Each cell lists its recipes (name, portions, kcal) with a small menu: modifier les portions, ajouter une remarque, retirer. A « + » button opens a modal to add a recipe: search by name, filter by category, quick filters (énergie max par portion, protéines min), result list with per-portion kcal/macros, portions selector (0.5 to 5, step 0.5, default 1), « Ajouter ».
     · Under each day column: day totals (énergie, protéines, glucides, lipides) with progress bars coloured with the vert/orange/rouge levels against the objectives, and a tooltip with exact values.
     · Day menu: Copier ce jour vers… (choose one or more target dates within the program, mode remplacer/ajouter), Vider ce jour (confirmation).
     · Week menu: Copier cette semaine vers la semaine… (mode remplacer/ajouter).
     · Every change updates the affected cells and totals without reloading the page; errors are shown as Bootstrap toasts in French.
   - Activation (RG09): if the patient already has an active program, a confirmation modal says which one will be terminated.
   - Patient file: the « Programme actif » and « Historique » sections now show real data (title, dates, status, link to the editor / read-only view).
   - Add the Programmes menu entry.

3. TESTS — tests/test_programme.php: RG08 (creation and date modification), RG09, RG10, RG11, RG14, calculerApportsJour against a hand-computed value (reuse the test foods approach of phase 3), comparerAuxObjectifs thresholds (exactly 10 %, 15 %, 25 %), copierJour remplacer vs ajouter, copierSemaine at the end of the program (meals outside dates skipped), all in transactions with cleanup. curl: another nutritionist calling the JSON endpoints of my program → 403; missing CSRF header → refused.

4. DEMO DATA: installer.php --demo creates for 3 patients a realistic active program of 2–4 weeks starting a few days before today (varied Algerian meals, breakfasts and snacks included, sensible objectives), and for 2 patients one terminated program in the past.

Then CLAUDE.md §8, update PROGRESS.md, commit, manual test checklist in French. Stop after phase 5.
```

---

## ▶ Phase 6 — Patient space, meal follow-up, history

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. We start PHASE 6: the patient space and the follow-up (spec §3.7, §3.8 first part, RG12, RG13). The patient uses a phone: design mobile-first and test at 375 px width.

1. MODELS
   - SuiviRepas: statut constants (realise, partiel, non_realise) with French labels and colours, enregistrer() (insert or update — one row per planned meal), enforces RG12.
   - Programme: calculerTauxAdhesion() and calculerTauxAdhesionSemaine(n) per RG13; getRepasNonRealises(); getCommentaires() (latest first).
   - RepasProgramme: getIngredientsAjustes() — each ingredient quantity × (nb_portions / recette.nb_portions), rounded for display only, so the patient sees what HE has to eat.

2. PATIENT SPACE (patient layout)
   - « Aujourd'hui »: date in French (« Lundi 7 décembre »), progress of the day vs objectives (simple bars, patient-friendly labels), one card per meal type in order with the recipe(s), portions, kcal and the 3 macros, and three big buttons Réalisé / Partiellement / Non réalisé + « Ajouter un commentaire » (modal). The chosen status is visible immediately (fetch, no reload). If no active program: the empty state from phase 1.
   - « Mon programme »: week navigation, list of days (accordion or cards) with meals and statuses; future meals can be viewed but not marked (RG12).
   - Meal detail page: dish name, category, portions recommended, adjusted ingredient list (quantities for his portion), intakes for his portion (principal nutrients, secondary collapsible), preparation steps, his status + comment form.
   - « Historique »: terminated programs (title, dates, adherence rate), read-only view by week.
   - « Mon compte »: his info (read-only, except password change), his nutritionist's name and contact email.
   - A patient can never see another patient's data or a draft program (test with URL tampering).

3. NUTRITIONIST SIDE
   - « Suivi » tab in the program editor / patient file: global adherence rate (big number + Chart.js doughnut), adherence per week (Chart.js bar chart), calendar-like table day × meal with status colours, list of the patient's comments, list of non-completed meals.
   - Patients list: fill the columns « Programme actif » and « Dernier suivi » with real data.

4. TESTS — tests/test_suivi.php: RG12 (future meal refused, terminated program refused), RG13 with a hand-computed case (e.g. 10 planned up to today: 6 réalisé, 2 partiel, 1 non réalisé, 1 sans suivi → 70 %), zero planned meals → 0 %, getIngredientsAjustes (recipe 4 portions, patient 1.5 portions). curl: patient A on patient B's meal → 403, patient on a future meal POST → refused.

5. DEMO DATA: installer.php --demo fills realistic follow-up for past days of the demo programs (mostly réalisé, some partiel/non réalisé, a few comments in French like « Portion un peu trop copieuse », « Remplacé par une salade »).

Then CLAUDE.md §8, update PROGRESS.md, commit, manual test checklist in French (including a phone-size test with the browser dev tools). Stop after phase 6.
```

---

## ▶ Phase 7 — Search by criteria, dashboards, final polish of the base version

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. We start PHASE 7: search by nutritional criteria, dashboards and polishing (spec §3.4, §3.8). After this phase the base version must be complete and presentable.

1. SEARCH BY CRITERIA (spec §3.4)
   - Recette::rechercherParCriteres(array $criteres, string $tri, int $page): one SQL query computing per-portion values per recipe (SUM of valeur × quantite / 100 grouped by recipe and nutrient, divided by nb_portions, pivoted with conditional aggregation), with HAVING clauses only for the filters provided, sort whitelist, pagination. Comment the query step by step in French — the student will have to explain it.
   - Page « Rechercher un repas »: filter panel (énergie min/max, protéines min, lipides max, glucides max, sucres max, sel max, fibres min, + name, category, origin), results with per-portion values and a highlight of the criteria values, sort by énergie/protéines/nom, actions « Voir » and « Ajouter au programme… » (choose one of my patients' draft/active programs, a date and a meal type).
   - The program editor's add-recipe modal reuses the same search method.
   - Test: tests/test_recherche.php comparing the SQL results with Recette::calculerApportsParPortion() on all seeded recipes (they must match to 0.01).

2. DASHBOARDS
   - Nutritionist: KPI cards (patients actifs, programmes actifs, adhérence moyenne des programmes actifs, commentaires des 7 derniers jours), « Programmes se terminant dans les 7 jours », « Derniers commentaires des patients », « Patients sans programme actif », quick actions (Nouveau patient, Nouvelle recette, Rechercher un repas).
   - Chef: the same figures for the whole clinic, plus a table per nutritionist (patients, programmes actifs, adhérence moyenne) and a Chart.js bar chart of adherence per nutritionist.
   - Queries efficient (no N+1). No fake data: everything comes from the DB.

3. POLISH (go through every page)
   - Consistent page titles (<title>Page — Nutrition</title>), breadcrumbs, active menu item, empty states, pagination, flash messages, confirmation modals, form error display, French texts and accents (search the whole codebase for English words left in the UI).
   - Responsive check at 375 px, 768 px and 1280 px for all main pages. Fix overflows (tables → .table-responsive or cards on mobile).
   - A simple original logo (SVG: leaf + plate or similar, in the app colours) and a favicon. No copyrighted images.
   - Loading states on fetch actions (disable the button, spinner), and graceful error messages if a request fails.
   - Print stylesheet for the recipe sheet (clean printable version, no sidebar).

4. README.md (French): presentation, features, technologies, installation step by step on a fresh WAMP (create folder, config, `php database/installer.php --demo`, Ciqual import, recipes seed), demo accounts, project structure, how to run the tests.

5. FULL REGRESSION: run all tests in tests/, all curl checks of previous phases, fresh install from zero following the README in a new database name to prove it works. Report results.

Then CLAUDE.md §8, update PROGRESS.md (mark the BASE VERSION as complete), commit with tag v1.0, manual test checklist in French covering a full scenario: chef creates a nutritionist → nutritionist creates a patient → creates the couscous recipe → builds a 1-week program → activates it → patient logs in, marks meals → nutritionist sees the adherence. Stop after phase 7.
```

---

## ▶ Phase 8 — Extensions (one at a time)

Use this template, replacing `<N>` and `<NOM>` with an item from §9 of the cahier des charges. Do them **one by one**, in the order you choose. The notes under the template give specific instructions for each extension.

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. The base version (v1.0) is complete. We now add extension n°<N> of spec §9: <NOM>.

Before coding: describe in a few lines how you will implement it (tables/columns added, classes and methods, screens, impact on existing code) and wait for my OK. Then implement it following all rules of CLAUDE.md, without breaking anything that exists: run the full test suite before and after. Update the spec (§9 → move the item into the functional scope with its rules), the UML diagrams concerned (re-render the images), PROGRESS.md, commit. Give me the manual test checklist in French.

Specific notes: <paste the notes for this extension from the list below>
```

**Notes per extension:**
1. **Besoins automatiques** — Mifflin-St Jeor: homme `10×poids + 6,25×taille − 5×âge + 5`, femme `… − 161`, × activity factor (1,2 / 1,375 / 1,55 / 1,725 / 1,9), adjusted by objective (e.g. −15 % perte de poids, +10 % prise de masse — make these percentages editable). Macros proposal (e.g. protéines 1,2 g/kg, lipides 30 % de l'énergie, glucides = reste). Shown as a « Proposer des objectifs » button in the program form. The nutritionist can always override. Unit tests with hand-computed values.
2. **Suivi du poids** — table `mesure_patient` (date, poids, remarque, saisi_par), entered by the nutritionist (and optionally the patient), Chart.js line chart in the patient file and patient space, IMC updated with the latest weight.
3. **Allergies structurées** — table `patient_aliment_exclu` (patient, aliment, raison). Editor warning (badge + confirmation) when adding a recipe containing an excluded food; search option « exclure les recettes contenant des aliments exclus pour ce patient ».
4. **Graphiques** — macro-nutrient distribution doughnut on the recipe sheet and per day in the editor, weekly energy line vs objective.
5. **Export PDF / impression** — printable weekly program (A4 landscape, clean table, patient name, dates, recipes, portions, day totals) via a print stylesheet + « Imprimer / Enregistrer en PDF » button. Only if asked, FPDF (single file in app/Lib, no Composer).
6. **Liste de courses** — for a chosen week of a program: aggregate all adjusted ingredient quantities by food, grouped by food category, printable, checkboxes in the patient space.
7. **Modèles de programmes** — save a program week(s) as a template (relative day numbers instead of dates), apply a template to another patient's program starting at a date.
8. **Mesures ménagères** — table `mesure_menagere` (aliment, libellé « 1 œuf », poids en g). Display « 2 œufs (≈ 100 g) » to patients. Calculations stay in grams.
9. **Photos des plats** — upload on recipes: JPEG/PNG/WebP only, check the real MIME type with fileinfo, max 2 MB, renamed with a random name, stored in assets/uploads/recettes/ with a .htaccess forbidding script execution, resized/thumbnailed with GD if available.
10. **Mode sombre** — Bootstrap 5.3 `data-bs-theme`, a toggle in the top bar, choice stored in localStorage, check contrast on every page and chart.

---

## ▶ Phase 9 — Final tests and defense preparation

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. We start PHASE 9: final verification and preparation of the defense.

1. Full test suite + all curl checks + a fresh installation from zero following the README. Report.
2. SECURITY REVIEW of the whole codebase against CLAUDE.md §5: list every form (CSRF?), every POST/JSON endpoint (role + ownership?), every SQL query (prepared?), every echo in views (e()?), session settings, file uploads if any. Fix what's missing and give me the review as docs/revue_securite.md.
3. CODE CLEANUP: no debug code, no unused files/functions, no TODO, consistent French comments, docblocks complete, PSR-12 formatting.
4. UML SYNC: update every diagram so it matches the final code exactly (class names, attributes, methods, sequences), re-render the images. List the differences you fixed.
5. DEMO PREPARATION:
   - database/nutrition_demo.sql: a full dump (structure + demo data) to restore quickly with phpMyAdmin the day of the defense, with instructions in the README.
   - docs/scenario_demo.md (French): a 10-minute demonstration scenario, step by step, with the accounts to use and what to say at each step (the couscous example from the spec as the central thread), plus a « plan B » if something goes wrong.
   - docs/questions_jury.md (French): 25 likely jury questions with short answers based on the actual code (architecture MVC, POO and inheritance, the calculation and NULL handling, the search SQL query, security, transactions, why no framework, limits and improvements).
6. Check the app works with Internet disconnected (no external resource loaded): search the codebase for http:// and https:// references.

Update PROGRESS.md, commit, tag v-soutenance. Summarize what is ready and any remaining risk.
```

---

## ▶ Resume prompt (new Claude Code session)

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. Summarize in a few lines where the project stands (last phase completed, known problems, what remains), run the test suite to check everything still works, and wait for my instructions.
```

## ▶ Bug report prompt

```
Read CLAUDE.md. I found a bug.
Page / URL: …
Account used (role): …
What I did: …
What I expected: …
What happened (error message, screenshot description): …
Find the root cause (don't just patch the symptom), fix it, add a test that would have caught it, run the whole test suite, and explain the cause and the fix in a few lines. Add it to PROGRESS.md under "Problèmes connus / corrigés" and commit.
```

## ▶ Change request prompt

```
Read CLAUDE.md and docs/CAHIER_DES_CHARGES.md. I want to change something: …
Before coding, tell me the impact (spec sections, tables, classes, screens, UML diagrams, tests concerned) and wait for my OK. Then implement it, update the spec and the UML, run all tests, update PROGRESS.md and commit.
```
