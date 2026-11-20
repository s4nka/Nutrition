# CLAUDE.md — Projet « Nutrition »

You are building **Nutrition**, a web application for nutritionists and their patients. It is a university end-of-semester project (S5) that will be presented and defended in **Algeria** around **February 2027**. The student must be able to explain every line during the defense, so **clarity beats cleverness**.

## 0. Source of truth

- **`docs/CAHIER_DES_CHARGES.md`** is the functional and technical specification. Read it fully at the start of every session. Every feature, rule (RG01–RG14), table and class you build must match it.
- **`docs/PROGRESS.md`** is the work log. Read it at the start of every session to know where we are. Update it at the end of every phase or session (template in §10).
- **`docs/PROMPTS.md`** contains the phase-by-phase instructions. Work on **one phase at a time**, the one the user asks for.
- If the spec is ambiguous, or a task seems to contradict it, **stop and ask the user**. Do not guess on business rules. When the user makes a decision that changes the spec, update `docs/CAHIER_DES_CHARGES.md` in the same session.
- Never start the next phase on your own. At the end of a phase, report and wait.

## 1. Environment (Windows + WAMP)

- The project folder is inside WAMP's `www` directory (e.g. `C:\wamp64\www\nutrition`). The app URL is `http://localhost/nutrition/`.
- PHP and MySQL CLIs may **not** be on PATH. Look under `C:\wamp64\bin\php\php*\php.exe` and `C:\wamp64\bin\mysql\mysql*\bin\mysql.exe` (or `mariadb*`). Record the exact paths and versions in `docs/PROGRESS.md`.
- Default WAMP credentials: user `root`, empty password, host `localhost`. MySQL usually runs on port **3306**, and MariaDB, if present, on **3307**. Check which one is used and put it in `config/config.php`.
- **PHP version:** detect it. Write code compatible with **PHP 8.0** unless the detected version is ≥ 8.1 (then enums and readonly properties are allowed, but stay conservative — prefer class constants).
- **No framework. No Composer dependency required to run the app.** Pure PHP OOP.
- Front-end libraries are stored **locally** in `assets/vendor/` (no CDN links anywhere): Bootstrap 5.3 (css + bundle js), Bootstrap Icons (css + fonts), Chart.js 4 (later phases). Download them once (curl/npm). If downloading fails, ask the user to download them and tell them exactly which files go where.
- Initialize a **git** repository in phase 1. Commit at the end of each phase with a clear French message (e.g. `Phase 3 : recettes et calcul des apports`).

## 2. Architecture (MVC, no framework)

Follow exactly the structure in §6.2 of the spec:

```
index.php            → front controller: session, autoload, config, Router::dispatch()
config/config.php    → DB params, BASE_URL, APP_NAME = 'Nutrition', ENV ('dev'|'prod')
app/Core/            → Database, Router, Controller, Model, Auth, Csrf, Validator, Flash, (Format)
app/Models/          → business classes (spec §6.3)
app/Controllers/     → one controller per module, suffix "Controller" (RecetteController…)
app/Views/           → layouts/, partials/, one folder per module
assets/              → css/app.css, js/*.js, img/, vendor/
database/            → schema.sql, seeds, import scripts
docs/                → spec, progress, prompts, uml/
```

