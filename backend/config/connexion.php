<?php
/**
 * Connexion à la base de données MySQL avec PDO.
 *
 * Réglages par défaut = XAMPP (utilisateur "root", mot de passe vide).
 * Sur une autre machine (ex. MAMP sur Mac), NE PAS modifier ce fichier :
 * copier connexion.local.exemple.php en connexion.local.php et y mettre ses réglages.
 * connexion.local.php n'est jamais envoyé sur GitHub (.gitignore).
 */

// 1. Réglages propres à cette machine, s'ils existent
if (file_exists(__DIR__ . '/connexion.local.php')) {
    require __DIR__ . '/connexion.local.php';
}

// 2. Valeurs par défaut pour tout ce qui n'a pas été défini juste avant
defined('BD_HOTE')         || define('BD_HOTE', 'localhost');
defined('BD_NOM')          || define('BD_NOM', 'mistral');
defined('BD_UTILISATEUR')  || define('BD_UTILISATEUR', 'root');
defined('BD_MOT_DE_PASSE') || define('BD_MOT_DE_PASSE', '');

/**
 * Renvoie l'objet PDO (créé une seule fois, puis réutilisé).
 * Lance une PDOException si la base est inaccessible.
 */
function getPDO(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . BD_HOTE . ';dbname=' . BD_NOM . ';charset=utf8mb4';
        $pdo = new PDO($dsn, BD_UTILISATEUR, BD_MOT_DE_PASSE, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // les erreurs SQL deviennent des exceptions
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // fetch() renvoie des tableaux associatifs
            PDO::ATTR_EMULATE_PREPARES   => false,                  // vraies requêtes préparées côté MySQL
        ]);
    }

    return $pdo;
}
