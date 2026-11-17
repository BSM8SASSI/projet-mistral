<?php
/**
 * Endpoint PROTÉGÉ.
 * POST /api/auth/mot_de_passe.php
 * Corps : ancien, nouveau
 * → 200 { "message": "Mot de passe modifié." }
 * → 400 champ invalide · 401 pas connecté ou ancien mot de passe faux
 */

require_once __DIR__ . '/../_commun.php';

// ⚠ TOUJOURS EN PREMIER : être connecté
$utilisateurId = exiger_connexion();
exiger_methode('POST');

$corps = lire_corps();
$ancien = $corps['ancien'] ?? null;
$nouveau = $corps['nouveau'] ?? null;

// Mêmes règles qu'à l'inscription
if (!is_string($ancien) || $ancien === '') {
    erreur(400, 'Ancien mot de passe requis.');
}
if (!is_string($nouveau) || strlen($nouveau) < 6 || strlen($nouveau) > 72) {
    erreur(400, 'Le nouveau mot de passe doit contenir entre 6 et 72 caractères.');
}
if ($nouveau === $ancien) {
    erreur(400, 'Le nouveau mot de passe doit être différent de l\'ancien.');
}

$pdo = getPDO();

// On redemande l'ancien mot de passe : si quelqu'un utilise un ordinateur resté connecté,
// il ne peut pas changer le mot de passe sans le connaître.
$requete = $pdo->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = ?');
$requete->execute([$utilisateurId]);
$hash = $requete->fetchColumn();

if ($hash === false || !password_verify($ancien, $hash)) {
    erreur(401, 'Ancien mot de passe incorrect.');
}

$requete = $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?');
$requete->execute([password_hash($nouveau, PASSWORD_DEFAULT), $utilisateurId]);

session_regenerate_id(true); // nouvel identifiant de session après un changement sensible

repondre(200, ['message' => 'Mot de passe modifié.']);
