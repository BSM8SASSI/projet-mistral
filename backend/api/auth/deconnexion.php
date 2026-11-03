<?php
/**
 * POST /api/auth/deconnexion.php → détruit la session
 * → 200 { "connecte": false }
 */

require_once __DIR__ . '/../_commun.php';
exiger_methode('POST');

demarrer_session();
$_SESSION = [];
session_destroy();

repondre(200, ['connecte' => false]);
