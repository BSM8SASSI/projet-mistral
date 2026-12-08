/* ==========================================================
   Portail Réseau Mistral – logique front-end
   - Aucune donnée en dur : tout vient de l'API via fetch() (JSON uniquement)
   - Navigation sans rechargement (routes par #hash)
   - Toutes les données reçues sont échappées avant affichage (anti-XSS)
   ========================================================== */

/* ---------- Configuration (à adapter) ---------- */
const CONFIG = {
  // URL de base de l'API PHP, sans slash final.
  // Chemin RELATIF : marche sur XAMPP (localhost) comme sur MAMP (localhost:8888)
  API_BASE: "../backend/api",
  // true  = fausse API (js/mock-data.js), pour travailler sans le backend
  // false = vraie API PHP
  USE_MOCK: false,
  // Nombre d'heures affichées par sens de circulation
  MAX_HEURES: 8,
};

/* ---------- Utilitaires ---------- */
const $  = (sel, ctx = document) => ctx.querySelector(sel);
const $$ = (sel, ctx = document) => [...ctx.querySelectorAll(sel)];
const sleep = ms => new Promise(r => setTimeout(r, ms));

/** Échappe le HTML : à utiliser sur TOUTE donnée venant de l'API. */
const esc = s => String(s ?? "").replace(/[&<>"']/g, c =>
  ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));

const enc = encodeURIComponent;

/** Couleur de ligne : n'accepte qu'un code hexadécimal valide (évite l'injection CSS). */
function couleurSure(c) {
  c = String(c || "").replace(/^#/, "");
  return /^[0-9a-f]{6}$/i.test(c) ? "#" + c : "#0b4f8a";
}
/** Texte noir ou blanc selon la luminosité du fond. */
function texteSur(hex) {
  const n = parseInt(hex.slice(1), 16);
  const lum = 0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255);
  return lum > 160 ? "#111111" : "#ffffff";
}

function badgeLigne(ligne, taille = "") {
  const c = couleurSure(ligne.couleur);
  return `<span class="line-badge ${taille}" style="background:${c};color:${texteSur(c)}">${esc(ligne.numero)}</span>`;
}

/* ---------- État de l'application ---------- */
const state = {
  user: null,                 // pseudo si connecté
  role: null,                 // "admin" ou "utilisateur" (renvoyé par l'API)
  lignes: [],                 // cache de la liste des lignes (pour colorer les pastilles)
  favoris: new Set(),         // ids d'arrêts favoris (si connecté)
};
const ligneParNumero = num => state.lignes.find(l => String(l.numero) === String(num));

try { state.user = localStorage.getItem("mistral_pseudo"); } catch { /* stockage indisponible */ }
function memoriserUser(pseudo, role = null) {
  state.user = pseudo;
  state.role = pseudo ? role : null;   // le rôle vient toujours du serveur (jamais du stockage local)
  try { pseudo ? localStorage.setItem("mistral_pseudo", pseudo) : localStorage.removeItem("mistral_pseudo"); } catch { /* ignoré */ }
}

/* ---------- Couche API ---------- */
class ApiError extends Error {
  constructor(status, message) { super(message); this.status = status; }
}

const MESSAGES_PAR_DEFAUT = {
  400: "Requête invalide.",
  401: "Connexion requise.",
  404: "Ressource introuvable.",
  500: "Le serveur a rencontré un problème. Réessaie dans un instant.",
};

/**
 * Appelle un endpoint du backend et renvoie le JSON.
 * Lève une ApiError si le code HTTP n'est pas 2xx.
 */
async function api(endpoint, { method = "GET", params = null, body = null } = {}) {
  let status, data;

  if (CONFIG.USE_MOCK) {
    await sleep(180);                                   // simule la latence réseau
    ({ status, data } = mockRequest(method, endpoint, params || {}, body || {}));
  } else {
    const url = new URL(`${CONFIG.API_BASE}/${endpoint}`, location.href); // relatif → absolu
    if (params) Object.entries(params).forEach(([k, v]) => url.searchParams.set(k, v));

    const options = { method, credentials: "include", headers: { Accept: "application/json" } };
    if (body) options.body = new URLSearchParams(body); // form-urlencoded → lisible via $_POST côté PHP

    let res;
    try { res = await fetch(url, options); }
    catch { throw new ApiError(0, "Impossible de joindre le serveur. Vérifie que le backend est démarré."); }

    status = res.status;
    try { data = await res.json(); } catch { data = null; }
  }

  if (status >= 200 && status < 300) return data;

  // Session expirée / absente : on remet l'interface à l'état « déconnecté »
  if (status === 401 && endpoint !== "auth/connexion.php" && state.user) {
    memoriserUser(null); state.favoris.clear(); majNavigation();
  }
  throw new ApiError(status, data?.erreur || MESSAGES_PAR_DEFAUT[status] || "Une erreur est survenue.");
}

