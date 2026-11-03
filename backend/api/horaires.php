<?php
/**
 * GET /api/horaires.php?arret=X
 *   Paramètres optionnels :
 *     ligne=ID       → seulement cette ligne
 *     sens=0|1       → seulement ce sens
 *     heure=HH:MM    → à partir de cette heure (par défaut : maintenant)
 *     date=AAAA-MM-JJ→ pour ce jour (par défaut : aujourd'hui) — tient compte du calendrier
 *     limite=N       → nombre de passages (1 à 50, défaut 10)
 */

require_once __DIR__ . '/_commun.php';
exiger_methode('GET');

$pdo = getPDO();

// ---------- 1. Lecture et validation des paramètres ----------
$arretId = texte($_GET, 'arret');
if ($arretId === null || $arretId === '' || strlen($arretId) > 50) {
    erreur(400, 'Paramètre arret requis.');
}

$ligneId = texte($_GET, 'ligne');
if ($ligneId === '') {
    $ligneId = null;
}

$sens = texte($_GET, 'sens');
if ($sens === '') {
    $sens = null;
}
if ($sens !== null && $sens !== '0' && $sens !== '1') {
    erreur(400, 'Le paramètre sens doit valoir 0 ou 1.');
}

$heure = texte($_GET, 'heure') ?? date('H:i');
if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) {
    erreur(400, 'Heure invalide (format attendu HH:MM).');
}

$date = texte($_GET, 'date') ?? date('Y-m-d');
$d = DateTime::createFromFormat('Y-m-d', $date);
if (!$d || $d->format('Y-m-d') !== $date) {
    erreur(400, 'Date invalide (format attendu AAAA-MM-JJ).');
}

$limite = (int) (texte($_GET, 'limite') ?? 10);
if ($limite < 1 || $limite > 50) {
    erreur(400, 'Le paramètre limite doit être entre 1 et 50.');
}

// ---------- 2. L'arrêt existe-t-il ? ----------
$requete = $pdo->prepare('SELECT nom FROM arrets WHERE id = ?');
$requete->execute([$arretId]);
$nomArret = $requete->fetchColumn();
if ($nomArret === false) {
    erreur(404, 'Arrêt introuvable.');
}

// ---------- 3. Jour de la semaine → nom de colonne ----------
// Le nom de colonne vient d'une liste FIXE (pas de l'utilisateur) : aucun risque d'injection.
$colonnesJours = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
$colonneJour = $colonnesJours[(int) $d->format('N')];

// ---------- 4. Requête des prochains passages ----------
// Une course circule ce jour-là si :
//   - elle est ajoutée exceptionnellement ce jour (calendrier_dates type 1), OU
//   - le calendrier normal dit oui ET elle n'est pas supprimée ce jour (type 2).
$sql = "
    SELECT l.id AS ligne_id, l.numero AS ligne, l.couleur, c.direction, c.sens,
           TIME_FORMAT(h.heure_depart, '%H:%i') AS heure
      FROM horaires h
      JOIN courses c ON c.id = h.course_id
      JOIN lignes  l ON l.id = c.ligne_id
     WHERE h.arret_id = :arret
       AND h.heure_depart >= :heure
       AND (
             EXISTS (SELECT 1 FROM calendrier_dates cd
                      WHERE cd.service_id = c.service_id AND cd.date = :date1 AND cd.type = 1)
          OR (     EXISTS (SELECT 1 FROM calendrier cal
                            WHERE cal.service_id = c.service_id AND cal.$colonneJour = 1
                              AND :date2 BETWEEN cal.date_debut AND cal.date_fin)
              AND NOT EXISTS (SELECT 1 FROM calendrier_dates cd
                               WHERE cd.service_id = c.service_id AND cd.date = :date3 AND cd.type = 2))
       )";

$params = [
    ':arret' => $arretId,
    ':heure' => $heure . ':00',
    ':date1' => $date,
    ':date2' => $date,
    ':date3' => $date,
];

if ($ligneId !== null) {
    $sql .= ' AND c.ligne_id = :ligne';
    $params[':ligne'] = $ligneId;
}
if ($sens !== null) {
    $sql .= ' AND c.sens = :sens';
    $params[':sens'] = (int) $sens;
}

// LIMIT ne peut pas être un paramètre nommé avec certaines configs : $limite est un entier validé.
$sql .= ' ORDER BY h.heure_depart LIMIT ' . $limite;

$requete = $pdo->prepare($sql);
$requete->execute($params);
$passages = $requete->fetchAll();

// En GTFS, une heure > 24 signifie "après minuit" (25:05 = 01:05 le lendemain)
foreach ($passages as &$p) {
    [$h, $m] = explode(':', $p['heure']);
    $p['heure'] = sprintf('%02d:%s', ((int) $h) % 24, $m);
}
unset($p);

repondre(200, [
    'arret'    => $nomArret,
    'arret_id' => $arretId,
    'date'     => $date,
    'passages' => $passages,
]);
