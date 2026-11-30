<?php
/**
 * Donne (ou retire) le rôle ADMIN à un compte existant.
 * Volontairement PAS accessible depuis le site : personne ne peut se nommer admin tout seul.
 *
 * En ligne de commande (serveur AlwaysData, terminal SSH) :
 *   php backend/sql/promouvoir_admin.php bassam            → bassam devient admin
 *   php backend/sql/promouvoir_admin.php bassam retirer    → bassam redevient utilisateur
 *
 * En local (XAMPP / MAMP), dans le navigateur :
 *   http://localhost/projet-mistral/backend/sql/promouvoir_admin.php?pseudo=bassam
 *   http://localhost/projet-mistral/backend/sql/promouvoir_admin.php?pseudo=bassam&retirer=1
 */

require_once __DIR__ . '/../config/connexion.php';

if (PHP_SAPI === 'cli') {
    $pseudo = $argv[1] ?? '';
    $retirer = ($argv[2] ?? '') === 'retirer';
} else {
    // Sécurité : seulement depuis l'ordinateur lui-même
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($ip !== '127.0.0.1' && $ip !== '::1') {
        http_response_code(403);
        exit('Interdit.');
    }
    header('Content-Type: text/plain; charset=utf-8');
    $pseudo = trim($_GET['pseudo'] ?? '');
    $retirer = isset($_GET['retirer']);
}

if ($pseudo === '') {
    exit("Indiquez un pseudo. Exemple : php backend/sql/promouvoir_admin.php bassam\n");
}

$pdo = getPDO();
$role = $retirer ? 'utilisateur' : 'admin';
$requete = $pdo->prepare('UPDATE utilisateurs SET role = ? WHERE pseudo = ?');
$requete->execute([$role, $pseudo]);

if ($requete->rowCount() === 0) {
    // soit le pseudo n'existe pas, soit il avait déjà ce rôle
    $existe = $pdo->prepare('SELECT role FROM utilisateurs WHERE pseudo = ?');
    $existe->execute([$pseudo]);
    $actuel = $existe->fetchColumn();
    exit($actuel === false
        ? "✘ Aucun compte « $pseudo ». Créez-le d'abord sur le site (Connexion → Créer un compte).\n"
        : "= « $pseudo » est déjà $actuel.\n");
}

echo "✔ « $pseudo » est maintenant $role.\n";
echo "Il doit se déconnecter puis se reconnecter pour que le changement s'affiche.\n";
