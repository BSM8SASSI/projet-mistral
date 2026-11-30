<?php
/**
 * Fichier inclus au début de CHAQUE endpoint de l'API.
 * Il regroupe le code répété partout : en-têtes JSON, réponses, erreurs, session.
 */

require_once __DIR__ . '/../config/connexion.php';

date_default_timezone_set('Europe/Paris');

// L'API ne renvoie QUE du JSON.
header('Content-Type: application/json; charset=utf-8');

// En cas d'erreur PHP imprévue : on la note dans les logs du serveur,
// et le client ne reçoit qu'un message générique (jamais le détail technique).
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $e) {
    error_log('[API Mistral] ' . $e->getMessage());
    erreur(500, 'Erreur serveur.');
});

/** Envoie une réponse JSON avec un code HTTP, puis arrête le script. */
function repondre(int $code, $donnees): void
{
    http_response_code($code);
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Raccourci pour renvoyer une erreur : { "erreur": "..." } */
function erreur(int $code, string $message): void
{
    repondre($code, ['erreur' => $message]);
}

/** Refuse la requête si la méthode HTTP n'est pas celle attendue (ex. 'GET'). */
function exiger_methode(string ...$methodes): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'], $methodes, true)) {
        erreur(405, 'Méthode non autorisée.');
    }
}

/**
 * Lit le corps d'une requête POST, qu'il soit envoyé
 * en JSON (fetch avec JSON.stringify) ou en formulaire classique.
 */
function lire_corps(): array
{
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($type, 'application/json') !== false) {
        $donnees = json_decode(file_get_contents('php://input'), true);
        return is_array($donnees) ? $donnees : [];
    }
    return $_POST;
}

/**
 * Lit un paramètre texte (GET ou corps), enlève les espaces autour.
 * Renvoie null s'il est absent.
 */
function texte(array $source, string $nom): ?string
{
    if (!isset($source[$nom]) || !is_string($source[$nom])) {
        return null;
    }
    return trim($source[$nom]);
}

/** Démarre la session PHP avec des cookies sécurisés. */
function demarrer_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,   // le JavaScript ne peut pas lire le cookie de session
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * À appeler EN PREMIER dans un endpoint protégé.
 * Arrête tout avec un 401 si l'utilisateur n'est pas connecté,
 * sinon renvoie son identifiant.
 */
function exiger_connexion(): int
{
    demarrer_session();
    if (!isset($_SESSION['utilisateur_id'])) {
        erreur(401, 'Connexion requise.');
    }
    return (int) $_SESSION['utilisateur_id'];
}

/** Protection de la connexion : nombre d'échecs autorisés pendant FENETRE_MINUTES (connexion.php, admin/blocages.php). */
const MAX_ESSAIS = 5;
const FENETRE_MINUTES = 15;

/**
 * À appeler EN PREMIER dans un endpoint réservé aux administrateurs.
 * Pas connecté → 401. Connecté mais pas admin → 403.
 * Le rôle est relu dans la base (pas seulement dans la session) :
 * si on retire le rôle admin à quelqu'un, c'est immédiat.
 * Renvoie l'identifiant de l'admin.
 */
function exiger_admin(): int
{
    $id = exiger_connexion();
    $requete = getPDO()->prepare('SELECT role FROM utilisateurs WHERE id = ?');
    $requete->execute([$id]);
    if ($requete->fetchColumn() !== 'admin') {
        erreur(403, 'Accès réservé aux administrateurs.');
    }
    return $id;
}
