# Frontend – Portail Réseau Mistral

> **Fusion avec le backend (30/11/2026)** — le front est branché sur la vraie API :
> - `CONFIG.USE_MOCK = false` et `CONFIG.API_BASE = "../backend/api"` (chemin relatif : marche sur XAMPP **et** MAMP, pas de CORS).
> - `favoris.php` accepte maintenant le champ `arret` envoyé par le front.
> - Fiche ligne : **carte Leaflet** avec le tracé réel (`trace` renvoyé par `lignes.php`) et bouton **Changer de sens** (`#/lignes/ID/1`).
> - Les points 1 à 5 de « Points à caler » ci-dessous sont tous réglés côté backend.
> - Doc complète de l'API : voir la documentation partagée par Bassam.

HTML + CSS + **Bootstrap 5.3** (CDN) + un peu de JavaScript pour les `fetch()`. Aucun code PHP, aucun outil de build.

```
frontend/
├── index.html          page unique (navbar, modale connexion, conteneur #app)
├── css/style.css       identité visuelle + composants (pastilles de ligne, timeline…)
└── js/
    ├── app.js          routage (#hash), appels API, affichage
    └── mock-data.js    FAUSSE API pour développer sans le backend
```

## Lancer

Servir le dossier avec n'importe quel serveur statique (Live Server de VS Code, `php -S localhost:5500` dans `frontend/`, Apache…), puis ouvrir `index.html`.

## Brancher le vrai backend

Dans `js/app.js`, tout en haut :

```js
const CONFIG = {
  API_BASE: "http://localhost/projet-mistral/backend/api",
  USE_MOCK: false,   // ← passer à false
};
```

- Si front et back sont servis par le **même hôte et le même port** (ex. Apache `localhost`), il n'y a pas de CORS à gérer.
- Sinon (front sur `localhost:5500`, back sur `localhost:80`), le backend doit envoyer, **sur chaque endpoint** :
  ```php
  header('Access-Control-Allow-Origin: http://localhost:5500');   // pas de *
  header('Access-Control-Allow-Credentials: true');                // sinon la session PHP n'est pas conservée
  header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
  ```

## Pages

| Route | Contenu | Endpoint(s) utilisé(s) |
|---|---|---|
| `#/` | recherche d'arrêt + aperçu des lignes | `arrets.php?recherche=`, `lignes.php` |
| `#/lignes` | liste des lignes (numéro, nom, couleur) | `lignes.php` |
| `#/lignes/L1` | tracé = liste ordonnée des arrêts | `lignes.php?id=` |
| `#/arrets/A001` | fiche arrêt, lignes desservies, horaires par ligne et sens | `horaires.php?arret=`, `arrets.php?id=` |
| `#/favoris` | favoris du compte (réservé aux connectés) | `favoris.php` |

## Points à caler avec le binôme (backend)

Le contrat 4.2 du cahier des charges ne couvre pas tout ce dont le front a besoin. Voici ce que le front attend :

1. **Fiche d'un arrêt** : `GET arrets.php?id=A001` → `{ "id":"A001", "nom":"Gare Routière", "lignes":[{id,numero,nom,couleur}] }` (404 si inconnu).
   Si cet endpoint n'existe pas, le front se débrouille : il déduit les lignes à partir de `horaires.php`.
2. **Favoris** (endpoint protégé, 401 si pas de session) :
   - `GET favoris.php` → `[{ "id":"A001", "nom":"Gare Routière" }]`
   - `POST favoris.php` avec le champ `arret` → 201
   - `DELETE favoris.php?arret=A001` → 200
3. Les `POST` sont envoyés en **form-urlencoded** (lisibles avec `$_POST`, pas besoin de `php://input`).
4. `passages[].ligne` doit contenir le **numéro** de la ligne (« 1 », « U »), comme dans l'exemple du contrat : le front s'en sert pour retrouver la couleur dans `lignes.php`.
5. Les messages d'erreur sont lus dans la clé `erreur` (`{ "erreur": "…" }`).

## Ce que le front gère déjà

- Codes **400 / 401 / 404 / 500** et serveur injoignable : message lisible, jamais d'écran vide.
- **401 sur les favoris** : « Connectez-vous pour accéder à vos favoris » + bouton de connexion (exigé en 4.2).
- Affichage selon l'état de connexion : pseudo + menu « Favoris » une fois connecté, bouton « Connexion » sinon.
- Responsive (mobile → desktop), thème clair/sombre automatique.
- Sécurité : toutes les données de l'API sont échappées (`esc()`) avant d'être injectées dans le HTML ; couleurs de ligne validées (`#RRGGBB`).
- Source des données affichée en pied de page (obligation de la licence ODbL).

## Fausse API (mode `USE_MOCK: true`)

`mock-data.js` imite le contrat (mêmes URLs, JSON et codes HTTP) avec 4 lignes et 16 arrêts fictifs. Les comptes créés sont gardés dans le `localStorage` du navigateur. **Les mots de passe n'y sont pas hachés : usage développement uniquement.**
