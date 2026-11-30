<?php
/**
 * Endpoint ADMIN.
 * GET /api/admin/stats.php → chiffres du site pour le tableau de bord admin
 * Codes : 200 · 401 · 403
 */

require_once __DIR__ . '/../_commun.php';

exiger_admin();
exiger_methode('GET');
$pdo = getPDO();

// Petite aide : exécute une requête qui renvoie un seul nombre
$nombre = fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();

// Les 5 arrêts les plus mis en favori
$topArrets = $pdo->query(
    'SELECT a.id, a.nom, COUNT(*) AS favoris
       FROM favoris f
       JOIN arrets a ON a.id = f.arret_id
   GROUP BY a.id, a.nom
   ORDER BY favoris DESC, a.nom
      LIMIT 5'
)->fetchAll();
foreach ($topArrets as &$t) {
    $t['favoris'] = (int) $t['favoris'];
}
unset($t);

repondre(200, [
    'utilisateurs' => [
        'total'      => $nombre('SELECT COUNT(*) FROM utilisateurs'),
        'admins'     => $nombre("SELECT COUNT(*) FROM utilisateurs WHERE role = 'admin'"),
        'nouveaux_7j' => $nombre('SELECT COUNT(*) FROM utilisateurs WHERE cree_le > NOW() - INTERVAL 7 DAY'),
    ],
    'favoris' => [
        'total'      => $nombre('SELECT COUNT(*) FROM favoris'),
        'top_arrets' => $topArrets,
    ],
    'securite' => [
        'echecs_connexion_24h' => $nombre('SELECT COUNT(*) FROM tentatives_connexion WHERE essaye_le > NOW() - INTERVAL 1 DAY'),
    ],
    'donnees_bus' => [
        'lignes'   => $nombre('SELECT COUNT(*) FROM lignes'),
        'arrets'   => $nombre('SELECT COUNT(*) FROM arrets'),
        'horaires' => $nombre('SELECT COUNT(*) FROM horaires'),
    ],
]);
