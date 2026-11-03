<?php
/**
 * POST /api/auth/connexion.php
 * Corps : pseudo, mot_de_passe
 * → 200 { "connecte": true, "pseudo": "Alex" }   ou 401 si identifiants invalides
 */

require_once __DIR__ . '/../_commun.php';
exiger_methode('POST');

$corps = lire_corps();
$pseudo = texte($corps, 'pseudo');
$motDePasse = $corps['mot_de_passe'] ?? null;

if ($pseudo === null || $pseudo === '' || !is_string($motDePasse) || $motDePasse === '') {
    erreur(400, 'Pseudo et mot de passe requis.');
}

$pdo = getPDO();
$requete = $pdo->prepare('SELECT id, pseudo, mot_de_passe FROM utilisateurs WHERE pseudo = ?');
$requete->execute([$pseudo]);
$utilisateur = $requete->fetch();

// Même message si le pseudo n'existe pas OU si le mot de passe est faux
// (on ne révèle pas quels pseudos existent).
if (!$utilisateur || !password_verify($motDePasse, $utilisateur['mot_de_passe'])) {
    erreur(401, 'Pseudo ou mot de passe incorrect.');
}

demarrer_session();
session_regenerate_id(true); // nouvel identifiant de session à la connexion (sécurité)
$_SESSION['utilisateur_id'] = (int) $utilisateur['id'];
$_SESSION['pseudo'] = $utilisateur['pseudo'];

// ⚠ On ne renvoie JAMAIS le mot de passe (même haché).
repondre(200, ['connecte' => true, 'pseudo' => $utilisateur['pseudo']]);
