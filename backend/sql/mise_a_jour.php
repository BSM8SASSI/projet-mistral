<?php
/**
 * MISE À JOUR de la base SANS rien effacer (comptes, favoris et horaires conservés).
 *
 * À lancer après un "git pull" qui ajoute de nouvelles tables :
 *   http://localhost/projet-mistral/backend/sql/mise_a_jour.php
 *
 * Différence avec installer.php : installer.php RECRÉE toute la base (tout est effacé),
 * mise_a_jour.php ajoute seulement ce qui manque (CREATE TABLE IF NOT EXISTS).
 * C'est ce qu'on appelle une "migration".
 */

require_once __DIR__ . '/../config/connexion.php';

// Sécurité : ce script ne doit être lancé qu'en local
if (PHP_SAPI !== 'cli') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($ip !== '127.0.0.1' && $ip !== '::1') {
        http_response_code(403);
        exit('Interdit.');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

// Chaque entrée = une table ajoutée après la première version du projet
$migrations = [
    'traces (tracé réel des lignes)' => 'CREATE TABLE IF NOT EXISTS traces (
        ligne_id VARCHAR(50) NOT NULL, sens TINYINT NOT NULL, ordre INT NOT NULL,
        lat DECIMAL(9,6) NOT NULL, lon DECIMAL(9,6) NOT NULL,
        PRIMARY KEY (ligne_id, sens, ordre),
        FOREIGN KEY (ligne_id) REFERENCES lignes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB',

    'tentatives_connexion (protection de la connexion)' => 'CREATE TABLE IF NOT EXISTS tentatives_connexion (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pseudo VARCHAR(30) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        essaye_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_tentatives_pseudo_date (pseudo, essaye_le)
    ) ENGINE=InnoDB',
];

try {
    $pdo = getPDO();
    foreach ($migrations as $nom => $sql) {
        $pdo->exec($sql);
        echo "✔ $nom\n";
    }

    // Colonne "role" des comptes (admin / utilisateur).
    // On vérifie d'abord si elle existe : "ADD COLUMN IF NOT EXISTS" ne marche pas sur MySQL (MAMP).
    $existe = $pdo->query("SHOW COLUMNS FROM utilisateurs LIKE 'role'")->fetch();
    if (!$existe) {
        $pdo->exec("ALTER TABLE utilisateurs ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'utilisateur' AFTER mot_de_passe");
    }
    echo "✔ utilisateurs.role (comptes admin / utilisateur)\n";
    echo "\nBase à jour. Rien n'a été effacé.\n";
} catch (PDOException $e) {
    http_response_code(500);
    echo 'ERREUR : ' . $e->getMessage() . "\n";
    echo "La base 'mistral' existe-t-elle ? Sinon, lancer d'abord installer.php.\n";
}
