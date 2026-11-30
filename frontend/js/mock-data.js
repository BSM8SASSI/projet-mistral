/* ==========================================================
   Fausse API pour développer le front sans le backend.
   Elle imite le contrat d'API du cahier des charges (section 4.2) :
   mêmes URLs, mêmes JSON, mêmes codes HTTP (200, 201, 400, 401, 404).
   Activée par CONFIG.USE_MOCK = true dans app.js.
   ⚠ Ne sert qu'au développement : les mots de passe ne sont PAS hachés ici.
   ========================================================== */

const MOCK_ARRETS = {
  A001: "Gare Routière",      A002: "Gare SNCF",          A003: "Place de la Liberté",
  A004: "Hôpital Sainte-Musse", A005: "Palais de Justice", A006: "Mayol",
  A007: "Faculté de Droit",   A008: "Université La Garde", A009: "Jean Jaurès",
  A010: "La Garde Centre",    A011: "La Garde Mairie",    A012: "Port de Toulon",
  A013: "Champ de Mars",      A014: "Mourillon Plage",    A015: "Six-Fours Centre",
  A016: "Brunet",
};

const MOCK_LIGNES = [
  { id: "U",  numero: "U", nom: "Gare Routière - Université", couleur: "#0B5FA5",
    arrets: ["A001", "A002", "A005", "A006", "A007", "A008"] },
  { id: "L1", numero: "1", nom: "Gare - La Garde",            couleur: "#E30613",
    arrets: ["A001", "A003", "A004", "A009", "A010", "A011"] },
  { id: "L2", numero: "2", nom: "Port - Mourillon",           couleur: "#F39200",
    arrets: ["A012", "A003", "A002", "A013", "A014"] },
  { id: "L3", numero: "3", nom: "Six-Fours - Toulon",         couleur: "#009640",
    arrets: ["A015", "A016", "A003", "A001", "A004"] },
];

const mockStore = {
  get(cle, defaut) { try { return JSON.parse(localStorage.getItem(cle)) ?? defaut; } catch { return defaut; } },
  set(cle, val)    { try { localStorage.setItem(cle, JSON.stringify(val)); } catch { /* ignoré */ } },
};

function mockSession()        { try { return sessionStorage.getItem("mock_user"); } catch { return null; } }
function mockSetSession(p)    { try { p ? sessionStorage.setItem("mock_user", p) : sessionStorage.removeItem("mock_user"); } catch { /* ignoré */ } }

function mockHoraires(arretId) {
  const maintenant = new Date();
  const base = maintenant.getHours() * 60 + maintenant.getMinutes();
  const passages = [];
  MOCK_LIGNES.filter(l => l.arrets.includes(arretId)).forEach((ligne, i) => {
    const idx = ligne.arrets.indexOf(arretId);
    const premier = ligne.arrets[0], dernier = ligne.arrets[ligne.arrets.length - 1];
    const sens = [];
    if (idx < ligne.arrets.length - 1) sens.push(MOCK_ARRETS[dernier]);
    if (idx > 0)                        sens.push(MOCK_ARRETS[premier]);
    sens.forEach((direction, s) => {
      const pas = 9 + i * 3 + s * 2;               // fréquence différente par ligne / sens
      for (let k = 0; k < 7; k++) {
        const t = (base + 3 + s * 4 + k * pas) % 1440;
        const hh = String(Math.floor(t / 60)).padStart(2, "0");
        const mm = String(t % 60).padStart(2, "0");
        passages.push({ ligne: ligne.numero, direction, heure: `${hh}:${mm}` });
      }
    });
  });
  return passages;
}

/** Point d'entrée : renvoie { status, data } comme le ferait le vrai backend. */
function mockRequest(method, endpoint, query, body) {
  const ok = (data, status = 200) => ({ status, data });
  const ko = (status, msg)        => ({ status, data: { erreur: msg } });
  const lignePublique = l => ({ id: l.id, numero: l.numero, nom: l.nom, couleur: l.couleur });

  switch (endpoint) {
    case "lignes.php": {
      if (query.id === undefined) return ok(MOCK_LIGNES.map(lignePublique));
      const l = MOCK_LIGNES.find(x => x.id === query.id);
      if (!l) return ko(404, "Ligne introuvable.");
      return ok({ ...lignePublique(l), arrets: l.arrets.map(id => ({ id, nom: MOCK_ARRETS[id] })) });
    }

    case "arrets.php": {
      if (query.id !== undefined) {                       // fiche d'un arrêt (extension du contrat)
        if (!MOCK_ARRETS[query.id]) return ko(404, "Arrêt introuvable.");
        const lignes = MOCK_LIGNES.filter(l => l.arrets.includes(query.id)).map(lignePublique);
        return ok({ id: query.id, nom: MOCK_ARRETS[query.id], lignes });
      }
      const q = (query.recherche || "").trim().toLowerCase();
      if (!q) return ko(400, "Le paramètre « recherche » est obligatoire.");
      return ok(Object.entries(MOCK_ARRETS)
        .filter(([, nom]) => nom.toLowerCase().includes(q))
        .map(([id, nom]) => ({ id, nom })));
    }

    case "horaires.php": {
      if (!query.arret) return ko(400, "Le paramètre « arret » est obligatoire.");
      if (!MOCK_ARRETS[query.arret]) return ko(404, "Arrêt introuvable.");
      return ok({ arret: MOCK_ARRETS[query.arret], passages: mockHoraires(query.arret) });
    }

    case "auth/inscription.php": {
      const pseudo = (body.pseudo || "").trim(), mdp = body.mot_de_passe || "";
      if (!pseudo || !mdp) return ko(400, "Pseudo et mot de passe obligatoires.");
      const users = mockStore.get("mock_users", {});
      if (users[pseudo]) return ko(400, "Ce pseudo est déjà utilisé.");
      users[pseudo] = mdp; mockStore.set("mock_users", users);
      return ok({ message: "Compte créé." }, 201);
    }

    case "auth/connexion.php": {
      const users = mockStore.get("mock_users", {});
      if (users[body.pseudo] === undefined || users[body.pseudo] !== body.mot_de_passe)
        return ko(401, "Pseudo ou mot de passe incorrect.");
      mockSetSession(body.pseudo);
      return ok({ connecte: true, pseudo: body.pseudo });
    }

    case "auth/deconnexion.php":
      mockSetSession(null);
      return ok({ connecte: false });

    case "favoris.php": {
      const pseudo = mockSession();
      if (!pseudo) return ko(401, "Connexion requise.");
      const cle = "mock_favoris_" + pseudo;
      let favs = mockStore.get(cle, []);
      if (method === "GET") return ok(favs.map(id => ({ id, nom: MOCK_ARRETS[id] })));
      const id = method === "POST" ? body.arret : query.arret;
      if (!id) return ko(400, "Le paramètre « arret » est obligatoire.");
      if (!MOCK_ARRETS[id]) return ko(404, "Arrêt introuvable.");
      if (method === "POST")   { if (!favs.includes(id)) favs.push(id); mockStore.set(cle, favs); return ok({ message: "Favori ajouté." }, 201); }
      if (method === "DELETE") { favs = favs.filter(f => f !== id);      mockStore.set(cle, favs); return ok({ message: "Favori retiré." }); }
      return ko(400, "Méthode non gérée.");
    }

    default:
      return ko(404, "Endpoint inconnu.");
  }
}
