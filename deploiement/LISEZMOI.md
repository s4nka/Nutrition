# Mettre « Nutrition » en ligne sur InfinityFree

Hébergement gratuit, sans ligne de commande : on envoie les fichiers par FTP et on importe la base
avec phpMyAdmin. Comptez environ 30 minutes.

| Fichier de ce dossier | Rôle |
|---|---|
| `site/` | Tout ce que le serveur doit recevoir, et rien d'autre |
| `nutrition.sql` | La base complète (structure et données de démonstration), environ 1,3 Mo. Absente de GitHub |
| `config.local.exemple.php` | Modèle des réglages du serveur (base de données, mode `prod`) |

Les noms des boutons peuvent changer un peu : InfinityFree modifie parfois son interface.

## 1. Créer le compte d'hébergement

1. Inscrivez-vous sur <https://www.infinityfree.com> et confirmez votre adresse e-mail.
2. Cliquez sur **Create Account**, choisissez l'offre gratuite et un sous-domaine libre en
   `.infinityfreeapp.com` (par exemple `nutrition-demo.infinityfreeapp.com`).
3. Attendez que le compte soit **Active** (quelques minutes ; l'adresse peut mettre plusieurs heures à
   répondre partout).
4. Sur la page du compte, notez le **nom d'utilisateur** (`if0_XXXXXXXX`) et le **mot de passe du compte
   d'hébergement**. Ce n'est pas le mot de passe de votre espace client. Il sert au FTP **et** à MySQL.

PHP : il n'y a rien à régler. L'offre gratuite utilise PHP 8.4, sans choix de version ; l'application a été
testée avec PHP 8.3 et 8.4.

## 2. Créer la base et l'importer

1. Page du compte → **MySQL Databases** → créez une base nommée `nutrition`. Son nom complet devient
   `if0_XXXXXXXX_nutrition`.
2. Notez le **MySQL Hostname** affiché (du type `sql123.infinityfree.com`).
3. Ouvrez **phpMyAdmin** pour cette base et **cliquez sur son nom** dans la colonne de gauche.
4. Onglet **Importer** → choisissez `nutrition.sql` → jeu de caractères **utf-8**, format **SQL** →
   **Importer**.
5. Vérifiez : **20 tables**, dont `aliment` (3 492 lignes) et `recette` (35 lignes).

Si l'import s'arrête en route, relancez-le : le fichier supprime et recrée ses propres tables.

## 3. Préparer la configuration

1. Copiez `config.local.exemple.php` **en dehors du projet** (par exemple sur le Bureau) et nommez la copie
   `config.local.php`.
2. Remplacez les valeurs :

| Constante | Valeur |
|---|---|
| `ENV` | laissez `'prod'` (les erreurs ne sont jamais montrées aux visiteurs) |
| `DB_HOST` | le MySQL Hostname de l'étape 2 (jamais `localhost`) |
| `DB_PORT` | laissez `3306` |
| `DB_NAME` | le nom complet : `if0_XXXXXXXX_nutrition` |
| `DB_USER` | `if0_XXXXXXXX` |
| `DB_PASS` | le mot de passe du compte d'hébergement |

Ce fichier contient un mot de passe : ne l'envoyez à personne et ne le mettez pas sur GitHub.

## 4. Envoyer les fichiers

