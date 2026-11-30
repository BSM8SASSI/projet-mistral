<?php
/**
 * Endpoint ADMIN.
 *
 * GET    /api/admin/blocages.php               → pseudos bloqués (5 échecs ou plus en 15 min)
 * DELETE /api/admin/blocages.php?pseudo=alex   → débloque ce pseudo (efface ses échecs)
 *
 * Codes : 200 · 400 · 401 · 403 · 404 (aucun échec pour ce pseudo)
 */

require_once __DIR__ . '/../_commun.php';

exiger_admin();
exiger_methode('GET', 'DELETE');
$pdo = getPDO();

// ---------- GET : qui est bloqué en ce moment ? ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // GROUP BY pseudo + HAVING : on ne garde que les pseudos qui ont atteint la limite
    $requete = $pdo->prepare(
        'SELECT pseudo,
                COUNT(*)        AS echecs,
                MAX(essaye_le)  AS dernier_essai
           FROM tentatives_connexion
          WHERE essaye_le > NOW() - INTERVAL ' . FENETRE_MINUTES . ' MINUTE
       GROUP BY pseudo
         HAVING COUNT(*) >= ?
       ORDER BY dernier_essai DESC'
    );
    $requete->execute([MAX_ESSAIS]);
    $bloques = $requete->fetchAll();

    foreach ($bloques as &$b) {
        $b['echecs'] = (int) $b['echecs'];
    }
    unset($b);

    repondre(200, $bloques);
}

// ---------- DELETE : débloquer un pseudo ----------
$pseudo = texte($_GET, 'pseudo');
if ($pseudo === null || $pseudo === '' || mb_strlen($pseudo) > 30) {
    erreur(400, 'Paramètre pseudo requis.');
}

$requete = $pdo->prepare('DELETE FROM tentatives_connexion WHERE pseudo = ?');
$requete->execute([$pseudo]);

if ($requete->rowCount() === 0) {
    erreur(404, 'Aucune tentative ratée pour ce pseudo.');
}
repondre(200, ['message' => "« $pseudo » est débloqué."]);
