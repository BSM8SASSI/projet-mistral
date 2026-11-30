<?php
/**
 * Endpoint ADMIN (réservé aux administrateurs).
 *
 * GET    /api/admin/utilisateurs.php          → liste des comptes
 * DELETE /api/admin/utilisateurs.php?id=12    → supprime un compte (et ses favoris)
 *
 * Codes : 200 · 400 · 401 pas connecté · 403 pas admin · 404 compte introuvable
 */

require_once __DIR__ . '/../_commun.php';

// ⚠ TOUJOURS EN PREMIER : être connecté ET admin
$adminId = exiger_admin();
exiger_methode('GET', 'DELETE');
$pdo = getPDO();

// ---------- GET : la liste des comptes ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // LEFT JOIN : on garde aussi les comptes qui n'ont aucun favori (nb_favoris = 0)
    $comptes = $pdo->query(
        'SELECT u.id, u.pseudo, u.role, u.cree_le, COUNT(f.arret_id) AS nb_favoris
           FROM utilisateurs u
      LEFT JOIN favoris f ON f.utilisateur_id = u.id
       GROUP BY u.id, u.pseudo, u.role, u.cree_le
       ORDER BY u.cree_le DESC'
    )->fetchAll();

    foreach ($comptes as &$c) {
        $c['id'] = (int) $c['id'];
        $c['nb_favoris'] = (int) $c['nb_favoris'];
    }
    unset($c);

    repondre(200, $comptes);
}

// ---------- DELETE : supprimer un compte ----------
$id = filter_var(texte($_GET, 'id'), FILTER_VALIDATE_INT);
if ($id === false || $id < 1) {
    erreur(400, 'Paramètre id requis (nombre entier).');
}
if ($id === $adminId) {
    erreur(400, 'Pour supprimer votre propre compte, utilisez « Mon compte ».');
}

$requete = $pdo->prepare('SELECT role FROM utilisateurs WHERE id = ?');
$requete->execute([$id]);
$role = $requete->fetchColumn();
if ($role === false) {
    erreur(404, 'Compte introuvable.');
}
if ($role === 'admin') {
    erreur(400, 'Impossible de supprimer un autre administrateur.');
}

// Les favoris partent avec le compte (ON DELETE CASCADE)
$requete = $pdo->prepare('DELETE FROM utilisateurs WHERE id = ?');
$requete->execute([$id]);

repondre(200, ['message' => 'Compte supprimé.']);
