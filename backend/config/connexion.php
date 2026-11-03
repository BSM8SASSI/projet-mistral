<?php
/**
 * Connexion à la base de données MySQL avec PDO.
 *
 * ➜ À adapter selon votre installation (XAMPP : utilisateur "root", mot de passe vide).
 */

define('BD_HOTE', 'localhost');
define('BD_NOM', 'mistral');
define('BD_UTILISATEUR', 'root');
define('BD_MOT_DE_PASSE', '');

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
