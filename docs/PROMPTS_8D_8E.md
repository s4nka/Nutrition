# Prompts — Phase 8D (allergies structurées) et 8E (design vivant et animations)

Do them **in this order, one per new Claude Code session** (resume prompt first, then the prompt below). 8E restyles everything, including the allergy chips of 8D.

---

## ▶ Phase 8D — Allergies et exclusions structurées (saisie par étiquettes avec suggestions)

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. Version v1.1 is done (phases 8A–8C). We now replace the free-text « allergies » field with STRUCTURED ALLERGIES AND EXCLUSIONS (this is extension n°3 of spec §9, extended as described here).

Before coding: write the design (tables, classes, endpoints, screens, rules, UML changes) in a few lines and wait for my OK.

GOAL: entering allergies must be easy. The user types in a field; after 2 letters, suggestions appear immediately (« Arach… » → « Arachide (allergène majeur) », « Beurre de cacahuète »…, accent-insensitive, « pea » is not needed: French only). Choosing a suggestion turns it into a CHIP (small coloured tag with an ✕ to remove it) that stays visible in the field. Mistakes are fixed by removing the chip.

1. WHAT CAN BE SELECTED (two kinds of chips)
   a. ALLERGEN FAMILIES (table `allergene`): seeded with the 14 major allergens of the EU regulation 1169/2011 (gluten, crustacés, œufs, poissons, arachides, soja, lait, fruits à coque, céleri, moutarde, graines de sésame, anhydride sulfureux et sulfites, lupin, mollusques) flagged « majeur », plus a few common extra families flagged « courant » (at least: noix de coco, kiwi, fraise, tomate). Each family has a name, synonyms used by the search (e.g. arachide: « cacahuète, cacahouète » ; lait: « lactose, laitier » ; gluten: « blé, orge, seigle, avoine »), and its list of FOODS (table `allergene_aliment`).
      · The food list of each family is pre-filled by a seed script using keyword rules on Ciqual names (e.g. arachide → /arachide|cacahu/i), then the result is printed: number of foods per family and 10 examples each, plus doubtful matches, so I can review it. Put the review in PROGRESS.md. Do NOT rely on keywords at runtime: the links are stored.
      · The chef manages families in Paramètres: list, add a family (e.g. « Noix de coco »), rename, synonyms, and the food list (add a food with the existing food autocomplete, remove one, « Proposer des aliments par mot-clé » that previews matches before adding them).
   b. SINGLE FOODS from the Ciqual/custom food table.
   The suggestion list shows families first (with a badge « Allergène majeur » or « Famille »), then foods (max 10 results in total, min 2 letters, debounce 200 ms). Already selected items are not suggested again.

2. DATA
   - Table `patient_exclusion`: id, patient_id, allergene_id NULL, aliment_id NULL (exactly one of the two, CHECK or PHP), niveau (`allergie`, `intolerance`, `aversion`), precision (short text NULL, e.g. « réaction sévère »), declaree_par (FK utilisateur), date_ajout. UNIQUE per patient + item.
   - Keep the old text column, renamed in the UI « Autres précisions (texte libre) », for anything not covered.
   - Migration of demo data: Lina = allergie arachides + allergie fruits à coque (precision « réaction sévère ») ; one other patient = intolérance lait ; one = aversion « Navet » (single food) to show the third level.
   - New rules (cahier §3.9): RG25 — an exclusion of a family applies to every food linked to that family; RG26 — the nutritionist is warned (never silently blocked) when a recipe contains an excluded food: for level `allergie`, adding it requires an explicit confirmation in a red modal naming the food and the allergy; RG27 — exclusions are health data: same access rules as the patient file (patient himself, his current nutritionist, the chef).