- **Routing:** `index.php?route=module/action&id=…`. Map routes explicitly in a routes array in `Router` (no reflection magic): `'recettes/liste' => [RecetteController::class, 'liste', ['chef','nutritionniste']]`. The third element is the list of allowed roles, and the Router enforces it. Unknown route → 404 page. Missing role → 403 page or redirect to login.
- **Autoload:** `spl_autoload_register` mapping namespace `App\` → `app/` (e.g. `App\Models\Recette` → `app/Models/Recette.php`).
- `app/`, `config/`, `database/`, `docs/` each get a `.htaccess` with `Require all denied`.
- `BASE_URL` is computed dynamically from `$_SERVER['SCRIPT_NAME']` so the app works whatever the folder name.
- **Models** contain data + business logic + SQL (Active-Record-light: static finders like `Recette::trouverParId(int $id): ?Recette`, instance methods like `enregistrer()`, `supprimer()`). **Controllers** are thin: read input, validate, call models, choose a view. **Views** contain only display logic (loops, `if`, escaping). No SQL in views or controllers.
- The `Database` class is a singleton returning one PDO instance with:
  `PDO::ATTR_ERRMODE => ERRMODE_EXCEPTION`, `ATTR_DEFAULT_FETCH_MODE => FETCH_ASSOC`, `ATTR_EMULATE_PREPARES => false`, DSN with `charset=utf8mb4`.
- Use **transactions** whenever one action writes several rows (recipe + ingredients, copying a day or week, activating a program).

## 3. OOP and code conventions

- `declare(strict_types=1);` at the top of every PHP class file.
- One class per file. File name = class name.
- **Domain names in French** (classes, methods, properties, DB tables and columns), matching the UML: `Recette::calculerApportsParPortion()`, `Programme::calculerTauxAdhesion()`. Technical core classes may keep standard names (`Router`, `Database`, `Csrf`).
- Properties `private`/`protected` with getters/setters. Typed parameters and return types everywhere. Constants for fixed lists: `Programme::STATUT_ACTIF = 'actif'`, `RepasProgramme::TYPES = ['petit_dejeuner' => 'Petit-déjeuner', …]`.
- Inheritance as specified: `Utilisateur` (abstract) → `Nutritionniste` → `NutritionnisteChef`; `Utilisateur` → `Patient`. Use it for real (shared login logic, `getRole()`, `getNomComplet()`, overridden methods), not just for decoration.
- `ApportsNutritionnels` is a value object (array `code_nutriment => float|null` + list of incomplete ingredients) with `ajouter()`, `multiplier()`, `diviser()`, `get(string $code)`, `estComplet()`. All nutrient math goes through it — no copy-pasted math in controllers or views.
- **Comments and docblocks in French.** Every class and every public method gets a short docblock explaining *what* and *why*. Comment non-obvious logic (calculations, access checks). Don't over-comment the obvious.
- Keep methods short and readable. No clever one-liners, no unnecessary abstraction layers, no design patterns the student can't explain. If you hesitate between "smart" and "simple", choose simple.
- Files are UTF-8 **without BOM**, Unix or Windows line endings consistently, 4-space indentation, PSR-12 style.
- No `die()`/`var_dump()`/`print_r()` left in code. Errors in `dev` mode: displayed. In `prod`: logged, with a friendly French error page.

## 4. Database rules

- InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`, database name `nutrition`.
- Table and column names in French, snake_case, singular, exactly as in spec §6.4 (add only what's necessary and report it).
- Every relationship has a **foreign key** with an explicit `ON DELETE` (`RESTRICT` by default, `CASCADE` only for pure child rows: `ingredient` of a `recette`, `aliment_nutriment` of an `aliment`, `repas_programme` of a `programme`, `suivi_repas` of a `repas_programme`).
- Indexes on FKs and on columns used for search (`aliment.nom`, `recette.nom`, `repas_programme(programme_id, date_repas)`).
- Nutrient values: `DECIMAL(10,3) NULL` — **NULL means unknown**, never store NULL as 0 or 0 as NULL.
- Quantities: `DECIMAL(8,2)`. Portions: `DECIMAL(4,1)`.
- Dates: `DATE`. Timestamps: `DATETIME DEFAULT CURRENT_TIMESTAMP`.
- `database/schema.sql` must be re-runnable: `DROP TABLE IF EXISTS` in reverse dependency order (with `SET FOREIGN_KEY_CHECKS=0/1`), then `CREATE TABLE`.
- Business rules (RG01–RG14) are enforced **in PHP** (models / validators) and, where cheap, also in the DB (FKs, UNIQUE, NOT NULL, CHECK where supported).

## 5. Security (mandatory everywhere — spec §7)

- `password_hash(PASSWORD_DEFAULT)` / `password_verify()`. Never store or log plain passwords.
- **Prepared statements only.** Never concatenate user input into SQL. For dynamic `ORDER BY`, use a whitelist.
- **Escape all output**: a helper `e(?string): string` = `htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8')`. Use it in every view for every variable.
- **CSRF token** on every POST form (`Csrf::champ()` in the form, `Csrf::verifier()` in the controller). Any action that modifies data is **POST only**. Delete buttons are small POST forms with a confirmation modal.
- Session: `session_regenerate_id(true)` on login, `httponly` and `samesite=Lax` cookies, logout destroys the session, inactivity timeout of 60 minutes.
- **Ownership checks** in addition to role checks: a nutritionist may only access his own patients and their programs, and may only edit his own foods and recipes. The chef may access everything. A patient may only access his own data. A failed check → 403.
- Validate all input server-side (`Validator`), redisplay the form with French error messages and previously entered values.
- Generic login error message ("E-mail ou mot de passe incorrect"). Deactivated accounts cannot log in.

## 6. UI / UX rules

- **All visible text in French**, correct accents and typography (`Réalisé`, `Petit-déjeuner`, `Enregistrer`, `Êtes-vous sûr de vouloir supprimer… ?`). Page `<html lang="fr">`, `<meta charset="utf-8">`, viewport meta.
- Number display through one helper class (e.g. `App\Core\Format`): `Format::nombre(12.5, 1)` → `12,5`; kcal without decimals; units always shown (`245 kcal`, `12,5 g`, `3,2 mg`, `1,1 µg`). Unknown value → `—`, with a tooltip "Donnée non disponible".
- Number input: accept `12,5` and `12.5` (normalize server-side).
- Dates displayed `jj/mm/aaaa` and with French day names where helpful (`Lundi 07/12/2026`). Use `<input type="date">` (value `Y-m-d`). Don't depend on server locale functions; use your own French day/month arrays.
- **Visual identity:** clean, modern, health-oriented. Primary colour a fresh green (e.g. `#2E7D5B`) with a warm accent (e.g. `#E8A33D`, a nod to semolina and spices), light neutral background, rounded cards, soft shadows. Customize Bootstrap through CSS variables in `assets/css/app.css`. Don't build a default-looking Bootstrap page.
- **Layouts:**
  - *Nutritionist / chef:* fixed left sidebar (collapsible on mobile) with icons. Top bar with the user's name and role badge, and logout. Content area with page title and breadcrumb.
  - *Patient:* mobile-first. Top bar + simple nav (Aujourd'hui, Mon programme, Historique, Mon compte). Big readable cards, large tap targets.
  - *Login:* centered card with the app name and a short tagline.
- **Every list page:** search/filter bar, table or cards, pagination (20 per page), an empty state with a helpful message and an action button ("Aucune recette pour l'instant — Créer une recette").
- **Every form:** labels, placeholders, required markers, inline validation errors (Bootstrap `is-invalid`), Cancel + Save buttons.
- **Feedback:** flash messages after every action (success/error), confirmation modal before every deletion or irreversible action.
- JavaScript in separate files under `assets/js/`, vanilla JS only, no inline `onclick`. Use `fetch()` + small JSON endpoints only where needed (food autocomplete, live recipe totals, program grid). Endpoints follow the same auth, role and CSRF rules.
- Accessibility basics: sufficient contrast, `alt` on images, labels linked to inputs, focus visible.

## 7. Nutrition logic — don't get this wrong

- All values in `aliment_nutriment.valeur_pour_100` are **per 100 g (or 100 ml) of raw edible food**.
- Ingredient contribution = `valeur_pour_100 × quantite / 100`, recipe total = Σ contributions, per portion = total ÷ `recette.nb_portions`, planned meal = per portion × `repas_programme.nb_portions`, day = Σ planned meals.
- NULL handling: a NULL value adds 0 **and** marks the result as incomplete (with the ingredient name). Display "Estimation incomplète" with the list.
- Round **only at display**.
- The spec's couscous example (semoule 200 g, carottes 100 g, courgettes 100 g, pois chiches 50 g, viande 150 g, 2 portions) must be reproducible as an automated test with hand-checked expected values.

## 8. Verification — every phase, before saying "done"

1. `php -l` on every PHP file created or modified (zero syntax errors).
2. Run `database/schema.sql` (and seeds) through the MySQL CLI on a fresh database without errors.
3. Run the CLI test scripts in `tests/` (plain PHP scripts printing `OK` / `ÉCHEC`, no PHPUnit needed). Add tests for every calculation and business rule you implement.
4. Request the main pages with `curl` against `http://localhost/nutrition/` (logged in via a cookie jar when needed). Check HTTP 200, no PHP warnings/notices in the HTML, and 403 for forbidden accesses.
5. Re-read your diff for: missing `e()`, missing CSRF, missing ownership checks, SQL built with string concatenation, English text left in the UI.
6. Give the user a short **manual test checklist** (5–10 steps, in French) to try in the browser.
7. Update `docs/PROGRESS.md`, commit.

If something cannot be verified (WAMP stopped, missing tool), say so explicitly. Never claim a test passed if it was not run.

## 9. Things you must NOT do

- Don't add a framework, an ORM, a template engine, or a JS framework (React/Vue/jQuery…).
- Don't load anything from a CDN.
- Don't invent nutritional values. Values come from the Ciqual import. For a missing local ingredient, derive from the closest Ciqual food and document it (see the phase 3 prompt).
- Don't implement features from spec §9 (évolutions) before the base version is finished and the user asks.
- Don't silently rename tables/classes from the spec, or change business rules.
- Don't delete or rewrite working code from previous phases without explaining why.
- Don't leave TODOs, placeholder pages or fake buttons in a phase you declare finished.

## 10. `docs/PROGRESS.md` template

```
## Phase N — <titre> — <date>
**Fait :** …
**Fichiers principaux :** …
**Décisions prises / écarts par rapport au cahier :** …
**Tests effectués :** … (résultats)
**À tester manuellement par l'étudiant :** …
**Reste à faire / problèmes connus :** …
```

The top of PROGRESS.md keeps an **Environnement** section: PHP version and path, MySQL/MariaDB version, port and path, and the demo accounts.
