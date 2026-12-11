# Portail Mistral — Mise en place et coulisses

> Le 2ᵉ résumé pour l'équipe : **ce qui a été fait sur le back**, **comment tout est installé** (GitHub, XAMPP, serveur en ligne) et **ce qui se passe derrière l'écran**. Le détail du code de l'API est dans `GUIDE-SOUTENANCE-BACK.md`.

## 1. Les 3 endroits du projet

| Endroit | À quoi il sert | Adresse |
|---|---|---|
| **GitHub** | la version officielle du code, partagée par l'équipe | github.com/BSM8SASSI/projet-mistral |
| **PC + XAMPP** | développer et tester en local | http://localhost/projet-mistral/frontend/ |
| **alwaysdata** (hébergeur) | le site en ligne, ouvert à tout le monde | https://portailmistral.alwaysdata.net/projet-mistral/frontend/ |

```
 PC (XAMPP)  --git push-->  GitHub  --git pull (SSH)-->  Serveur alwaysdata
 on code et on teste        le code de référence        le site public + sa base MySQL
```

Le code est **le même partout**. Seuls changent les réglages de la base, dans `backend/config/connexion.local.php`. Ce fichier n'est **jamais** envoyé sur GitHub (`.gitignore`), car il contient le mot de passe MySQL.

## 2. Ce qui a été fait sur le back, étape par étape

| Date | Étape |
|---|---|
| 3 nov. | Départ : API PHP (lignes, arrêts, horaires), base MySQL, premier import GTFS |
| 8 nov. | Scripts d'installation (`installer.php`, `telecharger_gtfs.php`) + carte Leaflet |
| 17 nov. | Arrêts proches (`proches.php`), tracé réel des bus (`shapes.txt`), sécurité des comptes (anti force brute, changer / supprimer son mot de passe) |
| 30 nov. | Fusion avec le nouveau front Bootstrap de la binôme ; installateur compatible hébergeur ; **rôles admin / utilisateur** et API admin (comptes, blocages, statistiques) |
| 8 déc. | Page Administration, photo de Toulon, guides de soutenance, mise à jour du site en ligne |

## 3. Comment le site en ligne a été installé (alwaysdata)

1. **Compte gratuit alwaysdata** nommé `portailmistral` → il donne un site PHP à l'adresse `portailmistral.alwaysdata.net`, dont le dossier racine est `~/www/`.
2. **Base de données** MariaDB (compatible MySQL) créée dans le panneau : `portailmistral_mistral`, sur le serveur `mysql-portailmistral.alwaysdata.net`.
3. **Récupération du code** : connexion au serveur en **SSH** (ligne de commande à distance), puis `git clone` du dépôt GitHub dans `~/www/projet-mistral`.
4. **Réglages** : création de `connexion.local.php` avec l'hôte, le nom de la base, l'utilisateur et le mot de passe MySQL.
5. **Tables** : `php backend/sql/installer.php`.
6. **Données des bus** : `telecharger_gtfs.php` récupère le zip officiel du réseau Mistral, on le dézippe, puis `import_gtfs.php` remplit la base. Ensuite, on supprime les fichiers `.txt`, qui ne servent plus.
7. **Compte admin** : on crée un compte normal sur le site, puis `php backend/sql/promouvoir_admin.php Bassam`.

**Ce que contient la base en ligne :** 7 lignes · 487 arrêts · 3 956 courses · **161 873 horaires** · 11 082 points GPS de tracé.
**Serveur :** PHP 8.5, MariaDB 11.8.

## 4. Mettre à jour le site (la routine)

1. On modifie le code sur le PC et on teste avec XAMPP.
2. `git commit`, puis `git push` → le code part sur GitHub.
3. Sur le serveur (SSH) : `cd ~/www/projet-mistral`, puis `git pull`, puis `php backend/sql/mise_a_jour.php`. Ce dernier script ajoute les tables ou colonnes manquantes et **n'efface rien**.
4. Dans le navigateur : **Ctrl + F5**. Le `?v=6` à la fin de `style.css?v=6` force aussi le navigateur à recharger le CSS.

Accès SSH : une **clé SSH** (fichier `alwaysdata_mistral` sur le PC) est enregistrée dans le panneau alwaysdata. On se connecte sans taper de mot de passe, et aucun mot de passe ne circule.

## 5. Derrière l'écran : le trajet d'un clic

Exemple : l'utilisateur ouvre l'arrêt « Gare (Toulon) ».

1. **Navigateur** : l'adresse devient `#/arrets/TOGARE`. `app.js` détecte le changement (routage par `#`), **sans recharger la page**.
2. **fetch()** : le JS appelle `backend/api/horaires.php?arret=TOGARE`.
3. **Serveur** : Apache exécute le PHP. `_commun.php` prépare la réponse JSON, `connexion.php` ouvre la connexion **PDO** vers MySQL.
4. **Validation** des paramètres, puis **requête préparée**. Elle garde seulement les courses qui roulent *aujourd'hui* (calendrier + exceptions) et *après l'heure actuelle*.
5. **Réponse JSON**, par exemple `{ "arret": "Gare (Toulon)", "passages": [ { "ligne": "3", "heure": "20:20" } ] }`.
6. **Affichage** : `app.js` échappe les données (anti-XSS) et construit les cartes « Prochains passages » avec la couleur de chaque ligne.

**Connexion d'un utilisateur :** le mot de passe est comparé à son **hash** (`password_verify`). Si c'est bon, PHP ouvre une **session** (cookie `HttpOnly`). Les pages protégées vérifient ensuite cette session : 401 si on n'est pas connecté, 403 si on n'est pas admin.

## 6. Comptes et mots de passe

- **Admin du site** : pseudo `Bassam`. Une fois connecté, on voit le menu **Administration** : liste des comptes, comptes bloqués, statistiques.
- Les mots de passe sont **hachés**, donc personne ne peut les relire. Pour en changer un oublié, on en a écrit un nouveau via SSH : le script le hache avant de l'enregistrer, sans qu'il apparaisse à l'écran.
- 5 essais ratés en 15 min → compte bloqué temporairement. L'admin peut le débloquer.
- Les collègues créent **leur propre compte** avec « Créer un compte ». On ne partage jamais le mot de passe admin.

## 7. Points à mettre en avant à l'oral

- **Données réelles et officielles** (GTFS open data, licence ODbL), importées automatiquement et non saisies à la main.
- **Architecture séparée** : le front ne touche jamais la base, il passe toujours par l'API JSON.
- **Sécurité** : requêtes préparées, mots de passe hachés, sessions sécurisées, anti force brute, rôles.
- **Vraie mise en production** : site public, déploiement par Git + SSH, secrets hors de GitHub.
- **Limite honnête** : horaires **théoriques**, pas de temps réel (il faudrait le flux GTFS-RT).
