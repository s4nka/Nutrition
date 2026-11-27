# Prompt — Phase 8F : page d'accueil spectaculaire et effets « produit »

Use in a NEW Claude Code session (resume prompt first, then this).

```
Read CLAUDE.md, docs/CAHIER_DES_CHARGES.md and docs/PROGRESS.md. Phase 8E (design and animations, v1.3) is done, and its rules stay in force (no library, no CDN, transform/opacity animations, prefers-reduced-motion respected, contrast AA, no stock or copyrighted images, business logic untouched, full test suite green).

PROBLEM: the public homepage is clean but generic (headline + illustration + 3 stat cards): it could be any clinic's website. It never SHOWS what makes this project special: real nutritional calculation, dish by dish, for Algerian cuisine. Goal of this phase: a homepage that makes the visitor say « wow » in the first seconds and want to scroll, by letting them PLAY with the product, plus a few modern touches inside the app. Look at docs/captures/ to see the current state.

STEP 1 — HOMEPAGE (show me before step 2)

1. HERO WITH A LIVE DEMO « Composez votre assiette »
   - Next to the headline, an interactive card: choose a dish (chips with original illustrations: couscous, chorba frik, rechta, chakhchoukha, msemen + « autre plat » dropdown of the library), a portion slider (0,5 to 3), and the per-portion energy, protéines, glucides, lipides update with animated counters and a macro ring (SVG, no Chart.js needed here). Values come from the REAL database: new public JSON endpoint `accueil/plats-json` returning, for the recipe library only, name, category, per-portion values (computed with Recette::calculerApportsParPortion or rechercherParCriteres — no nutrient math in JS except multiplying by the slider value), cached in a static variable/short file cache. No personal data, GET only, tests.
   - Headline with the end rotating through dish names with a smooth vertical swap (« plat par plat : couscous… chorba… rechta… »), aria-live off, static text for reduced motion.
   - Soft animated gradient mesh background and a spotlight that follows the mouse on the demo card (desktop only).

2. SCROLL STORY « Du plat aux chiffres » (sticky section, IntersectionObserver / scroll progress, vanilla JS)
   - A couscous plate illustration; as the user scrolls, it splits into its real ingredients with their quantities (from the DB recipe « Couscous… »), each ingredient flies into a column « valeur pour 100 g × quantité / 100 », the totals count up, then « ÷ nombre de portions » gives the per-portion result. 4 steps with short French captions. This explains the core calculation of the project visually.
   - Reduced motion or small screens: same content as a simple vertical step list (no sticky).

3. BENTO GRID « Ce que fait l'application » (asymmetric card grid, 6–7 cards of different sizes)
   Each card has a tiny LIVE mini-preview built in HTML/CSS/SVG (not screenshots), animated when it enters the viewport: the patient progress ring filling and a meal being ticked; the allergy chip input typing « Arach… » and turning into a red chip; an allergen warning badge appearing on a dish; the weekly program grid with cells filling; the adherence bar chart growing; the streak flame counting up; the request inbox with a new item sliding in. Cards lift and glow on hover (cursor-follow light on desktop).

4. INFINITE MARQUEE of Algerian dishes: two rows scrolling in opposite directions, each item = original SVG illustration + name + kcal per portion (from the same endpoint); pauses on hover and with reduced motion; « 35 plats analysés » label.

5. DEVICE MOCKUPS: a phone frame (CSS) showing an auto-playing mini version of the patient « Aujourd'hui » screen (ring fills, a meal gets ticked, confetti), and a laptop frame showing the nutritionist program grid filling. Built with HTML/CSS, scaled down, aria-hidden with a text alternative.

6. Keep and restyle: how it works (3 steps with a connecting animated line), team (cards with initials avatars and flip/hover detail), hours and contact, plus a FAQ accordion (8 real questions: inscription, données de santé, allergies, plats algériens, coût = à compléter par la clinique, etc.) and a big final call to action band with gradient.
   DO NOT invent testimonials, reviews, ratings or patient quotes (they would be fake). Real numbers from the DB only.

7. Original SVG illustration set: 8–10 flat illustrations of Algerian dishes and food categories (couscous, chorba, rechta, msemen, kesra, tajine, dates and lben, salad, fish, fruit) in the app palette, in assets/img/plats/, reused in steps 1, 3, 4 and inside the app. Simple, consistent, lightweight.

Take screenshots of the full homepage (light and dark, 1 280 and 375 px) and wait for my OK.

STEP 2 — INSIDE THE APP (after my OK)
- Page transitions with the View Transitions API where supported (progressive enhancement, simple fade elsewhere).
- Recipe hover/focus preview: on recipe names in lists, the program grid and search results, a small popover card (illustration of its category, per-portion kcal and macro ring) after 300 ms; keyboard accessible; no extra request per hover storm (debounce + cache).
- Category illustrations on recipe cards and meal cards (from assets/img/plats/).
- Command palette for the team (Ctrl+K / Cmd+K, and a search button in the top bar): search patients (scoped by RG15), recipes, foods and pages, keyboard navigation, uses existing JSON endpoints or one new scoped endpoint with tests.
- First-login welcome tour for patients (3–4 steps highlighting Aujourd'hui, marking a meal, Mon programme, Demandes), skippable, shown once (stored in DB: utilisateur.tour_vu_le), with tests.
- Number tickers and subtle hover glow reused from the homepage on the dashboards.

STEP 3 — CHECK: Lighthouse-style self-check (no layout shift, images/illustrations lightweight, total homepage weight reported), reduced motion, keyboard only, 320 px, both themes, no console errors, no external resources, full test suite green. New screenshots in docs/captures/ (replace the old homepage ones). Update PROGRESS.md and cahier §6.5, commit « Phase 8F : page d'accueil interactive et effets produit », tag v1.4, manual checklist in French.
```
