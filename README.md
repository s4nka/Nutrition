# Nutrition

Application web de gestion et d'analyse nutritionnelle des repas, destinée aux
nutritionnistes et à leurs patients.

> Projet de fin de semestre (S5) — « Conception et réalisation d'une application web de
> gestion et d'analyse nutritionnelle des repas alimentaires destinée aux nutritionnistes
> et à leurs patients ». Version de base : **v1.0** ; version actuelle : **v1.4** (phases 8A à 8F).

Les tables nutritionnelles donnent des valeurs pour 100 g d'aliment, alors que les patients
mangent des **plats complets** : couscous, chorba, rechta, dolma… *Nutrition* calcule les
apports de chaque plat et de chaque portion, permet de composer des programmes alimentaires
datés pour chaque patient, et de suivre leur application.

---

## Sommaire

1. [Fonctionnalités](#fonctionnalités)
2. [Technologies](#technologies)
3. [Installation sur un WAMP neuf](#installation-sur-un-wamp-neuf)
4. [Comptes de démonstration](#comptes-de-démonstration)
5. [Structure du projet](#structure-du-projet)
6. [Lancer les tests](#lancer-les-tests)
7. [Documentation](#documentation)

---

## Fonctionnalités

Trois rôles : **nutritionniste chef** (administrateur), **nutritionniste** et **patient**,
plus le **visiteur** (non connecté) pour la partie publique.

**Page d'accueil publique et inscription en ligne** (phase 8B) — `http://localhost/nutrition/`
présente la clinique (services, fonctionnement, équipe active, horaires et contact) aux visiteurs.
Un adulte peut **s'inscrire en ligne** (consentement loi n° 18-07, protections anti-robots) : il
attend sur une page « Bienvenue » que le chef valide son inscription et lui attribue un
nutritionniste. Les mineurs sont inscrits à la clinique.

**Aliments** — table **Ciqual 2025 (ANSES)** préchargée (3 484 aliments, valeurs pour 100 g),
recherche et filtres, ajout d'aliments locaux. Une valeur inconnue reste *inconnue* (jamais
confondue avec 0) et signale une « estimation incomplète ».

**Recettes** — bibliothèque partagée de **34 plats algériens** (chorba frik, couscous, rechta,
chakhchoukha, msemen…), ingrédients saisis avec auto-complétion, **calcul automatique** des
apports totaux, par portion et de chaque ingrédient, duplication, fiche **imprimable**.

**Rechercher un repas** — recettes filtrées sur leurs apports **par portion** (énergie min. /
max., protéines min., lipides max., glucides max., sucres max., sel max., fibres min.), avec
nom, catégorie et origine ; tri par énergie, protéines ou nom ; ajout direct à un programme.

**Patients** — dossiers (âge, IMC, objectif, allergies…), identifiants provisoires, cloisonnement
strict : un nutritionniste ne voit que **ses** patients, le chef voit tout et peut réaffecter.
Chaque dossier garde l'**historique de ses nutritionnistes** (qui, quand, par qui).

**Demandes au responsable** — le patient écrit au nutritionniste chef, en toute
**confidentialité** (son nutritionniste ne les voit jamais) : changer de nutritionniste,
signaler un problème, autre demande. Le chef les traite (menu « Demandes » avec un badge) :
accepter et réaffecter, accepter, ou refuser avec une réponse que le patient lit dans son espace.

**Programmes alimentaires** — grille *jours réels × repas* (petit-déjeuner, déjeuner, collation,
dîner) semaine par semaine, portions par repas, totaux du jour comparés aux objectifs (barres
vertes / orange / rouges), copie d'un jour ou d'une semaine.

**Proposition et acceptation** (phase 8C) — le nutritionniste **propose** le programme ; le patient
le lit, signale les plats qui ne lui conviennent pas (« Ce plat ne me convient pas » : je n'aime pas,
allergie, difficile à préparer, trop copieux, autre), puis l'**accepte** (il devient actif, son
ancien programme est terminé) ou **demande des modifications**. Le nutritionniste voit les plats
signalés dans la grille, corrige et propose de nouveau. Lui ne peut jamais activer un programme.
Le dossier du patient liste ses « Plats refusés », et une recette déjà refusée porte un avertissement
quand on l'ajoute à un de ses programmes.

**Espace patient** (pensé pour le téléphone) — « Aujourd'hui » (avec le bandeau d'un programme
proposé), « Programme proposé », « Mon programme », fiche de
chaque repas avec les quantités **ajustées à sa portion**, suivi Réalisé / Partiellement /
Non réalisé avec commentaire, historique.

**Suivi et tableaux de bord** — taux d'adhésion par programme et par semaine (graphiques),
repas non réalisés, commentaires ; tableau de bord du nutritionniste (patients actifs,
programmes actifs, adhérence moyenne, commentaires récents, programmes se terminant,
patients sans programme, programmes en attente de réponse et à revoir) ; tableau de bord du chef
pour toute la clinique, ventilé par nutritionniste avec un graphique.

**Allergies et exclusions structurées** (phase 8D) — saisie par **étiquettes** avec suggestions
dès 2 lettres (« Arach… » → « Arachides (allergène majeur) », « Beurre de cacahuète »…) : une
**famille d'allergènes** (les 14 allergènes majeurs du règlement UE n° 1169/2011 et quelques familles
courantes) ou un **aliment** seul, au niveau allergie (rouge), intolérance (orange) ou aversion (gris).
Dans le dossier, l'inscription en ligne et « Mon compte » du patient. Une recette qui contient une
exclusion est signalée partout (grille, fenêtre d'ajout, recherche, fiche recette, proposition,
espace patient) ; pour une **allergie**, l'ajout demande une confirmation dans une fenêtre rouge.
Le chef gère les familles et leurs aliments (Administration → Allergènes).

**Design, animations et motivation du patient** (phase 8E) — identité visuelle commune à toutes
les pages (police Nunito en local, illustrations SVG originales), animations légères, coupées si
le système demande de réduire les mouvements, et **mode sombre** (suit le système, ou bouton
lune / soleil). Sur « Aujourd'hui », le patient voit l'anneau « Ma journée », sa **série** de jours
complets, le bilan « Cette semaine », un petit mot du jour, et des confettis quand la journée est
complète.

**Page d'accueil interactive et effets produit** (phase 8F) — le visiteur **compose son assiette**
(plat et nombre de portions) et voit les apports réels de la bibliothèque ; le calcul du couscous
est expliqué étape par étape. Pour l'équipe : **palette de commandes** (Ctrl+K) pour trouver
une page, un patient, une recette ou un aliment selon ses droits, et **aperçu d'une recette** au
survol d'un lien. Pour le patient : **visite guidée** en 4 étapes à la première connexion.

Règles de gestion RG01 à RG28 : voir le cahier des charges, §3.9 (cycle de vie d'un programme :
§3.6 bis et diagramme d'états `docs/uml/etats_programme.puml`).

## Technologies

| Couche | Choix |
|---|---|
| Serveur local | WampServer (Apache 2.4, **PHP 8.3**, **MySQL 8.4**) |
| Back-end | PHP orienté objet, architecture **MVC sans framework**, sans Composer |
| Base de données | MySQL, InnoDB, `utf8mb4`, clés étrangères, requêtes préparées (PDO) |
| Front-end | HTML5, CSS3, JavaScript sans bibliothèque, **Bootstrap 5.3**, Bootstrap Icons, **Chart.js 4** |
| Hors ligne | Toutes les bibliothèques sont copiées dans `assets/vendor/` : **aucun CDN**, l'application fonctionne sans Internet |
| Modélisation | UML (PlantUML, sources dans `docs/uml/`) |

Sécurité : mots de passe hachés (`password_hash`), jeton CSRF sur toute action qui modifie des
données (POST uniquement), échappement de tout affichage, session régénérée à la connexion et
expirée après 60 minutes d'inactivité, contrôle du rôle **et** de la propriété des données.

## Installation sur un WAMP neuf

Les commandes ci-dessous utilisent le PHP de WAMP (le `php` du PATH peut être une autre
version). Adaptez le numéro de version à votre installation (`dir C:\wamp64\bin\php`).

### 1. Prérequis

- WampServer installé et **démarré** (icône verte), avec PHP ≥ 8.1 et MySQL 8.
- Extensions PHP `pdo_mysql` et `mbstring` activées (elles le sont par défaut dans WAMP).

### 2. Créer le dossier du projet

Copiez (ou clonez) le projet dans le dossier `www` de WAMP :

```powershell
cd C:\wamp64\www
git clone <adresse-du-dépôt> nutrition
cd nutrition
```

Le nom du dossier est libre : l'adresse de l'application le suit
(`http://localhost/<nom-du-dossier>/`).

### 3. Configuration

Les paramètres par défaut sont dans `config/config.php` (MySQL sur `127.0.0.1:3306`, utilisateur
`root` sans mot de passe, base `nutrition`). Pour en changer **sans modifier ce fichier**, créez
`config/config.local.php` (ignoré par git), par exemple :

```php
<?php
define('DB_NAME', 'nutrition');   // nom de la base
define('DB_PORT', 3306);          // 3307 si vous utilisez MariaDB
define('DB_PASS', '');            // mot de passe MySQL
define('ENV', 'dev');             // 'prod' : erreurs journalisées, page d'erreur en français
```

Les **coordonnées de la clinique** affichées sur la page d'accueil, le formulaire d'inscription
et la page d'attente (`CLINIQUE_ADRESSE`, `CLINIQUE_TELEPHONE`, `CLINIQUE_EMAIL`,
`CLINIQUE_HORAIRES`) sont aussi dans `config/config.php`. Les valeurs fournies sont **fictives** :
remplacez-les (ou redéfinissez-les dans `config.local.php`).

### 4. Créer la base et les comptes

```powershell
C:\wamp64\bin\php\php8.3.28\php.exe database/installer.php --demo
```

L'installateur crée la base, toutes les tables (`database/schema.sql`), les 14 nutriments suivis,
les 8 catégories de recettes, le compte du chef et (avec `--demo`) les comptes de démonstration.
Il demande confirmation avant d'effacer une base existante (`--force` pour ne pas la demander,
`--aide` pour toutes les options). Sans `--demo`, il demande l'identité du chef.

### 5. Importer la table Ciqual

1. Téléchargez la **table Ciqual 2025** (ANSES) : fichier `Table Ciqual 2025_FR_2025_11_03.xlsx`,
   sur [ciqual.anses.fr](https://ciqual.anses.fr) ou sur recherche.data.gouv.fr
   (DOI 10.57745/RDMHWY).
2. Ouvrez-la dans Excel ou LibreOffice et enregistrez-la au format **CSV** (séparateur
   point-virgule ou virgule, UTF-8 ou Windows) sous `database/data/ciqual.csv`.
3. Vérifiez la lecture du fichier, sans rien écrire en base, puis importez :

```powershell
C:\wamp64\bin\php\php8.3.28\php.exe database/import_ciqual.php database/data/ciqual.csv --simulation
```

```powershell
C:\wamp64\bin\php\php8.3.28\php.exe database/import_ciqual.php database/data/ciqual.csv
```

Résultat attendu : 3 484 aliments, 12 catégories, 0 avertissement (quelques secondes).

### 6. Charger les recettes algériennes

```powershell
C:\wamp64\bin\php\php8.3.28\php.exe database/seed_recettes_algeriennes.php
```

35 recettes. Le script vérifie chaque aliment Ciqual utilisé (code et nom exact) et s'arrête
si l'un d'eux manque. Il peut être relancé (les recettes sont mises à jour, sans doublon).

### 7. Familles d'allergènes

```powershell
C:\wamp64\bin\php\php8.3.28\php.exe database/seed_allergenes.php
```

Crée les 18 familles d'allergènes et relie chacune à ses aliments (règles de mots-clés appliquées une
seule fois ; le rapport affiché liste les correspondances douteuses à relire). Avec les comptes de
démonstration, ajoute aussi leurs allergies (Lina, M. Cherif, Rachid). Relançable ; `--reinitialiser`
recalcule les liens (sinon, les corrections faites par le chef sont conservées).

### 8. Programmes et suivi de démonstration (facultatif)

```powershell
C:\wamp64\bin\php\php8.3.28\php.exe database/seed_programmes_demo.php
```

Crée des programmes actifs (proposés puis acceptés par le patient), un programme **proposé** à
Rachid (en attente de sa réponse), un programme **à revoir** pour Lina (2 plats signalés et un
commentaire) et des programmes terminés, avec un suivi réaliste des jours passés. Les dates sont
calculées à partir du jour où le script est lancé : relancez-le juste avant une démonstration.

### 9. Ouvrir l'application

<http://localhost/nutrition/> — la **page d'accueil publique** s'affiche ; « Se connecter » mène au
formulaire de connexion (comptes ci-dessous), « S'inscrire » à l'inscription en ligne.
Un utilisateur déjà connecté est envoyé directement vers son espace.

> **Ordre obligatoire** : installateur → import Ciqual → recettes → allergènes → programmes. Chaque script a
> besoin du précédent. `installer.php --force` vide toute la base : il faut ensuite relancer les
> étapes 5 à 7.

## Comptes de démonstration

Mot de passe pour **tous** les comptes : `Demo@2026`

| Rôle | Nom | E-mail |
|---|---|---|
| Nutritionniste chef | Dr Amina Benali | `chef@nutrition.dz` |
| Nutritionniste | Karim Haddad | `k.haddad@nutrition.dz` |
| Nutritionniste | Sarah Meziane | `s.meziane@nutrition.dz` |
| Patiente (de Karim Haddad) | Yasmine Boudiaf | `y.boudiaf@patient.dz` |
| Patient (de Karim Haddad) | Rachid Belkacem | `r.belkacem@patient.dz` |
| Patient (de Sarah Meziane) | Mohamed Cherif | `m.cherif@patient.dz` |
| Patiente (de Sarah Meziane) | Lina Hamidi | `l.hamidi@patient.dz` |
| Patiente (du chef) | Fatima Zohra Mansouri | `f.mansouri@patient.dz` |
| Inscrite en ligne, **en attente** d'un nutritionniste | Nadia Saadi | `n.saadi@patient.dz` |

Ces comptes sont fictifs et réservés à la démonstration.

> **Inscription en ligne pendant une démonstration** : au plus **3 inscriptions par heure** depuis
> un même ordinateur (protection anti-abus, RG23), et le formulaire doit rester affiché au moins
> 3 secondes avant l'envoi.

## Structure du projet

```
nutrition/
├── index.php                 Point d'entrée unique : session, configuration, Router::dispatch()
├── config/config.php         Base de données, URL de base, nom de l'application, mode dev / prod
├── app/
│   ├── demarrage.php         Démarrage commun (web, installateur, tests)
│   ├── Core/                 Noyau : Database (PDO), Router, Controller, Model, Auth, Csrf,
│   │                         Validator, Flash, Format (nombres, unités, dates en français)
│   ├── Models/               Classes métier : Utilisateur → Nutritionniste → NutritionnisteChef,
│   │                         Patient, Aliment, Nutriment, Recette, Ingredient, ApportsNutritionnels,
│   │                         Programme, RepasProgramme, SuiviRepas, TableauDeBord…
│   ├── Controllers/          Un contrôleur par module (RecetteController, ProgrammeController…)
│   └── Views/                layouts/ (public, équipe, patient, connexion), partials/, une vue par module
├── assets/
│   ├── css/app.css           Identité visuelle (variables CSS de Bootstrap), impression
│   ├── js/                   Un fichier par écran interactif (sans bibliothèque)
│   ├── img/logo.svg          Logo (assiette et feuille), aussi utilisé comme icône d'onglet
│   └── vendor/               Bootstrap, Bootstrap Icons, Chart.js (copies locales)
├── database/
│   ├── schema.sql            Création des 20 tables (ré-exécutable)
│   ├── installer.php         Installation en ligne de commande
│   ├── import_ciqual.php     Import de la table Ciqual
│   ├── seed_recettes_algeriennes.php
│   ├── seed_allergenes.php   Familles d'allergènes et leurs aliments (phase 8D)
│   └── seed_programmes_demo.php
├── tests/                    Tests en ligne de commande (sans PHPUnit)
├── deploiement/              Mise en ligne sur InfinityFree : guide LISEZMOI.md, copie du site, modèle de configuration
└── docs/                     Cahier des charges, journal (PROGRESS.md), modèle relationnel, UML
```

Les URL ont la forme `index.php?route=module/action&id=…` ; chaque route et les rôles qui y ont
droit sont écrits dans `app/Core/Router.php`. Les dossiers `app/`, `config/`, `database/`,
`docs/`, `tests/` et `logs/` sont interdits au navigateur (`.htaccess`).

## Lancer les tests

WAMP démarré et installation complète faite (étapes 4 à 8) :

```powershell
C:\wamp64\bin\php\php8.3.28\php.exe tests/lancer_tests.php
```

Le lanceur exécute chaque script `tests/test_*.php` et affiche un bilan (`OK` / `ÉCHEC`) ;
un script peut aussi être lancé seul. Les tests de modèles travaillent dans une transaction
annulée ; les tests HTTP (`test_http_*.php`) interrogent l'application avec curl et suppriment
leurs données de test. Ils couvrent notamment :

- le calcul des apports (exemple du couscous de la fiche, calculé à la main) et les valeurs inconnues ;
- les allergies et exclusions (phase 8D) : suggestions, RG26 à RG28, filtre de la recherche
  comparé au calcul PHP, confirmation obligatoire pour une allergie ;
- les règles de gestion RG01 à RG28, dont toutes les transitions permises et interdites du cycle
  de vie d'un programme (phase 8C) ;
- la recherche par critères (requête SQL comparée au calcul PHP sur toutes les recettes) ;
- les tableaux de bord (comparés au calcul programme par programme) ;
- la sécurité : jetons CSRF, accès refusés (403), cloisonnement entre nutritionnistes et entre
  patients, échappement (XSS), aucune ressource externe ;
- toutes les pages principales (titre, menu actif, fil d'Ariane, aucun texte anglais).

## Documentation

- `docs/CAHIER_DES_CHARGES.md` — spécification fonctionnelle et technique (référence).
- `docs/PROGRESS.md` — journal de réalisation, phase par phase (décisions, tests).
- `docs/modele_relationnel.md` — modèle relationnel et lieu de contrôle de chaque règle.
- `deploiement/LISEZMOI.md` — mise en ligne sur InfinityFree, étape par étape.
- `docs/uml/` — diagrammes UML (sources PlantUML et images).

Données : table de composition nutritionnelle **Ciqual 2025**, © ANSES. Les quantités des
recettes sont des estimations standard, à faire valider par un professionnel.
