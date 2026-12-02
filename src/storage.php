<?php
// Fonctions communes (ecrites par le Lead). Stockage dans des fichiers JSON : pas de base de donnees.
// Utilisation dans auth.php et api.php :  require __DIR__ . '/storage.php';

define('DATA_DIR', getenv('DATA_DIR') ?: '/var/www/data');

// Lit un fichier JSON du dossier de donnees. Renvoie un tableau (vide si le fichier n'existe pas).
function lire_json($fichier) {
    $chemin = DATA_DIR . '/' . $fichier;
    if (!file_exists($chemin)) {
        return [];
    }
    $donnees = json_decode(file_get_contents($chemin), true);
    return is_array($donnees) ? $donnees : [];
}

// Ecrit un tableau dans un fichier JSON (avec verrou pour eviter les ecritures simultanees).
function ecrire_json($fichier, $donnees) {
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0777, true);
    }
    file_put_contents(
        DATA_DIR . '/' . $fichier,
        json_encode($donnees, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

// Nom du fichier de contacts d'un utilisateur (l'email est transforme pour un nom de fichier sur).
function fichier_contacts($email) {
    return 'contacts_' . md5(strtolower($email)) . '.json';
}

// Envoie une reponse JSON avec un code HTTP puis arrete le script.
function reponse($donnees, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE);
    exit;
}

// Lit le corps JSON de la requete (envoye par fetch) sous forme de tableau.
function corps_json() {
    $donnees = json_decode(file_get_contents('php://input'), true);
    return is_array($donnees) ? $donnees : [];
}

function demarrer_session() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

// Email de l'utilisateur connecte, ou null.
function utilisateur_connecte() {
    demarrer_session();
    return $_SESSION['email'] ?? null;
}

// A appeler au debut de api.php : renvoie l'email, ou repond 401 et arrete si personne n'est connecte.
function exiger_connexion() {
    $email = utilisateur_connecte();
    if ($email === null) {
        reponse(['success' => false, 'message' => 'Non connecte'], 401);
    }
    return $email;
}
