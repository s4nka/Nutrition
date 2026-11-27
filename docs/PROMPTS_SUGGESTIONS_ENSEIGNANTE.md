# Prompts — Suggestions de l'enseignante (phases 8A, 8B, 8C)

These three features come from the supervisor's review and are done **before** the §9 extensions.
Do them **in this order, one per Claude Code session**: resume prompt first (end of PROMPTS.md), then the prompt below. Each one builds on the previous one.

Decisions already made by the student (do not ask again):
- A patient's request to the chef is **confidential**: only the chef and the patient see it, never the nutritionists.
- Online sign-up: the patient may **suggest** a nutritionist; the **chef decides** and assigns.
- A program becomes active **only when the patient accepts it**. The nutritionist can never force it.
- Clinic name on the public page: keep `APP_NAME` ("Nutrition") for now, editable in config.

---

## ▶ Phase 8A — Demandes des patients au nutritionniste chef

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. The base version v1.0 is finished. We now add a feature requested by my supervisor: PATIENT REQUESTS TO THE HEAD NUTRITIONIST. Context: today the chef can reassign a patient, but nothing explains why. A patient who does not get along with his nutritionist (trust and good chemistry matter a lot in nutrition follow-up), or who has a problem to report, must be able to tell the chef, who acts on it.

Before coding: write the design (tables, classes, screens, rules, UML changes) in a few lines and wait for my OK.

1. DATA
   - Table `demande`: id, patient_id (FK), type (`changement_nutritionniste`, `signalement`, `autre` — the type `inscription` will be added in phase 8B, design the table so it fits), motif (TEXT, required), nutritionniste_souhaite_id (NULL, FK nutritionniste), statut (`en_attente`, `acceptee`, `refusee`), reponse (TEXT NULL), traitee_par (NULL, FK), date_creation, date_traitement.
   - Table `affectation` (history of who follows a patient): id, patient_id, ancien_nutritionniste_id (NULL), nouveau_nutritionniste_id, date_affectation, effectuee_par, demande_id (NULL). EVERY reassignment (from a request or directly by the chef) writes a row, in the same transaction as the change of patient.nutritionniste_id. Backfill one row per existing patient in the installer/demo.
   - Models `Demande` and `Affectation` with French constants and labels (for a `signalement`, `acceptee` is shown as « Prise en compte »).

