<?php
/**
 * Crée (ou recrée) la base "mistral" à partir de import.sql, sans passer par phpMyAdmin.
 *
 * Utilisation : ouvrir http://localhost/projet-mistral/backend/sql/installer.php
 *               (ou en ligne de commande : php installer.php)
 * Ensuite : lancer import_gtfs.php pour remplir les tables.
 *
 * ⚠ Recrée toutes les tables : les comptes et favoris existants sont effacés.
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

try {
    // Connexion SANS choisir de base (elle n'existe peut-être pas encore)
    $pdo = new PDO('mysql:host=' . BD_HOTE . ';charset=utf8mb4', BD_UTILISATEUR, BD_MOT_DE_PASSE, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // 1. La base : en local on la crée ; chez un hébergeur (AlwaysData…) elle est créée
    //    dans son panneau et on n'a pas le droit de le faire ici → on continue sans erreur.
    $nomBase = '`' . str_replace('`', '', BD_NOM) . '`';
    try {
        $pdo->exec("CREATE DATABASE IF NOT EXISTS $nomBase CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $e) {
        // base déjà créée par l'hébergeur
    }
    $pdo->exec("USE $nomBase");
    try {
        // collation insensible à la casse ET aux accents (recherche « gare » = « Gare »)
        $pdo->exec("ALTER DATABASE $nomBase CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $e) {
    }

    // 2. Les tables : on exécute import.sql instruction par instruction,
    //    sans ses lignes CREATE DATABASE / USE (gérées juste au-dessus avec BD_NOM)
    $sql = file_get_contents(__DIR__ . '/import.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $n = 0;
    foreach (explode(';', $sql) as $instruction) {
        $instruction = trim($instruction);
        if ($instruction === '' || preg_match('/^(CREATE\s+DATABASE|USE)\b/i', $instruction)) {
            continue;
        }
        $pdo->exec($instruction);
        $n++;
    }

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    echo "✔ Base '" . BD_NOM . "' créée ($n instructions exécutées).\n";
    echo 'Tables : ' . implode(', ', $tables) . "\n\n";
    echo "Étape suivante : dézipper le GTFS dans backend/sql/gtfs/ puis ouvrir import_gtfs.php\n";
} catch (PDOException $e) {
    http_response_code(500);
    echo 'ERREUR : ' . $e->getMessage() . "\n";
    echo "Vérifiez que MySQL est démarré dans XAMPP et les réglages de config/connexion.php\n";
}
