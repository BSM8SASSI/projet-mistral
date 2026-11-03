<?php
/**
 * POST /api/auth/inscription.php
 * Corps : pseudo, mot_de_passe
 * → 201 { "message": "Compte créé." }   ou 400 si pseudo pris / champ invalide
 */

require_once __DIR__ . '/../_commun.php';
exiger_methode('POST');

$corps = lire_corps();
$pseudo = texte($corps, 'pseudo');
$motDePasse = $corps['mot_de_passe'] ?? null; // pas de trim sur un mot de passe

// ---------- Validation ----------
if ($pseudo === null || !preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $pseudo)) {
    erreur(400, 'Pseudo invalide (3 à 30 caractères : lettres, chiffres, _ . -).');
}
if (!is_string($motDePasse) || strlen($motDePasse) < 6 || strlen($motDePasse) > 72) {
    erreur(400, 'Le mot de passe doit contenir entre 6 et 72 caractères.');
}

$pdo = getPDO();

$requete = $pdo->prepare('SELECT 1 FROM utilisateurs WHERE pseudo = ?');
$requete->execute([$pseudo]);
if ($requete->fetchColumn()) {
    erreur(400, 'Ce pseudo est déjà utilisé.');
}

// ---------- Enregistrement : le mot de passe est HACHÉ, jamais stocké en clair ----------
$hash = password_hash($motDePasse, PASSWORD_DEFAULT);

$requete = $pdo->prepare('INSERT INTO utilisateurs (pseudo, mot_de_passe) VALUES (?, ?)');
$requete->execute([$pseudo, $hash]);

repondre(201, ['message' => 'Compte créé.']);
