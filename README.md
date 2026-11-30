# Portail Réseau Mistral

Site de consultation des lignes, arrêts et horaires théoriques du réseau de bus Mistral (Toulon Provence Méditerranée), avec une architecture **front-end / back-end séparée** :

- `backend/` : API PHP qui ne renvoie **que du JSON** (PDO + MySQL)
- `frontend/` : site statique HTML / CSS / JavaScript qui interroge l'API avec `fetch()`

Données : Réseau Mistral / Métropole TPM, [transport.data.gouv.fr](https://transport.data.gouv.fr), licence ODbL.

---

## 1. Installation (XAMPP)

1. Installer **XAMPP** et démarrer **Apache** et **MySQL**.
2. Copier le dossier `projet-mistral/` dans `C:\xampp\htdocs\` (Windows) ou `/Applications/XAMPP/htdocs/` (Mac).
3. **Créer la base** : ouvrir http://localhost/phpmyadmin → onglet *Importer* → choisir `backend/sql/import.sql` → *Exécuter*.
4. **Configurer la connexion** : rien à faire avec XAMPP (utilisateur `root`, mot de passe vide). Sur une autre installation (MAMP…), **ne pas modifier** `connexion.php` : copier `backend/config/connexion.local.exemple.php` en `connexion.local.php` et y mettre ses réglages (ce fichier n'est pas envoyé sur GitHub).
5. **Importer les données GTFS** :
   - télécharger le GTFS : `https://s3.eu-west-1.amazonaws.com/files.orchestra.ratpdev.com/networks/rd-toulon/exports/gtfs-complet.zip`
   - le dézipper dans `backend/sql/gtfs/` (on doit avoir `backend/sql/gtfs/routes.txt`, `stops.txt`…)
   - choisir les lignes dans `$LIGNES_A_IMPORTER` en haut de `backend/sql/import_gtfs.php`
   - ouvrir http://localhost/projet-mistral/backend/sql/import_gtfs.php (ou `php import_gtfs.php` en ligne de commande)
   - si un numéro de ligne n'existe pas, le script affiche la liste des numéros disponibles

> 💡 **Raccourci** (sans phpMyAdmin) : ouvrir dans l'ordre
> 1. http://localhost/projet-mistral/backend/sql/installer.php → crée la base et les tables
> 2. http://localhost/projet-mistral/backend/sql/telecharger_gtfs.php → télécharge le GTFS (si PHP ne peut pas dézipper : double-cliquer le zip dans `backend/sql/gtfs/` et extraire ici)
> 3. http://localhost/projet-mistral/backend/sql/import_gtfs.php → remplit la base

> 👑 **Créer le compte admin** : créer un compte normal sur le site, puis :
> - en local : http://localhost/projet-mistral/backend/sql/promouvoir_admin.php?pseudo=MONPSEUDO
> - sur le serveur (SSH) : `php backend/sql/promouvoir_admin.php MONPSEUDO`
> Se déconnecter puis se reconnecter.

> 🔄 **Après un `git pull`** qui ajoute des tables : ouvrir http://localhost/projet-mistral/backend/sql/mise_a_jour.php (ajoute ce qui manque, **n'efface rien**). Puis relancer `import_gtfs.php` si le message de commit le demande.

## 2. Lancement

Ouvrir : **http://localhost/projet-mistral/frontend/**

> ⚠ Toujours passer par `http://localhost/...` (Apache). Ne pas ouvrir `index.html` en double-cliquant ni avec Live Server : le frontend et l'API doivent être sur la même adresse pour que le cookie de session (connexion) fonctionne.

## 3. Arborescence

```
projet-mistral/
├── backend/
│   ├── config/connexion.php     connexion PDO
│   ├── api/
│   │   ├── _commun.php          code partagé (JSON, erreurs, session)
│   │   ├── lignes.php
│   │   ├── arrets.php
│   │   ├── horaires.php
│   │   ├── favoris.php          endpoint protégé
│   │   └── auth/  inscription.php · connexion.php · deconnexion.php · moi.php
│   └── sql/
│       ├── import.sql           création des tables
│       └── import_gtfs.php      import des fichiers GTFS
├── frontend/
│   ├── index.html
│   ├── css/style.css
│   └── js/app.js
├── postman_collection.json
└── README.md
```

## 4. Base de données

| Table | Contenu | Source GTFS |
|---|---|---|
| `lignes` | id, numéro, nom, couleur | routes.txt |
| `arrets` | id, nom, latitude, longitude | stops.txt |
| `courses` | un passage d'un bus : ligne, service, direction, sens | trips.txt |
| `horaires` | heure de passage de chaque course à chaque arrêt | stop_times.txt |
| `calendrier`, `calendrier_dates` | jours de circulation et exceptions | calendar.txt, calendar_dates.txt |
| `ligne_arret` | **table de liaison** : arrêts desservis par chaque ligne, dans l'ordre, par sens | calculée à l'import |
| `utilisateurs` | id, pseudo, mot de passe **haché** | — |
| `favoris` | arrêts favoris de chaque utilisateur | — |

## 5. Endpoints de l'API

Base : `http://localhost/projet-mistral/backend/api`

| Méthode | URL | Description | Codes |
|---|---|---|---|
| GET | `/lignes.php` | Liste des lignes | 200 |
| GET | `/lignes.php?id=ID&sens=0` | Détail d'une ligne + arrêts ordonnés (`sens` 0 ou 1, optionnel) | 200, 400, 404 |
| GET | `/arrets.php?recherche=gare` | Recherche d'arrêts par nom (insensible casse/accents) | 200, 400 |
| GET | `/arrets.php?id=ID` | Fiche d'un arrêt + lignes qui le desservent | 200, 400, 404 |
| GET | `/horaires.php?arret=ID` | Prochains passages. Options : `ligne`, `sens`, `heure=HH:MM`, `date=AAAA-MM-JJ`, `limite` | 200, 400, 404 |
| GET | `/proches.php?lat=43.12&lon=5.93` | Arrêts les plus proches d'une position (distance en mètres + lignes). Option : `limite` (1–30, défaut 10) | 200, 400 |
| POST | `/auth/inscription.php` | Corps : `pseudo`, `mot_de_passe` | 201, 400 |
| POST | `/auth/connexion.php` | Corps : `pseudo`, `mot_de_passe` → ouvre la session. Bloqué après 5 échecs en 15 min | 200, 400, 401, 429 |
| POST | `/auth/deconnexion.php` | Détruit la session | 200 |
| GET | `/auth/moi.php` | État de connexion | 200 |
| POST | `/auth/mot_de_passe.php` | 🔒 Change le mot de passe. Corps : `ancien`, `nouveau` | 200, 400, 401 |
| POST | `/auth/supprimer.php` | 🔒 Supprime le compte (et ses favoris). Corps : `mot_de_passe` | 200, 400, 401 |
| GET | `/favoris.php` | 🔒 Liste des favoris | 200, 401 |
| POST | `/favoris.php` | 🔒 Ajoute un favori. Corps : `arret_id` | 201, 400, 401, 404 |
| DELETE | `/favoris.php?arret=ID` | 🔒 Supprime un favori | 200, 400, 401, 404 |
| GET | `/admin/utilisateurs.php` | 👑 Liste des comptes (pseudo, rôle, date, nb de favoris) | 200, 401, 403 |
| DELETE | `/admin/utilisateurs.php?id=N` | 👑 Supprime un compte (pas soi-même, pas un autre admin) | 200, 400, 401, 403, 404 |
| GET | `/admin/blocages.php` | 👑 Pseudos bloqués (5 échecs en 15 min) | 200, 401, 403 |
| DELETE | `/admin/blocages.php?pseudo=X` | 👑 Débloque un pseudo | 200, 400, 401, 403, 404 |
| GET | `/admin/stats.php` | 👑 Statistiques (comptes, favoris, top arrêts, échecs 24 h, données bus) | 200, 401, 403 |

Toute erreur renvoie `{ "erreur": "message" }` avec le code HTTP adapté. Une erreur serveur renvoie `500` avec un message générique (le détail reste dans les logs PHP).

### Exemples

```
GET /arrets.php?recherche=gare
→ 200  [ { "id": "A001", "nom": "Gare Routière" } ]

GET /horaires.php?arret=A001
→ 200  { "arret": "Gare Routière", "arret_id": "A001", "date": "2026-11-03",
         "passages": [ { "ligne_id": "R1", "ligne": "1", "couleur": "#E30613",
                         "direction": "La Garde", "sens": 0, "heure": "14:32" } ] }

GET /arrets.php?recherche=
→ 400  { "erreur": "Le paramètre recherche ne doit pas être vide." }

GET /favoris.php   (sans être connecté)
→ 401  { "erreur": "Connexion requise." }
```

## 6. Sécurité

- Requêtes **préparées** PDO partout, aucune concaténation de `$_GET` / `$_POST` dans le SQL.
- Tous les paramètres sont **validés** (format, longueur) avant usage.
- Mots de passe : `password_hash()` à l'inscription, `password_verify()` à la connexion, jamais renvoyés.
- Protection contre la force brute : 5 échecs en 15 minutes pour un pseudo → connexion bloquée (`429`), vérifiée **avant** le mot de passe.
- Changer le mot de passe ou supprimer le compte exige de **retaper le mot de passe**.
- Rôles : chaque compte est `utilisateur` ou `admin`. Les endpoints 👑 appellent `exiger_admin()` en premier (401 si pas connecté, **403** si pas admin) ; le rôle est relu dans la base à chaque appel.
- Personne ne peut se nommer admin depuis le site : seulement avec `backend/sql/promouvoir_admin.php` (terminal ou localhost).
- Endpoint protégé : la session est vérifiée **avant** toute requête SQL (`exiger_connexion()`).
- Les erreurs techniques ne sont jamais envoyées au client.
- Frontend : toutes les données affichées passent par `esc()` (protection XSS).

## 7. Tests Postman

Importer `postman_collection.json` dans Postman. Les requêtes « Connexion » puis « Favoris » utilisent le cookie de session conservé automatiquement par Postman.
