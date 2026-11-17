/* =====================================================================
   Portail Réseau Mistral — frontend
   Toutes les données viennent de NOTRE API PHP, via fetch(), en JSON.
   ===================================================================== */

// Adresse de l'API (chemin relatif : frontend/ et backend/ sont côte à côte)
const API = '../backend/api';

// État de connexion, mis à jour au chargement et après connexion/déconnexion
let utilisateur = { connecte: false, pseudo: null };

const contenu = document.getElementById('contenu');


/* ---------------------------------------------------------------------
   1. OUTILS
   --------------------------------------------------------------------- */

/**
 * Appelle l'API et renvoie le JSON.
 * Si le code HTTP n'est pas 2xx, lance une erreur contenant le code (err.statut)
 * et le message renvoyé par l'API (champ "erreur").
 */
async function appelApi(chemin, options = {}) {
  const reponse = await fetch(API + chemin, {
    credentials: 'same-origin', // envoie le cookie de session PHP
    ...options,
  });

  let donnees = null;
  try {
    donnees = await reponse.json();
  } catch {
    // réponse vide ou non-JSON
  }

  if (!reponse.ok) {
    const err = new Error(donnees?.erreur || 'Erreur ' + reponse.status);
    err.statut = reponse.status;
    throw err;
  }
  return donnees;
}

/** Envoie un objet en JSON avec la méthode POST. */
function envoyerJson(chemin, objet) {
  return appelApi(chemin, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(objet),
  });
}

/**
 * Protège contre l'injection de HTML (XSS) : à utiliser pour TOUTE donnée
 * insérée dans du HTML avec innerHTML.
 */
function esc(texte) {
  const div = document.createElement('div');
  div.textContent = texte ?? '';
  return div.innerHTML;
}

/** Pastille colorée avec le numéro de la ligne. */
function pastille(ligne) {
  const couleur = /^#[0-9A-Fa-f]{6}$/.test(ligne.couleur) ? ligne.couleur : '#888888';
  return `<span class="pastille" style="background:${couleur}">${esc(ligne.numero ?? ligne.ligne)}</span>`;
}

function afficherErreur(err) {
  contenu.innerHTML = `<p class="message erreur">${esc(err.message)}</p>`;
}

function afficherChargement() {
  contenu.innerHTML = '<p class="chargement">Chargement…</p>';
}


/* ---------------------------------------------------------------------
   2. CONNEXION : adapter l'en-tête
   --------------------------------------------------------------------- */

function majEntete() {
  document.getElementById('lien-favoris').hidden = !utilisateur.connecte;
  document.getElementById('bouton-deconnexion').hidden = !utilisateur.connecte;
  document.getElementById('lien-connexion').hidden = utilisateur.connecte;

  const pseudo = document.getElementById('pseudo-affiche');
  pseudo.hidden = !utilisateur.connecte;
  pseudo.textContent = utilisateur.connecte ? '👤 ' + utilisateur.pseudo : '';
}

async function verifierConnexion() {
  try {
    utilisateur = await appelApi('/auth/moi.php');
  } catch {
    utilisateur = { connecte: false, pseudo: null };
  }
  majEntete();
}

document.getElementById('bouton-deconnexion').addEventListener('click', async () => {
  await appelApi('/auth/deconnexion.php', { method: 'POST' });
  utilisateur = { connecte: false, pseudo: null };
  majEntete();
  location.hash = '#/';
});


/* ---------------------------------------------------------------------
   3. PAGES
   --------------------------------------------------------------------- */

// ----- Accueil : recherche d'arrêt -----
function pageAccueil() {
  contenu.innerHTML = `
    <h1>Rechercher un arrêt</h1>
    <div class="carte">
      <form id="form-recherche">
        <input id="champ-recherche" type="search" placeholder="Ex. : Gare, Liberté…" autocomplete="off">
      </form>
      <div id="resultats"></div>
    </div>
    <p><a href="#/lignes">Voir toutes les lignes →</a></p>
  `;

  const champ = document.getElementById('champ-recherche');
  const resultats = document.getElementById('resultats');
  let minuteur;

  // On lance la recherche 300 ms après la dernière frappe (évite un appel par lettre)
  champ.addEventListener('input', () => {
    clearTimeout(minuteur);
    minuteur = setTimeout(() => rechercher(champ.value.trim(), resultats), 300);
  });
  document.getElementById('form-recherche').addEventListener('submit', (e) => {
    e.preventDefault();
    rechercher(champ.value.trim(), resultats);
  });
  champ.focus();
}

