# Modèle relationnel — application « Nutrition »

Dérivé du diagramme de classes (`docs/uml/classes.puml`) et mis en œuvre dans `database/schema.sql`.

**Notation :** `#champ` = clé primaire, `champ*` = clé étrangère (table référencée entre crochets), `champ?` = peut être NULL. Une clé primaire composée est notée `#a*, #b*`.

## 1. Schéma

```
UTILISATEUR (#id, nom, prenom, email, mot_de_passe, role, actif, date_creation, derniere_connexion?, tour_vu_le?)

NUTRITIONNISTE (#utilisateur_id* [utilisateur], telephone?, specialite?)

PATIENT (#utilisateur_id* [utilisateur], nutritionniste_id?* [nutritionniste], sexe, date_naissance,
         telephone?, taille_cm?, poids_kg?, niveau_activite?, objectif?, allergies?, notes?, date_consentement?)

CATEGORIE_ALIMENT (#id, nom)

ALIMENT (#id, nom, categorie_id* [categorie_aliment], unite, source, code_ciqual?, remarque?,
         cree_par?* [nutritionniste], date_creation)

NUTRIMENT (#id, code, nom, unite, principal, ordre)

ALIMENT_NUTRIMENT (#aliment_id* [aliment], #nutriment_id* [nutriment], valeur_pour_100?)

CATEGORIE_RECETTE (#id, nom)

RECETTE (#id, nom, categorie_id* [categorie_recette], origine, description?, instructions?,
         nb_portions, temps_preparation?, auteur_id* [nutritionniste], date_creation, date_modification?)

INGREDIENT (#id, recette_id* [recette], aliment_id* [aliment], quantite, ordre)

PROGRAMME (#id, patient_id* [patient], nutritionniste_id* [nutritionniste], titre, date_debut, date_fin,
           objectif_energie?, objectif_proteines?, objectif_glucides?, objectif_lipides?,
           statut, remarques?, date_creation, date_proposition?, date_acceptation?, numero_tour)

REPAS_PROGRAMME (#id, programme_id* [programme], date_repas, type_repas, recette_id* [recette],
                 nb_portions, remarque?)
                 UNIQUE (programme_id, date_repas, type_repas, recette_id)

SUIVI_REPAS (#id, repas_programme_id* [repas_programme], statut, commentaire?, date_saisie)

DEMANDE (#id, patient_id* [patient], type, motif, nutritionniste_souhaite_id?* [nutritionniste], statut,
         reponse?, traitee_par?* [nutritionniste], date_creation, date_traitement?, adresse_ip?)

AFFECTATION (#id, patient_id* [patient], ancien_nutritionniste_id?* [nutritionniste],
             nouveau_nutritionniste_id* [nutritionniste], date_affectation, effectuee_par* [nutritionniste],
             demande_id?* [demande], note?)
             UNIQUE (demande_id)

RETOUR_PROGRAMME (#id, patient_id* [patient], programme_id?* [programme], numero_tour, decision,
                  commentaire?, date_retour)
                  UNIQUE (programme_id, numero_tour)

AVIS_REPAS (#id, retour_id* [retour_programme], repas_programme_id?* [repas_programme],
            recette_id?* [recette], recette_nom, date_repas, type_repas, motif, precision_motif?)
            UNIQUE (retour_id, repas_programme_id)

ALLERGENE (#id, nom, synonymes?, type, date_creation)
          UNIQUE (nom)

ALLERGENE_ALIMENT (#allergene_id* [allergene], #aliment_id* [aliment])

PATIENT_EXCLUSION (#id, patient_id* [patient], allergene_id?* [allergene], aliment_id?* [aliment],
                   niveau, precision_exclusion?, declaree_par* [utilisateur], date_ajout)
                   UNIQUE (patient_id, allergene_id), UNIQUE (patient_id, aliment_id)
                   CHECK : exactement un de allergene_id / aliment_id
```

## 2. Explication des tables

