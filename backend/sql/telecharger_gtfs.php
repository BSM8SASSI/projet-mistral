<?php
/**
 * Télécharge le GTFS du réseau Mistral et le dézippe dans backend/sql/gtfs/.
 *
 * Utilisation : ouvrir http://localhost/projet-mistral/backend/sql/telecharger_gtfs.php
 *               (ou en ligne de commande : php telecharger_gtfs.php)
 * Ensuite : lancer import_gtfs.php
 */

// Sécurité : ce script ne doit être lancé qu'en local
if (PHP_SAPI !== 'cli') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($ip !== '127.0.0.1' && $ip !== '::1') {
        http_response_code(403);
        exit('Interdit.');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
set_time_limit(0);

$URL     = 'https://s3.eu-west-1.amazonaws.com/files.orchestra.ratpdev.com/networks/rd-toulon/exports/gtfs-complet.zip';
$DOSSIER = __DIR__ . '/gtfs';
$ZIP     = $DOSSIER . '/gtfs-complet.zip';

if (!is_dir($DOSSIER)) {
    mkdir($DOSSIER, 0777, true);
}

// 1. Téléchargement
echo "Téléchargement de $URL ...\n";
$contenu = @file_get_contents($URL);
if ($contenu === false || strlen($contenu) < 1000) {
    exit("ERREUR : téléchargement impossible (vérifiez la connexion Internet, ou extension=openssl dans php.ini).\n"
       . "Sinon : téléchargez le fichier à la main et dézippez-le dans backend/sql/gtfs/\n");
}
file_put_contents($ZIP, $contenu);
echo 'OK (' . round(strlen($contenu) / 1048576, 1) . " Mo)\n";

// 2. Décompression
if (!class_exists('ZipArchive')) {
    exit("ERREUR : l'extension zip de PHP n'est pas activée. Dézippez $ZIP à la main dans backend/sql/gtfs/\n");
}
$zip = new ZipArchive();
if ($zip->open($ZIP) !== true) {
    exit("ERREUR : fichier zip illisible.\n");
}
$zip->extractTo($DOSSIER);
$zip->close();
unlink($ZIP);

echo "✔ GTFS dézippé dans backend/sql/gtfs/ :\n";
foreach (glob($DOSSIER . '/*.txt') as $f) {
    echo '  - ' . basename($f) . ' (' . round(filesize($f) / 1024) . " Ko)\n";
}
echo "\nÉtape suivante : ouvrir import_gtfs.php\n";
