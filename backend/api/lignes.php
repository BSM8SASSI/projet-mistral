<?php
/**
 * GET /api/lignes.php            → liste de toutes les lignes importées
 * GET /api/lignes.php?id=X       → détail d'une ligne + liste ordonnée de ses arrêts
 * GET /api/lignes.php?id=X&sens=1 → idem, dans l'autre sens
 *   (la réponse contient aussi "trace" : les points GPS du parcours réel, pour la carte)
 *
 * ⭐ C'est le fichier MODÈLE : tous les autres endpoints suivent la même structure :
 *   1. inclure _commun.php      2. vérifier la méthode
 *   3. lire + VALIDER les paramètres   4. requête préparée   5. repondre()
 */

require_once __DIR__ . '/_commun.php';
exiger_methode('GET');

$pdo = getPDO();
$id = texte($_GET, 'id');

// ---------- Cas 1 : pas de paramètre id → toutes les lignes ----------
if ($id === null) {
    // Pas de donnée utilisateur dans cette requête : query() suffit.
    // Tri "naturel" : 1, 2, 3 ... 10, 11 (et non 1, 10, 11, 2)
    $lignes = $pdo->query(
        'SELECT id, numero, nom, couleur FROM lignes ORDER BY LENGTH(numero), numero'
    )->fetchAll();

    repondre(200, $lignes);
}

// ---------- Cas 2 : une ligne précise ----------
if ($id === '' || strlen($id) > 50) {
    erreur(400, 'Paramètre id invalide.');
}

$sens = texte($_GET, 'sens') ?? '0';
if ($sens !== '0' && $sens !== '1') {
    erreur(400, 'Le paramètre sens doit valoir 0 ou 1.');
}

$requete = $pdo->prepare('SELECT id, numero, nom, couleur FROM lignes WHERE id = ?');
$requete->execute([$id]);
$ligne = $requete->fetch();

if (!$ligne) {
    erreur(404, 'Ligne introuvable.');
}

// Arrêts de la ligne, dans l'ordre de passage
$requete = $pdo->prepare(
    'SELECT a.id, a.nom, a.lat, a.lon
       FROM ligne_arret la
       JOIN arrets a ON a.id = la.arret_id
      WHERE la.ligne_id = ? AND la.sens = ?
   ORDER BY la.ordre'
);
$requete->execute([$id, (int) $sens]);
$ligne['arrets'] = $requete->fetchAll();

// Nom de la direction (destination la plus fréquente pour ce sens)
$requete = $pdo->prepare(
    'SELECT direction FROM courses
      WHERE ligne_id = ? AND sens = ?
   GROUP BY direction ORDER BY COUNT(*) DESC LIMIT 1'
);
$requete->execute([$id, (int) $sens]);
$ligne['sens'] = (int) $sens;
$ligne['direction'] = $requete->fetchColumn() ?: null;

// Tracé réel dans les rues : liste de points [lat, lon] dans l'ordre (vide si non importé)
$requete = $pdo->prepare(
    'SELECT lat, lon FROM traces WHERE ligne_id = ? AND sens = ? ORDER BY ordre'
);
$requete->execute([$id, (int) $sens]);
$ligne['trace'] = array_map(
    fn($p) => [(float) $p['lat'], (float) $p['lon']],
    $requete->fetchAll()
);

repondre(200, $ligne);