async function rechercher(texte, zone) {
  if (texte === '') {
    zone.innerHTML = '';
    return;
  }
  try {
    const arrets = await appelApi('/arrets.php?recherche=' + encodeURIComponent(texte));
    if (arrets.length === 0) {
      zone.innerHTML = '<p class="vide">Aucun arrêt trouvé.</p>';
      return;
    }
    zone.innerHTML = '<ul class="liste">' + arrets.map(a =>
      `<li><a href="#/arret/${encodeURIComponent(a.id)}">📍 ${esc(a.nom)}</a></li>`
    ).join('') + '</ul>';
  } catch (err) {
    zone.innerHTML = `<p class="message erreur">${esc(err.message)}</p>`;
  }
}

// ----- Liste des lignes -----
async function pageLignes() {
  afficherChargement();
  try {
    const lignes = await appelApi('/lignes.php');
    contenu.innerHTML = `
      <h1>Lignes</h1>
      <div class="carte">
        <ul class="liste">
          ${lignes.map(l => `
            <li><a href="#/ligne/${encodeURIComponent(l.id)}">${pastille(l)} ${esc(l.nom)}</a></li>
          `).join('')}
        </ul>
      </div>`;
  } catch (err) {
    afficherErreur(err);
  }
}

// ----- Fiche d'une ligne : tracé ordonné -----
async function pageLigne(id, sens = '0') {
  afficherChargement();
  try {
    const ligne = await appelApi(`/lignes.php?id=${encodeURIComponent(id)}&sens=${sens}`);
    const autreSens = sens === '0' ? '1' : '0';

    contenu.innerHTML = `
      <h1>${pastille(ligne)} ${esc(ligne.nom)}</h1>
      <div class="carte">
        <p>Direction : <strong>${esc(ligne.direction ?? '—')}</strong></p>
        <a class="bouton secondaire" href="#/ligne/${encodeURIComponent(id)}/${autreSens}">⇄ Changer de sens</a>
      </div>
      <div class="carte">
        <div id="carte-ligne" class="plan"></div>
      </div>
      <div class="carte">
        <h2>Arrêts desservis (${ligne.arrets.length})</h2>
        ${ligne.arrets.length === 0
          ? '<p class="vide">Aucun arrêt dans ce sens.</p>'
          : `<ol class="trace" style="--couleur-ligne:${esc(ligne.couleur)}">
              ${ligne.arrets.map(a => `<li><a href="#/arret/${encodeURIComponent(a.id)}">${esc(a.nom)}</a></li>`).join('')}
            </ol>`}
      </div>`;

    dessinerCarte('carte-ligne', ligne.arrets, ligne.couleur, ligne.trace);
  } catch (err) {
    afficherErreur(err);
  }
}

// ----- Carte Leaflet -----
// Une seule carte à la fois : on la détruit avant d'en créer une nouvelle (changement de page).
let carte = null;

/**
 * Dessine une carte dans l'élément #idElement :
 *   arrets  = [{ id, nom, lat, lon }, ...]
 *   couleur = couleur de la ligne (trait qui relie les arrêts), ou null pour un seul arrêt
 *   trace   = (facultatif) points [lat, lon] du parcours réel dans les rues, envoyés par lignes.php
 */