| Table | Rôle | Points importants |
|---|---|---|
| `utilisateur` | Données communes à tous les comptes (classe abstraite `Utilisateur`). | `email` unique (identifiant de connexion). `role` ∈ {chef, nutritionniste, patient} indique quelle sous-classe PHP instancier. `actif = 0` remplace la suppression (RG06). |
| `nutritionniste` | Données propres aux nutritionnistes (classes `Nutritionniste` et `NutritionnisteChef`). | Clé primaire = clé étrangère vers `utilisateur` : c'est la traduction de l'héritage « une table par classe ». Le chef a aussi une ligne ici, car c'est un nutritionniste. |
| `patient` | Données propres aux patients (classe `Patient`). | Même principe d'héritage. `nutritionniste_id` : au plus un nutritionniste à la fois (RG07) ; NULL seulement pour une personne inscrite en ligne qui attend une affectation, ou dont l'inscription a été refusée (RG22). `date_consentement` : date du consentement donné en ligne (loi n° 18-07) ; NULL pour un dossier créé à la clinique. |
| `categorie_aliment` | Groupes d'aliments (groupes Ciqual et catégories ajoutées par le chef). | `nom` unique. Suppression impossible si un aliment l'utilise (FK RESTRICT). |
| `aliment` | Aliments importés de Ciqual ou ajoutés par un nutritionniste. | `unite` (g/ml) = unité de référence des valeurs et des quantités (RG01). `code_ciqual` unique (l'import met à jour au lieu de dupliquer). Contrainte : un aliment `ciqual` a un code, un aliment `personnalise` n'en a pas. `cree_par` NULL pour les aliments importés. |
| `nutriment` | Liste des nutriments suivis (cahier §4), modifiable par le chef. | `code` unique et stable (`energie`, `proteines`…) : c'est lui que le code PHP utilise. `principal` = affiché partout ; `ordre` = ordre d'affichage. |
| `aliment_nutriment` | Valeur d'un nutriment pour 100 g/ml d'un aliment (classe d'association `AlimentNutriment`). | **`valeur_pour_100` NULL = inconnue**, jamais confondue avec 0. Une ligne absente a le même sens (utile quand le chef ajoute un nutriment). Supprimée avec l'aliment (CASCADE). |
| `categorie_recette` | Catégories de recettes : Soupe, Plat principal, Entrée / salade, Pain / galette, Petit-déjeuner, Collation, Dessert, Boisson. | `nom` unique. Purement descriptive : elle ne limite pas le type de repas dans lequel la recette est planifiée (aucun lien avec `repas_programme.type_repas`). |
| `recette` | Recettes de la bibliothèque partagée. | `nb_portions` entier entre 1 et 50 (RG02). `auteur_id` = nutritionniste qui l'a créée (droits de modification). |
| `ingredient` | Ligne « aliment + quantité » d'une recette (classe d'association `Ingredient`). | Clé unique (`recette_id`, `aliment_id`) : RG03. `quantite > 0` : RG02. Supprimée avec la recette (CASCADE) ; un aliment utilisé ne peut pas être supprimé (RESTRICT, RG04). |
| `programme` | Programme alimentaire daté d'un patient. | `statut` ∈ {brouillon, actif, termine}. CHECK `date_fin >= date_debut` (RG08). `nutritionniste_id` = auteur du programme (« Élaboré par … »), conservé même si le patient est réaffecté ; il ne sert jamais à décider de l'accès (RG15 : c'est `patient.nutritionniste_id` qui compte). |
| `repas_programme` | Une recette planifiée un jour donné, pour un type de repas, avec un nombre de portions. | Clé unique (`programme_id`, `date_repas`, `type_repas`, `recette_id`) : une recette au plus une fois par case (RG16) ; elle commence par (`programme_id`, `date_repas`) et sert donc aussi d'index pour charger un jour ou une semaine. CHECK portions entre 0,5 et 5 par pas de 0,5 (RG14). Recette en RESTRICT (RG05). Supprimé avec le programme (CASCADE). |
| `suivi_repas` | Statut indiqué par le patient pour un repas planifié. | `repas_programme_id` unique : au plus un suivi par repas (modifiable). `date_saisie` mise à jour à chaque modification. La présence d'une ligne verrouille le repas dans l'éditeur (RG17). La clé étrangère reste en CASCADE : seul un brouillon peut être supprimé (RG11), et un brouillon n'a jamais de suivi (le patient ne voit pas les brouillons). |
| `demande` (8A) | Demande écrite par un patient au chef : changement de nutritionniste, signalement, autre. | **Confidentielle (RG18)** : lue seulement par le patient et le chef. `type` ENUM, dont `inscription` (phase 8B : écrite dans la même transaction que le compte, qui existe donc déjà ; `patient_id` reste NOT NULL). `adresse_ip` (inscriptions seulement) et l'index (`type`, `adresse_ip`, `date_creation`) servent à la limite de RG23. CHECK : un refus a une réponse (RG20) ; une demande en attente n'a pas de date de traitement, une demande traitée en a une. Index (`statut`, `date_creation`) pour la liste du chef. Toutes les FK en RESTRICT (les comptes ne sont jamais supprimés). |
| `retour_programme` (8C) | Réponse du patient à une proposition de programme (un « tour ») : accepté, ou modifications demandées avec un commentaire. | `UNIQUE(programme_id, numero_tour)` : une réponse par tour (RG25). `patient_id` (RESTRICT) : la réponse est une information sur le patient ; `programme_id` en **ON DELETE SET NULL** : elle survit à la suppression d'un programme jamais accepté (RG11). Écrite dans la même transaction que le changement de statut (`Programme::accepter()` / `demanderModifications()`). |
| `avis_repas` (8C) | « Ce plat ne me convient pas » : plat signalé dans une réponse, avec son motif. | **Instantané** du repas (`recette_id`, `recette_nom`, `date_repas`, `type_repas`) : `repas_programme_id` passe à NULL (SET NULL) si le nutritionniste retire le repas, sans perdre l'avis ; `recette_id` passe à NULL si la recette est supprimée (un avis ne bloque jamais RG05). `retour_id` en CASCADE (ligne enfant pure). CHECK : précision obligatoire pour le motif `autre`. Colonne `precision_motif` : « precision » est un mot réservé de MySQL. |
| `affectation` (8A) | Historique « qui suit ce patient ? » : une ligne à la création du patient (`ancien_nutritionniste_id` NULL), puis une à chaque réaffectation. | Écrite dans la **même transaction** que `UPDATE patient SET nutritionniste_id` (`Patient::reaffecter()`). `demande_id` unique : une demande acceptée produit au plus une réaffectation. `note` = note interne du chef (RG18 : jamais montrée aux nutritionnistes). « ancien ≠ nouveau » est vérifié en PHP : MySQL interdit un CHECK sur une colonne de clé étrangère « ON UPDATE CASCADE ». |

| `allergene` (8D) | Famille d'allergènes : les 14 allergènes majeurs du règlement (UE) n° 1169/2011 (`majeur`) et des familles courantes (`courant`). | `nom` UNIQUE (insensible à la casse et aux accents : « lait » = « Lait »). `synonymes` : liste séparée par des virgules, utilisée seulement par la recherche de suggestions. |
| `allergene_aliment` (8D) | Aliments d'une famille (RG26). | Clé primaire composée ; les deux FK en CASCADE (ligne de liaison pure). Pré-remplie par `database/seed_allergenes.php` (mots-clés appliqués une fois), puis corrigée par le chef : l'application n'utilise jamais de mots-clés à l'exécution. Index sur `aliment_id` (requête des conflits). |
| `patient_exclusion` (8D) | Allergie, intolérance ou aversion d'un patient : une famille OU un aliment seul. | CHECK « exactement un des deux » (`chk_patient_exclusion_un_element`) : possible parce que les FK `allergene_id` et `aliment_id` sont en ON UPDATE RESTRICT (un identifiant ne change jamais), MySQL refusant un CHECK sur une colonne « ON UPDATE CASCADE ». Deux clés UNIQUE (patient, famille) et (patient, aliment) : les NULL sont distincts pour MySQL. ON DELETE RESTRICT : une famille ou un aliment déclaré par un patient n'est pas supprimé (message clair). `declaree_par` : le patient lui-même ou un membre de l'équipe (« déclarée par le patient » / « par Dr … »). `precision_exclusion` : « precision » est un mot réservé. |

Les apports nutritionnels (par ingrédient, recette, portion, repas, jour) **ne sont pas stockés** : ils sont calculés à la volée (cahier §5).

## 3. Règles de gestion et lieu de contrôle

« BD » = contrainte dans `schema.sql` ; « PHP » = classe et méthode qui la vérifient (les noms correspondent au diagramme de classes). Quand les deux existent, la contrainte BD est un filet de sécurité ; le contrôle PHP produit le message d'erreur en français.

| N° | Règle (résumé) | BD | PHP |
|---|---|---|---|
| RG01 | Quantité dans l'unité de référence de l'aliment (g ou ml), pas de conversion. | `aliment.unite` ENUM('g','ml') | `ApportsNutritionnels::depuisAliment()` applique `valeur × quantite / 100` sans conversion ; le formulaire affiche l'unité de l'aliment choisi. |
| RG02 | Recette : ≥ 1 ingrédient, ≥ 1 portion ; quantité > 0. | `chk_recette_nb_portions` (1–50), `chk_ingredient_quantite` (> 0) | `Recette::valider()` (dont « au moins 1 ingrédient », impossible à exprimer en CHECK). |
| RG03 | Un aliment une seule fois par recette. | `uq_ingredient_recette_aliment` | `Recette::valider()` (message nommant l'aliment en double). |
| RG04 | Aliment utilisé dans une recette : non supprimable. | `fk_ingredient_aliment` ON DELETE RESTRICT | `Aliment::estUtilise()`, `Aliment::supprimer()` (message listant les recettes). |
| RG05 | Recette utilisée dans un programme : non supprimable. | `fk_repas_programme_recette` ON DELETE RESTRICT | `Recette::estUtilisee()`, `Recette::supprimer()`. |
| RG06 | Comptes jamais supprimés, seulement désactivés ; compte désactivé = pas de connexion. | `utilisateur.actif` ; toutes les FK vers les utilisateurs en RESTRICT | `NutritionnisteChef::desactiverCompte()`, `Utilisateur::seConnecter()` (refuse si `actif = 0`). Aucune méthode de suppression d'utilisateur. |
| RG07 | Un patient = au plus un nutritionniste à la fois (aucun seulement pendant une inscription en ligne, RG22). | `patient.nutritionniste_id` (une seule colonne, NULL permis), FK vers `nutritionniste` | `NutritionnisteChef::reaffecterPatient()` et `accepterDemande()` → `Patient::reaffecter()` (remplace la valeur et écrit l'historique `affectation`, même transaction). |
| RG08 | `date_fin ≥ date_debut` ; repas planifié entre ces deux dates. | `chk_programme_dates` | `Programme::ajouterRepas()`, `copierJour()`, `copierSemaine()` (repas hors dates refusés ou ignorés), modification des dates du programme. |
| RG09 | Au plus un programme actif par patient ; un programme ne devient actif que lorsque le patient l'accepte, ce qui termine l'ancien (phase 8C). | `chk_programme_acceptation` (pas d'actif sans date d'acceptation) ; index `idx_programme_patient_statut` | `Programme::accepter()` (seul chemin vers « actif ») dans une transaction ; la confirmation est demandée par le contrôleur via `Patient::getProgrammeActif()`. |
| RG10 | Programme dont la date de fin est dépassée → `termine`. | — | `Programme::mettreAJourStatuts()`, appelée à la connexion et à l'ouverture des tableaux de bord. |
| RG11 | Seul un programme jamais accepté (`brouillon`, `a_revoir`) est supprimable. | — (repas en CASCADE ; réponses du patient conservées : `retour_programme.programme_id` SET NULL) | `Programme::supprimer()`, `estSupprimable()`. |
| RG12 | Suivi seulement pour les repas entre le jour d'acceptation (RG24) et aujourd'hui, modifiable tant que le programme est actif. | — | `RepasProgramme::estSaisissable()`, vérifiée par `SuiviRepas::enregistrer()`. |
| RG13 | Taux d'adhésion = (réalisés + 0,5 × partiels) ÷ repas planifiés de max(début, acceptation) jusqu'à aujourd'hui (RG24) ; sans suivi = non réalisé ; 0 % s'il n'y a aucun repas. | `uq_suivi_repas_repas` (un seul suivi par repas, pas de double comptage) | `Programme::calculerTauxAdhesion()`. |
| RG14 | Portions d'un repas planifié : 0,5 à 5, par pas de 0,5. | `chk_repas_programme_portions` | `Programme::ajouterRepas()`, `RepasProgramme::modifierPortions()`. |
| RG15 | L'accès aux données d'un patient (dossier, programmes actifs et passés, suivi) dépend de son nutritionniste **actuel**, jamais de l'auteur du programme ; après réaffectation, l'ancien nutritionniste reçoit 403 ; le chef accède à tout. Un patient sans nutritionniste n'est accessible qu'au chef. | `patient.nutritionniste_id` (un seul référent) | `Nutritionniste::peutGererPatient()` (compare avec `Patient::getNutritionnisteId()`), redéfinie dans `NutritionnisteChef` (toujours vrai). Pour un programme, les contrôleurs appellent `peutGererPatient($programme->getPatient())`. |
| RG16 | Une recette au plus une fois par case ; l'ajouter de nouveau augmente ses portions (somme plafonnée à 5) ; en copie « ajouter », elle est ignorée et comptée dans le bilan. | `uq_repas_programme_case_recette` | `Programme::ajouterRepas()` (met à jour les portions si la recette est déjà dans la case), `Programme::copierJour()` / `copierSemaine()` (ignorent et comptent). |
| RG17 | Un repas déjà suivi par le patient est verrouillé : ni retiré, ni modifié (portions, remarque), ni effacé par « Vider ce jour », ni remplacé par une copie « remplacer » ; il est conservé et compté dans le bilan. | — (`suivi_repas` en CASCADE ; c'est le PHP qui empêche la suppression) | `RepasProgramme::estVerrouille()` / `verifierNonVerrouille()` (appelées par `modifierPortions()`, `modifierRemarque()`, `retirer()`), `Programme::ajouterRepas()` (fusion RG16 refusée), `Programme::viderJour()` et `copierJour()` / `copierSemaine()` via `retirerRepasNonSuivis()`. Points d'accès JSON : 422. |
| RG18 | Une demande n'est visible que par le patient qui l'a écrite et par le chef ; l'historique des nutritionnistes montré à un nutritionniste ne contient ni motif, ni réponse, ni note, ni origine. | — | `Router` (routes `demandes/…` réservées au chef, `patient/…demande…` au patient), `Demande::pourPatient()` (le patient ne reçoit que les siennes), vues `patients/voir` (note et lien vers la demande affichés seulement au chef). |
| RG19 | Au plus une demande de changement en attente ; motif de 20 à 2 000 caractères ; nutritionniste souhaité actif et différent de l'actuel. | `demande.motif` NOT NULL | `Demande::valider()`, appelée par `Demande::creer()` dans une transaction. |
| RG20 | Refus = réponse obligatoire ; accepter un changement réaffecte le patient dans la même transaction (historique compris). | `chk_demande_refus_reponse`, `uq_affectation_demande` | `NutritionnisteChef::refuserDemande()`, `accepterDemande()` (transaction : `Patient::reaffecter()` + `Affectation::enregistrer()` + `Demande::enregistrerTraitement()` ; ce dernier ne modifie qu'une demande encore « en attente », sinon tout est annulé). |
| RG21 | Inscription en ligne : 18 ans et plus. | — | `Inscription::valider()` → `verifierAge()`. |
| RG22 | Inscription en ligne : patient sans nutritionniste + demande `inscription` dans une transaction ; validation par le chef = affectation + historique + décision (transaction de RG20). | `patient.nutritionniste_id` NULL permis ; `demande.type` ENUM avec `inscription` | `Inscription::enregistrer()` (`Patient::inscrire()` + `Demande::creerInscription()`, ROLLBACK si la demande échoue) ; `NutritionnisteChef::accepterDemande()` ; garde-fous : `Nutritionniste::peutGererPatient()` (faux si NULL), `Programme::creer()`, `Demande::valider()`, `NutritionnisteChef::reaffecterPatient()` ; contrôleurs `EspacePatientController` / `SuiviController` (page d'attente, 403). |
| RG23 | Anti-abus : champ piège, ≥ 3 s après l'affichage, ≤ 3 inscriptions par heure et par IP, e-mail unique. | `utilisateur.email` UNIQUE ; index `idx_demande_inscription_ip` | `Inscription::valider()`, `Demande::compterInscriptionsRecentes()` ; heure d'affichage en session (`InscriptionController`). |
| RG24 | Date d'acceptation enregistrée ; les repas antérieurs ne sont ni suivis ni comptés dans l'adhésion. | `programme.date_acceptation` ; `chk_programme_acceptation` | `Programme::getDebutSuivi()` (max(début, acceptation)), utilisée par `getStatistiquesSuivi()`, `getRepasNonRealises()`, `RepasProgramme::raisonNonSaisissable()` ; requête de `TableauDeBord`. |
| RG25 | Une seule proposition à la fois par patient ; réponse au tour lu seulement ; une réponse par tour. | `uq_retour_programme_tour` ; `chk_programme_tour` | `Programme::raisonNonProposable()` (verrou `FOR UPDATE`), `verifierReponsePossible()`, UPDATE … `WHERE statut = 'propose' AND numero_tour = ?` dans la transaction. |
| RG26 | Une exclusion de famille s'applique à tous les aliments liés à la famille. | `allergene_aliment` ; jointure `COALESCE(e.aliment_id, aa.aliment_id)` | `PatientExclusion::conflitsPourRecettes()` (une requête) et `SQL_RECETTES_EXCLUES` (même jointure, filtre de `Recette::rechercherParCriteres()`). |
| RG27 | Avertir sans jamais bloquer en silence ; pour une allergie, confirmation explicite avant l'ajout et avant la proposition. | — | `ProgrammeController::ajouterRepasJson()` (409 sans `confirmer_allergie`), `proposer()` (`confirmer_conflits`), `conflitsJson()` ; `Programme::getRepasEnConflit()` ; badges (grille, fenêtre d'ajout, recherche, fiche recette, espace patient). |
| RG28 | Exclusions = données de santé : patient lui-même, son nutritionniste actuel, le chef. | — | `Nutritionniste::peutGererPatient()` avant tout accès (dossier, éditeur, fiche recette avec `patient=`) ; « Mon compte » : identifiant pris dans la session, `PatientExclusion::synchroniser(…, seulementLesSiennes: true)`. |

## 4. Remarques techniques

- Toutes les tables : InnoDB, `utf8mb4_unicode_ci` (recherche insensible aux accents et à la casse : « semoule » trouve « Semoule »).
- Le serveur MySQL de WAMP tourne avec un `sql_mode` vide (non strict). `schema.sql` active le mode strict pour sa session, et la classe `Database` (phase 1) fera de même pour chaque connexion, afin qu'une valeur invalide provoque une erreur au lieu d'être tronquée.
- Les contraintes `CHECK` sont appliquées par MySQL depuis la version 8.0.16 (la version installée est 8.4.7).
