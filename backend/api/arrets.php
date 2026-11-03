<?php
/**
 * GET /api/arrets.php?recherche=gare → arrêts dont le nom contient "gare" (insensible à la casse)
 * GET /api/arrets.php?id=X           → fiche d'un arrêt + lignes qui le desservent
 */

require_once __DIR__ . '/_commun.php';
exiger_methode('GET');

$pdo = getPDO();
$recherche = texte($_GET, 'recherche');
$id = texte($_GET, 'id');

// ---------- Recherche par nom ----------
if ($recherche !== null) {
    if ($recherche === '') {
        erreur(400, 'Le paramètre recherche ne doit pas être vide.');
    }
    if (mb_strlen($recherche) > 100) {
        erreur(400, 'Recherche trop longue.');
    }

    // On échappe % et _ (caractères spéciaux de LIKE), puis on entoure de % pour "contient".
    $motif = '%' . addcslashes($recherche, '%_\\') . '%';

    // La collation utf8mb4_unicode_ci rend la comparaison insensible à la casse ET aux accents.
    $requete = $pdo->prepare(
        'SELECT id, nom FROM arrets WHERE nom LIKE ? ORDER BY nom LIMIT 50'
    );
    $requete->execute([$motif]);

    repondre(200, $requete->fetchAll());
}

// ---------- Fiche d'un arrêt ----------
if ($id !== null) {
    if ($id === '' || strlen($id) > 50) {
        erreur(400, 'Paramètre id invalide.');
    }

    $requete = $pdo->prepare('SELECT id, nom, lat, lon FROM arrets WHERE id = ?');
    $requete->execute([$id]);
    $arret = $requete->fetch();

    if (!$arret) {
        erreur(404, 'Arrêt introuvable.');
    }

    // Lignes qui desservent cet arrêt (grâce à la table de liaison ligne_arret)
    $requete = $pdo->prepare(
        'SELECT DISTINCT l.id, l.numero, l.nom, l.couleur
           FROM ligne_arret la
           JOIN lignes l ON l.id = la.ligne_id
          WHERE la.arret_id = ?
       ORDER BY LENGTH(l.numero), l.numero'
    );
    $requete->execute([$id]);
    $arret['lignes'] = $requete->fetchAll();

    repondre(200, $arret);
}

// Ni recherche ni id
erreur(400, 'Paramètre recherche ou id requis.');
