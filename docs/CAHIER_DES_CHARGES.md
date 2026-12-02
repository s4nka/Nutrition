# Cahier des charges technique — Application « Nutrition »

> **Intitulé du projet :** Conception et réalisation d'une application web de gestion et d'analyse nutritionnelle des repas alimentaires destinée aux nutritionnistes et à leurs patients.
>
> **Nom provisoire de l'application :** Nutrition
> **Contexte de présentation :** Projet de fin de semestre (S5), soutenance en Algérie — rendu prévu vers février 2027.
> **Statut du document :** version 1.4 (phase 8F) — référence pour toutes les sessions de développement. Toute décision nouvelle doit y être reportée.

---

## 1. Vision du projet

Les tables nutritionnelles expriment les valeurs pour 100 g ou 100 ml d'aliment, alors que les patients mangent des **plats complets** : couscous, chorba, dolma, rechta… L'application **Nutrition** permet à une équipe de nutritionnistes d'une clinique ou d'un cabinet de :

1. gérer une base d'aliments et de leurs valeurs nutritionnelles ;
2. enregistrer des recettes (en priorité des **plats algériens**) et en calculer automatiquement les apports, par recette et par portion ;
3. composer des **programmes alimentaires datés** et personnalisés pour chaque patient ;
4. suivre l'application de ces programmes.

Le patient dispose de son propre espace. Il y consulte ses repas du jour et de la semaine, la composition de chaque plat, et indique les repas réalisés.

**Principe directeur :** d'abord une version de base solide, fidèle à la fiche de proposition. Les fonctionnalités avancées (section 9) ne sont ajoutées qu'une fois cette base terminée et testée.

---

## 2. Acteurs et rôles

| Acteur | Description | Droits principaux |
|---|---|---|
| **Nutritionniste chef** (administrateur) | Responsable de la clinique ou du cabinet. C'est un nutritionniste, avec des droits supplémentaires. | Tout ce que fait un nutritionniste, et en plus : créer, modifier et désactiver les comptes des nutritionnistes ; gérer les catégories et les nutriments suivis ; voir l'ensemble des patients et les réaffecter à un autre nutritionniste ; modifier ou supprimer n'importe quel aliment ou recette ; tableau de bord global de la clinique ; valider ou refuser les inscriptions en ligne (§3.11) ; gérer les familles d'allergènes et leurs aliments (§3.12). |
| **Nutritionniste** | Membre de l'équipe, travaille sous la supervision du chef. | Ajouter des aliments ; créer et gérer ses recettes ; consulter toutes les recettes de la clinique ; gérer **ses** patients ; élaborer des programmes pour **ses** patients et les leur **proposer** (phase 8C : il ne peut jamais les rendre actifs lui-même) ; traiter leurs retours ; consulter leur suivi. |
| **Patient** | Personne suivie par un nutritionniste. Son compte est créé par le nutritionniste, ou par la personne elle-même en s'inscrivant en ligne (§3.11). | Se connecter ; examiner un programme proposé, signaler les plats qui ne lui conviennent pas, puis **l'accepter** (il devient actif) ou demander des modifications (phase 8C) ; consulter son programme actif, ses repas recommandés, leurs ingrédients, quantités et apports ; indiquer les repas réalisés (avec un commentaire facultatif) ; consulter l'historique de ses programmes ; modifier son mot de passe ; déclarer ses allergies et exclusions dans « Mon compte » (§3.12) ; écrire une demande confidentielle au nutritionniste chef (§3.10). Tant que son inscription en ligne n'est pas validée : page d'attente, « Mes demandes » et « Mon compte » seulement. |
| **Visiteur** (phase 8B) | Personne non connectée. | Consulter la page d'accueil publique de la clinique ; s'inscrire en ligne (§3.11). |

**Règles d'accès :**
- Un nutritionniste ne voit **que ses propres patients**. Le chef voit tous les patients.
- Un nutritionniste peut modifier ou supprimer uniquement les aliments et recettes qu'il a créés. Le chef peut tout modifier.
- La bibliothèque de recettes et d'aliments est **partagée** au sein de la clinique.
- Un patient n'accède qu'à ses propres données.
- Le premier compte chef est créé à l'installation (script d'initialisation).

---

## 3. Périmètre fonctionnel — version de base

### 3.1 Authentification et comptes
- Connexion par e-mail et mot de passe, déconnexion.
- Redirection vers le tableau de bord adapté au rôle.
- Changement de mot de passe par l'utilisateur.
- Le chef gère les nutritionnistes : liste, ajout, modification, activation ou désactivation. On désactive un compte au lieu de le supprimer, pour conserver l'historique.
- Le nutritionniste crée le compte de ses patients et leur fixe un mot de passe provisoire.

### 3.2 Gestion des aliments
- Liste paginée avec recherche par nom et filtre par catégorie.
- Fiche aliment : nom, catégorie, unité de référence (100 g ou 100 ml), source (Ciqual ou ajout personnalisé) et valeurs pour chaque nutriment suivi.
- Ajout, modification et suppression. La suppression est impossible si l'aliment est utilisé dans une recette ; un message explicite l'indique.
- **Préchargement de la table Ciqual (ANSES)**, la table française de référence. Elle est gratuite, en français, et sa version de novembre 2025 contient 3 484 aliments. Le préchargement est fait **à l'installation**, en ligne de commande, par le script `database/import_ciqual.php` (cf. §8.1) : ce n'est pas une fonctionnalité de l'interface web, et il n'apparaît donc pas dans les cas d'utilisation. Les nutritionnistes peuvent ensuite ajouter des aliments absents, par exemple des produits locaux.
- Une valeur manquante dans la source (« - », « traces ») est enregistrée comme **inconnue** (NULL), sans être confondue avec 0. Elle est signalée par un indicateur « donnée incomplète » dans les calculs.

### 3.3 Gestion des recettes
- Liste avec recherche, filtre par catégorie (soupe, plat principal, entrée / salade, pain / galette, petit-déjeuner, collation, dessert, boisson) et origine (traditionnelle ou moderne).
- La catégorie est **descriptive** : elle ne limite jamais le type de repas dans lequel la recette peut être planifiée (par exemple, un msemen peut aller au petit-déjeuner ou en collation).
- Fiche recette : nom, catégorie, origine, description, étapes de préparation, temps de préparation, **nombre de portions**, auteur.
- Ingrédients : ajout dynamique de lignes (aliment + quantité en g ou ml), avec recherche d'aliment par saisie (auto-complétion en JavaScript).
- **Calcul automatique** (section 5) :
  - apports totaux de la recette ;
  - apports **par portion** ;
  - détail de la contribution de chaque ingrédient.
- Duplication d'une recette, pour créer facilement une variante.
- **Bibliothèque initiale de plats algériens** (section 8).

### 3.4 Recherche de repas par critères nutritionnels
- Filtres appliqués aux valeurs **par portion** :
  - énergie minimale et maximale ;
  - protéines minimales ;
  - lipides maximaux ;
  - glucides maximaux ;
  - sucres maximaux ;
  - sel maximal ;
  - fibres minimales.
- Combinables avec le nom, la catégorie et l'origine.
- Tri par énergie, protéines ou nom.
- Depuis les résultats : consultation de la fiche ou ajout direct au programme en cours d'édition.
- Précisions de la phase 7 : bornes incluses (« ≤ 600 kcal » garde 600 kcal) ; une valeur **inconnue** (aucune valeur connue pour ce nutriment) ne satisfait aucun critère numérique ; une estimation incomplète est filtrée sur sa valeur partielle et marquée « * ». « Ajouter au programme… » propose les programmes **brouillons, à revoir ou actifs** des patients du nutritionniste (tous pour le chef ; jamais un programme proposé, en lecture seule), une date comprise dans le programme et un type de repas ; la fenêtre « Ajouter une recette » de l'éditeur utilise la même recherche (`Recette::rechercherParCriteres()`).
- Phase 8C : dans ces deux fenêtres, une recette que le patient a déjà signalée porte l'avertissement « Déjà refusé par le patient : trop copieux » (les raisons de tous ses signalements).