/* ---------- Affichage générique ---------- */
const app = $("#app");

function toast(message, type = "dark") {
  const el = document.createElement("div");
  el.className = `toast align-items-center text-bg-${type} border-0`;
  el.setAttribute("role", "status");
  el.innerHTML = `<div class="d-flex"><div class="toast-body">${esc(message)}</div>
    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fermer"></button></div>`;
  $("#toasts").appendChild(el);
  const t = new bootstrap.Toast(el, { delay: 3500 });
  el.addEventListener("hidden.bs.toast", () => el.remove());
  t.show();
}

const htmlChargement = (txt = "Chargement…") =>
  `<div class="etat"><div class="spinner-border text-primary mb-3" role="status"></div><div>${esc(txt)}</div></div>`;

const htmlEtat = (icone, titre, detail = "") =>
  `<div class="etat"><i class="bi ${icone}"></i><h2 class="h5 text-body">${esc(titre)}</h2>${detail ? `<p class="mb-0">${esc(detail)}</p>` : ""}</div>`;

function htmlErreur(err) {
  if (err.status === 404) return htmlEtat("bi-emoji-frown", "Introuvable", err.message);
  return htmlEtat("bi-exclamation-triangle", "Oups", err.message);
}

/* ---------- Navigation : état connecté / déconnecté ---------- */
function majNavigation() {
  const zone = $("#navCompte");
  $("#navFavoris").classList.toggle("d-none", !state.user);

  if (state.user) {
    zone.innerHTML = `
      <div class="dropdown">
        <button class="btn btn-soleil btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
          <i class="bi bi-person-circle me-1"></i>${esc(state.user)}
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><a class="dropdown-item" href="#/favoris"><i class="bi bi-star me-2"></i>Mes favoris</a></li>
          ${state.role === "admin" ? `<li><a class="dropdown-item" href="#/admin"><i class="bi bi-shield-lock me-2"></i>Administration</a></li>` : ""}
          <li><hr class="dropdown-divider"></li>
          <li><button class="dropdown-item" id="btnDeconnexion"><i class="bi bi-box-arrow-right me-2"></i>Se déconnecter</button></li>
        </ul>
      </div>`;
    $("#btnDeconnexion").addEventListener("click", deconnexion);
  } else {
    zone.innerHTML = `<button class="btn btn-soleil btn-sm" id="btnOuvrirAuth"><i class="bi bi-person me-1"></i>Connexion</button>`;
    $("#btnOuvrirAuth").addEventListener("click", () => ouvrirAuth());
  }
}

function surbrillanceMenu(nom) {
  $$("[data-route]").forEach(a => a.classList.toggle("active", a.dataset.route === nom));
}

/* ---------- Authentification ---------- */
const modalAuth = new bootstrap.Modal($("#modalAuth"));

function ouvrirAuth(onglet = "connexion") {
  $("#authErreur").classList.add("d-none");
  bootstrap.Tab.getOrCreateInstance($(onglet === "inscription" ? "#tabInscription" : "#tabConnexion")).show();
  modalAuth.show();
}
function erreurAuth(msg) {
  const box = $("#authErreur");
  box.textContent = msg;
  box.classList.remove("d-none");
}

async function chargerFavoris() {
  try {
    const liste = await api("favoris.php");
    state.favoris = new Set(liste.map(f => String(f.id)));
  } catch { state.favoris.clear(); }
}

async function deconnexion() {
  try { await api("auth/deconnexion.php", { method: "POST" }); } catch { /* on déconnecte côté interface quoi qu'il arrive */ }
  memoriserUser(null); state.favoris.clear();
  majNavigation();
  toast("Tu es déconnecté.");
  router();
}

$("#paneConnexion").addEventListener("submit", async e => {
  e.preventDefault();
  const form = e.currentTarget;
  form.classList.add("was-validated");
  if (!form.checkValidity()) return;
  const btn = $("button[type=submit]", form); btn.disabled = true;
  try {
    const r = await api("auth/connexion.php", { method: "POST",
      body: { pseudo: form.pseudo.value.trim(), mot_de_passe: form.mot_de_passe.value } });
    memoriserUser(r.pseudo, r.role);
    await chargerFavoris();
    form.reset(); form.classList.remove("was-validated");
    modalAuth.hide(); majNavigation(); router();
    toast(`Bienvenue ${r.pseudo} !`, "success");
  } catch (err) { erreurAuth(err.message); }
  finally { btn.disabled = false; }
});

