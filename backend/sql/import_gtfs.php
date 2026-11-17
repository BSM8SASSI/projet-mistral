<?php
/**
 * Script d'import PONCTUEL du GTFS Mistral dans la base MySQL.
 *
 * Utilisation :
 *   1. Exécuter d'abord sql/import.sql (crée les tables vides).
 *   2. Dézipper gtfs-complet.zip dans le dossier backend/sql/gtfs/
 *   3. Choisir les lignes dans $LIGNES_A_IMPORTER ci-dessous.
 *   4. Lancer :  php import_gtfs.php
 *      ou ouvrir http://localhost/projet-mistral/backend/sql/import_gtfs.php
 *
 * Le script vide les tables de données (pas les comptes) puis les remplit.
 * Il peut donc être relancé autant de fois que nécessaire.
 */

require_once __DIR__ . '/../config/connexion.php';

// ===================== RÉGLAGES =====================
$DOSSIER_GTFS = __DIR__ . '/gtfs';

// Numéros COURTS des lignes à importer (colonne route_short_name de routes.txt).
// Si un numéro n'existe pas, le script affiche la liste des numéros disponibles.
$LIGNES_A_IMPORTER = ['U', '1', '2', '3', '6', '9', '18'];
// ====================================================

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

function afficher(string $message): void
{
    echo $message . PHP_EOL;
    @ob_flush();
    flush();
}

/**
 * Lit un fichier CSV GTFS ligne par ligne.
 * Chaque ligne est renvoyée comme tableau associatif : ['stop_id' => ..., 'stop_name' => ...]
 * (on se base sur les NOMS de colonnes de l'en-tête, pas sur leur position).
 */
function lire_csv(string $fichier): Generator
{
    $f = fopen($fichier, 'r');
    if (!$f) {
        throw new RuntimeException("Impossible d'ouvrir $fichier");
    }
    $entetes = fgetcsv($f, 0, ',', '"', '');
    $entetes[0] = preg_replace('/^\xEF\xBB\xBF/', '', $entetes[0]); // enlève le BOM UTF-8 éventuel
    $entetes = array_map('trim', $entetes);

    while (($valeurs = fgetcsv($f, 0, ',', '"', '')) !== false) {
        if ($valeurs === [null]) {
            continue; // ligne vide
        }
        yield array_combine($entetes, array_pad($valeurs, count($entetes), ''));
    }
    fclose($f);
}

/** "20261103" → "2026-11-03" */
function date_gtfs(string $d): string
{
    return substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2);
}

// ---------- Vérifications ----------
foreach (['routes.txt', 'trips.txt', 'stop_times.txt', 'stops.txt'] as $fichier) {
    if (!is_file("$DOSSIER_GTFS/$fichier")) {
        afficher("ERREUR : fichier manquant $DOSSIER_GTFS/$fichier");
        afficher("Dézippez gtfs-complet.zip dans backend/sql/gtfs/");
        exit(1);
    }
}

$pdo = getPDO();

