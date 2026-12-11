# Fiche antisèche — les fonctions du back-end

> Si le jury montre une fonction et demande « ça fait quoi ? » : pour chaque fonction, **ce qu'elle fait**, **où elle sert**, et **la phrase à dire**.

## 1. `backend/config/connexion.php`

**`getPDO(): PDO`** — Elle ouvre la connexion à MySQL et renvoie l'objet PDO.
- Grâce à la variable `static $pdo`, la connexion est créée **une seule fois** par requête, puis réutilisée.
- Trois options : `ERRMODE_EXCEPTION` (une erreur SQL devient une exception), `FETCH_ASSOC` (les résultats arrivent en tableaux clé → valeur) et `EMULATE_PREPARES = false` (de vraies requêtes préparées, faites par MySQL).
- **À dire :** « C'est le point d'entrée unique vers la base. Tous les endpoints l'appellent. Les identifiants viennent de `connexion.local.php`, qui n'est pas sur GitHub. »

## 2. `backend/api/_commun.php` — inclus par **tous** les endpoints

| Fonction | Ce qu'elle fait | Phrase à dire |
|---|---|---|
| **`repondre($code, $donnees)`** | met le code HTTP (`http_response_code`), convertit en JSON (`json_encode`) puis arrête le script (`exit`) | « Toutes les réponses passent par elle : le format est toujours le même. » |
| **`erreur($code, $message)`** | raccourci : `repondre($code, ['erreur' => $message])` | « Le front lit toujours la clé `erreur`. » |
| **`exiger_methode('GET', …)`** | refuse avec **405** si la méthode HTTP n'est pas autorisée | « Un GET ne peut pas supprimer quelque chose. » |
| **`lire_corps()`** | lit le corps d'un POST, envoyé en JSON (`php://input`) ou en formulaire (`$_POST`) | « L'API accepte les deux formats. » |
| **`texte($source, $nom)`** | lit un paramètre, vérifie que c'est du texte et enlève les espaces ; `null` s'il est absent | « On ne fait jamais confiance à `$_GET` directement. » |
| **`demarrer_session()`** | démarre la session PHP avec un cookie `httponly` + `samesite=Lax` | « Le JavaScript ne peut pas voler le cookie de session. » |
| **`exiger_connexion()`** | pas de session → **401** ; sinon renvoie l'id de l'utilisateur | « Toujours en 1ʳᵉ ligne d'un endpoint protégé, avant de toucher à la base. » |
| **`exiger_admin()`** | `exiger_connexion()` + relit le rôle **dans la base** ; pas admin → **403** | « Si on retire le rôle admin à quelqu'un, c'est immédiat. » |
| **`set_exception_handler(...)`** | attrape toute erreur imprévue : l'écrit dans les logs et renvoie « Erreur serveur » (**500**) | « On ne montre jamais le détail technique, qui pourrait aider un pirate. » |

Constantes : **`MAX_ESSAIS = 5`** et **`FENETRE_MINUTES = 15`** pour l'anti force brute.

## 3. `backend/sql/import_gtfs.php` — l'import des données

| Fonction | Ce qu'elle fait | Phrase à dire |
|---|---|---|
| **`lire_csv($fichier): Generator`** | lit un fichier CSV **ligne par ligne** avec `yield` ; associe chaque valeur au nom de sa colonne (`array_combine`) ; enlève le BOM UTF-8 | « `stop_times.txt` est énorme. Avec un générateur, on ne le charge jamais entier en mémoire. » |
| **`date_gtfs("20261103")`** | → `"2026-11-03"`, le format de date de MySQL | « Le GTFS écrit les dates sans tirets. » |
| **`afficher($message)`** | affiche une ligne de progression tout de suite (`flush`) | « On suit l'import en direct. » |

Autres points du script : `TRUNCATE` vide les tables de bus (jamais les comptes) · `beginTransaction()` / `commit()` regroupe tout l'import · il **calcule `ligne_arret`** à partir de la course la plus longue de chaque ligne et de chaque sens · il refuse de tourner si on ne l'appelle pas depuis le serveur lui-même (403).

## 4. Les endpoints : ce que fait chaque fichier

