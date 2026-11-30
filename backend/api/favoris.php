<?php
/**
 * Endpoint PROTÉGÉ : réservé aux utilisateurs connectés.
 *
 * GET    /api/favoris.php           → liste des arrêts favoris de l'utilisateur
 * POST   /api/favoris.php           → ajoute un favori   (corps : arret, ou arret_id)
 * DELETE /api/favoris.php?arret=X   → supprime un favori
 */

require_once __DIR__ . '/_commun.php';

// ⚠ TOUJOURS EN PREMIER : vérifier la session AVANT toute requête à la base.
$utilisateurId = exiger_connexion();

exiger_methode('GET', 'POST', 'DELETE');
$pdo = getPDO();

// ---------- GET : lister ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $requete = $pdo->prepare(
        'SELECT a.id, a.nom
           FROM favoris f
           JOIN arrets a ON a.id = f.arret_id
          WHERE f.utilisateur_id = ?
       ORDER BY a.nom'
    );
    $requete->execute([$utilisateurId]);
    repondre(200, $requete->fetchAll());
}

// ---------- POST : ajouter ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $corps = lire_corps();
    // Le frontend envoie "arret" ; on accepte aussi "arret_id" (ancien nom)
    $arretId = texte($corps, 'arret') ?? texte($corps, 'arret_id');
    if ($arretId === null || $arretId === '' || strlen($arretId) > 50) {
        erreur(400, 'Paramètre arret requis.');
    }

    $requete = $pdo->prepare('SELECT 1 FROM arrets WHERE id = ?');
    $requete->execute([$arretId]);
    if (!$requete->fetchColumn()) {
        erreur(404, 'Arrêt introuvable.');
    }

    // INSERT IGNORE : si le favori existe déjà, pas d'erreur
    $requete = $pdo->prepare('INSERT IGNORE INTO favoris (utilisateur_id, arret_id) VALUES (?, ?)');
    $requete->execute([$utilisateurId, $arretId]);

    repondre(201, ['message' => 'Favori ajouté.']);
}

// ---------- DELETE : supprimer ----------
$arretId = texte($_GET, 'arret');
if ($arretId === null || $arretId === '') {
    erreur(400, 'Paramètre arret requis.');
}

$requete = $pdo->prepare('DELETE FROM favoris WHERE utilisateur_id = ? AND arret_id = ?');
$requete->execute([$utilisateurId, $arretId]);

if ($requete->rowCount() === 0) {
    erreur(404, 'Ce favori n\'existe pas.');
}
repondre(200, ['message' => 'Favori supprimé.']);
