<?php
// Dev C : inscription, connexion, deconnexion, utilisateur courant (voir le contrat dans le README).
require __DIR__ . '/storage.php';

/* ---------- Stockage des utilisateurs (users.json) ---------- */

function auth_data_dir(): string
{
    $dir = getenv('DATA_DIR');
    if ($dir === false || $dir === '') {
        $dir = defined('DATA_DIR') ? DATA_DIR : '/var/www/data';
    }
    return rtrim($dir, '/\\');
}

function auth_users_file(): string
{
    return auth_data_dir() . '/users.json';
}

/** Lecture seule (verrou partage). */
function auth_read_users(): array
{
    $file = auth_users_file();
    if (!is_file($file)) {
        return [];
    }
    $fh = fopen($file, 'r');
    if ($fh === false) {
        throw new RuntimeException('Lecture de users.json impossible.');
    }
    flock($fh, LOCK_SH);
    $raw = stream_get_contents($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    $users = json_decode((string) $raw, true);
    return is_array($users) ? $users : [];
}

/** Lecture + modification + ecriture sous verrou exclusif (evite les doublons en cas d'inscriptions simultanees). */
function auth_update_users(callable $fn)
{
    $dir = auth_data_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Dossier de donnees inaccessible.');
    }
    $fh = fopen(auth_users_file(), 'c+');
    if ($fh === false) {
        throw new RuntimeException('Ouverture de users.json impossible.');
    }
    flock($fh, LOCK_EX);
    $users = json_decode((string) stream_get_contents($fh), true);
    if (!is_array($users)) {
        $users = [];
    }
    $before = $users;
    $result = $fn($users);
    if ($users !== $before) {
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        fflush($fh);
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $result;
}

function auth_find_user(array $users, string $email): ?array
{
    foreach ($users as $u) {
        if (is_array($u) && isset($u['email']) && $u['email'] === $email) {
            return $u;
        }
    }
    return null;
}

/* ---------- Session ---------- */

function auth_start_session(): void
{
    if (PHP_SAPI === 'cli') { // tests en ligne de commande : $_SESSION est un simple tableau
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        return;
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function auth_clean(string $v): string
{
    return trim($v);
}

function auth_str($value): string
{
    return is_string($value) ? trim($value) : '';
}

/* ---------- Actions : chacune renvoie [code HTTP, payload] ---------- */

function auth_register(array $in): array
{
    $nom = auth_str($in['nom'] ?? '');
    $email = strtolower(auth_str($in['email'] ?? ''));
    $mdp = is_string($in['motdepasse'] ?? null) ? $in['motdepasse'] : '';

    if ($nom === '' || $email === '' || $mdp === '') {
        return [200, ['success' => false, 'message' => 'Tous les champs sont obligatoires.']];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [200, ['success' => false, 'message' => "L'adresse email n'est pas valide."]];
    }

    $created = auth_update_users(function (array &$users) use ($nom, $email, $mdp) {
        if (auth_find_user($users, $email) !== null) {
            return false;
        }
        $users[] = [
            'nom' => $nom,
            'email' => $email,
            'motdepasse' => password_hash($mdp, PASSWORD_DEFAULT),
            'cree_le' => date('c'),
        ];
        return true;
    });

    if (!$created) {
        return [200, ['success' => false, 'message' => 'Cet email est déjà utilisé.']];
    }

    auth_start_session();
    if (PHP_SAPI !== 'cli') {
        session_regenerate_id(true);
    }
    $_SESSION['email'] = $email;
    return [200, ['success' => true]];
}

function auth_login(array $in): array
{
    $email = strtolower(auth_str($in['email'] ?? ''));
    $mdp = is_string($in['motdepasse'] ?? null) ? $in['motdepasse'] : '';

    if ($email === '' || $mdp === '') {
        return [200, ['success' => false, 'message' => 'Email et mot de passe obligatoires.']];
    }

    $user = auth_find_user(auth_read_users(), $email);
    if ($user === null || !password_verify($mdp, (string) ($user['motdepasse'] ?? ''))) {
        return [200, ['success' => false, 'message' => 'Email ou mot de passe incorrect.']];
    }

    auth_start_session();
    if (PHP_SAPI !== 'cli') {
        session_regenerate_id(true);
    }
    $_SESSION['email'] = $user['email'];
    return [200, ['success' => true, 'nom' => $user['nom']]];
}

function auth_logout(): array
{
    auth_start_session();
    $_SESSION = [];
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }
    return [200, ['success' => true]];
}

/** Utilisateur connecte ({nom, email}) ou null. Utilisable par api.php (Dev B). */
function auth_current_user(): ?array
{
    auth_start_session();
    $email = $_SESSION['email'] ?? '';
    if (!is_string($email) || $email === '') {
        return null;
    }
    $user = auth_find_user(auth_read_users(), $email);
    if ($user === null) {
        $_SESSION = [];
        return null;
    }
    return ['nom' => $user['nom'], 'email' => $user['email']];
}

function auth_me(): array
{
    $user = auth_current_user();
    if ($user === null) {
        return [401, ['success' => false]];
    }
    return [200, ['success' => true, 'nom' => $user['nom'], 'email' => $user['email']]];
}

/* ---------- Point d'entree HTTP ---------- */

function auth_read_input(): array
{
    $data = json_decode((string) file_get_contents('php://input'), true);
    return is_array($data) ? $data : $_POST;
}

function auth_send(int $code, array $payload): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
}

function auth_handle(): void
{
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    try {
        switch ($action) {
            case 'register':
            case 'login':
                if ($method !== 'POST') {
                    auth_send(405, ['success' => false, 'message' => 'Méthode non autorisée.']);
                    return;
                }
                [$code, $payload] = $action === 'register'
                    ? auth_register(auth_read_input())
                    : auth_login(auth_read_input());
                break;
            case 'logout':
                [$code, $payload] = auth_logout();
                break;
            case 'me':
                [$code, $payload] = auth_me();
                break;
            default:
                [$code, $payload] = [400, ['success' => false, 'message' => 'Action inconnue.']];
        }
        auth_send($code, $payload);
    } catch (Throwable $e) {
        auth_send(500, ['success' => false, 'message' => 'Erreur serveur.']);
    }
}

// Ne repond que si auth.php est appele directement (pas quand api.php ou les tests l'incluent).
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    auth_handle();
}