3. THE CHIP INPUT COMPONENT (assets/js/saisie-etiquettes.js, vanilla JS, reusable)
   - Accessible combobox (ARIA role combobox/listbox, aria-activedescendant), keyboard: ↑ ↓ to move, Entrée to select, Échap to close, Retour arrière on empty input removes the last chip; mouse/touch friendly (large targets on mobile).
   - Each chip shows the item name, its kind (icon for family vs food) and its LEVEL as colour (allergie = red, intolérance = orange, aversion = grey). Clicking a chip opens a small popover to change the level and add a precision. ✕ removes it (with an « Annuler » toast for 5 s).
   - Default level when adding: allergie. The component submits hidden inputs with the normal form (works with the existing CSRF and server validation; no data saved until the form is saved).
   - JSON endpoint `exclusions/suggestions?q=` (logged-in users only; returns only id, kind, name, badge — no nutrient data), with tests.

4. WHERE IT IS USED
   - Patient form (create/edit by the nutritionist), patient file (chips displayed read-only, grouped by level, in the alert box), online sign-up form (optional section « Allergies ou intolérances connues »), patient « Mon compte » (the patient can add/remove HIS exclusions; the patient file shows « déclarée par le patient » / « par Dr … »).
   - Warnings (RG26): program editor cells and add-recipe modal, search page « Ajouter au programme… », recipe sheet when opened from a patient context, and before « Proposer au patient »: a summary listing every planned meal that conflicts with an exclusion (date, meal, dish, food, level). Badge text example: « Contient : arachide — allergie de Lina ».
   - Search by criteria + editor modal: checkbox « Exclure les recettes contenant les exclusions de ce patient » (checked by default when a patient/program is selected).
   - Patient side: a meal containing one of his exclusions shows a warning on the meal card and meal sheet (« Ce plat contient du lait : parlez-en à votre nutritionniste »).
   - One efficient query to know, for a set of recipes, which excluded foods they contain (no N+1); add it to the class diagram.

