<?php
/**
 * EXEMPLE de réglages locaux.
 * 1. Copier ce fichier et le renommer connexion.local.php (même dossier).
 * 2. Mettre les réglages de SA machine (test-mamp.php les trouve pour vous).
 * connexion.local.php reste sur votre ordinateur : il n'est pas envoyé sur GitHub.
 */

// MAMP (Mac) — valeurs les plus courantes :
define('BD_HOTE', '127.0.0.1;port=8889');
define('BD_MOT_DE_PASSE', 'root');

// MAMP PRO utilise souvent le port 3306 :
// define('BD_HOTE', '127.0.0.1;port=3306');

// HÉBERGEUR EN LIGNE (ex. AlwaysData) — valeurs données dans son panneau « Bases de données » :
// define('BD_HOTE', 'mysql-MONCOMPTE.alwaysdata.net');
// define('BD_NOM', 'MONCOMPTE_mistral');
// define('BD_UTILISATEUR', 'MONCOMPTE');
// define('BD_MOT_DE_PASSE', 'le mot de passe choisi');