Le plus fiable est **FileZilla** (<https://filezilla-project.org>) ; il y a environ 180 petits fichiers.

1. Connexion : hôte `ftpupload.net`, utilisateur `if0_XXXXXXXX`, mot de passe du compte d'hébergement, port 21.
2. À droite (serveur), ouvrez le dossier **`htdocs`**. Supprimez la page d'attente qui s'y trouve
   (`index2.html`), s'il y en a une.
3. À gauche (ordinateur), ouvrez `deploiement/site`. Sélectionnez **tout son contenu**, y compris
   `.htaccess`, et glissez-le dans `htdocs`. Envoyez le contenu, pas le dossier `site` lui-même : on doit
   obtenir `htdocs/index.php`.
4. Envoyez votre `config.local.php` dans `htdocs/config/`.
5. Vérifiez que les fichiers `.htaccess` sont arrivés dans `htdocs`, `app`, `config`, `cache` et `logs`
   (FileZilla : menu Serveur → Forcer l'affichage des fichiers cachés). **Ils protègent vos fichiers.**

Résultat attendu :

```
htdocs/
├── .htaccess
├── index.php
├── app/
├── assets/
├── cache/
├── config/      ← config.php et votre config.local.php
└── logs/
```

N'envoyez **jamais** `nutrition.sql` dans `htdocs`.

## 5. Vérifier

1. Ouvrez `https://votre-nom.infinityfreeapp.com/` (avec **https** : le certificat des sous-domaines gratuits
   est déjà en place). La page d'accueil s'affiche, avec les plats et leurs calories.
2. Connectez-vous avec `chef@nutrition.dz` : le tableau de bord montre des programmes actifs.
3. Menu « Rechercher un repas » : mettez 500 kcal au maximum et triez par énergie.
4. Déconnectez-vous, puis connectez-vous avec `y.boudiaf@patient.dz` : « Aujourd'hui » montre les repas du
   jour. Marquez un repas « Réalisé ».
5. Ouvrez `https://votre-nom.infinityfreeapp.com/config/config.php` : l'accès doit être **refusé** (403 ou page
   d'erreur d'InfinityFree). Une page blanche voudrait dire que les `.htaccess` manquent.

`?i=1` ajouté à l'adresse lors de la première visite est normal : c'est la protection d'InfinityFree contre les
robots. Pour la même raison, WhatsApp et Messenger n'affichent pas d'aperçu du lien.

### Facultatif : obliger le https

Les visiteurs qui tapent l'adresse en `http://` enverraient leur mot de passe en clair. Quand le site fonctionne
en https, ajoutez ces lignes à la fin de `htdocs/.htaccess` (règle donnée par InfinityFree) :

```apache
RewriteEngine On
RewriteCond %{HTTP:X-Forwarded-Proto} !https
RewriteCond %{HTTPS} off
RewriteRule (.*) https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

## 6. Ce que vous donnez à votre contact

L'adresse du site et ces comptes. Mot de passe de **tous** les comptes : `Demo@2026`

| Pour voir… | E-mail | Personne |
|---|---|---|
| toute la clinique, les demandes, les allergènes | `chef@nutrition.dz` | Dr Amina Benali, nutritionniste chef |
| le travail d'un nutritionniste, un programme proposé | `k.haddad@nutrition.dz` | Karim Haddad |
| un programme à revoir, des allergies | `s.meziane@nutrition.dz` | Sarah Meziane |
| l'espace patient avec un programme en cours | `y.boudiaf@patient.dz` | Yasmine Boudiaf |
| un programme **proposé**, à accepter ou à refuser | `r.belkacem@patient.dz` | Rachid Belkacem |
| un patient avec une intolérance au lait | `m.cherif@patient.dz` | Mohamed Cherif |
| un programme renvoyé au nutritionniste, deux allergies | `l.hamidi@patient.dz` | Lina Hamidi |
| un historique terminé | `f.mansouri@patient.dz` | Fatima Zohra Mansouri |
| une inscription en attente | `n.saadi@patient.dz` | Nadia Saadi |

Dites-lui aussi :

- toutes les personnes sont **fictives**, et il ne faut saisir **aucune vraie donnée de santé** : c'est un site de
  démonstration dont les mots de passe sont connus ;
- l'espace patient est prévu pour le téléphone ;
- tout ce qui est modifié est vraiment enregistré, et visible par les autres personnes qui testent.

## 7. Remettre la démonstration à neuf

Les programmes de démonstration sont datés autour du **02/12/2026**. Les programmes actifs se terminent entre le
**19 et le 24/12/2026** : ensuite, « Aujourd'hui » sera vide. Après cette date, ou si quelqu'un a tout modifié :

1. sur votre ordinateur, relancez les étapes 4 à 8 du `README.md` (la base locale est effacée puis recréée) ;
2. depuis le dossier du projet, exportez une nouvelle `nutrition.sql` (ces options évitent ce que MariaDB refuse) :

```powershell
C:\wamp64\bin\mysql\mysql8.4.7\bin\mysqldump.exe -u root -h 127.0.0.1 --default-character-set=utf8mb4 --no-tablespaces --set-gtid-purged=OFF --skip-triggers --skip-add-locks --result-file=deploiement/nutrition.sql nutrition
```

3. refaites l'étape 2 : l'import remplace toutes les tables.

Si le code change, recopiez les fichiers modifiés dans `site/` puis dans `htdocs`. Ne remplacez pas
`htdocs/config/config.local.php`.

## 8. En cas de problème

| Ce que vous voyez | Cause probable |
|---|---|
| Page d'erreur **de Nutrition** (en français) | Souvent la base : vérifiez `config.local.php`. Le détail est dans `htdocs/logs/php-erreurs.log` (à lire par FTP) |
| « Something Went Wrong! » (page d'InfinityFree) | Une ligne de `.htaccess` est refusée. Mettez un `#` devant les lignes de `htdocs/.htaccess` une par une, en commençant par `RedirectMatch` puis `Options`. Ne touchez pas aux `.htaccess` des sous-dossiers |
| « HTTP ERROR 500 » du navigateur | Un fichier manque ou est incomplet : renvoyez le contenu de `site/` |
| Page sans couleurs ni icônes | Le dossier `assets/` n'a pas été envoyé en entier |
| Détails techniques affichés (chemins, requêtes) | `config.local.php` absent ou mal placé : l'application est restée en mode `dev` |
| Inscription en ligne refusée | Au plus 3 inscriptions par heure depuis la même connexion (RG23) |