5. UML: classes (Allergene, PatientExclusion, associations with Aliment and Patient), use cases (« Gérer les familles d'allergènes », « Déclarer ses allergies »), and update the patient-related sequence if needed. Re-render.

6. TESTS: suggestion endpoint (accents, synonyms, families first, limit, already selected, auth, no data leak), RG25 (family → foods), RG26 (badges, confirmation required for allergie, search exclusion filter matches the PHP calculation), RG27 (another nutritionist / another patient → 403), patient editing his own exclusions only, sign-up with exclusions in the same transaction, chef family management (CSRF, ownership), XSS in names and precisions, the JS component manually in the browser (keyboard and mouse, 375 px). Full suite green.

Then CLAUDE.md §8 verification, update PROGRESS.md, cahier, README, commit « Phase 8D : allergies et exclusions structurées », tag v1.2, manual test checklist in French.
```

---

## ▶ Phase 8E — Design vivant, animations et expérience motivante

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. All features are done (v1.2). The app works well but feels static. Goal of this phase: make it VIBRANT, SMOOTH and PLEASANT to use — a modern, polished web app with tasteful animations, where patients enjoy following their program and feel encouraged. Health is a serious subject, so: lively and warm, never childish, never guilt-inducing.

RULES FOR THIS PHASE
- No framework, no CDN, no animation library: CSS (transitions, @keyframes, custom properties) + small vanilla JS (IntersectionObserver, requestAnimationFrame). A local open-licence font is allowed (e.g. a variable font under SIL OFL such as Nunito, Inter or Poppins — downloaded into assets/vendor/fonts with its licence file).
- Animate only `transform` and `opacity` (smooth on modest phones), 150–400 ms for UI feedback, no layout shift, nothing blocking the user.
- Respect `prefers-reduced-motion: reduce` everywhere (animations off or reduced to simple fades) — test it.
- Accessibility stays: contrast AA, visible focus, no information carried only by colour or motion.
- No copyrighted or stock images: original inline SVG illustrations and CSS shapes only.
- Do not change business logic. The whole test suite must stay green (adapt only tests that check exact markup, and say which).

STEP 1 — DESIGN DIRECTION (stop and show me before rolling out)
Propose a visual direction in a few lines: refined palette (keep the green identity and the saffron/semolina accent, add gradients and a few fresh secondary colours for meal types and statuses), typography, radius, shadows/elevation, illustration style, motion principles (what moves, how fast, easing curves as CSS variables). Implement it on 3 pages only — the public homepage, the patient « Aujourd'hui » page and the nutritionist dashboard — take screenshots at 1 280 px and 375 px with the integrated browser, and wait for my OK before continuing.

STEP 2 — ROLL OUT (after my OK)
A. Global
   - Design tokens in app.css (colours, gradients, radii, shadows, durations, easings), light and DARK MODE (Bootstrap 5.3 data-bs-theme, toggle in the top bar, choice saved in localStorage with try/catch, follows the system preference by default; this covers extension n°10 of §9).
   - Page entrance: content fades/slides in gently, cards appear with a short stagger. Buttons: hover lift, press feedback, ripple or glow on primary actions. Inputs: animated focus ring and floating labels where it helps.
   - Modals scale/fade in, toasts slide in with a progress bar, accordions expand smoothly, tabs with an animated indicator.
   - Loading: skeleton placeholders (shimmer) instead of plain spinners for fetch() lists and the program grid.
   - Empty states: original friendly SVG illustrations (plate, leaf, tajine, etc.) with a short encouraging text.
   - Sidebar: smooth collapse, active item with an animated pill. Login page: soft animated gradient background.
B. Public homepage
   - Hero with animated gradient blobs / floating food shapes (SVG), headline reveal, scroll-reveal sections (IntersectionObserver), animated counters (number of recipes, foods in the database, nutritionists — real numbers from the DB), cards that tilt slightly on hover, smooth anchor scrolling, sticky header that shrinks on scroll.
C. Patient space — make following the program motivating
   - Greeting adapted to the time of day (« Bonjour », « Bon après-midi », « Bonsoir ») with the patient's first name.
   - Day progress ring that fills smoothly as meals are marked; meal cards coloured by meal type with an icon.
   - Marking « Réalisé »: satisfying micro-animation (check mark drawn, card glow) and, when ALL meals of the day are done, a small celebration (light confetti burst written in vanilla JS on a canvas, max 1 s, disabled with reduced motion) and a message like « Journée complète, bravo ! ».
   - « Série » (streak): number of consecutive days where every planned meal was marked réalisé or partiel (today counts only once complete). Shown with a flame icon and an encouraging line. Computed in a model method with unit tests (gaps, partial days, days without planned meals are skipped, program boundaries). Never shame: a broken streak just shows « Nouvelle série à partir d'aujourd'hui ! ».
   - Weekly recap card (« Cette semaine : 18 repas sur 21 renseignés ») with an animated bar.
   - Rotating short tips/encouragements in French (a fixed list of ~20 positive, non-medical messages about hydration, enjoying meals, regularity; never about weight or calories), one per day.
   - Proposed program page (8C): pleasant review experience (week cards, smooth flag animation on « Ce plat ne me convient pas »).
D. Nutritionist / chef side — professional but alive
   - KPI cards with animated counters, Chart.js animations tuned to the new palette (and dark mode), program grid: newly added/updated cells flash softly, removed meals fade out, totals bars animate to their new value, drag-free but smooth.
   - Request inbox (8A) and sign-ups: new items highlighted, status changes animated.

STEP 3 — CHECK
- Screenshots of the main pages (light and dark, 1 280 and 375 px) saved in docs/captures/ — useful for the report.
- Check with reduced motion enabled, keyboard-only navigation, contrast in both themes, no horizontal scroll at 320 px, no console errors, no external resource (existing test), page weight reasonable (font subset/woff2).
- Full test suite green.

Then update PROGRESS.md (design decisions, list of animations, captures) and the cahier (new §6.5 « Charte graphique et animations »), commit « Phase 8E : design vivant et animations », tag v1.3, and give me a manual checklist in French (including how to test dark mode and reduced motion on Windows: Paramètres → Accessibilité → Effets visuels → Effets d'animation).
```
