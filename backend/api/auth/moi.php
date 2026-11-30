<?php
/**
 * GET /api/auth/moi.php → indique si l'utilisateur est connecté.
 * Le frontend l'appelle au chargement de la page pour adapter l'affichage.
 * → 200 { "connecte": true, "pseudo": "Alex", "role": "utilisateur" }  ou  { "connecte": false }
 */

require_once __DIR__ . '/../_commun.php';
exiger_methode('GET');

demarrer_session();

if (isset($_SESSION['utilisateur_id'])) {
    repondre(200, ['connecte' => true, 'pseudo' => $_SESSION['pseudo'], 'role' => $_SESSION['role'] ?? 'utilisateur']);
}
repondre(200, ['connecte' => false]);
