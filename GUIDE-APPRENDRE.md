# Guide pour apprendre VITE (binôme débutant)

Le code fonctionne déjà. Votre travail : **le comprendre ligne par ligne**, l'adapter, le personnaliser.
À la soutenance, chacun doit pouvoir expliquer **tout** le projet.

Méthode : on n'apprend pas la théorie d'abord. On **lit un fichier, on le casse, on le répare**.

---

## Jour 1 — Tout faire marcher (2–3 h, ensemble)

1. Installer XAMPP, VS Code, Git, Postman.
2. Suivre le README (sections 1 et 2) jusqu'à voir le site s'afficher.
3. `git init`, premier commit : « projet de départ ».
4. Ouvrir Postman, importer `postman_collection.json`, lancer chaque requête et regarder le résultat.

✅ Objectif : le site s'affiche avec les vraies lignes Mistral.

---

## Jour 2 — Comprendre le chemin d'une donnée (ensemble)

Suivez **une seule** fonctionnalité de bout en bout : la liste des lignes.

```
Navigateur → app.js : pageLignes()
   → fetch("../backend/api/lignes.php")
   → lignes.php : requête SQL → json_encode
   → retour dans app.js → affichage HTML
```

Ouvrez ces fichiers **dans cet ordre** et lisez chaque commentaire :

1. `backend/config/connexion.php` → qu'est-ce que PDO ?
2. `backend/api/_commun.php` → `repondre()`, `erreur()`, `http_response_code`
3. `backend/api/lignes.php` → ⭐ le fichier modèle
4. `frontend/js/app.js` → `appelApi()` puis `pageLignes()`

Dans le navigateur : **F12 → onglet Réseau (Network)** → cliquez sur « Lignes » et regardez la requête et sa réponse JSON.

🔧 Exercice : dans `lignes.php`, ajoutez `LIMIT 2` à la requête. Rechargez. Puis enlevez-le.

---

## Jour 3+ — Chacun un côté, puis on échange

| Personne 1 (backend) | Personne 2 (frontend) |
|---|---|
| `arrets.php`, `horaires.php` | `index.html`, `style.css` |
| `auth/*.php`, `favoris.php` | `app.js` (pages, routeur) |
| `sql/import.sql`, `import_gtfs.php` | design responsive (F12 → mode mobile) |

**Puis échangez** : chacun explique ses fichiers à l'autre (15 min par séance).

---

## Les notions à connaître (et où elles sont dans le code)

| Notion | Où la voir | À savoir dire en une phrase |
|---|---|---|
| API / JSON | tout `backend/api/` | Le backend renvoie des données brutes, le frontend décide comment les afficher. |
| `fetch()` + `async/await` | `appelApi()` dans app.js | Demande des données au serveur sans recharger la page. |
| Codes HTTP | `erreur(404, ...)` | 200 OK, 201 créé, 400 mauvaise demande, 401 pas connecté, 404 introuvable, 500 erreur serveur. |
| Requête préparée | `$pdo->prepare('... WHERE id = ?')` | Les données de l'utilisateur sont envoyées à part, donc aucune injection SQL possible. |
| Validation | début de chaque endpoint | On vérifie format et longueur AVANT d'utiliser une donnée. |
| `password_hash` / `password_verify` | `auth/` | On stocke une empreinte du mot de passe, jamais le mot de passe. |
| Session PHP | `demarrer_session()`, `$_SESSION` | Le serveur se souvient de qui est connecté grâce à un cookie. |
| Endpoint protégé | `exiger_connexion()` en 1re ligne de favoris.php | Pas connecté → 401 immédiatement, avant toute requête SQL. |
| Clé étrangère / table de liaison | `ligne_arret` dans import.sql | Relie une ligne à ses arrêts (relation plusieurs-à-plusieurs). |
| XSS / `esc()` | app.js | On échappe le texte pour qu'il ne soit jamais exécuté comme du HTML. |
| Responsive | `@media` dans style.css | La mise en page s'adapte à l'écran du téléphone. |

---

## Comprendre le GTFS en 2 minutes

- **routes** = les lignes (ligne 1, ligne U…)
- **stops** = les arrêts
- **trips** = une course : « le bus de la ligne 1 qui part à 14h00 vers La Garde »
- **stop_times** = à quelle heure chaque course passe à chaque arrêt
- **calendar** = quels jours chaque course circule (semaine, dimanche…)

Le script `import_gtfs.php` lit ces fichiers et ne garde **que les lignes choisies**.
Pour le tracé d'une ligne, il prend la course qui passe par **le plus d'arrêts** dans chaque sens.

---

## Questions probables à la soutenance (à savoir répondre TOUS LES DEUX)

1. **Pourquoi séparer front et back ?** Le front ne voit jamais le code serveur ni la base. On peut changer l'un sans casser l'autre, tant que le contrat d'API est respecté.
2. **Comment empêchez-vous l'injection SQL ?** Requêtes préparées PDO avec `?`, jamais de concaténation de `$_GET`.
3. **Comment sont stockés les mots de passe ?** Hachés avec `password_hash` (bcrypt). Vérifiés avec `password_verify`.
4. **Que se passe-t-il si je vais sur les favoris sans être connecté ?** L'API répond 401 avant de toucher la base, et le frontend affiche « Connectez-vous… ».
5. **Pourquoi une table `ligne_arret` ?** Une ligne a plusieurs arrêts, un arrêt est desservi par plusieurs lignes : il faut une table de liaison.
6. **Pourquoi seulement quelques lignes ?** Le réseau complet est énorme ; 5 à 10 lignes suffisent à montrer toutes les fonctionnalités.
7. **Comment le frontend sait-il si on est connecté ?** Il appelle `auth/moi.php` au chargement ; la session PHP est gardée par un cookie.
8. **Comment calculez-vous les prochains horaires ?** Passages à cet arrêt dont l'heure ≥ maintenant, pour les courses qui circulent aujourd'hui selon le calendrier.
9. **Une heure 25:10 dans le GTFS ?** C'est 1h10 du matin, pour une course commencée la veille.
10. **Montrez-moi un 400 dans Postman.** → « ERREUR 400 — recherche vide ».

🎯 Entraînement : chacun présente la partie de l'**autre**, en 5 minutes, sans regarder le code.

---

## Pour personnaliser (et montrer que c'est VOTRE projet)

- Changer les couleurs dans `:root` de `style.css`, ajouter un logo.
- Choisir vos lignes dans `import_gtfs.php`.
- **Bonus facile — carte Leaflet** : ajouter dans `index.html`
  `<link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css">` et
  `<script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>`,
  puis dans `pageLigne()` créer une carte et placer un marqueur par arrêt (`a.lat`, `a.lon` sont déjà dans le JSON).
- Bonus : favoris sans compte avec `localStorage`.

## Ressources

- MDN (HTML, CSS, JS, fetch) : developer.mozilla.org/fr
- PHP PDO : php.net/manual/fr/book.pdo.php
- OpenClassrooms : cours « Concevez votre site web avec PHP et MySQL »
