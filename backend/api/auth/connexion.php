<?php
/**
 * POST /api/auth/connexion.php
 * Corps : pseudo, mot_de_passe
 * → 200 { "connecte": true, "pseudo": "Alex", "role": "utilisateur" }  (ou "admin")
 * → 401 si identifiants invalides
 * → 429 si trop d'essais ratés (5 en 15 minutes pour ce pseudo) : protection contre
 *       un pirate qui essaie des milliers de mots de passe ("attaque par force brute")
 */

require_once __DIR__ . '/../_commun.php';
exiger_methode('POST');

// MAX_ESSAIS (5) et FENETRE_MINUTES (15) sont définis dans _commun.php

$corps = lire_corps();
$pseudo = texte($corps, 'pseudo');
$motDePasse = $corps['mot_de_passe'] ?? null;

if ($pseudo === null || $pseudo === '' || mb_strlen($pseudo) > 30 || !is_string($motDePasse) || $motDePasse === '') {
    erreur(400, 'Pseudo et mot de passe requis.');
}

$pdo = getPDO();

// ---------- 1. Ce pseudo est-il bloqué ? (vérifié AVANT le mot de passe) ----------
// On compte les échecs récents. L'heure vient de MySQL (NOW()) pour être cohérente avec essaye_le.
$requete = $pdo->prepare(
    'SELECT COUNT(*) FROM tentatives_connexion
      WHERE pseudo = ? AND essaye_le > NOW() - INTERVAL ' . FENETRE_MINUTES . ' MINUTE'
);
$requete->execute([$pseudo]);
if ((int) $requete->fetchColumn() >= MAX_ESSAIS) {
    erreur(429, 'Trop de tentatives ratées. Réessayez dans ' . FENETRE_MINUTES . ' minutes maximum.');
}

// ---------- 2. Vérification du pseudo et du mot de passe ----------
$requete = $pdo->prepare('SELECT id, pseudo, mot_de_passe, role FROM utilisateurs WHERE pseudo = ?');
$requete->execute([$pseudo]);
$utilisateur = $requete->fetch();

// Même message si le pseudo n'existe pas OU si le mot de passe est faux
// (on ne révèle pas quels pseudos existent).
if (!$utilisateur || !password_verify($motDePasse, $utilisateur['mot_de_passe'])) {
    // On enregistre l'échec (même pour un pseudo inexistant, sinon on révélerait qu'il n'existe pas)
    $requete = $pdo->prepare('INSERT INTO tentatives_connexion (pseudo, ip) VALUES (?, ?)');
    $requete->execute([$pseudo, $_SERVER['REMOTE_ADDR'] ?? '']);
    erreur(401, 'Pseudo ou mot de passe incorrect.');
}

// ---------- 3. Succès : on efface les échecs de ce pseudo et on ouvre la session ----------
$requete = $pdo->prepare('DELETE FROM tentatives_connexion WHERE pseudo = ?');
$requete->execute([$pseudo]);
// Ménage : on ne garde pas les vieux échecs (plus d'un jour) des autres pseudos
$pdo->exec('DELETE FROM tentatives_connexion WHERE essaye_le < NOW() - INTERVAL 1 DAY');

demarrer_session();
session_regenerate_id(true); // nouvel identifiant de session à la connexion (sécurité)
$_SESSION['utilisateur_id'] = (int) $utilisateur['id'];
$_SESSION['pseudo'] = $utilisateur['pseudo'];
$_SESSION['role'] = $utilisateur['role'];

// ⚠ On ne renvoie JAMAIS le mot de passe (même haché).
repondre(200, ['connecte' => true, 'pseudo' => $utilisateur['pseudo'], 'role' => $utilisateur['role']]);