### 3.5 Dossiers patients
- Liste des patients du nutritionniste, avec recherche. Le chef voit tous les patients, avec un filtre par nutritionniste.
- Dossier : nom, prénom, sexe, date de naissance (l'âge est calculé), téléphone, e-mail, taille, poids, niveau d'activité, objectif (perte de poids, prise de masse, maintien, rééquilibrage, autre), allergies et exclusions **structurées** (phase 8D, §3.12) complétées par « Autres précisions » (texte libre), notes du nutritionniste.
- Vue dossier : informations, programme actif, programmes en préparation (brouillon, proposé, à revoir), historique des programmes, taux de suivi, et (phase 8C) « Plats refusés par le patient » : chaque plat signalé, sa raison et la date, toutes propositions confondues (conservés même si le programme, jamais accepté, a été supprimé).
- Le chef peut réaffecter un patient à un autre nutritionniste. Le nouveau nutritionniste accède alors à tout le dossier, y compris les programmes passés ; l'ancien n'y a plus accès (RG15).
- Phase 8A : la réaffectation directe demande une **note interne** facultative (visible par le chef seulement). Le dossier (chef et nutritionniste actuel) affiche l'**historique des nutritionnistes** : date, ancien → nouveau, par qui ; jamais le motif d'une demande (RG18).

### 3.6 Programmes alimentaires
- Un programme appartient à un patient et porte : titre, **date de début**, **date de fin**, objectifs journaliers saisis par le nutritionniste (énergie, protéines, glucides, lipides), remarques, et un statut (`brouillon`, `propose`, `a_revoir`, `actif` ou `terminé`) — cycle de vie au §3.6 bis et dans le diagramme d'états `docs/uml/etats_programme.puml`.
- Un seul programme **actif** par patient à la fois. Les programmes passés constituent l'historique.
- **Éditeur de programme :** une grille *jours réels × types de repas* (petit-déjeuner, déjeuner, collation, dîner), affichée semaine par semaine.
  - Chaque case accepte une ou plusieurs recettes différentes, avec un **nombre de portions** pour le patient (1 par défaut, par pas de 0,5). Ajouter une recette déjà présente dans la case augmente ses portions au lieu de créer une seconde ligne (RG16) ; un message l'indique (« Portions mises à jour : 2 portions »).
  - La page d'un programme indique son auteur : « Élaboré par … » (RG15).
  - Les **totaux du jour** sont comparés aux objectifs, avec des barres de progression colorées. Écart relatif = |total − objectif| ÷ objectif : vert jusqu'à 10 % inclus, orange jusqu'à 20 % inclus, rouge au-delà ; sans objectif, ou un jour sans aucun repas, la barre est neutre (décision de la phase 5).
  - Les semaines de la grille sont des blocs de 7 jours à partir de la date de début ; les jours de la dernière semaine situés après la date de fin sont grisés. Un programme dure au plus 365 jours.
  - Un programme **terminé** est conservé tel quel : il s'affiche en lecture seule (ni ses informations ni sa grille ne peuvent changer).
- **Outils de remplissage rapide.** Ils sont indispensables, parce que les programmes utilisent des dates réelles :
  - copier un jour vers un autre ;
  - copier une semaine vers la semaine suivante ;
  - vider un jour.
  - En mode « ajouter », une recette déjà présente dans la case cible n'est pas copiée : elle est ignorée et comptée dans le bilan de la copie (RG16).
  - Un repas que le patient a déjà suivi est **verrouillé** (RG17) : « Vider ce jour » et la copie en mode « remplacer » le conservent, et le bilan l'indique (« 2 repas déjà suivis conservés »).
- Dans l'éditeur, un repas verrouillé s'affiche avec un cadenas et la couleur de son statut de suivi, sans menu d'actions (décision de la phase 5, avant la phase 6).
- Le programme devient visible au patient quand le nutritionniste le **propose** ; il ne devient **actif** que lorsque le patient l'**accepte** (§3.6 bis).

### 3.6 bis Proposition et acceptation d'un programme (phase 8C, demande de l'encadrante)

Le nutritionniste **propose** le programme ; le patient l'examine, peut signaler les plats qui ne lui conviennent pas, et doit l'**accepter** pour qu'il devienne actif. Le nutritionniste ne peut jamais activer un programme lui-même.

| Transition | Qui | Conditions (gardes) | Effet |
|---|---|---|---|
| `brouillon` → `propose` « Proposer au patient » | nutritionniste (ou chef) | au moins 1 repas planifié, date de fin ≥ aujourd'hui, patient actif et affecté, aucun autre programme proposé à ce patient (RG25) | tour + 1, date de proposition ; visible par le patient ; **lecture seule** pour le nutritionniste |
| `propose` → `brouillon` « Retirer la proposition » | nutritionniste (ou chef) | le patient n'a pas encore répondu | de nouveau modifiable ; invisible pour le patient |
| `propose` → `actif` « Accepter le programme » | **patient seulement**, après confirmation | son programme, tour lu = tour actuel, date de fin ≥ aujourd'hui | date d'acceptation (RG24) ; RG09 : son programme actif passe à `terminé` dans la même transaction ; réponse « accepté » enregistrée |
| `propose` → `a_revoir` « Demander des modifications » | patient seulement | au moins un plat signalé ou un commentaire général (2 000 caractères au plus) | réponse « modifications demandées » avec ses plats signalés |
| `a_revoir` → `propose` « Proposer à nouveau » | nutritionniste (ou chef) | mêmes conditions que la première proposition | nouveau tour |
| `actif` → `terminé` | automatique (RG10) ou nutritionniste | inchangé | historique |

- **Données** : `programme.date_proposition`, `programme.date_acceptation` (NULL tant que le patient n'a pas accepté), `programme.numero_tour` (nombre de propositions) ; tables `retour_programme` (une réponse par tour : décision, commentaire, date) et `avis_repas` (plat signalé : motif `n_aime_pas`, `allergie_intolerance`, `difficile_a_preparer`, `trop_copieux` ou `autre`, précision obligatoire pour `autre` ; **instantané** de la recette, de son nom, de la date et du type de repas, pour que l'avis survive au retrait du repas).
- **Signalements en cours** : gardés dans la session du patient (comme un panier) jusqu'à sa réponse ; ils ne valent que pour le tour en cours. S'il accepte avec des plats signalés, ils sont transmis à titre d'information avec la réponse « accepté ».
- **Tour** : le formulaire de réponse renvoie le numéro du tour affiché ; si le nutritionniste a retiré ou reproposé le programme entre-temps, la réponse est refusée (« Ce programme a changé depuis que vous l'avez ouvert : relisez-le avant de répondre »). La mise à jour revérifie le statut et le tour dans la transaction.
- **Patient** : bandeau sur « Aujourd'hui » et « Mon programme » (« Votre nutritionniste vous propose un programme — Consulter », ou « Demande de modifications envoyée ») ; page « Programme proposé » (titre, dates, objectifs, explication, navigation par semaine, chaque repas avec plat, portions et apports, lien vers la fiche du repas, bouton « Ce plat ne me convient pas » avec fenêtre motif + précision ; plats signalés marqués ; en bas « Accepter le programme » — la confirmation nomme le programme actif qui sera terminé — et « Demander des modifications » avec un commentaire général). La fiche d'un repas d'un programme proposé se consulte sans suivi. « Historique » : inchangé (programmes acceptés puis terminés).
- **Nutritionniste** : bandeau d'état dans l'éditeur (« En attente de la réponse du patient depuis le … » / « À revoir : le patient a demandé des modifications ») ; en `a_revoir`, les plats signalés sont mis en évidence dans la grille (icône, raison en info-bulle) et un panneau « Retours du patient » les liste (tour, date, motif, commentaire, « repas retiré depuis ») ; boutons selon le statut (Proposer au patient / Retirer la proposition / Proposer à nouveau) ; « Historique des propositions » (toutes les réponses). Liste des programmes : filtre sur les 5 statuts. Tableaux de bord : « Programmes en attente de réponse » et « Programmes à revoir » (ses patients ; toute la clinique pour le chef).
- Un programme `actif` reste modifiable par le nutritionniste, comme avant (repas suivis verrouillés, RG17) : choix de l'étudiant.

### 3.7 Espace patient
- Page d'accueil « **Aujourd'hui** » : les repas du jour, puis les jours suivants.
- Navigation par jour et par semaine dans le programme actif.
- Examen d'un programme proposé, signalement des plats et réponse (acceptation ou demande de modifications) : §3.6 bis.
- Fiche de chaque repas : nom du plat, portions recommandées, ingrédients avec les quantités **ajustées à sa portion**, apports estimés et étapes de préparation.
- Pour chaque repas passé ou du jour : statut **Réalisé**, **Partiellement** ou **Non réalisé**, avec un commentaire facultatif (par exemple « portion trop grande »).
- Historique des programmes terminés, consultables en lecture seule.
- Interface pensée pour le **téléphone** (responsive), car c'est l'usage principal du patient.
- Précisions de la phase 6 : la barre « Ma journée » compare les apports **prévus** du jour aux objectifs et compte les repas déjà renseignés (« Repas renseignés : 2 / 5 ») ; aucun apport « consommé » n'est calculé. Les repas se renseignent depuis « Aujourd'hui » ou la fiche du repas ; « Mon programme » affiche le statut de chaque repas. Un brouillon n'est jamais visible par le patient (403 par l'URL). Un simple bouton de statut conserve le commentaire déjà saisi.
- Précisions de la phase 8E (motivation, jamais culpabilisante) :
  - salutation selon l'heure (« Bonjour » de 5 h à 12 h, « Bon après-midi » de 12 h à 18 h, « Bonsoir » ensuite) ; anneau « Ma journée » ;
  - **journée complète** = tous les repas prévus du jour marqués « Réalisé » ou « Partiellement » : message « Journée complète, bravo ! » et courte célébration (confettis, moins d'une seconde, supprimée si le système réduit les animations). Tous renseignés avec au moins un « Non réalisé » : « Journée renseignée, merci ! », sans célébration ;
  - **série** (`Patient::calculerSerie()`) : nombre de jours consécutifs complets. Seuls comptent les programmes acceptés (actifs ou terminés), à partir de leur début de suivi (RG24) ; la série continue d'un programme au suivant ; les jours sans repas prévu sont ignorés ; aujourd'hui compte seulement s'il est complet et ne casse jamais la série ; le premier jour passé incomplet l'arrête. Série nulle : « Nouvelle série à partir d'aujourd'hui ! » ;
  - **« Cette semaine »** (`Programme::getBilanSemaine()`) : repas renseignés sur les repas à suivre de toute la semaine du programme (à partir du début du suivi) ;
  - **petit mot du jour** (`Encouragement::duJour()`) : un message parmi 20, fixes, non médicaux (hydratation, plaisir de manger, régularité), jamais sur le poids, les calories ou le régime.

### 3.8 Suivi par le nutritionniste
- Pour chaque programme :
  - **taux d'adhésion** = repas réalisés (un repas partiel compte pour ½) ÷ repas prévus jusqu'à aujourd'hui ;
  - liste des repas non réalisés et des commentaires du patient.
  - Onglet « Suivi » du programme (phase 6) : taux global (anneau Chart.js), taux par semaine commencée (barres), calendrier jours × repas coloré par statut. Conformément à RG13, les repas du jour sans suivi comptent déjà comme non réalisés.
- Tableau de bord du nutritionniste : nombre de patients, programmes actifs, programmes se terminant bientôt, derniers commentaires des patients.
- Tableau de bord du chef : les mêmes indicateurs pour toute la clinique, ventilés par nutritionniste.
- Précisions de la phase 7 : seuls les comptes patients **actifs** sont comptés ; l'**adhérence moyenne** est la moyenne des taux RG13 des programmes actifs, chaque programme comptant autant, en laissant de côté ceux qui n'ont encore aucun repas prévu jusqu'à aujourd'hui (« — » s'il n'y en a aucun) ; « commentaires des 7 derniers jours » = aujourd'hui et les 6 jours précédents ; « se terminant dans les 7 jours » = date de fin entre aujourd'hui et aujourd'hui + 7. Les indicateurs sont calculés par la classe `TableauDeBord`, obtenue par `Nutritionniste::getTableauDeBord()` (redéfinie dans `NutritionnisteChef` : toute la clinique).

### 3.9 Règles de gestion

| N° | Règle |
|---|---|
| RG01 | La quantité d'un ingrédient est toujours exprimée dans l'unité de référence de l'aliment (g ou ml). Aucune conversion g ↔ ml n'est faite. Les aliments Ciqual sont tous exprimés pour 100 g. |
| RG02 | Une recette a au moins 1 ingrédient et au moins 1 portion. Une quantité est strictement positive. |
| RG03 | Un même aliment n'apparaît qu'une seule fois dans une recette. On augmente la quantité au lieu de dupliquer la ligne. |
| RG04 | Un aliment utilisé dans une recette ne peut pas être supprimé. |
| RG05 | Une recette utilisée dans un programme ne peut pas être supprimée. |
| RG06 | Les comptes (nutritionnistes, patients) ne sont jamais supprimés, seulement désactivés. Un compte désactivé ne peut plus se connecter. |
| RG07 | Un patient est rattaché à **au plus un** nutritionniste à la fois. Il n'en a aucun seulement pendant que son inscription en ligne est en attente ou après son refus (RG22). |
| RG08 | La date de fin d'un programme est supérieure ou égale à sa date de début. Un repas planifié a une date comprise entre ces deux dates. |
| RG09 | Un patient a au plus un programme `actif`. Un programme devient actif **uniquement quand le patient l'accepte** (§3.6 bis) ; s'il a déjà un programme actif, la confirmation le lui indique et l'ancien passe à `terminé` dans la même transaction. |
| RG10 | Un programme **actif** dont la date de fin est dépassée passe automatiquement à `terminé`. (Un programme proposé dont la date de fin est dépassée ne peut plus être accepté : le nutritionniste retire la proposition et modifie les dates.) |
| RG11 | Seul un programme **jamais accepté** peut être supprimé : `brouillon` (y compris une proposition retirée) ou `a_revoir` ; un programme `propose` doit d'abord être retiré. Un programme `actif` ou `terminé` est conservé pour l'historique. Les réponses du patient sont conservées. |
| RG12 | Le patient ne peut renseigner le suivi que pour les repas dont la date est comprise entre le **jour de l'acceptation** (RG24, ou la date de début si elle est postérieure) et aujourd'hui inclus. Il peut modifier ce suivi tant que le programme est actif. |
| RG13 | Taux d'adhésion = (nb réalisés + 0,5 × nb partiels) ÷ nb de repas planifiés de **max(date de début, date d'acceptation)** jusqu'à aujourd'hui inclus (RG24). Un repas sans suivi compte comme non réalisé. Le taux vaut 0 % s'il n'y a encore aucun repas planifié dans cette période. |
| RG14 | Le nombre de portions d'un repas planifié est compris entre 0,5 et 5, par pas de 0,5. |
| RG15 | L'accès aux données d'un patient (dossier, programme actif, programmes passés, suivi) est décidé par son nutritionniste **actuel** (`patient.nutritionniste_id`), jamais par l'auteur d'un programme (`programme.nutritionniste_id`). Ce dernier est conservé pour la traçabilité et affiché « Élaboré par … » sur les pages du programme. Après une réaffectation, l'ancien nutritionniste perd tout accès à ce patient (403). Le chef garde l'accès à tout. |
| RG16 | Une recette apparaît au plus une fois par case (même programme, même date, même type de repas). Ajouter une recette déjà présente dans la case augmente ses portions (somme, plafonnée à 5 selon RG14) et l'interface affiche « Portions mises à jour : N portions ». Lors d'une copie de jour ou de semaine en mode « ajouter », une recette déjà présente dans la case cible est ignorée et comptée dans le bilan de la copie. |
| RG17 | Un repas planifié qui a déjà un suivi (`suivi_repas`) est **verrouillé** : il ne peut plus être retiré, ses portions et sa remarque ne peuvent plus changer (y compris par l'ajout de la même recette dans sa case, RG16), et il n'est ni effacé par « Vider ce jour » ni remplacé par une copie en mode « remplacer ». Les repas verrouillés sont ignorés et comptés dans le bilan (« 2 repas déjà suivis conservés »). Les points d'accès JSON de l'éditeur répondent 422 avec un message en français s'ils sont appelés sur un repas verrouillé. |
| RG18 | **Confidentialité des demandes** : une demande n'est visible que par le patient qui l'a écrite et par le chef. Les nutritionnistes ne voient jamais les demandes, même celles de leurs propres patients (403 sur toutes les adresses des demandes). Après une réaffectation, l'ancien nutritionniste perd seulement l'accès (RG15) ; le dossier montre l'historique des nutritionnistes **sans** le motif, la réponse, la note interne ni l'origine (demande ou décision directe). |
| RG19 | Un patient a au plus **une** demande de changement de nutritionniste en attente. Le motif d'une demande contient au moins 20 caractères (2 000 au plus). Le nutritionniste souhaité (facultatif, changement seulement) est actif et différent du nutritionniste actuel. |
| RG20 | Refuser une demande exige une réponse au patient. Accepter une demande de changement réaffecte le patient (RG07, RG15) **dans la même transaction** que la mise à jour de la demande et l'écriture de l'historique ; le chef choisit le nouveau nutritionniste (présélection : le souhait du patient). Accepter un signalement ou une autre demande ne réaffecte pas (réponse facultative ; un signalement accepté s'affiche « Prise en compte »). |

| RG21 | L'inscription en ligne est réservée aux personnes **majeures** (18 ans et plus le jour de l'inscription). Un mineur est inscrit à la clinique par un nutritionniste ; le formulaire l'explique et donne le téléphone de la clinique. |
| RG22 | Une personne inscrite en ligne n'a **pas de nutritionniste** tant que le chef n'en a pas choisi un (`patient.nutritionniste_id` NULL). L'inscription crée, dans **une** transaction, les lignes `utilisateur` et `patient` (avec la date du consentement) et une `demande` de type `inscription` (nutritionniste souhaité facultatif, motif facultatif). Le chef la valide en choisissant le nutritionniste (présélection : le souhait), ce qui écrit la première ligne d'`affectation` avec la décision (logique de RG20), ou la refuse avec une réponse obligatoire (compte conservé, en consultation). Pendant l'attente : aucun nutritionniste ne voit le dossier (RG15 : `peutGererPatient()` faux), aucun programme ne peut être créé, le patient n'écrit pas de nouvelle demande, et l'affectation directe par le chef est remplacée par la validation de l'inscription. |
| RG23 | Protections de l'inscription en ligne, sans serveur de courrier : champ piège invisible (rempli = refus) ; formulaire refusé s'il est envoyé moins de **3 secondes** après son affichage (heure gardée en session) ; au plus **3 inscriptions par heure** et par adresse IP (comptées sur `demande.adresse_ip`) ; e-mail unique, avec un message clair. |
| RG24 | La **date d'acceptation** du programme par le patient est enregistrée (`programme.date_acceptation`). Les repas datés d'**avant** ce jour ne comptent pas dans l'adhésion (RG13) et ne peuvent pas être suivis (RG12) ; ils sont affichés « Avant l'acceptation ». La base refuse un programme `actif` ou `terminé` sans date d'acceptation (contrainte CHECK). |
| RG25 | Un patient a au plus **un** programme `propose` à la fois. Le patient répond au tour qu'il a lu : une réponse à un tour périmé (proposition retirée ou reproposée entre-temps) est refusée. Une réponse par tour (`UNIQUE(programme_id, numero_tour)`). |
| RG26 | (phase 8D) Une exclusion d'une **famille** d'allergènes s'applique à **chaque aliment lié à la famille** (table `allergene_aliment`). Les liens sont enregistrés : aucun mot-clé n'est utilisé pendant le fonctionnement de l'application. |
| RG27 | (phase 8D) Le nutritionniste est **averti**, jamais bloqué en silence, quand une recette contient un aliment exclu pour le patient (grille, fenêtre d'ajout, « Ajouter au programme… », fiche recette, copies, proposition). Pour le niveau `allergie`, l'ajout d'un repas exige une **confirmation explicite** dans une fenêtre rouge qui nomme l'aliment et l'allergie, et la proposition du programme exige la case « J'ai vérifié ces repas » ; ces deux confirmations sont vérifiées par le serveur. |
| RG28 | (phase 8D) Les exclusions sont des **données de santé** : mêmes règles d'accès que le dossier du patient (le patient lui-même, son nutritionniste actuel, le chef ; sinon 403). Dans « Mon compte », le patient ne modifie que les exclusions qu'il a déclarées ; celles déclarées par l'équipe lui sont montrées verrouillées. |

### 3.10 Demandes des patients au nutritionniste chef (phase 8A, demande de l'encadrante)

La confiance entre le patient et son nutritionniste compte beaucoup dans un suivi nutritionnel. Le patient peut donc écrire au chef, en toute confidentialité :
- **Types** : changement de nutritionniste (avec un nutritionniste souhaité facultatif), signalement d'un problème, autre demande. Le type `inscription` (phase 8B, §3.11) est écrit automatiquement par l'inscription en ligne ; le patient ne le choisit jamais.
- **Statuts** : en attente, acceptée (« Prise en compte » pour un signalement), refusée.
- **Espace patient** : entrée « Demandes » dans la navigation du bas (5 entrées, vérifiée à 375 et 320 px) et lien depuis « Mon compte » ; liste de ses demandes avec le statut et la réponse du chef ; formulaire « Nouvelle demande » (explication de la suite et de la confidentialité).
- **Chef** : menu « Demandes » avec un badge (nombre en attente) ; liste filtrable (statut, type ; en attente d'abord, la plus ancienne en premier) ; page d'une demande (identité, nutritionniste actuel, motif, demandes précédentes, historique des nutritionnistes) avec « Accepter et réaffecter », « Accepter » et « Refuser », chacun confirmé dans une fenêtre ; indicateur « Demandes en attente » sur son tableau de bord.
- **Historique des nutritionnistes** (table `affectation`) : une ligne à la création du patient, puis une ligne à **chaque** réaffectation (demande acceptée ou décision directe du chef), écrite dans la même transaction que la modification de `patient.nutritionniste_id`.
- Une réaffectation directe pendant qu'une demande de changement est en attente laisse la demande en attente (le dossier et la fenêtre « Réaffecter » le signalent au chef).
- Le patient ne peut pas annuler une demande (non demandé ; ajout possible plus tard).

### 3.11 Page d'accueil publique et inscription en ligne (phase 8B, demande de l'encadrante)

- **Page d'accueil** (`accueil/index`, publique ; `index.php` sans route l'affiche aux visiteurs et renvoie les utilisateurs connectés vers leur page d'accueil) : barre avec le logo, le nom de la clinique (`APP_NAME`) et les boutons « Se connecter » / « S'inscrire » ; présentation et promesse ; « Nos services » (4 cartes) ; « Comment ça marche » (3 étapes) ; « Notre équipe » (nutritionnistes **actifs** : nom, titre, spécialité — jamais d'e-mail ni de téléphone) ; « Horaires et contact » (constantes `CLINIQUE_*` de `config/config.php`, valeurs fictives) ; pied de page. Même identité visuelle, mobile d'abord, aucune ressource externe ni photo.
- **Inscription** (`inscription/formulaire`, `inscription/enregistrer`, publiques) : nom, prénom, sexe, date de naissance, téléphone (**obligatoire** : seul moyen de contacter la personne sans serveur de courrier), e-mail, mot de passe et confirmation (mêmes règles que « Mon compte »), nutritionniste souhaité (facultatif, « Sans préférence » par défaut), motif de consultation (facultatif), case de consentement **obligatoire** (loi n° 18-07). Règles RG21 à RG23.
- **Après l'inscription** : connexion automatique et page « Bienvenue » (`patient/bienvenue`) : inscription en cours de traitement, étapes suivantes, coordonnées de la clinique ; après un refus, la réponse du chef. La navigation du patient se limite à Bienvenue, Demandes et Mon compte ; « Aujourd'hui », « Mon programme », « Historique » et la fiche d'un repas renvoient vers cette page, le suivi JSON répond 403. Dès qu'un nutritionniste est attribué, l'espace patient habituel s'ouvre (état vide « Aucun programme pour l'instant »).
- **Chef** : les inscriptions apparaissent dans « Demandes » (badge « Inscription », filtre par type, « dont N inscriptions » sur le tableau de bord) ; « Tous les patients » a un filtre « En attente d'affectation » (badges « Inscription en attente » / « Inscription refusée ») ; le dossier affiche « Traiter l'inscription », le consentement daté, et « À compléter lors de la première consultation » pour chaque information de santé vide (pour tous les dossiers). Après un refus, le chef peut encore affecter directement la personne.
- **Tableaux de bord** : les patients en attente d'affectation ne sont pas des patients « suivis » (non comptés).
- **Phase 8F — page d'accueil interactive** : démonstration « Composez votre assiette » (plat au choix parmi la bibliothèque, 0,5 à 3 portions, énergie et macronutriments animés, anneau de la part des kcal) ; « Du plat aux chiffres » (le calcul réel de la recette de couscous en 4 étapes au défilement) ; « Ce que fait l'application » (7 miniatures animées en HTML/CSS) ; bandeau des plats analysés (kcal par portion) ; téléphone et ordinateur dessinés en CSS ; « Nos services », « Comment ça marche », équipe, 8 questions fréquentes, horaires et contact, appel final. **Aucun avis, note ni témoignage** : seulement des nombres lus en base. Point d'accès public **`accueil/plats-json`** (GET) : pour chaque recette de la bibliothèque partagée, nom, catégorie, origine, nombre de portions, apports par portion (énergie, protéines, glucides, lipides), part des kcal (coefficients d'Atwater 4 / 4 / 9) et indicateur « estimation incomplète » — jamais l'auteur ni une donnée de patient ; mis en cache 10 minutes (`App\Core\CacheFichier`, dossier `cache/` interdit au web). Le JavaScript ne fait que multiplier par le nombre de portions choisi.

### 3.12 Allergies et exclusions structurées (phase 8D, évolution n° 3 du §9, étendue)

- **Ce qu'on peut exclure** : une **famille d'allergènes** (table `allergene` : les 14 allergènes majeurs du règlement (UE) n° 1169/2011, annexe II, marqués « majeur » — gluten, crustacés, œufs, poissons, arachides, soja, lait, fruits à coque, céleri, moutarde, graines de sésame, anhydride sulfureux et sulfites, lupin, mollusques — et des familles « courantes » : noix de coco, kiwi, fraise, tomate), ou un **aliment** seul (Ciqual ou personnalisé).
- **Niveaux** : `allergie` (rouge), `intolerance` (orange), `aversion` (gris), avec une précision facultative (150 caractères, ex. « réaction sévère »).
- **Saisie par étiquettes** (`assets/js/saisie-etiquettes.js`, composant réutilisable) : suggestions après 2 lettres (200 ms), insensibles aux accents et à la casse, familles d'abord (badge « Allergène majeur » ou « Famille », recherche aussi sur leurs synonymes) puis aliments, 10 au plus, sans les éléments déjà choisis. Une suggestion choisie devient une étiquette (niveau « allergie » par défaut) ; un clic ouvre une petite fenêtre (niveau, précision) ; ✕ la retire avec « Annuler » pendant 5 s. Clavier : ↑ ↓, Entrée, Échap, Retour arrière (dernière étiquette). Rien n'est enregistré avant l'envoi du formulaire (champs cachés, jeton CSRF, validation serveur). Point d'accès `exclusions/suggestions-json` : utilisateurs connectés et visiteur ayant ouvert le formulaire d'inscription ; il ne renvoie que l'identifiant, le type, le nom et le badge.
- **Où** : formulaire du dossier (nutritionniste) ; dossier (étiquettes groupées par niveau dans l'encadré d'alerte, « déclarée par le patient » / « par Dr … ») ; inscription en ligne (section facultative « Allergies ou intolérances connues », enregistrée dans la transaction de l'inscription) ; « Mon compte » du patient. Le texte libre `patient.allergies` reste, sous le nom « Autres précisions (texte libre) ».
- **Familles (chef, Administration → Allergènes)** : liste, ajout, renommage, synonymes, type ; aliments de la famille (liste paginée et filtrable, ajout par auto-complétion, retrait) ; « Proposer des aliments par mot-clé » : aperçu des aliments trouvés, que le chef coche avant de les ajouter. Une famille déclarée par un patient ne peut pas être supprimée ; un aliment exclu par un patient non plus (extension de RG04).
- **Pré-remplissage** : `database/seed_allergenes.php` relie chaque famille à ses aliments par des règles de mots-clés (inclusion, exclusion des faux amis comme « laitue » ou « noix de coco », correspondances douteuses signalées) et affiche un rapport à relire (journal PROGRESS.md, phase 8D).
- **Avertissements (RG27)** : badge « Contient : Amande (Fruits à coque) — allergie de Lina » dans la grille et la fenêtre d'ajout ; fenêtre rouge pour une allergie ; avertissement dans « Ajouter au programme… » ; fiche recette ouverte depuis la grille (`recettes/voir&id=…&patient=…`) avec les ingrédients concernés ; bilan des copies (« N repas contiennent une exclusion du patient ») ; avant « Proposer au patient », tableau des repas en conflit (date, repas, plat, aliment, niveau). Côté patient : avertissement sur la carte et la fiche d'un repas (« Ce plat contient « Lait » : parlez-en à votre nutritionniste »), y compris dans un programme proposé.
- **Filtre** : « Exclure les recettes contenant les exclusions de ce patient » dans la fenêtre d'ajout de l'éditeur et dans « Rechercher un repas » quand un programme est choisi (cochée par défaut ; tous les niveaux).
- **Performance** : `PatientExclusion::conflitsPourRecettes(patients, recettes)` calcule en **une requête** les aliments exclus contenus dans un ensemble de recettes, pour un ou plusieurs patients ; le filtre de la recherche utilise la même jointure.

---

## 4. Nutriments suivis

Liste stockée en base (table `nutriment`), donc modifiable par le chef sans changer le code.

| Code | Nutriment | Unité | Affichage |
|---|---|---|---|
| `energie` | Énergie | kcal | principal |
| `proteines` | Protéines | g | principal |
| `glucides` | Glucides | g | principal |
| `sucres` | dont sucres | g | principal |
| `lipides` | Lipides | g | principal |
| `ags` | dont acides gras saturés | g | principal |
| `fibres` | Fibres alimentaires | g | principal |
| `sel` | Sel | g | principal |
| `calcium` | Calcium | mg | secondaire |
| `fer` | Fer | mg | secondaire |
| `magnesium` | Magnésium | mg | secondaire |
| `potassium` | Potassium | mg | secondaire |
| `vit_c` | Vitamine C | mg | secondaire |
| `vit_d` | Vitamine D | µg | secondaire |

Les nutriments *principaux* apparaissent partout : listes, programmes, espace patient. Les *secondaires* apparaissent dans les fiches détaillées.

Tous ces nutriments existent dans la table Ciqual.

---

## 5. Règles de calcul

Toutes les quantités sont exprimées en **poids cru, partie comestible**, comme dans la fiche de proposition (exemple : « Semoule 200 g »). L'interface le rappelle à la saisie.

Pour un nutriment *n* :

```
Apport d'un ingrédient    = valeur_n_pour_100 × quantité / 100
Apport total de la recette = Σ apports des ingrédients
Apport d'une portion      = apport total / nombre_de_portions_de_la_recette
Apport d'un repas planifié = apport d'une portion × portions_prévues_pour_le_patient
Apport d'une journée      = Σ apports des repas planifiés ce jour-là
```

**Exemple de la fiche (couscous, 2 portions).** L'application additionne les apports de la semoule (200 g), des carottes (100 g), des courgettes (100 g), des pois chiches (50 g) et de la viande (150 g). Elle divise ensuite le total par 2.

**Règles complémentaires :**
- Une valeur inconnue (NULL) compte pour 0 dans la somme. Le résultat porte alors la mention « estimation incomplète », avec la liste des ingrédients concernés.
- Les arrondis ne sont faits **qu'à l'affichage** : énergie à l'unité, grammes à 0,1, mg et µg à 0,1. Les calculs restent en précision complète.
- Saisie des nombres : la virgule et le point sont acceptés (`12,5` = `12.5`).
- Les calculs sont faits à la volée (requêtes SQL agrégées et classe `ApportsNutritionnels`). Aucune valeur calculée n'est stockée en double.

---

## 6. Architecture technique

### 6.1 Environnement
- **Serveur local :** WAMP (Apache + PHP + MySQL). Version de PHP à vérifier ; cible PHP 8.x.
- **Back-end :** PHP **orienté objet (POO)**, sans framework, sans dépendance obligatoire à Composer.
- **Base de données :** MySQL (moteur InnoDB, encodage `utf8mb4`), avec clés étrangères. Les requêtes doivent aussi fonctionner avec **MariaDB** (hébergement en ligne) : aucune syntaxe propre à MySQL 8.
- **Front-end :** HTML5, CSS3, JavaScript (vanilla), **Bootstrap 5** et Bootstrap Icons.
- **Bibliothèques front copiées en local** dans `assets/vendor/`, sans CDN, pour que l'application fonctionne **sans Internet le jour de la soutenance**.
- **Modélisation :** UML.
- **Langue :** interface **entièrement en français**. Dates au format `jj/mm/aaaa` et nombres au format français (`12,5 g`).

### 6.2 Organisation MVC

```
nutrition/
├── index.php                  # Point d'entrée unique (contrôleur frontal)
├── .htaccess
├── config/
│   └── config.php             # Paramètres BD, URL de base, constantes
├── app/
│   ├── Core/                  # Classes techniques
│   │   ├── Database.php       # Connexion PDO (singleton)
│   │   ├── Router.php         # Routage ?route=module/action
│   │   ├── Controller.php     # Contrôleur de base abstrait (rendu, redirection, contrôle d'accès)
│   │   ├── Model.php          # Modèle de base abstrait
│   │   ├── Auth.php           # Session, utilisateur connecté, rôles
│   │   ├── Csrf.php           # Jetons anti-CSRF
│   │   ├── Validator.php      # Validation des formulaires
│   │   ├── Flash.php          # Messages de confirmation et d'erreur
│   │   └── Format.php         # Affichage des nombres, unités et dates en français
│   ├── Models/                # Classes métier (cf. 6.3)
│   ├── Controllers/           # Un contrôleur par module
│   └── Views/
│       ├── layouts/           # Gabarits : nutritionniste, patient, connexion
│       ├── partials/          # Navigation, messages, pagination…
│       └── <module>/          # Vues par module
├── assets/
│   ├── css/  js/  img/
│   └── vendor/                # Bootstrap, icônes, Chart.js (local)
├── database/
│   ├── schema.sql             # Création des tables
│   ├── installer.php          # Installation en ligne de commande : schéma, données de base, compte chef (option --demo : données de démonstration)
│   ├── nutrition_demo.sql     # Sauvegarde complète pour la soutenance (phase 9)
│   ├── import_ciqual.php      # Script d'import de la table Ciqual
│   ├── seed_recettes_algeriennes.php
│   ├── seed_allergenes.php        # Familles d'allergènes et leurs aliments (phase 8D)
│   └── seed_programmes_demo.php   # Programmes de démonstration (après les recettes)
├── tests/                     # Scripts de test en ligne de commande
├── deploiement/               # Mise en ligne (InfinityFree) : guide, copie du site, modèle de config.local.php
└── docs/
    ├── CAHIER_DES_CHARGES.md
    ├── PROMPTS.md             # Prompts de réalisation, phase par phase
    ├── PROGRESS.md            # Journal de bord du développement
    └── uml/                   # Sources et images des diagrammes
```

- Les URL ont la forme `index.php?route=recettes/modifier&id=12`. Ce routage marche sur WAMP sans configuration Apache particulière.
- Les dossiers `app/`, `config/`, `database/`, `docs/` et `tests/` sont protégés par `.htaccess` (`Require all denied`).
- Les classes sont chargées automatiquement avec `spl_autoload_register`.

### 6.3 Classes métier (base du diagramme de classes)

- **`Utilisateur`** (abstraite) : id, nom, prénom, e-mail, mot de passe haché, rôle, actif. Méthodes : `seConnecter()`, `changerMotDePasse()`…
  - **`Nutritionniste`** hérite de `Utilisateur` : téléphone, spécialité. Méthodes : `getPatients()`, `creerPatient()`, `creerProgramme()`…
    - **`NutritionnisteChef`** hérite de `Nutritionniste`. Méthodes : `ajouterNutritionniste()`, `desactiverCompte()`, `reaffecterPatient()`…
  - **`Patient`** hérite de `Utilisateur` : sexe, date de naissance, taille, poids, activité, objectif, allergies, notes. Méthodes : `getAge()`, `getProgrammeActif()`, `getHistorique()`, `calculerSerie()` et `compterSerie()` (phase 8E)…
- **`CategorieAliment`**, **`Aliment`** : valeurs nutritionnelles pour 100.
- **`Nutriment`** : code, nom, unité, principal.
- **`Recette`**, **`CategorieRecette`**, **`Ingredient`** (association Recette–Aliment, avec la quantité). Méthodes clés : `Recette::calculerApports()` et `Recette::calculerApportsParPortion()`.
- **`ApportsNutritionnels`** : objet-valeur qui contient les valeurs par nutriment. Méthodes : `ajouter()`, `multiplier()`, `diviser()`, `estComplet()`. Il est utilisé pour les ingrédients, les recettes, les repas et les journées.
- **`Programme`** : patient, nutritionniste, dates, objectifs, statut, date de proposition, date d'acceptation, numéro du tour. Méthodes : `getRepasDuJour()`, `calculerApportsJour()`, `calculerTauxAdhesion()`, `copierJour()`, `copierSemaine()`, et (phase 8C, à la place de `activer()`) `proposer()`, `retirerProposition()`, `accepter(Patient, tour, avis)`, `demanderModifications(Patient, tour, commentaire, avis)`, `getDebutSuivi()` (RG24), `getBilanSemaine()` (phase 8E).
- **`RetourProgramme`** (phase 8C) : réponse du patient à un tour (décision, commentaire, date) et ses avis. Méthodes : `enregistrer()` (dans la transaction de `accepter()` / `demanderModifications()`), `pourProgramme()`, `getAvisParRepas()`.
- **`AvisRepas`** (phase 8C) : plat signalé, avec l'instantané du repas et le motif. Méthodes : `depuisRepas()`, `erreurMotif()`, `enregistrer()`, `pourPatient()`, `recettesRefuseesPar()`.
- **`RepasProgramme`** : date, type de repas, recette, portions.
- **`SuiviRepas`** : statut (réalisé, partiel, non réalisé), commentaire, date de saisie. Méthode `estFait()` (phase 8E : réalisé ou partiel).
- **`Encouragement`** (phase 8E, non persistante) : liste fixe de 20 messages positifs et `duJour(date)`.
- **`Vitrine`** (phase 8F, non persistante) : données publiques de la page d'accueil. Méthodes : `plats()`, `resume(Recette)` (aussi pour l'aperçu d'une recette dans l'application), `detailCalcul(nom)`, `repartitionMacros()`, `regrouperIngredients()`, `nomCourt()`.
- **`IllustrationPlat`** (phase 8F) : choisit le dessin SVG d'un plat (`assets/img/plats/`) d'après son nom, sinon sa catégorie. Méthodes : `pour()`, `fichier()`.
- `Utilisateur` (phase 8F) : `aVuLeTour()`, `marquerTourVu()` (visite guidée du patient, une seule fois). Classe technique `App\Core\CacheFichier` : `obtenir(clé, durée, calcul)`, `oublier()`.
- **`TableauDeBord`** (ajoutée en phase 7, non persistante) : indicateurs du tableau de bord pour un périmètre (les patients d'un nutritionniste, ou toute la clinique).
- **`Demande`** (phase 8A) : type, motif, nutritionniste souhaité, statut, réponse, chef qui l'a traitée, dates. Méthodes : `valider()`, `creer()` (RG19), `enregistrerTraitement()`, `getLibelleStatut()`. Traitée par `NutritionnisteChef::accepterDemande()` / `refuserDemande()` (RG20).
- **`Allergene`** (phase 8D) : famille d'allergènes (nom, synonymes, type). Méthodes : `lister()`, `valider()`, `enregistrer()`, `getAliments()`, `ajouterAliment()`, `ajouterAliments()`, `retirerAliment()`, `proposerAlimentsParMotCle()`, `supprimer()`.
- **`PatientExclusion`** (phase 8D) : exclusion d'un patient (famille ou aliment, niveau, précision, déclarant). Méthodes : `pourPatient()`, `suggestions()`, `depuisSaisie()`, `synchroniser()`, `conflitsPourRecettes()` (une requête), `versEtiquette()`. Utilisée par `Patient::getExclusions()`, `Programme::getRepasEnConflit()` et le filtre de `Recette::rechercherParCriteres()`.
- **`ConflitExclusion`** (phase 8D, non persistante) : une recette contient un aliment exclu par un patient. Méthodes : `getTexte()`, `getTextePatient()`, `niveauLePlusGrave()`, `contientAllergie()`.
- **`Affectation`** (phase 8A) : une ligne de l'historique des nutritionnistes (ancien, nouveau, date, auteur, demande d'origine, note interne). Écrite par `Patient::creer()` et `Patient::reaffecter()`.
- **`Inscription`** (phase 8B, non persistante) : données du formulaire public. Méthodes : `valider()` (RG21, RG23, champs, consentement), `enregistrer()` (RG22 : `Patient::inscrire()` + `Demande::creerInscription()` dans une transaction).

**Conventions :**
- Noms de classes, méthodes et attributs **en français**, pour qu'ils correspondent aux diagrammes UML et au mémoire.
- `declare(strict_types=1)`, attributs `private` ou `protected` avec accesseurs, typage des paramètres et des retours.
- Code commenté en français, docblocks sur chaque classe et chaque méthode publique.

### 6.4 Schéma de base de données (prévisionnel)

| Table | Champs principaux |
|---|---|
| `utilisateur` | id, nom, prenom, email (unique), mot_de_passe, role (`chef`, `nutritionniste`, `patient`), actif, date_creation, derniere_connexion, tour_vu_le (8F : visite guidée vue ou passée, NULL = à montrer) |
| `nutritionniste` | utilisateur_id (PK, FK), telephone, specialite |
| `patient` | utilisateur_id (PK, FK), nutritionniste_id (FK, NULL pendant une inscription en ligne : RG22), sexe, date_naissance, telephone, taille_cm, poids_kg, niveau_activite, objectif, allergies (« Autres précisions », texte libre), notes, date_consentement (8B) |
| `categorie_aliment` | id, nom |
| `aliment` | id, nom, categorie_id, unite (`g`, `ml`), source (`ciqual`, `personnalise`), code_ciqual, remarque (origine des valeurs pour un aliment personnalisé), cree_par (FK utilisateur), date_creation |
| `nutriment` | id, code, nom, unite, principal, ordre |
| `aliment_nutriment` | aliment_id, nutriment_id (PK composée), valeur_pour_100 (NULL = inconnue) |
| `categorie_recette` | id, nom |
| `recette` | id, nom, categorie_id, origine (`traditionnelle`, `moderne`), description, instructions, nb_portions, temps_preparation, auteur_id, date_creation, date_modification |
| `ingredient` | id, recette_id, aliment_id, quantite, ordre |
| `programme` | id, patient_id, nutritionniste_id, titre, date_debut, date_fin, objectif_energie, objectif_proteines, objectif_glucides, objectif_lipides, statut (`brouillon`, `propose`, `a_revoir`, `actif`, `termine`), remarques, date_creation, date_proposition, date_acceptation, numero_tour (8C) |
| `repas_programme` | id, programme_id, date_repas, type_repas (`petit_dejeuner`, `dejeuner`, `collation`, `diner`), recette_id, nb_portions, remarque — UNIQUE(programme_id, date_repas, type_repas, recette_id) (RG16) |
| `suivi_repas` | id, repas_programme_id (unique), statut (`realise`, `partiel`, `non_realise`), commentaire, date_saisie |
| `demande` (8A) | id, patient_id, type (`changement_nutritionniste`, `signalement`, `autre`, `inscription` en 8B), motif, nutritionniste_souhaite_id, statut (`en_attente`, `acceptee`, `refusee`), reponse, traitee_par, date_creation, date_traitement, adresse_ip (8B, inscriptions seulement : RG23) |
| `affectation` (8A) | id, patient_id, ancien_nutritionniste_id (NULL à la création), nouveau_nutritionniste_id, date_affectation, effectuee_par, demande_id (NULL = décision directe), note (note interne du chef) |
| `retour_programme` (8C) | id, patient_id, programme_id (NULL si le programme a été supprimé : ON DELETE SET NULL), numero_tour, decision (`accepte`, `modifications_demandees`), commentaire, date_retour — UNIQUE(programme_id, numero_tour) |
| `allergene` (8D) | id, nom (unique), synonymes, type (`majeur`, `courant`), date_creation |
| `allergene_aliment` (8D) | allergene_id, aliment_id (PK composée, CASCADE des deux côtés) |
| `patient_exclusion` (8D) | id, patient_id, allergene_id (NULL), aliment_id (NULL) — exactement un des deux (CHECK), niveau (`allergie`, `intolerance`, `aversion`), precision_exclusion (« precision » est un mot réservé), declaree_par (FK utilisateur), date_ajout — UNIQUE(patient_id, allergene_id) et UNIQUE(patient_id, aliment_id) |
| `avis_repas` (8C) | id, retour_id (CASCADE), repas_programme_id (NULL, ON DELETE SET NULL), recette_id (NULL, SET NULL), recette_nom, date_repas, type_repas (instantané), motif, precision_motif (obligatoire pour `autre` ; « precision » est un mot réservé de MySQL) |

---

### 6.5 Charte graphique et animations (phase 8E)

**Principe :** une interface vivante et chaleureuse, jamais enfantine ni culpabilisante. Tout est fait en CSS (variables, transitions, `@keyframes`) et en petit JavaScript sans bibliothèque (`IntersectionObserver`, `requestAnimationFrame`). Aucune ressource externe, aucune photo : illustrations SVG originales et formes CSS.

**Jetons de design** (`assets/css/app.css`, §1) :

| Famille | Valeurs |
|---|---|
| Identité | vert `#2E7D5B` (profond `#1F5E45`, clair `#E7F3EC`), safran `#E8A33D` (texte ambré `#9A6214`, 5,1:1) |
| Types de repas | petit-déjeuner abricot `#F4A259`, déjeuner menthe `#2A9D8F`, collation corail `#E07A5F`, dîner indigo `#6C7BD0` ; chacun avec un fond teinté et une couleur de texte AA |
| Statuts du suivi | réalisé vert, partiel safran, non réalisé `#C0392B`, sans suivi gris — toujours accompagnés d'un texte et d'une icône |
| Dégradés | primaire (vert vif → vert profond), safran, « aube » (crème → vert pâle) pour les fonds |
| Typographie | Nunito variable (SIL OFL, `assets/vendor/fonts/nunito/`, 2 sous-ensembles woff2 = 75 Ko) ; titres 800–900, texte 500 |
| Rayons | 10, 16 et 24 px, pilules |
| Élévation | 4 ombres douces teintées de vert (`--ombre-1` à `--ombre-3`) |
| Mouvement | durées 150 / 250 / 400 ms ; courbes `--courbe-sortie` (0.22, 1, 0.36, 1), `--courbe-standard`, `--courbe-ressort` (léger dépassement) ; cascade de 60 ms |

**Mode sombre** (évolution n° 10 du §9) : attribut `data-bs-theme="dark"` de Bootstrap 5.3 posé sur `<html>` par `assets/js/theme.js`, chargé dans `<head>` (aucun flash blanc). Par défaut, l'application suit le réglage du système ; le bouton lune / soleil des barres du haut inverse le thème et mémorise le choix dans `localStorage` (dans un `try/catch`). Seuls les jetons sont redéfinis ; les graphiques Chart.js sont redessinés avec les couleurs du thème.

**Règles du mouvement :**
- seules `transform` et `opacity` sont animées ; exceptions documentées, sans recalcul de mise en page : le trait des petits SVG (anneau de la journée, coche dessinée : `stroke-dashoffset`), l'anneau de focus des champs (`box-shadow`, 150 ms) et la hauteur des zones repliables (animation de Bootstrap) ;
- 150 à 400 ms pour les retours d'interface ; rien ne bloque l'utilisateur (le canvas des confettis ne capte aucun clic) ;
- les entrées utilisent `animation-fill-mode: backwards` : aucune transformation ne reste après l'animation (les éléments `position: fixed` à l'intérieur restent corrects) ;
- **`prefers-reduced-motion: reduce`** : toutes les animations et transitions sont coupées, les compteurs affichent directement leur valeur, pas de confettis ni d'ondes, rien ne bouge au survol ;
- aucune information portée seulement par la couleur ou le mouvement (statuts écrits, messages en texte dans des zones `aria-live`).

**Animations :**

| Où | Animation |
|---|---|
| Partout | entrée de page (blocs qui glissent en cascade), lignes de tableau en cascade, boutons qui montent au survol et s'enfoncent au clic, onde sur les boutons principaux, fenêtres qui s'ouvrent avec une légère mise à l'échelle, toasts qui glissent avec une barre de temps restant, messages du serveur qui glissent, zones repliables plus douces |
| Menu de l'équipe | pilule de l'élément actif qui se déploie, icônes qui grossissent au survol, panneau mobile qui glisse |
| Onglets du programme | indicateur qui glisse de l'onglet précédent à l'onglet actif |
| Chargements | squelettes scintillants (fenêtre « Ajouter une recette ») ; voile scintillant sur la grille pendant un appel au serveur |
| États vides | illustration SVG originale (assiette, tajine, calendrier, enveloppe, loupe, panier, personnes, feuille, verre de thé) qui flotte doucement |
| Connexion | fond en dégradé animé, carte qui apparaît, étiquettes flottantes |
| Accueil public | taches de couleur qui dérivent, titre ligne par ligne, assiette de couscous qui tourne lentement et ingrédients qui flottent, compteurs animés (vrais nombres), sections qui apparaissent au défilement, cartes qui s'inclinent sous la souris, barre du haut qui se resserre, défilement doux vers les ancres |
| « Aujourd'hui » (patient) | anneau qui se remplit, coche dessinée et lueur sur la carte renseignée, confettis quand la journée est complète, flamme de la série qui ondule, barres qui se remplissent (`scaleX`) |
| Programme proposé (patient) | badge « Signalé » qui se balance, lueur de la carte |
| Tableau de bord | compteurs animés, cartes en cascade, barres du graphique qui montent l'une après l'autre |
| Grille du programme | repas ajouté ou modifié qui « éclate » doucement, repas retiré qui s'efface, barres de totaux qui glissent vers leur nouvelle valeur |
| Demandes | point safran qui « respire » sur les demandes en attente ; badges de statut qui rebondissent après une action réussie |

**Phase 8F — effets produit :**

| Où | Effet |
|---|---|
| Page d'accueil | démonstration interactive (compteurs, anneau des macronutriments, illustration qui change), titre dont la fin change (« couscous… chorba… »), maillage de dégradés et lumière qui suit la souris, scène fixe au défilement (« Du plat aux chiffres »), miniatures animées à l'apparition, bandeaux défilants en sens inverse (arrêt au survol), téléphone et ordinateur animés en boucle, ligne qui relie les 3 étapes, cartes de l'équipe qui se retournent (survol ou clavier), questions en accordéon |
| Toute l'application | fondu entre les pages avec l'API View Transitions (`@view-transition`, amélioration progressive : les autres navigateurs gardent l'entrée de page du §19.6 ; coupé en mouvement réduit) |
| Équipe | **aperçu d'une recette** au survol ou au focus de tout lien vers une fiche (grille, recherche, listes ; 300 ms ; une requête par recette, gardée en mémoire ; Échap ; `aria-describedby`) via `recettes/apercu-json` ; **palette de commandes** (Ctrl+K / Cmd+K ou bouton de la barre du haut : pages du menu filtrées dans le navigateur, patients — RG15 —, recettes et aliments via `recherche/palette-json`, ↑ ↓ Entrée Échap, combobox ARIA, squelettes pendant la recherche) ; lumière qui suit la souris sur les indicateurs et raccourcis ; compteur animé du taux d'adhésion |
| Patient | **visite guidée** de 4 étapes, une seule fois, sur « Aujourd'hui » (halo autour de l'élément, bulle `role="dialog"`, focus gardé dans la bulle, « Passer la visite », Échap) ; la date est notée par `POST compte/tour-vu-json` (jeton CSRF) |
| Cartes | illustration du plat (11 dessins SVG originaux, moins de 3 Ko chacun) sur les cartes de recettes et les cartes de repas du patient |

## 7. Sécurité

- Mots de passe hachés avec `password_hash()` et vérifiés avec `password_verify()`.
- **PDO avec requêtes préparées** pour toutes les requêtes (protection contre l'injection SQL).
- Échappement systématique à l'affichage avec `htmlspecialchars()` (protection contre le XSS).
- **Jeton CSRF** sur tous les formulaires et toutes les actions qui modifient des données. Ces actions passent uniquement par POST.
- Session régénérée à la connexion (`session_regenerate_id`), cookies `HttpOnly`, expiration après inactivité.
- Contrôle d'accès dans chaque contrôleur : rôle requis, et vérification de propriété (par exemple, ce patient appartient-il bien à ce nutritionniste ?).
- Validation côté serveur de toutes les saisies. La validation JavaScript sert seulement au confort.
- Les données de santé des patients ne sont visibles que par leur nutritionniste et par le chef.

---

## 8. Données initiales

### 8.1 Aliments
Import de la table **Ciqual 2025 (ANSES)** par le script `import_ciqual.php`, à partir du fichier officiel téléchargé sur ciqual.anses.fr et enregistré au format CSV. Le chemin du fichier est indiqué au moment de l'import. La version utilisée est la **table Ciqual 2025** (fichier `Table Ciqual 2025_FR_2025_11_03.xlsx`, publiée par l'Anses sur recherche.data.gouv.fr, DOI 10.57745/RDMHWY).

**Valeur énergétique retenue** (décision de la phase 2) : la colonne « Energie, N x facteur Jones, avec fibres (kcal/100 g) » de Ciqual, et non la colonne « Energie, Règlement UE N° 1169/2011 (kcal/100 g) ». Toutes les valeurs d'énergie de l'application (aliments, recettes, programmes) reposent sur cette colonne. Les aliments typiques absents de Ciqual (frik, feuilles de dioul…) sont ajoutés comme aliments personnalisés. Leurs valeurs viennent de l'aliment Ciqual le plus proche, ce qui est indiqué dans le champ `remarque`.

### 8.2 Bibliothèque de plats algériens (environ 30 recettes)
Les recettes sont saisies avec des quantités standard estimées, **à faire valider si possible par un professionnel**.

- **Soupes :** chorba frik, harira, chorba beida, chorba de légumes, lentilles (adès).
- **Plats principaux :** couscous aux légumes et à la viande, rechta, chakhchoukha, berkoukes, tlitli au poulet, dolma (légumes farcis), tajine zitoune, chtitha djaj, mtewem, loubia, dobara, sardines grillées, poulet rôti et légumes.
- **Entrées, salades et accompagnements :** salade méchouia, hmiss, salade de crudités, bourek, garantita (karantika).
- **Pains et galettes :** kesra (matlouâ), mhadjeb, msemen, baghrir.
- **Petit-déjeuner et collations :** lben et dattes, café au lait et kesra, mesfouf, fruits de saison.
- **Plats modernes de référence :** omelette aux légumes, salade composée au thon, riz et poulet grillé.
- **Phase 8D :** collation dattes, lben et amandes (la seule recette avec des fruits à coque : elle montre l'avertissement d'allergie).

### 8.3 Données de démonstration
- 1 nutritionniste chef, 2 nutritionnistes, 4 à 5 patients.
- Des programmes actifs et terminés, avec un historique de suivi réaliste. Ils sont créés par `database/seed_programmes_demo.php`, lancé en dernier (il a besoin des recettes) : `installer.php --demo` → `import_ciqual.php` → `seed_recettes_algeriennes.php` → `seed_allergenes.php` (phase 8D : familles d'allergènes et allergies de démonstration de Lina, M. Cherif et Rachid) → `seed_programmes_demo.php`. Les dates sont calculées à partir du jour où le script est lancé. Le même script enregistre le suivi des jours passés (tirage reproductible : surtout « Réalisé », quelques « Partiellement », « Non réalisé » et oublis, commentaires en français) ; aujourd'hui, seul le petit-déjeuner est renseigné.
- Les identifiants de démonstration sont listés dans le README.

---

## 9. Évolutions prévues (après la version de base)

À ajouter une par une, selon le temps disponible :

1. **Calcul automatique des besoins** du patient (formule de Mifflin-St Jeor et niveau d'activité), proposé comme objectifs du programme.
2. **Suivi du poids**, avec graphique d'évolution (Chart.js).
3. **Allergies et exclusions structurées** : un aliment exclu pour un patient déclenche une alerte quand on ajoute une recette qui le contient. → **Réalisée en phase 8D** (§3.12, RG26 à RG28).
4. **Graphiques** de répartition des macronutriments et d'adhésion (Chart.js).
5. **Export PDF / impression** du programme (feuille de style d'impression, ou FPDF).
6. **Liste de courses** générée à partir d'une semaine de programme.
7. **Modèles de programmes** réutilisables d'un patient à l'autre.
8. **Mesures ménagères** (1 œuf ≈ 50 g, 1 c. à soupe d'huile ≈ 10 g) pour une lecture plus simple par le patient.
9. **Photos des plats** (téléversement sécurisé).
10. **Mode sombre.** → **Réalisé en phase 8E** (§6.5).

---

## 10. Livrables UML

- Diagramme de **cas d'utilisation**, global et par acteur.
- Diagramme de **classes**, cohérent avec la section 6.3 et le code.
- Diagrammes de **séquence** : authentification, création d'une recette avec calcul des apports, élaboration d'un programme, marquage d'un repas comme réalisé, demande de changement de nutritionniste acceptée par le chef (phase 8A, avec la transaction), inscription en ligne puis validation par le chef (phase 8B, `sequence_inscription.puml`).
- Phase 8B : acteur « Visiteur » (cas « Consulter la page d'accueil », « S'inscrire en ligne ») et cas « Valider une inscription » du chef.
- Phase 8C : diagramme d'**états-transitions** d'un programme (`etats_programme.puml`, avec les gardes et l'acteur de chaque transition) ; séquence `sequence_acceptation_programme.puml` ; la séquence d'élaboration se termine par la proposition (plus d'activation) ; cas d'utilisation « Examiner un programme proposé », « Accepter le programme », « Demander des modifications » (patient), « Proposer un programme », « Traiter les retours du patient » (nutritionniste).
- Phase 8D : classes `Allergene`, `PatientExclusion`, `ConflitExclusion` et leurs associations ; cas d'utilisation « Gérer les familles d'allergènes » (chef), « Déclarer ses allergies » (patient, et extension de l'inscription en ligne), « Saisir les allergies et exclusions » (nutritionniste) ; séquence `sequence_ajout_repas_allergie.puml` (409 → confirmation → ajout ; résumé avant la proposition).
- Diagramme d'**activité** : calcul des apports d'une recette.
- **Modèle relationnel** dérivé du diagramme de classes (section 6.4).

Les diagrammes sont générés depuis des sources texte (PlantUML), conservées dans `docs/uml/`. Ils restent modifiables et sont exportés en images pour le mémoire.

---

## 11. Plan de réalisation

| Phase | Contenu | Période cible |
|---|---|---|
| 0 | Diagrammes UML, schéma de base de données | fin novembre |
| 1 | Squelette MVC, classes du noyau, authentification, gestion des nutritionnistes par le chef | fin novembre – début décembre |
| 2 | Aliments, nutriments, import Ciqual | 1re quinzaine de décembre |
| 3 | Recettes, calcul des apports, bibliothèque de plats algériens | 1re quinzaine de décembre |
| 4 | Dossiers patients | 2e quinzaine de décembre |
| 5 | Programmes : grille, objectifs, copie de jour et de semaine, activation | 2e quinzaine de décembre |
| 6 | Espace patient, suivi des repas, historique | 1re quinzaine de janvier |
| 7 | Recherche par critères, tableaux de bord, finitions de l'interface | 1re quinzaine de janvier |
| 8 | Évolutions choisies dans la section 9 | 2e quinzaine de janvier |
| 9 | Tests, données de démonstration, préparation de la soutenance | fin janvier |
| — | Rédaction du mémoire | février |

**Fin de chaque phase :**
- tout fonctionne sur WAMP ;
- tout est testé ;
- un court bilan est noté (ce qui a été fait, ce qui reste) ;
- rien ne commence tant que la phase précédente n'est pas stable.
