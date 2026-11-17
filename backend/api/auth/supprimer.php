<?php
/**
 * Endpoint PROTÉGÉ.
 * POST /api/auth/supprimer.php
 * Corps : mot_de_passe (confirmation)
 * → 200 { "message": "Compte supprimé.", "connecte": false }
 * → 400 champ manquant · 401 pas connecté ou mot de passe faux
 *
 * Les favoris de l'utilisateur partent avec lui grâce à la clé étrangère
 * favoris.utilisateur_id ... ON DELETE CASCADE (voir import.sql).
 */

require_once __DIR__ . '/../_commun.php';

$utilisateurId = exiger_connexion();
exiger_methode('POST');

$motDePasse = lire_corps()['mot_de_passe'] ?? null;
if (!is_string($motDePasse) || $motDePasse === '') {
    erreur(400, 'Mot de passe requis pour confirmer la suppression.');
}

$pdo = getPDO();

$requete = $pdo->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = ?');
$requete->execute([$utilisateurId]);
$hash = $requete->fetchColumn();

if ($hash === false || !password_verify($motDePasse, $hash)) {
    erreur(401, 'Mot de passe incorrect.');
}

$requete = $pdo->prepare('DELETE FROM utilisateurs WHERE id = ?');
$requete->execute([$utilisateurId]);

// Le compte n'existe plus : on ferme aussi la session
$_SESSION = [];
session_destroy();

repondre(200, ['message' => 'Compte supprimé.', 'connecte' => false]);
