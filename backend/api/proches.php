<?php
/**
 * GET /api/proches.php?lat=43.1242&lon=5.9280
 *   → les arrêts les plus proches d'une position, du plus proche au plus loin,
 *     avec la distance en mètres et les lignes qui desservent chaque arrêt.
 *   Option : limite=N (1 à 30, défaut 10)
 *
 * Même structure que lignes.php :
 *   1. inclure _commun.php   2. vérifier la méthode   3. lire + VALIDER
 *   4. requêtes préparées    5. repondre()
 */

require_once __DIR__ . '/_commun.php';
exiger_methode('GET');

// ---------- 1. Lecture et validation de la position ----------
// filter_var transforme le texte "43.12" en nombre, ou renvoie false si ce n'en est pas un.
$lat = filter_var(texte($_GET, 'lat'), FILTER_VALIDATE_FLOAT);
$lon = filter_var(texte($_GET, 'lon'), FILTER_VALIDATE_FLOAT);

if ($lat === false || $lon === false) {
    erreur(400, 'Paramètres lat et lon requis (nombres décimaux).');
}
if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
    erreur(400, 'Position impossible (lat entre -90 et 90, lon entre -180 et 180).');
}

$limite = filter_var(texte($_GET, 'limite') ?? '10', FILTER_VALIDATE_INT);
if ($limite === false || $limite < 1 || $limite > 30) {
    erreur(400, 'Le paramètre limite doit être un entier entre 1 et 30.');
}

$pdo = getPDO();

// ---------- 2. Les arrêts les plus proches ----------
// Distance approchée (formule "équirectangulaire"), très précise à l'échelle d'une ville :
//   6 371 000 m = rayon de la Terre
//   écart de longitude × cos(latitude) : un degré de longitude rétrécit loin de l'équateur
// :lat1 et :lat2 = la même valeur, car un paramètre nommé ne peut servir qu'une fois.
$requete = $pdo->prepare(
    'SELECT id, nom, lat, lon,
            ROUND(6371000 * SQRT(
                POW(RADIANS(lat - :lat1), 2) +
                POW(RADIANS(lon - :lon) * COS(RADIANS(:lat2)), 2)
            )) AS distance
       FROM arrets
      WHERE lat IS NOT NULL AND lon IS NOT NULL
   ORDER BY distance
      LIMIT ' . $limite   // entier déjà validé : pas de risque d'injection
);
$requete->execute([':lat1' => $lat, ':lat2' => $lat, ':lon' => $lon]);
$arrets = $requete->fetchAll();

// ---------- 3. Les lignes de chaque arrêt (table de liaison ligne_arret) ----------
$requete = $pdo->prepare(
    'SELECT DISTINCT l.id, l.numero, l.couleur
       FROM ligne_arret la
       JOIN lignes l ON l.id = la.ligne_id
      WHERE la.arret_id = ?
   ORDER BY LENGTH(l.numero), l.numero'
);
foreach ($arrets as &$a) {
    $a['distance'] = (int) $a['distance'];
    $requete->execute([$a['id']]);
    $a['lignes'] = $requete->fetchAll();
}
unset($a);

repondre(200, $arrets);