// Table des tracés : créée ici si la base a été installée avant son ajout (pas besoin de tout réinstaller)
$pdo->exec('CREATE TABLE IF NOT EXISTS traces (
  ligne_id VARCHAR(50) NOT NULL, sens TINYINT NOT NULL, ordre INT NOT NULL,
  lat DECIMAL(9,6) NOT NULL, lon DECIMAL(9,6) NOT NULL,
  PRIMARY KEY (ligne_id, sens, ordre),
  FOREIGN KEY (ligne_id) REFERENCES lignes(id) ON DELETE CASCADE
) ENGINE=InnoDB');

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['traces', 'ligne_arret', 'horaires', 'courses', 'calendrier_dates', 'calendrier', 'arrets', 'lignes'] as $table) {
    $pdo->exec("TRUNCATE TABLE $table");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$pdo->beginTransaction();

// ---------- 1. Lignes (routes.txt) ----------
$lignesGardees = [];            // route_id => true
$numerosDisponibles = [];
$numerosTrouves = [];
$ins = $pdo->prepare('INSERT INTO lignes (id, numero, nom, couleur) VALUES (?, ?, ?, ?)');

foreach (lire_csv("$DOSSIER_GTFS/routes.txt") as $r) {
    $numero = trim($r['route_short_name'] ?? '');
    $numerosDisponibles[] = $numero;
    if (!in_array($numero, $LIGNES_A_IMPORTER, true)) {
        continue;
    }
    $couleur = strtoupper(trim($r['route_color'] ?? ''));
    $couleur = preg_match('/^[0-9A-F]{6}$/', $couleur) ? "#$couleur" : '#888888';

    $ins->execute([$r['route_id'], $numero, trim($r['route_long_name'] ?? '') ?: "Ligne $numero", $couleur]);
    $lignesGardees[$r['route_id']] = true;
    $numerosTrouves[] = $numero;
}

$manquants = array_diff($LIGNES_A_IMPORTER, $numerosTrouves);
if ($manquants) {
    afficher('ATTENTION, lignes introuvables : ' . implode(', ', $manquants));
    sort($numerosDisponibles, SORT_NATURAL);
    afficher('Numéros disponibles : ' . implode(', ', array_unique($numerosDisponibles)));
}
afficher(count($lignesGardees) . ' lignes importées.');
if (!$lignesGardees) {
    $pdo->rollBack();
    exit(1);
}

// ---------- 2. Courses (trips.txt) ----------
$coursesGardees = [];   // trip_id => [route_id, sens]
$servicesUtiles = [];
foreach (lire_csv("$DOSSIER_GTFS/trips.txt") as $t) {
    if (isset($lignesGardees[$t['route_id']])) {
        $sens = ($t['direction_id'] ?? '0') === '1' ? 1 : 0;
        $coursesGardees[$t['trip_id']] = [
            $t['route_id'], $sens, $t['service_id'], trim($t['trip_headsign'] ?? ''), trim($t['shape_id'] ?? ''),
        ];
        $servicesUtiles[$t['service_id']] = true;
    }
}
afficher(count($coursesGardees) . ' courses trouvées.');

// ---------- 3. Premier passage dans stop_times : quels arrêts sont utilisés ? ----------
$arretsUtiles = [];
$tailleCourse = []; // trip_id => nombre d'arrêts (pour trouver la course "type" de chaque sens)
foreach (lire_csv("$DOSSIER_GTFS/stop_times.txt") as $st) {
    if (isset($coursesGardees[$st['trip_id']])) {
        $arretsUtiles[$st['stop_id']] = true;
        $tailleCourse[$st['trip_id']] = ($tailleCourse[$st['trip_id']] ?? 0) + 1;
    }
}

// ---------- 4. Arrêts (stops.txt) ----------
$ins = $pdo->prepare('INSERT INTO arrets (id, nom, lat, lon) VALUES (?, ?, ?, ?)');
$n = 0;
foreach (lire_csv("$DOSSIER_GTFS/stops.txt") as $s) {
    if (isset($arretsUtiles[$s['stop_id']])) {
        $ins->execute([$s['stop_id'], trim($s['stop_name']), $s['stop_lat'] ?: null, $s['stop_lon'] ?: null]);
        $n++;
    }
}
afficher("$n arrêts importés.");

// ---------- 5. Calendrier (calendar.txt et calendar_dates.txt, s'ils existent) ----------
if (is_file("$DOSSIER_GTFS/calendar.txt")) {
    $ins = $pdo->prepare('INSERT INTO calendrier VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (lire_csv("$DOSSIER_GTFS/calendar.txt") as $c) {
        if (isset($servicesUtiles[$c['service_id']])) {
            $ins->execute([
                $c['service_id'], (int) $c['monday'], (int) $c['tuesday'], (int) $c['wednesday'],
                (int) $c['thursday'], (int) $c['friday'], (int) $c['saturday'], (int) $c['sunday'],
                date_gtfs($c['start_date']), date_gtfs($c['end_date']),
            ]);
        }
    }
}
if (is_file("$DOSSIER_GTFS/calendar_dates.txt")) {
    $ins = $pdo->prepare('INSERT IGNORE INTO calendrier_dates VALUES (?, ?, ?)');
    foreach (lire_csv("$DOSSIER_GTFS/calendar_dates.txt") as $c) {
        if (isset($servicesUtiles[$c['service_id']])) {
            $ins->execute([$c['service_id'], date_gtfs($c['date']), (int) $c['exception_type']]);
        }
    }
}
afficher('Calendrier importé.');

// ---------- 6. Insertion des courses ----------
$ins = $pdo->prepare('INSERT INTO courses (id, ligne_id, service_id, direction, sens) VALUES (?, ?, ?, ?, ?)');
foreach ($coursesGardees as $tripId => [$routeId, $sens, $serviceId, $direction, $shapeId]) {
    $ins->execute([$tripId, $routeId, $serviceId, $direction, $sens]);
}

// Course "type" de chaque ligne + sens = celle qui dessert le plus d'arrêts
$courseType = []; // "route_id|sens" => trip_id
foreach ($tailleCourse as $tripId => $nb) {
    [$routeId, $sens] = $coursesGardees[$tripId];
    $cle = "$routeId|$sens";
    if (!isset($courseType[$cle]) || $nb > $tailleCourse[$courseType[$cle]]) {
        $courseType[$cle] = $tripId;
    }
}
$tripsTypes = array_flip($courseType); // trip_id => "route_id|sens"

// ---------- 7. Deuxième passage dans stop_times : horaires + ligne_arret ----------
$insH = $pdo->prepare(
    'INSERT INTO horaires (course_id, arret_id, heure_arrivee, heure_depart, ordre) VALUES (?, ?, ?, ?, ?)'
);
$parcours = []; // "route_id|sens" => [ordre => stop_id]
$n = 0;
foreach (lire_csv("$DOSSIER_GTFS/stop_times.txt") as $st) {
    $tripId = $st['trip_id'];
    if (!isset($coursesGardees[$tripId])) {
        continue;
    }
    $arrivee = $st['arrival_time'] ?: $st['departure_time'];
    $depart = $st['departure_time'] ?: $st['arrival_time'];
    if ($depart === '') {
        continue;
    }
    $insH->execute([$tripId, $st['stop_id'], $arrivee, $depart, (int) $st['stop_sequence']]);
    $n++;

    if (isset($tripsTypes[$tripId])) {
        $parcours[$tripsTypes[$tripId]][(int) $st['stop_sequence']] = $st['stop_id'];
    }
    if ($n % 50000 === 0) {
        afficher("  ... $n horaires");
    }
}
afficher("$n horaires importés.");

$ins = $pdo->prepare('INSERT INTO ligne_arret (ligne_id, sens, ordre, arret_id) VALUES (?, ?, ?, ?)');
foreach ($parcours as $cle => $arrets) {
    [$routeId, $sens] = explode('|', $cle);
    ksort($arrets);
    $ordre = 1;
    foreach ($arrets as $stopId) {
        $ins->execute([$routeId, (int) $sens, $ordre++, $stopId]);
    }
}
afficher('Tracés des lignes (ligne_arret) calculés.');

// ---------- 8. Tracé réel dans les rues (shapes.txt, facultatif) ----------
// On prend la forme (shape_id) de la course "type" de chaque ligne + sens.
$formesUtiles = []; // shape_id => "route_id|sens"
foreach ($courseType as $cle => $tripId) {
    $shapeId = $coursesGardees[$tripId][4];
    if ($shapeId !== '' && !isset($formesUtiles[$shapeId])) {
        $formesUtiles[$shapeId] = $cle;
    }
}

if ($formesUtiles && is_file("$DOSSIER_GTFS/shapes.txt")) {
    $points = []; // shape_id => [sequence => [lat, lon]]
    foreach (lire_csv("$DOSSIER_GTFS/shapes.txt") as $p) {
        if (isset($formesUtiles[$p['shape_id']])) {
            $points[$p['shape_id']][(int) $p['shape_pt_sequence']] = [$p['shape_pt_lat'], $p['shape_pt_lon']];
        }
    }

    $ins = $pdo->prepare('INSERT INTO traces (ligne_id, sens, ordre, lat, lon) VALUES (?, ?, ?, ?, ?)');
    $n = 0;
    foreach ($points as $shapeId => $liste) {
        [$routeId, $sens] = explode('|', $formesUtiles[$shapeId]);
        ksort($liste); // remettre les points dans l'ordre du parcours
        $ordre = 1;
        foreach ($liste as [$lat, $lon]) {
            $ins->execute([$routeId, (int) $sens, $ordre++, $lat, $lon]);
            $n++;
        }
    }
    afficher("$n points de tracé importés (shapes.txt).");
} else {
    afficher('Pas de shapes.txt : la carte reliera les arrêts en ligne droite.');
}

$pdo->commit();
afficher('✔ Import terminé.');
