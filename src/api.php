<?php
// API des contacts (voir le contrat dans le README). Reservee aux utilisateurs connectes.
// GET api.php | POST api.php | PUT api.php?id=123 | DELETE api.php?id=123
require __DIR__ . '/auth.php'; // fournit auth_current_user(), auth_data_dir(), auth_read_input()

function api_send(int $code, $payload): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
}

/** Un fichier de contacts par utilisateur : contacts_<code>.json */
function api_file(string $email): string
{
    return auth_data_dir() . '/contacts_' . md5($email) . '.json';
}

function api_read(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $fh = fopen($file, 'r');
    if ($fh === false) {
        throw new RuntimeException('Lecture des contacts impossible.');
    }
    flock($fh, LOCK_SH);
    $raw = stream_get_contents($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    $liste = json_decode((string) $raw, true);
    return is_array($liste) ? $liste : [];
}

/** Lecture + modification + ecriture sous verrou exclusif. */
function api_update(string $file, callable $fn)
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Dossier de donnees inaccessible.');
    }
    $fh = fopen($file, 'c+');
    if ($fh === false) {
        throw new RuntimeException('Ouverture des contacts impossible.');
    }
    flock($fh, LOCK_EX);
    $liste = json_decode((string) stream_get_contents($fh), true);
    if (!is_array($liste)) {
        $liste = [];
    }
    $avant = $liste;
    $resultat = $fn($liste);
    if ($liste !== $avant) {
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode(array_values($liste), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        fflush($fh);
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $resultat;
}

/** Valide les champs envoyes. Renvoie [champs, null] ou [null, message d'erreur]. */
function api_champs(array $in): array
{
    $nom = auth_str($in['nom'] ?? '');
    $email = auth_str($in['email'] ?? '');
    $telephone = auth_str($in['telephone'] ?? '');

    if ($nom === '') {
        return [null, 'Le nom est obligatoire.'];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [null, "L'adresse email n'est pas valide."];
    }
    return [['nom' => $nom, 'email' => $email, 'telephone' => $telephone], null];
}

function api_handle(): void
{
    try {
        $user = auth_current_user();
        if ($user === null) {
            api_send(401, ['success' => false]);
            return;
        }

        $file = api_file($user['email']);
        $methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

        switch ($methode) {
            case 'GET':
                api_send(200, array_values(api_read($file)));
                return;

            case 'POST':
                [$champs, $erreur] = api_champs(auth_read_input());
                if ($erreur !== null) {
                    api_send(200, ['success' => false, 'message' => $erreur]);
                    return;
                }
                $nouvelId = api_update($file, function (array &$liste) use ($champs) {
                    $id = time();
                    $existants = array_column($liste, 'id');
                    while (in_array($id, $existants, true)) {
                        $id++;
                    }
                    $liste[] = ['id' => $id] + $champs;
                    return $id;
                });
                api_send(200, ['success' => true, 'id' => $nouvelId]);
                return;

            case 'PUT':
                if ($id <= 0) {
                    api_send(200, ['success' => false, 'message' => 'Identifiant manquant.']);
                    return;
                }
                [$champs, $erreur] = api_champs(auth_read_input());
                if ($erreur !== null) {
                    api_send(200, ['success' => false, 'message' => $erreur]);
                    return;
                }
                $trouve = api_update($file, function (array &$liste) use ($id, $champs) {
                    foreach ($liste as $i => $c) {
                        if ((int) ($c['id'] ?? 0) === $id) {
                            $liste[$i] = ['id' => $id] + $champs;
                            return true;
                        }
                    }
                    return false;
                });
                api_send(200, $trouve
                    ? ['success' => true]
                    : ['success' => false, 'message' => 'Contact introuvable.']);
                return;

            case 'DELETE':
                if ($id <= 0) {
                    api_send(200, ['success' => false, 'message' => 'Identifiant manquant.']);
                    return;
                }
                $trouve = api_update($file, function (array &$liste) use ($id) {
                    foreach ($liste as $i => $c) {
                        if ((int) ($c['id'] ?? 0) === $id) {
                            unset($liste[$i]);
                            return true;
                        }
                    }
                    return false;
                });
                api_send(200, $trouve
                    ? ['success' => true]
                    : ['success' => false, 'message' => 'Contact introuvable.']);
                return;

            default:
                api_send(405, ['success' => false, 'message' => 'Méthode non autorisée.']);
        }
    } catch (Throwable $e) {
        api_send(500, ['success' => false, 'message' => 'Erreur serveur.']);
    }
}

api_handle();