2. NEW RULES (add to cahier §3.9 and modele_relationnel.md):
   - RG18 — Confidentiality: a request is visible only to the patient who wrote it and to the chef. Nutritionists never see requests (not even about their own patients); after a reassignment, the former nutritionist only loses access (RG15) and the patient file shows the assignment history WITHOUT the request's reason.
   - RG19 — A patient has at most one pending request of type `changement_nutritionniste`. Reason: at least 20 characters. The preferred nutritionist (optional) must be active and different from the current one.
   - RG20 — Refusing a request requires a response to the patient. Accepting a change request reassigns the patient (existing reaffecter logic, RG07/RG15) in the same transaction; the chef chooses the new nutritionist (preselected: the patient's wish).

3. SCREENS
   - Patient space: new nav item « Mes demandes » (keep the bottom nav usable at 375 px — if 5 items is too many, put it in « Mon compte »): list of his requests with status and the chef's answer; « Nouvelle demande » form (type, reason, preferred nutritionist for a change request with a short explanation of what happens next). Clear, reassuring wording: the request is confidential.
   - Chef: menu « Demandes » with a badge counting pending requests; list (filters: statut, type; oldest pending first); request page: patient identity, current nutritionist, the reason, the patient's previous requests and assignment history, actions « Accepter et réaffecter » (choose nutritionist) / « Accepter » (for signalement/autre, with optional response) / « Refuser » (response required). Confirmation modals.
   - Chef dashboard: KPI « Demandes en attente » linking to the list.
   - Patient file (chef and current nutritionist): « Historique des nutritionnistes » (dates, from → to, by whom), never the request content for a nutritionist.
   - The existing direct « Réaffecter » of the chef stays, but now asks for an optional internal note and writes the `affectation` row.

4. DEMO DATA: in the demo seed, Rachid has one pending change request (realistic, respectful reason in French), Mohamed Cherif has one processed signalement with the chef's answer, plus the affectation history.

5. UML: use cases (patient: « Faire une demande au responsable », « Consulter ses demandes »; chef: « Traiter les demandes »), class diagram (Demande, Affectation, associations), a new sequence diagram `sequence_demande_changement.puml` (patient sends → chef accepts and reassigns, with the transaction). Re-render the images.

6. TESTS: RG18 (nutritionist → 403 on every request URL, even the current or former one; patient A cannot see patient B's requests), RG19, RG20, transaction rollback if the reassignment fails, affectation rows for both reassignment paths, CSRF and POST-only, XSS in the reason. Full suite must stay green.

Then CLAUDE.md §8 verification, update PROGRESS.md, commit « Phase 8A : demandes des patients au nutritionniste chef », and give me the manual test checklist in French.
```

---

## ▶ Phase 8B — Page d'accueil publique et inscription en ligne

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. Phase 8A (patient requests, table `demande`, table `affectation`) is done. We now add, at my supervisor's request: a PUBLIC HOMEPAGE presenting the clinic, and ONLINE SIGN-UP for patients.

Before coding: write the design in a few lines (routes, rule changes, screens, UML) and wait for my OK.

1. PUBLIC HOMEPAGE (route `accueil/index`, public; `index.php` without route shows it to visitors and redirects logged-in users to their home as today)
   - Sections: header with logo, clinic name (APP_NAME, from config) and buttons « Se connecter » / « S'inscrire »; hero (who we are, one-sentence promise, call to action); « Nos services » (consultation and follow-up by a nutritionist, personalised meal programs based on Algerian and modern dishes with calculated intakes, online follow-up of meals, recipe library — 4 cards with Bootstrap Icons); « Comment ça marche » (3 steps: s'inscrire → un nutritionniste vous est attribué → vous recevez et suivez votre programme); « Notre équipe » (ACTIVE nutritionists from the DB: name, title, speciality — never email or phone); « Horaires et contact » (address, phone, email, opening hours — from constants in config/config.php, fictional Algerian values, easy to edit); footer.
   - Same visual identity as the app, mobile-first, no external resources, no stock photos (icons, the SVG logo, CSS shapes only). Proper <title>, meta description, accessible headings.

2. ONLINE SIGN-UP (route `inscription/formulaire` + `inscription/enregistrer`, public)
   - Fields: nom, prénom, sexe, date de naissance, téléphone, e-mail, mot de passe + confirmation (same rules as Mon compte), nutritionniste souhaité (optional select of active nutritionists, « Sans préférence » by default), motif de consultation (optional text), and a REQUIRED consent checkbox: « J'accepte que mes données personnelles et de santé soient traitées par la clinique pour mon suivi nutritionnel (loi n° 18-07 relative à la protection des personnes physiques dans le traitement des données à caractère personnel). »
   - New rules (cahier §3.9 + modele_relationnel.md):
     · RG21 — Online sign-up is reserved to adults (18+). A minor is registered at the clinic by a nutritionist (message shown if the birth date is under 18).
     · RG22 — A self-registered patient has NO nutritionist until the chef assigns one: patient.nutritionniste_id becomes NULLABLE (update RG07: « at most one nutritionist; none only while the sign-up is pending or refused »). A sign-up creates, in ONE transaction, the utilisateur + patient rows and a `demande` of type `inscription` (with the preferred nutritionist and the reason).
     · RG23 — Anti-abuse without email server: hidden honeypot field, form rejected if submitted less than 3 seconds after display, at most 3 sign-ups per hour per IP address (small table or a count on demande.date_creation + stored IP). Unique e-mail with a clear message.
   - After sign-up: automatic login and a « Bienvenue » page in the patient layout: « Votre inscription est en cours de traitement… », what happens next, the clinic's contact. Until a nutritionist is assigned, the patient can only access this page, Mon compte and Mes demandes (not Aujourd'hui / Mon programme / Historique → redirected here).
   - Chef: sign-ups appear in « Demandes » (type « Inscription », badge). Accepting = choosing the nutritionist (preselected: the wish) → assignment + `affectation` row (RG20 logic). Refusing requires a response: the patient then sees the refusal message and the clinic contact on his waiting page (account kept, read-only).
   - « Tous les patients » (chef): filter « En attente d'affectation ». Nutritionists never see unassigned patients. On the patient file, health fields not yet filled show « À compléter lors de la première consultation ».
   - Login page: links « Pas encore de compte ? S'inscrire » and « Retour à l'accueil ».

3. CHECK ALL EXISTING CODE for the nullable nutritionist: lists, dashboards (TableauDeBord groupings), RG15 checks (peutGererPatient with NULL → false for nutritionists, true for chef), program creation (impossible without a nutritionist), demo data.

4. UML: new actor « Visiteur » (use cases « Consulter la page d'accueil », « S'inscrire en ligne »), chef « Valider une inscription », class diagram updates, new sequence `sequence_inscription.puml`. Re-render.

5. TESTS: homepage 200 for a visitor (team = active nutritionists only, no email/phone of staff, no external resources), logged-in user redirected; sign-up validation (RG21, consent, password, unique email, honeypot, too fast, rate limit), transaction (rollback if the demande insert fails), waiting-page restrictions, chef acceptance → patient sees Aujourd'hui with empty state, refusal flow, nutritionists never see unassigned patients, every existing test still green.

Then CLAUDE.md §8 verification, update PROGRESS.md and README (new public entry point), commit « Phase 8B : page d'accueil et inscription en ligne », manual test checklist in French.
```

---

## ▶ Phase 8C — Programme proposé, accepté ou refusé par le patient

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. Phases 8A and 8B are done. We now change how a program becomes active, at my supervisor's request: the nutritionist PROPOSES the program, the patient reviews it, can flag dishes he does not like with a reason, and must ACCEPT it before it becomes active. The nutritionist can never activate a program without the patient's acceptance.

Before coding: write the design (statuses and transitions, tables, rules impacted — RG09, RG10, RG11, RG12, RG13, RG17 —, screens, UML) and wait for my OK.

1. PROGRAM LIFE CYCLE (statuses: `brouillon`, `propose`, `a_revoir`, `actif`, `termine`)
   - brouillon → propose: « Proposer au patient » by the nutritionist (at least 1 planned meal, end date ≥ today, patient assigned and active).
   - propose → brouillon: « Retirer la proposition » (nutritionist). While `propose`, the program is READ-ONLY for the nutritionist (to change it, he withdraws it first).
   - propose → actif: the patient clicks « Accepter le programme » (confirmation). RG09 moves here: if the patient already has an active program, the confirmation tells HIM it will end, and it becomes `termine` in the same transaction.
   - propose → a_revoir: the patient clicks « Demander des modifications » (at least one flagged dish or a general comment).
   - a_revoir → propose: the nutritionist edits and proposes again (new round).
   - actif → termine: unchanged (RG10 automatic, or manual).
   - RG11 update: a program can be deleted only if it was never accepted (brouillon, propose withdrawn, a_revoir).
   - New RG24 — The acceptance date is stored. Meals dated BEFORE the acceptance date are not counted in adherence (RG13 counts from max(date_debut, date_acceptation)) and cannot be followed (RG12). Update test cases accordingly.
   - Old « Activer » button and its JSON/route: removed or replaced; make sure nothing in the app can set `actif` except the patient's acceptance (and the demo seed).

2. DATA
   - programme: add date_proposition, date_acceptation (NULL), numero_tour (round counter).
   - Table `retour_programme`: id, programme_id, numero_tour, decision (`accepte`, `modifications_demandees`), commentaire (NULL), date.
   - Table `avis_repas`: id, retour_id (FK), repas_programme_id (NULL, ON DELETE SET NULL — the nutritionist may remove the meal), SNAPSHOT of recette_id + recette nom + date_repas + type_repas, motif (`n_aime_pas`, `allergie_intolerance`, `difficile_a_preparer`, `trop_copieux`, `autre`) + précision (text, required for `autre`).
   - Models RetourProgramme and AvisRepas; Programme methods proposer(), retirerProposition(), accepter(Patient), demanderModifications(Patient, commentaire, avis[]).

3. SCREENS
   - Patient: a banner on « Aujourd'hui » when a program is proposed (« Votre nutritionniste vous propose un programme — Consulter »). Page « Programme proposé »: title, dates, objectives, week navigation, every meal with dish name, portions and intakes (link to the meal sheet), and on each meal a button « Ce plat ne me convient pas » (modal: motif + précision). Flagged meals are marked. At the bottom: « Accepter le programme » / « Demander des modifications » (general comment). Clear explanations, mobile-first.
   - Nutritionist editor: status banner (« En attente de la réponse du patient depuis le … » / « À revoir : le patient a demandé des modifications »). In `a_revoir`, flagged meals are highlighted in the grid (icon + reason in tooltip) and a « Retours du patient » panel lists them (round number, date, motif, comment). Buttons according to status (Proposer / Retirer la proposition / Proposer à nouveau). History of all rounds on the program page.
   - Patient file: « Plats refusés par le patient » (aggregated from avis_repas: dish, motif, date). In the editor's add-recipe modal and in « Ajouter au programme… », a recipe the patient previously refused shows a warning badge (« Déjà refusé par le patient : trop copieux »).
   - Dashboards: « Programmes en attente de réponse » and « Programmes à revoir » (nutritionist: his patients; chef: clinic). Programs list: new status filter values.
   - Patient « Historique »: unchanged (only accepted programs that ended).

4. DEMO DATA: update the seed so the existing active programs have an acceptance round (date_acceptation = their start), Rachid's draft becomes `propose`, and one patient has a program `a_revoir` with 2 flagged dishes (e.g. « Je n'aime pas les navets » on rechta, « trop copieux » on a couscous) and a general comment.

5. UML: NEW state diagram `etats_programme.puml` (diagramme d'états-transitions of a program with all transitions, guards and the actor of each transition) — important for the report; update use cases (patient: « Examiner un programme proposé », « Accepter le programme », « Demander des modifications »; nutritionist: « Proposer un programme », « Traiter les retours du patient »), class diagram, `sequence_elaboration_programme.puml` (activation replaced by proposal), and a new `sequence_acceptation_programme.puml`. Re-render all images.

6. TESTS: every allowed transition and every forbidden one (nutritionist cannot reach `actif`; patient cannot accept a draft, another patient's program, or a withdrawn proposal; read-only while proposed), RG09 at acceptance, RG24 (adherence and follow-up before acceptance), snapshots kept when a flagged meal is removed, refused-recipe badge, dashboards counts, CSRF/POST-only/ownership on all new endpoints, XSS in comments. Full suite green.

Then CLAUDE.md §8 verification, update PROGRESS.md, README and cahier (§3.6, §3.7, §3.9, state diagram), commit « Phase 8C : proposition et acceptation des programmes », tag v1.1, and give me the manual test checklist in French (full scenario: propose → patient flags a dish and asks for changes → nutritionist replaces it and proposes again → patient accepts → program active).
```