$("#paneInscription").addEventListener("submit", async e => {
  e.preventDefault();
  const form = e.currentTarget;
  // Confirmation du mot de passe
  $("#insMdp2").setCustomValidity($("#insMdp2").value === $("#insMdp").value ? "" : "différent");
  form.classList.add("was-validated");
  if (!form.checkValidity()) return;
  const btn = $("button[type=submit]", form); btn.disabled = true;
  const pseudo = form.pseudo.value.trim(), mdp = form.mot_de_passe.value;
  try {
    await api("auth/inscription.php", { method: "POST", body: { pseudo, mot_de_passe: mdp } });
    // Compte créé → connexion automatique
    const r = await api("auth/connexion.php", { method: "POST", body: { pseudo, mot_de_passe: mdp } });
    memoriserUser(r.pseudo, r.role);
    await chargerFavoris();
    form.reset(); form.classList.remove("was-validated");
    modalAuth.hide(); majNavigation(); router();
    toast("Compte créé, tu es connecté !", "success");
  } catch (err) { erreurAuth(err.message); }
  finally { btn.disabled = false; }
});
$("#insMdp2").addEventListener("input", () => $("#insMdp2").setCustomValidity(""));

/* ---------- Favoris ---------- */
async function basculerFavori(arretId, bouton) {
  if (!state.user) { ouvrirAuth(); return; }
  const estFavori = state.favoris.has(arretId);
  bouton.disabled = true;
  try {
    if (estFavori) {
      await api("favoris.php", { method: "DELETE", params: { arret: arretId } });
      state.favoris.delete(arretId);
      toast("Retiré des favoris.");
    } else {
      await api("favoris.php", { method: "POST", body: { arret: arretId } });
      state.favoris.add(arretId);
      toast("Ajouté aux favoris.", "success");
    }
    majBoutonFavori(bouton, arretId);
  } catch (err) {
    toast(err.status === 401 ? "Ta session a expiré, reconnecte-toi." : err.message, "danger");
  } finally { bouton.disabled = false; }
}

function majBoutonFavori(btn, arretId) {
  const actif = state.favoris.has(arretId);
  btn.classList.toggle("actif", actif);
  btn.setAttribute("aria-pressed", actif);
  btn.innerHTML = `<i class="bi ${actif ? "bi-star-fill" : "bi-star"} me-1"></i>${actif ? "Favori" : "Ajouter aux favoris"}`;
}

/* ---------- Routeur ---------- */
let jeton = 0;   // évite qu'une réponse lente écrase une page plus récente

