# Portail Réseau Mistral — Le back-end expliqué (soutenance)

> Résumé en 2 pages pour que toute l'équipe sache **comment le back-end a été construit** et puisse le présenter.

## 1. Le rôle du back-end en une phrase

Le back-end est une **API REST en PHP** qui lit une base **MySQL** et ne renvoie **que du JSON**. Il n'affiche aucune page : c'est le front (HTML/CSS/JS) qui appelle l'API avec `fetch()` et construit l'affichage.

```
Navigateur (frontend/)  --fetch()-->  backend/api/*.php  --PDO-->  MySQL (base « mistral »)
                        <---JSON----                     <--lignes--
```

**Technologies :** PHP 8 · PDO · MySQL (InnoDB, utf8mb4) · XAMPP en local · Postman pour tester (`postman_collection.json`).

## 2. D'où viennent les données : le GTFS

Les horaires ne sont **pas saisis à la main**. Ils viennent du fichier **GTFS** officiel du réseau Mistral (open data, transport.data.gouv.fr, licence ODbL — d'où la mention en pied de page).
Le GTFS est un zip de fichiers CSV : `routes.txt` (lignes), `stops.txt` (arrêts), `trips.txt` (courses), `stop_times.txt` (heures de passage), `calendar*.txt` (jours de circulation), `shapes.txt` (tracé GPS).

Le script **`backend/sql/import_gtfs.php`** :
1. vide les tables de données (jamais les comptes utilisateurs) → on peut le relancer sans risque ;
2. lit chaque CSV **ligne par ligne** avec un *générateur* PHP (`yield`) : `stop_times.txt` fait des centaines de milliers de lignes, on ne le charge pas en mémoire d'un coup ;
3. ne garde que les lignes choisies dans `$LIGNES_A_IMPORTER` (U, 1, 2, 3, 6, 9, 18) ;
4. **calcule** la table `ligne_arret` : pour chaque ligne et chaque sens, on prend la course la plus longue et on en déduit la liste ordonnée des arrêts ;
5. importe le tracé réel (`shapes.txt`) pour la carte Leaflet.

Il est protégé : il refuse de s'exécuter si on ne l'appelle pas depuis la machine elle-même (`127.0.0.1`).

Scripts annexes : `installer.php` (crée la base), `telecharger_gtfs.php` (récupère le zip), `mise_a_jour.php` (ajoute les tables manquantes sans rien effacer), `promouvoir_admin.php` (passe un compte en admin).

## 3. La base de données (`backend/sql/import.sql`)

| Table | Rôle |
|---|---|
| `lignes`, `arrets` | données de base (numéro, nom, couleur / nom, latitude, longitude) |
| `courses` | un trajet d'un bus : ligne, service, direction, sens (0 ou 1) |
| `horaires` | heure de passage de chaque course à chaque arrêt |
| `calendrier`, `calendrier_dates` | quels jours circule chaque service + exceptions (jours fériés…) |
| `ligne_arret` | **table de liaison** ligne ↔ arrêt, dans l'ordre, par sens |
| `traces` | points GPS du parcours réel |
| `utilisateurs` | pseudo, mot de passe **haché**, rôle (`utilisateur` / `admin`) |
| `favoris` | arrêts favoris de chaque utilisateur |
| `tentatives_connexion` | échecs de connexion (anti force brute) |

Points à savoir expliquer :
- **Clés étrangères + `ON DELETE CASCADE`** : supprimer un compte supprime automatiquement ses favoris.
- **Index** sur `horaires (arret_id, heure_depart)` : rend rapide la requête « prochains passages ».
- **Collation `utf8mb4_unicode_ci`** : la recherche « gare » trouve « Gare », « GARE »… sans se soucier des accents.

## 4. Comment est construit un endpoint

Tous les fichiers de `backend/api/` suivent **le même modèle en 5 étapes** (le fichier modèle est `lignes.php`) :

1. `require _commun.php` ; 2. vérifier la méthode HTTP (`exiger_methode('GET')`) ; 3. lire **et valider** les paramètres ; 4. **requête préparée** PDO ; 5. `repondre(200, $donnees)`.

`_commun.php` regroupe ce qui est répété partout : en-tête `Content-Type: application/json`, fonctions `repondre()` / `erreur()`, démarrage de session sécurisé, `exiger_connexion()` (401) et `exiger_admin()` (403), et un gestionnaire d'erreurs qui renvoie un simple « Erreur serveur » (500) sans jamais montrer le détail technique.
`config/connexion.php` crée **une seule** connexion PDO réutilisée (réglages XAMPP par défaut, surchargés par `connexion.local.php` qui n'est pas envoyé sur GitHub).

### Liste des endpoints

| Endpoint | Ce qu'il fait |
|---|---|
| `GET lignes.php` / `?id=` | liste des lignes / détail + arrêts ordonnés + tracé |
| `GET arrets.php?recherche=` / `?id=` | recherche d'arrêt / fiche arrêt + lignes desservies |
| `GET horaires.php?arret=` | prochains passages (options : ligne, sens, heure, date, limite) |
| `GET proches.php?lat=&lon=` | arrêts les plus proches avec la distance en mètres |
| `GET/POST/DELETE favoris.php` | favoris (**connexion obligatoire**) |
| `auth/` inscription, connexion, deconnexion, moi, mot_de_passe, supprimer | gestion du compte |
| `admin/` utilisateurs, blocages, stats | espace administrateur (**rôle admin obligatoire**) |

**Codes HTTP utilisés :** 200 OK · 201 créé · 400 paramètre invalide · 401 non connecté · 403 pas admin · 404 introuvable · 405 mauvaise méthode · 429 trop d'essais · 500 erreur serveur. Les erreurs ont toujours la forme `{ "erreur": "message" }`.

## 5. Les deux requêtes « intelligentes »

**Prochains passages (`horaires.php`)** : une course circule un jour donné si elle est **ajoutée** ce jour-là (`calendrier_dates` type 1) **ou** si le calendrier normal dit oui pour ce jour de la semaine, entre `date_debut` et `date_fin`, **et** qu'elle n'est pas **supprimée** ce jour-là (type 2). Détail GTFS : une heure comme `25:05` veut dire 01:05 après minuit, on la remet au bon format.

**Arrêts proches (`proches.php`)** : distance calculée directement en SQL avec la formule équirectangulaire (rayon de la Terre 6 371 km × écart en radians, longitude corrigée par `cos(latitude)`), très précise à l'échelle d'une ville, puis tri par distance.

## 6. La sécurité (question presque sûre à l'oral)

- **Injection SQL** : 100 % des valeurs passent par des **requêtes préparées** (`prepare` + `execute`), avec `ATTR_EMULATE_PREPARES = false`. Les seules valeurs collées dans le SQL (`LIMIT`, nom de colonne du jour) sont des entiers validés ou viennent d'une liste fixe.
- **Mots de passe** : `password_hash()` / `password_verify()` (bcrypt), jamais stockés en clair ni renvoyés.
- **Sessions** : cookie `HttpOnly` + `SameSite=Lax`, `session_regenerate_id()` à la connexion (contre le vol de session).
- **Force brute** : 5 échecs en 15 minutes sur un pseudo → blocage (429). L'admin peut débloquer.
- **Pas de fuite d'information** : même message si le pseudo n'existe pas ou si le mot de passe est faux.
- **Rôle admin relu en base** à chaque requête : retirer les droits est immédiat.
- **Validation** de chaque paramètre (format, longueur, plage) → 400 sinon.
- Côté front : tout ce qui vient de l'API est échappé (`esc()`) contre le XSS.

## 7. Démo et questions probables

**Démo conseillée :** recherche « gare » → fiche arrêt et prochains passages → page d'une ligne avec la carte → créer un compte, ajouter un favori → montrer une requête dans Postman (et un 401 sans connexion).

**Questions probables :**
- *Pourquoi séparer front et back ?* — Chacun a un rôle clair ; l'API pourrait servir une appli mobile.
- *Pourquoi PDO ?* — Requêtes préparées, exceptions, et on peut changer de base sans tout réécrire.
- *Les horaires sont-ils en temps réel ?* — Non, ils sont **théoriques** (GTFS) ; le temps réel utiliserait le flux GTFS-RT.
- *Que se passe-t-il si le réseau change ses horaires ?* — On télécharge le nouveau GTFS et on relance `import_gtfs.php`.