function dessinerCarte(idElement, arrets, couleur, trace = null) {
  if (carte) { carte.remove(); carte = null; }
  const points = arrets.filter(a => a.lat && a.lon);
  if (points.length === 0 || typeof L === 'undefined') return; // pas de coordonnées ou Leaflet non chargé

  carte = L.map(idElement);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '© OpenStreetMap',
  }).addTo(carte);

  const coords = points.map(a => [Number(a.lat), Number(a.lon)]);

  // Le tracé de la ligne : le parcours réel s'il existe, sinon un trait qui relie les arrêts
  const parcours = trace && trace.length > 1 ? trace : coords;
  if (couleur && parcours.length > 1) {
    L.polyline(parcours, { color: couleur, weight: 5, opacity: 0.8 }).addTo(carte);
  }

  // Un rond par arrêt ; clic → bulle avec un lien vers la fiche de l'arrêt
  points.forEach((a, i) => {
    L.circleMarker(coords[i], { radius: 6, color: couleur || '#0057b8', fillColor: 'white', fillOpacity: 1, weight: 3 })
      .addTo(carte)
      .bindPopup(`<a href="#/arret/${encodeURIComponent(a.id)}">${esc(a.nom)}</a>`);
  });

  if (coords.length === 1) carte.setView(coords[0], 16);
  else carte.fitBounds(coords, { padding: [20, 20] });
}

// ----- Fiche d'un arrêt : lignes + prochains passages -----
async function pageArret(id) {
  afficherChargement();
  try {
    const arret = await appelApi('/arrets.php?id=' + encodeURIComponent(id));

    // Le bouton favori n'apparaît que si l'utilisateur est connecté
    let estFavori = false;
    if (utilisateur.connecte) {
      const favoris = await appelApi('/favoris.php');
      estFavori = favoris.some(f => f.id === arret.id);
    }

    contenu.innerHTML = `
      <div class="carte">
        <div class="entete-arret">
          <h1>📍 ${esc(arret.nom)}</h1>
          ${utilisateur.connecte
            ? `<button id="bouton-favori" class="bouton secondaire">${estFavori ? '★ Retirer des favoris' : '☆ Ajouter aux favoris'}</button>`
            : ''}
        </div>
        <h2>Lignes qui desservent cet arrêt</h2>
        <div class="pastilles">
          ${arret.lignes.map(l => `<a href="#/ligne/${encodeURIComponent(l.id)}" title="${esc(l.nom)}">${pastille(l)}</a>`).join('')
            || '<span class="vide">Aucune</span>'}
        </div>
      </div>

      <div class="carte">
        <h2>Prochains passages</h2>
        <div class="filtres">
          <select id="filtre-ligne">
            <option value="">Toutes les lignes</option>
            ${arret.lignes.map(l => `<option value="${esc(l.id)}">Ligne ${esc(l.numero)}</option>`).join('')}
          </select>
          <select id="filtre-sens">
            <option value="">Les deux sens</option>
            <option value="0">Sens aller</option>
            <option value="1">Sens retour</option>
          </select>
        </div>
        <div id="passages"><p class="chargement">Chargement…</p></div>
      </div>

      <div class="carte">
        <div id="carte-arret" class="plan petit"></div>
      </div>`;

    dessinerCarte('carte-arret', [arret], null);

    const filtreLigne = document.getElementById('filtre-ligne');
    const filtreSens = document.getElementById('filtre-sens');
    const charger = () => chargerPassages(id, filtreLigne.value, filtreSens.value);
    filtreLigne.addEventListener('change', charger);
    filtreSens.addEventListener('change', charger);
    charger();

    const boutonFavori = document.getElementById('bouton-favori');
    if (boutonFavori) {
      boutonFavori.addEventListener('click', async () => {
        try {
          if (estFavori) {
            await appelApi('/favoris.php?arret=' + encodeURIComponent(id), { method: 'DELETE' });
          } else {
            await envoyerJson('/favoris.php', { arret_id: id });
          }
          estFavori = !estFavori;
          boutonFavori.textContent = estFavori ? '★ Retirer des favoris' : '☆ Ajouter aux favoris';
        } catch (err) {
          alert(err.statut === 401 ? 'Connectez-vous pour gérer vos favoris.' : err.message);
        }
      });
    }
  } catch (err) {
    afficherErreur(err);
  }
}