Ils suivent tous **les mêmes 5 étapes** : inclure `_commun.php` → `exiger_methode` → lire et **valider** → **requête préparée** → `repondre`.

- **`lignes.php`** — Sans paramètre : toutes les lignes, triées par `LENGTH(numero), numero`, pour avoir 1, 2, … 10 et non 1, 10, 2. Avec `?id=` : la ligne, ses arrêts dans l'ordre (`ligne_arret`), sa direction (la destination la plus fréquente) et son tracé GPS.
- **`arrets.php`** — `?recherche=` : `LIKE '%texte%'`, après avoir **échappé `%` et `_`** (`addcslashes`), sans tenir compte des majuscules ni des accents (collation). `?id=` : la fiche de l'arrêt et les lignes qui passent par lui.
- **`horaires.php`** — Les prochains passages. Il valide l'heure (expression régulière `HH:MM`) et la date (`DateTime::createFromFormat`). Il garde une course si elle est *ajoutée ce jour-là*, **ou** si elle roule *ce jour de la semaine* **et** n'est *pas supprimée ce jour-là*. Il convertit `25:05` en `01:05` (`% 24`).
- **`proches.php`** — Les arrêts autour d'une position GPS. La distance est calculée en SQL (formule équirectangulaire, 6 371 km), puis triée. `filter_var(..., FILTER_VALIDATE_FLOAT)` vérifie qu'on a bien reçu des nombres.
- **`favoris.php`** — GET liste / POST ajoute (`INSERT IGNORE` : pas d'erreur s'il existe déjà) / DELETE supprime (`rowCount() === 0` → 404).
- **`auth/inscription.php`** — Le pseudo est vérifié par l'expression régulière `^[A-Za-z0-9_.-]{3,30}$`, le mot de passe doit faire de 6 à 72 caractères, puis **`password_hash()`**, et la réponse est **201**.
- **`auth/connexion.php`** — Trop d'échecs → 429. Sinon **`password_verify()`**. En cas d'échec, on note l'essai et on répond **toujours le même message**. En cas de réussite, **`session_regenerate_id(true)`**.
- **`auth/moi.php`** (qui suis-je ?) · **`deconnexion.php`** (détruit la session) · **`mot_de_passe.php`** (demande l'ancien mot de passe) · **`supprimer.php`** (demande le mot de passe ; les favoris partent avec le compte grâce à `ON DELETE CASCADE`).
- **`admin/utilisateurs.php`** · **`admin/blocages.php`** · **`admin/stats.php`** — Ils commencent tous par **`exiger_admin()`**.

## 5. Les fonctions PHP « clés » à savoir expliquer

`prepare()` + `execute([...])` : la valeur est envoyée **à part** du SQL, donc pas d'injection possible · `fetch()` (une ligne) / `fetchAll()` (toutes) / `fetchColumn()` (une seule valeur) · `password_hash` / `password_verify` (bcrypt, avec un sel aléatoire) · `json_encode(..., JSON_UNESCAPED_UNICODE)` (garde les accents lisibles) · `http_response_code()` · `session_start()` / `$_SESSION` · `preg_match()` (expressions régulières).

## 6. Questions pièges et réponses courtes

- **« Pourquoi `LIMIT` n'est pas un paramètre préparé ? »** — `$limite` est d'abord converti en entier et vérifié (1 à 50). Il ne peut donc contenir que des chiffres.
- **« Le nom de colonne `$colonneJour` dans le SQL, c'est dangereux ? »** — Non : il vient d'une **liste fixe** (lundi…dimanche), jamais de l'utilisateur.
- **« Pourquoi le même message si le pseudo n'existe pas ? »** — Pour ne pas révéler quels pseudos existent.
- **« Pourquoi 72 caractères maximum ? »** — bcrypt n'utilise que les 72 premiers octets du mot de passe.
- **« Pourquoi `static` dans `getPDO` ? »** — Pour ouvrir une seule connexion, réutilisée tout au long de la requête.
- **« Que se passe-t-il si la base est éteinte ? »** — PDO lance une exception. Le gestionnaire de `_commun.php` répond 500 « Erreur serveur », et le front affiche un message clair.