const routes = [
  [/^#\/admin$/,              () => pageAdmin,    "admin"],
  [/^#?\/?$/,                 () => pageAccueil,  "accueil"],
  [/^#\/lignes$/,             () => pageLignes,   "lignes"],
  [/^#\/lignes\/([^/]+)(?:\/([01]))?$/, () => pageLigne, "lignes"],   // #/lignes/ID ou #/lignes/ID/1 (sens)
  [/^#\/arrets\/([^/]+)$/,    () => pageArret,    "accueil"],
  [/^#\/favoris$/,            () => pageFavoris,  "favoris"],
];

function router() {
  const hash = location.hash || "#/";
  const mon = ++jeton;
  const perime = () => mon !== jeton;

  for (const [regex, choisir, menu] of routes) {
    const m = hash.match(regex);
    if (m) {
      surbrillanceMenu(menu);
      choisir()(perime, ...m.slice(1).filter(x => x !== undefined).map(decodeURIComponent));
      window.scrollTo({ top: 0 });
      return;
    }
  }
  app.innerHTML = `<div class="container py-5">${htmlEtat("bi-compass", "Page introuvable", "Cette adresse n'existe pas.")}</div>`;
}

/* ================= PAGE : accueil / recherche d'arrêt ================= */
function pageAccueil(perime) {
  app.innerHTML = `
    <section class="hero">
      <div class="container">
        <div class="row justify-content-center text-center">
          <div class="col-lg-8">
            <h1 class="display-5 mb-2">Où prenez-vous le bus&nbsp;?</h1>
            <p class="lead mb-4">Trouvez un arrêt du réseau Mistral et consultez ses prochains passages.</p>
            <form id="formRecherche" class="search-box d-flex align-items-center" role="search" autocomplete="off">
              <i class="bi bi-search me-2" aria-hidden="true"></i>
              <label for="champRecherche" class="visually-hidden">Nom d'un arrêt</label>
              <input id="champRecherche" class="form-control form-control-lg" type="search"
                     placeholder="Nom d'un arrêt, ex. : Gare" maxlength="60">
              <button class="btn btn-mistral btn-lg rounded-pill px-4" type="submit">Rechercher</button>
            </form>
          </div>
        </div>
      </div>
    </section>

    <div class="container results-wrap">
      <div class="row justify-content-center">
        <div class="col-lg-8"><div id="resultats"></div></div>
      </div>
      <section class="mt-5" aria-labelledby="titreLignesAccueil">
        <div class="d-flex justify-content-between align-items-baseline mb-3">
          <h2 class="h5 mb-0" id="titreLignesAccueil">Les lignes du réseau</h2>
          <a href="#/lignes" class="small">Tout voir</a>
        </div>
        <div id="lignesAccueil" class="d-flex flex-wrap gap-2"></div>
      </section>
    </div>`;

  const champ = $("#champRecherche"), zone = $("#resultats");
  let minuteur, derniereRecherche = 0;

  async function chercher() {
    const q = champ.value.trim();
    const num = ++derniereRecherche;
    if (q.length < 2) {                                   // évite l'appel qui renverrait un 400
      zone.innerHTML = q.length ? `<p class="text-center text-white-50 small">Saisis au moins 2 caractères.</p>` : "";
      return;
    }
    zone.innerHTML = `<div class="card shadow-sm"><div class="card-body">${htmlChargement("Recherche…")}</div></div>`;
    try {
      const arrets = await api("arrets.php", { params: { recherche: q } });
      if (perime() || num !== derniereRecherche) return;
      if (!arrets.length) {
        zone.innerHTML = `<div class="card shadow-sm"><div class="card-body">${htmlEtat("bi-geo-alt", "Aucun arrêt trouvé", `Rien ne correspond à « ${q} ».`)}</div></div>`;
        return;
      }
      zone.innerHTML = `
        <div class="card shadow-sm overflow-hidden">
          <div class="card-header bg-body fw-semibold">${arrets.length} arrêt${arrets.length > 1 ? "s" : ""} trouvé${arrets.length > 1 ? "s" : ""}</div>
          <div class="list-group list-group-flush list-arrets">
            ${arrets.map(a => `
              <a class="list-group-item list-group-item-action" href="#/arrets/${enc(a.id)}">
                <i class="bi bi-geo-alt-fill text-primary"></i>
                <span class="flex-grow-1">${esc(a.nom)}</span>
                <i class="bi bi-chevron-right text-body-tertiary"></i>
              </a>`).join("")}
          </div>
        </div>`;
    } catch (err) {
      if (perime() || num !== derniereRecherche) return;
      zone.innerHTML = `<div class="card shadow-sm"><div class="card-body">${htmlErreur(err)}</div></div>`;
    }
  }

  champ.addEventListener("input", () => { clearTimeout(minuteur); minuteur = setTimeout(chercher, 300); });
  $("#formRecherche").addEventListener("submit", e => { e.preventDefault(); clearTimeout(minuteur); chercher(); });
  champ.focus({ preventScroll: true });

  // Aperçu des lignes sous la recherche
  chargerLignes().then(lignes => {
    if (perime()) return;
    $("#lignesAccueil").innerHTML = lignes.map(l =>
      `<a href="#/lignes/${enc(l.id)}" class="text-decoration-none d-inline-flex align-items-center gap-2 btn btn-outline-secondary btn-sm rounded-pill">
         ${badgeLigne(l, "sm")}<span>${esc(l.nom)}</span></a>`).join("");
  }).catch(() => { if (!perime()) $("#lignesAccueil").innerHTML = `<span class="text-body-secondary small">Lignes indisponibles.</span>`; });
}

/* ================= PAGE : liste des lignes ================= */
async function chargerLignes() {
  if (!state.lignes.length) state.lignes = await api("lignes.php");
  return state.lignes;
}

async function pageLignes(perime) {
  app.innerHTML = `<div class="container py-4">
    <h1 class="h3 mb-1">Les lignes</h1>
    <p class="text-body-secondary mb-4">Choisis une ligne pour voir son tracé et ses arrêts.</p>
    <div id="contenu">${htmlChargement()}</div></div>`;
  try {
    const lignes = await chargerLignes();
    if (perime()) return;
    $("#contenu").innerHTML = lignes.length ? `
      <div class="row g-3">
        ${lignes.map(l => {
          const c = couleurSure(l.couleur);
          return `<div class="col-12 col-sm-6 col-lg-4">
            <a class="card card-ligne card-link h-100 shadow-sm" style="--ligne:${c}" href="#/lignes/${enc(l.id)}">
              <div class="card-body d-flex align-items-center gap-3">
                ${badgeLigne(l, "lg")}
                <div><div class="fw-semibold">${esc(l.nom)}</div><div class="small text-body-secondary">Voir le tracé</div></div>
              </div></a></div>`;
        }).join("")}
      </div>` : htmlEtat("bi-signpost-split", "Aucune ligne", "Aucune ligne n'a été importée.");
  } catch (err) { if (!perime()) $("#contenu").innerHTML = htmlErreur(err); }
}

/* ================= PAGE : fiche d'une ligne ================= */
/* Carte Leaflet : tracé réel de la ligne (l.trace, envoyé par lignes.php) + un rond par arrêt */
let carte = null;
function dessinerCarte(idElement, arrets, couleur, trace = null) {
  if (carte) { carte.remove(); carte = null; }
  const points = arrets.filter(a => a.lat && a.lon);
  if (!points.length || typeof L === "undefined") return;          // pas de coordonnées ou Leaflet absent
  carte = L.map(idElement);
  L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 19, attribution: "© OpenStreetMap" }).addTo(carte);
  const coords = points.map(a => [Number(a.lat), Number(a.lon)]);
  const parcours = trace && trace.length > 1 ? trace : coords;     // vrai tracé, sinon ligne droite
  if (couleur && parcours.length > 1) L.polyline(parcours, { color: couleur, weight: 5, opacity: 0.85 }).addTo(carte);
  points.forEach((a, i) => L.circleMarker(coords[i], { radius: 6, color: couleur || "#0b4f8a", fillColor: "#fff", fillOpacity: 1, weight: 3 })
    .addTo(carte).bindPopup(`<a href="#/arrets/${enc(a.id)}">${esc(a.nom)}</a>`));
  coords.length === 1 ? carte.setView(coords[0], 16) : carte.fitBounds(coords, { padding: [20, 20] });
}

async function pageLigne(perime, id, sens = "0") {
  app.innerHTML = `<div class="container py-4">${htmlChargement()}</div>`;
  try {
    const l = await api("lignes.php", { params: { id, sens } });
    if (perime()) return;
    const c = couleurSure(l.couleur), arrets = l.arrets || [];
    app.innerHTML = `
      <div class="container py-4">
        <nav aria-label="Fil d'Ariane"><ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="#/lignes">Lignes</a></li>
          <li class="breadcrumb-item active" aria-current="page">Ligne ${esc(l.numero)}</li></ol></nav>

        <header class="fiche-head d-flex align-items-center gap-3 mb-4" style="--ligne:${c};--on:${texteSur(c)}">
          <span class="line-badge lg" style="background:${texteSur(c)};color:${c}">${esc(l.numero)}</span>
          <div><h1 class="h3 mb-0">${esc(l.nom)}</h1>
            <div class="opacity-75">${arrets.length} arrêt${arrets.length > 1 ? "s" : ""} desservi${arrets.length > 1 ? "s" : ""}${l.direction ? ` · direction <strong>${esc(l.direction)}</strong>` : ""}</div></div>
          <a class="btn btn-sm ms-auto" style="background:rgba(255,255,255,.18);color:var(--on);border:1px solid currentColor" href="#/lignes/${enc(l.id)}/${sens === "1" ? "0" : "1"}"><i class="bi bi-arrow-left-right me-1"></i>Changer de sens</a>
        </header>

        <div class="row g-4"><div class="col-lg-5 order-lg-2">
          <div id="carteLigne" class="carte-ligne shadow-sm" role="img" aria-label="Carte du tracé de la ligne ${esc(l.numero)}"></div>
        </div><div class="col-lg-7 order-lg-1">
          <h2 class="h5 mb-3">Tracé de la ligne</h2>
          ${arrets.length ? `
          <ol class="timeline" style="--ligne:${c}">
            ${arrets.map((a, i) => `
              <li class="${i === 0 || i === arrets.length - 1 ? "terminus" : ""}">
                <a href="#/arrets/${enc(a.id)}">${esc(a.nom)}</a></li>`).join("")}
          </ol>` : htmlEtat("bi-geo", "Aucun arrêt", "Cette ligne n'a pas d'arrêts importés.")}
        </div></div>
      </div>`;
    dessinerCarte("carteLigne", arrets, c, l.trace);
  } catch (err) { if (!perime()) app.innerHTML = `<div class="container py-4">${htmlErreur(err)}</div>`; }
}

/* ================= PAGE : fiche d'un arrêt + horaires ================= */
/** Regroupe les passages par (ligne, direction) : un bloc par sens de circulation. */
function grouperPassages(passages) {
  const groupes = new Map();
  passages.forEach(p => {
    const cle = `${p.ligne}||${p.direction}`;
    if (!groupes.has(cle)) groupes.set(cle, { ligne: p.ligne, direction: p.direction, heures: [] });
    groupes.get(cle).heures.push(p.heure);
  });
  return [...groupes.values()].sort((a, b) => String(a.ligne).localeCompare(String(b.ligne), "fr", { numeric: true }));
}

function minutesAvant(heure) {
  const [h, m] = String(heure).split(":").map(Number);
  if (Number.isNaN(h) || Number.isNaN(m)) return null;
  const now = new Date();
  let diff = h * 60 + m - (now.getHours() * 60 + now.getMinutes());
  if (diff < -60) diff += 1440;                           // passage après minuit
  return diff;
}

function htmlGroupes(groupes) {
  if (!groupes.length) return htmlEtat("bi-clock", "Aucun passage prévu", "Pas de passage théorique à venir pour cette sélection.");
  return `<div class="row g-3">${groupes.map(g => {
    const l = ligneParNumero(g.ligne) || { numero: g.ligne, couleur: "#6c757d" };
    const heures = g.heures.slice(0, CONFIG.MAX_HEURES);
    const d = minutesAvant(heures[0]);
    const dans = d !== null && d >= 0 && d <= 90 ? (d === 0 ? "à l'instant" : `dans ${d} min`) : "";
    return `<div class="col-12 col-md-6"><div class="card passage-card shadow-sm h-100">
      <div class="card-header d-flex align-items-center gap-2 py-3">
        ${badgeLigne(l)}<div class="small text-body-secondary lh-sm">Direction<br><strong class="text-body">${esc(g.direction)}</strong></div>
      </div>
      <div class="card-body">
        <div class="d-flex flex-wrap gap-2">
          ${heures.map((h, i) => `<span class="heure ${i === 0 ? "prochain" : ""}">${esc(h)}</span>`).join("")}
        </div>
        ${dans ? `<div class="dans mt-2"><i class="bi bi-clock me-1"></i>Prochain passage ${dans}</div>` : ""}
      </div></div></div>`;
  }).join("")}</div>`;
}

async function pageArret(perime, id) {
  app.innerHTML = `<div class="container py-4">${htmlChargement()}</div>`;
  await chargerLignes().catch(() => {});                  // pour colorer les pastilles
  const [rH, rA] = await Promise.allSettled([
    api("horaires.php", { params: { arret: id } }),
    api("arrets.php", { params: { id } }),                // optionnel : fiche détaillée (voir README)
  ]);
  if (perime()) return;

  if (rH.status === "rejected") { app.innerHTML = `<div class="container py-4">${htmlErreur(rH.reason)}</div>`; return; }

  const passages = rH.value.passages || [];
  const fiche = rA.status === "fulfilled" ? rA.value : null;
  const nom = fiche?.nom || rH.value.arret || "Arrêt";

  // Lignes desservies : fournies par l'API si possible, sinon déduites des horaires
  const lignes = fiche?.lignes ||
    [...new Set(passages.map(p => p.ligne))].map(n => ligneParNumero(n) || { numero: n, couleur: "#6c757d" });

  const groupes = grouperPassages(passages);
  const nums = [...new Set(groupes.map(g => g.ligne))];

  app.innerHTML = `
    <div class="container py-4">
      <nav aria-label="Fil d'Ariane"><ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="#/">Arrêts</a></li>
        <li class="breadcrumb-item active" aria-current="page">${esc(nom)}</li></ol></nav>

      <header class="card border-0 shadow-sm mb-4"><div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
          <h1 class="h3 mb-2"><i class="bi bi-geo-alt-fill text-primary me-2"></i>${esc(nom)}</h1>
          <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small text-body-secondary">Lignes :</span>
            ${lignes.length ? lignes.map(l => l.id
              ? `<a href="#/lignes/${enc(l.id)}" title="${esc(l.nom || "")}" class="text-decoration-none">${badgeLigne(l, "sm")}</a>`
              : badgeLigne(l, "sm")).join("") : `<span class="small text-body-secondary">—</span>`}
          </div>
        </div>
        <button class="btn btn-outline-secondary btn-fav" id="btnFav" type="button"></button>
      </div></header>

      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h5 mb-0">Prochains passages <span class="badge text-bg-secondary fw-normal">théoriques</span></h2>
        <div class="d-flex flex-wrap gap-2" id="filtres" role="group" aria-label="Filtrer par ligne"></div>
      </div>
      <div id="passages"></div>
    </div>`;

  // Bouton favori (nécessite un compte)
  const btnFav = $("#btnFav");
  if (state.user && state.favoris.size === 0) await chargerFavoris();
  if (perime()) return;
  majBoutonFavori(btnFav, id);
  btnFav.addEventListener("click", () => basculerFavori(id, btnFav));

  // Filtre par ligne (côté client)
  const filtres = $("#filtres"), zone = $("#passages");
  function afficher(num) {
    zone.innerHTML = htmlGroupes(num ? groupes.filter(g => String(g.ligne) === String(num)) : groupes);
    $$("button", filtres).forEach(b => {
      const actif = (b.dataset.ligne || "") === (num || "");
      b.classList.toggle("active", actif); b.setAttribute("aria-pressed", actif);
    });
  }
  if (nums.length > 1) {
    filtres.innerHTML = `<button class="btn btn-sm btn-outline-secondary chip-filter" data-ligne="">Toutes</button>` +
      nums.map(n => `<button class="btn btn-sm btn-outline-secondary chip-filter" data-ligne="${esc(n)}">Ligne ${esc(n)}</button>`).join("");
    filtres.addEventListener("click", e => { const b = e.target.closest("button"); if (b) afficher(b.dataset.ligne); });
  }
  afficher("");
}

/* ================= PAGE : favoris (réservée aux connectés) ================= */
async function pageFavoris(perime) {
  app.innerHTML = `<div class="container py-4">
    <h1 class="h3 mb-4"><i class="bi bi-star-fill text-warning me-2"></i>Mes favoris</h1>
    <div id="contenu">${htmlChargement()}</div></div>`;
  try {
    const favoris = await api("favoris.php");
    if (perime()) return;
    state.favoris = new Set(favoris.map(f => String(f.id)));
    $("#contenu").innerHTML = favoris.length ? `
      <div class="list-group shadow-sm list-arrets" id="listeFav">
        ${favoris.map(f => `
          <div class="list-group-item d-flex align-items-center gap-3" data-id="${esc(f.id)}">
            <a class="flex-grow-1 text-decoration-none text-body" href="#/arrets/${enc(f.id)}">
              <i class="bi bi-geo-alt-fill text-primary me-2"></i>${esc(f.nom)}</a>
            <button class="btn btn-sm btn-outline-danger" data-retirer="${esc(f.id)}" aria-label="Retirer ${esc(f.nom)} des favoris">
              <i class="bi bi-trash"></i></button>
          </div>`).join("")}
      </div>` : htmlEtat("bi-star", "Pas encore de favori", "Ouvre la fiche d'un arrêt et clique sur « Ajouter aux favoris ».");

    $("#listeFav")?.addEventListener("click", async e => {
      const b = e.target.closest("[data-retirer]"); if (!b) return;
      b.disabled = true;
      try {
        await api("favoris.php", { method: "DELETE", params: { arret: b.dataset.retirer } });
        state.favoris.delete(b.dataset.retirer);
        toast("Retiré des favoris."); pageFavoris(perime);
      } catch (err) { toast(err.message, "danger"); b.disabled = false; }
    });
  } catch (err) {
    if (perime()) return;
    if (err.status === 401) {                              // cas exigé par le cahier des charges : message propre
      $("#contenu").innerHTML = `
        <div class="etat"><i class="bi bi-lock"></i>
          <h2 class="h5 text-body">Connectez-vous pour accéder à vos favoris</h2>
          <p>Les favoris sont liés à ton compte et retrouvés sur tous tes appareils.</p>
          <button class="btn btn-mistral" id="btnConnexionFav">Se connecter</button></div>`;
      $("#btnConnexionFav").addEventListener("click", () => ouvrirAuth());
    } else { $("#contenu").innerHTML = htmlErreur(err); }
  }
}


/* ================= PAGE : administration (réservée aux admins) ================= */
const fmtDate = d => { const x = new Date(String(d).replace(" ", "T")); return isNaN(x) ? esc(d) : x.toLocaleString("fr-FR", { dateStyle: "short", timeStyle: "short" }); };

async function pageAdmin(perime) {
  app.innerHTML = `<div class="container py-4">${htmlChargement()}</div>`;
  if (state.role !== "admin") {
    app.innerHTML = `<div class="container py-4">${htmlEtat("bi-shield-lock", "Accès réservé aux administrateurs", state.user ? "Ton compte n'a pas le rôle admin." : "Connecte-toi avec un compte administrateur.")}</div>`;
    if (!state.user) ouvrirAuth();
    return;
  }

  // Les 3 appels partent en même temps
  const [rS, rU, rB] = await Promise.allSettled([
    api("admin/stats.php"), api("admin/utilisateurs.php"), api("admin/blocages.php"),
  ]);
  if (perime()) return;
  const echec = [rS, rU, rB].find(r => r.status === "rejected");
  if (echec) { app.innerHTML = `<div class="container py-4">${htmlErreur(echec.reason)}</div>`; return; }
  const st = rS.value, comptes = rU.value, bloques = rB.value;

  const tuile = (icone, chiffre, libelle) => `
    <div class="col-6 col-lg-3"><div class="card shadow-sm h-100"><div class="card-body">
      <div class="text-body-secondary small"><i class="bi ${icone} me-1"></i>${esc(libelle)}</div>
      <div class="fs-2 fw-bold">${esc(chiffre)}</div></div></div></div>`;

  app.innerHTML = `
    <div class="container py-4">
      <h1 class="h3 mb-4"><i class="bi bi-shield-lock me-2"></i>Administration</h1>

      <div class="row g-3 mb-4">
        ${tuile("bi-people", st.utilisateurs.total, "Comptes")}
        ${tuile("bi-person-plus", st.utilisateurs.nouveaux_7j, "Nouveaux (7 jours)")}
        ${tuile("bi-star", st.favoris.total, "Favoris")}
        ${tuile("bi-exclamation-octagon", st.securite.echecs_connexion_24h, "Connexions ratées (24 h)")}
      </div>

      <div class="row g-4">
        <div class="col-lg-8">
          <div class="card shadow-sm">
            <div class="card-header bg-body fw-semibold">Comptes (${comptes.length})</div>
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Pseudo</th><th>Rôle</th><th>Créé le</th><th class="text-end">Favoris</th><th></th></tr></thead>
                <tbody>
                  ${comptes.map(c => `<tr>
                    <td class="fw-semibold">${esc(c.pseudo)}</td>
                    <td>${c.role === "admin" ? `<span class="badge text-bg-warning">admin</span>` : `<span class="badge text-bg-light">utilisateur</span>`}</td>
                    <td class="small text-body-secondary">${fmtDate(c.cree_le)}</td>
                    <td class="text-end">${esc(c.nb_favoris)}</td>
                    <td class="text-end">${c.role === "admin" ? "" :
                      `<button class="btn btn-sm btn-outline-danger" data-suppr="${esc(c.id)}" data-pseudo="${esc(c.pseudo)}" aria-label="Supprimer le compte ${esc(c.pseudo)}"><i class="bi bi-trash"></i></button>`}</td>
                  </tr>`).join("")}
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="col-lg-4 d-flex flex-column gap-4">
          <div class="card shadow-sm">
            <div class="card-header bg-body fw-semibold">Comptes bloqués</div>
            ${bloques.length ? `<ul class="list-group list-group-flush">${bloques.map(b => `
              <li class="list-group-item d-flex align-items-center gap-2">
                <div class="flex-grow-1"><div class="fw-semibold">${esc(b.pseudo)}</div>
                  <div class="small text-body-secondary">${esc(b.echecs)} échecs · ${fmtDate(b.dernier_essai)}</div></div>
                <button class="btn btn-sm btn-outline-success" data-debloquer="${esc(b.pseudo)}">Débloquer</button>
              </li>`).join("")}</ul>`
            : `<div class="card-body small text-body-secondary">Aucun compte bloqué.</div>`}
          </div>

          <div class="card shadow-sm">
            <div class="card-header bg-body fw-semibold">Arrêts les plus en favoris</div>
            ${st.favoris.top_arrets.length ? `<ol class="list-group list-group-flush list-group-numbered">${st.favoris.top_arrets.map(a => `
              <li class="list-group-item d-flex justify-content-between"><a href="#/arrets/${enc(a.id)}">${esc(a.nom)}</a>
                <span class="badge text-bg-secondary">${esc(a.favoris)}</span></li>`).join("")}</ol>`
            : `<div class="card-body small text-body-secondary">Aucun favori pour l'instant.</div>`}
          </div>

          <div class="small text-body-secondary">Données bus : ${esc(st.donnees_bus.lignes)} lignes · ${esc(st.donnees_bus.arrets)} arrêts · ${esc(st.donnees_bus.horaires)} horaires</div>
        </div>
      </div>
    </div>`;

  app.querySelector("table")?.addEventListener("click", async e => {
    const b = e.target.closest("[data-suppr]"); if (!b) return;
    if (!confirm(`Supprimer le compte « ${b.dataset.pseudo} » et ses favoris ? C'est définitif.`)) return;
    b.disabled = true;
    try {
      await api("admin/utilisateurs.php", { method: "DELETE", params: { id: b.dataset.suppr } });
      toast(`Compte « ${b.dataset.pseudo} » supprimé.`); pageAdmin(perime);
    } catch (err) { toast(err.message, "danger"); b.disabled = false; }
  });
  app.querySelectorAll("[data-debloquer]").forEach(b => b.addEventListener("click", async () => {
    b.disabled = true;
    try {
      await api("admin/blocages.php", { method: "DELETE", params: { pseudo: b.dataset.debloquer } });
      toast(`« ${b.dataset.debloquer} » débloqué.`, "success"); pageAdmin(perime);
    } catch (err) { toast(err.message, "danger"); b.disabled = false; }
  }));
}

/* ---------- Démarrage ---------- */
function appliquerTheme() {                               // thème clair/sombre selon le système
  const mq = matchMedia("(prefers-color-scheme: dark)");
  const set = () => document.documentElement.setAttribute("data-bs-theme", mq.matches ? "dark" : "light");
  set(); mq.addEventListener("change", set);
}

async function demarrer() {
  appliquerTheme();
  majNavigation();
  window.addEventListener("hashchange", router);
  router();

  // Vérifie qu'une session mémorisée est toujours valide côté serveur, et récupère le rôle
  if (state.user) {
    try {
      const moi = await api("auth/moi.php");
      if (moi.connecte) { memoriserUser(moi.pseudo, moi.role); majNavigation(); }
      else { memoriserUser(null); majNavigation(); }
    } catch { /* serveur injoignable : on garde l'état local */ }
  }
  if (state.user) {
    try {
      const liste = await api("favoris.php");
      state.favoris = new Set(liste.map(f => String(f.id)));
    } catch (err) {
      if (err.status === 401) { memoriserUser(null); majNavigation(); }
    }
  }
}
demarrer();