async function chargerPassages(arretId, ligneId, sens) {
  const zone = document.getElementById('passages');
  zone.innerHTML = '<p class="chargement">Chargement…</p>';

  let url = '/horaires.php?arret=' + encodeURIComponent(arretId);
  if (ligneId) url += '&ligne=' + encodeURIComponent(ligneId);
  if (sens) url += '&sens=' + sens;

  try {
    const donnees = await appelApi(url);
    if (donnees.passages.length === 0) {
      zone.innerHTML = '<p class="vide">Plus aucun passage prévu aujourd\'hui.</p>';
      return;
    }
    zone.innerHTML = `
      <table>
        <thead><tr><th>Heure</th><th>Ligne</th><th>Direction</th></tr></thead>
        <tbody>
          ${donnees.passages.map(p => `
            <tr>
              <td class="heure">${esc(p.heure)}</td>
              <td>${pastille(p)}</td>
              <td>${esc(p.direction)}</td>
            </tr>`).join('')}
        </tbody>
      </table>`;
  } catch (err) {
    zone.innerHTML = `<p class="message erreur">${esc(err.message)}</p>`;
  }
}

// ----- Favoris (réservé aux connectés) -----
async function pageFavoris() {
  afficherChargement();
  try {
    const favoris = await appelApi('/favoris.php');
    contenu.innerHTML = `
      <h1>★ Mes arrêts favoris</h1>
      <div class="carte">
        ${favoris.length === 0
          ? '<p class="vide">Aucun favori pour l\'instant. Ouvrez un arrêt et cliquez sur « Ajouter aux favoris ».</p>'
          : `<ul class="liste">${favoris.map(f =>
              `<li><a href="#/arret/${encodeURIComponent(f.id)}">📍 ${esc(f.nom)}</a></li>`).join('')}</ul>`}
      </div>`;
  } catch (err) {
    // ⚠ Le 401 est affiché proprement, pas laissé en erreur brute
    if (err.statut === 401) {
      contenu.innerHTML = `
        <p class="message">Connectez-vous pour accéder à vos favoris.</p>
        <a class="bouton" href="#/connexion">Se connecter</a>`;
    } else {
      afficherErreur(err);
    }
  }
}

// ----- Connexion / inscription -----
function pageConnexion() {
  contenu.innerHTML = `
    <h1>Connexion</h1>
    <div class="carte">
      <form id="form-auth">
        <label for="pseudo">Pseudo</label>
        <input id="pseudo" required autocomplete="username">
        <label for="mdp">Mot de passe</label>
        <input id="mdp" type="password" required autocomplete="current-password">
        <div id="message-auth"></div>
        <button class="bouton" type="submit" data-action="connexion">Se connecter</button>
        <button class="bouton secondaire" type="submit" data-action="inscription">Créer un compte</button>
      </form>
    </div>`;

  const message = document.getElementById('message-auth');

  document.getElementById('form-auth').addEventListener('submit', async (e) => {
    e.preventDefault();
    const action = e.submitter.dataset.action; // quel bouton a été cliqué ?
    const identifiants = {
      pseudo: document.getElementById('pseudo').value.trim(),
      mot_de_passe: document.getElementById('mdp').value,
    };

    try {
      if (action === 'inscription') {
        await envoyerJson('/auth/inscription.php', identifiants);
      }
      // Après inscription, on connecte directement l'utilisateur
      utilisateur = await envoyerJson('/auth/connexion.php', identifiants);
      majEntete();
      location.hash = '#/favoris';
    } catch (err) {
      message.innerHTML = `<p class="message erreur">${esc(err.message)}</p>`;
    }
  });
}


/* ---------------------------------------------------------------------
   4. ROUTEUR : choisit la page selon l'adresse après le #
      #/              → accueil
      #/lignes        → liste des lignes
      #/ligne/ID[/S]  → fiche ligne (S = sens 0 ou 1)
      #/arret/ID      → fiche arrêt
      #/favoris       → favoris
      #/connexion     → connexion
   --------------------------------------------------------------------- */

function router() {
  const morceaux = location.hash.replace(/^#\/?/, '').split('/').map(decodeURIComponent);
  const page = morceaux[0];

  if (page === 'lignes') pageLignes();
  else if (page === 'ligne' && morceaux[1]) pageLigne(morceaux[1], morceaux[2] === '1' ? '1' : '0');
  else if (page === 'arret' && morceaux[1]) pageArret(morceaux[1]);
  else if (page === 'favoris') pageFavoris();
  else if (page === 'connexion') pageConnexion();
  else pageAccueil();

  window.scrollTo(0, 0);
}

window.addEventListener('hashchange', router);

// Démarrage : on vérifie d'abord la connexion, puis on affiche la page
verifierConnexion().then(router);
