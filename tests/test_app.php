<?php
// Test de l'application. Lancer avec :
//   docker compose exec web php /var/www/tests/test_app.php
// Le script se termine avec le code 1 en cas d'echec : c'est ce qui fait echouer la CI.
//
// Scenario complet :
//   1. inscription (POST auth.php?action=register) puis connexion
//   2. ajout d'un contact (POST api.php), verification dans la liste (GET api.php)
//   3. modification (PUT api.php?id=...), verification
//   4. suppression (DELETE api.php?id=...), verification
//   5. api.php sans connexion renvoie bien 401

$echecs = 0;
function ok($message) { echo "OK     $message\n"; }
function ko($message) { global $echecs; echo "ECHEC  $message\n"; $echecs++; }
function verifie($condition, $message) { $condition ? ok($message) : ko($message); }

$dossier = '/var/www/html';
$base = 'http://localhost';

/* ---------- 1. Fichiers du projet ---------- */

$requis = ['index.html', 'contacts.html', 'style.css', 'auth.js', 'contacts.js', 'auth.php', 'api.php', 'storage.php'];
foreach ($requis as $fichier) {
    verifie(file_exists("$dossier/$fichier"), "$fichier existe");
}

$page = @file_get_contents("$base/index.html");
verifie($page !== false && stripos($page, '<html') !== false, 'index.html repond en HTTP');

if ($echecs > 0) {
    echo "\n$echecs test(s) en echec\n";
    exit(1);
}

/* ---------- Client HTTP (curl, session conservee par cookie) ---------- */

if (!function_exists('curl_init')) {
    echo "ECHEC  l'extension curl de PHP est absente\n";
    exit(1);
}

/** Envoie une requete. $jar = fichier de cookies (null = aucune session). Renvoie [code HTTP, JSON decode]. */
function appel($methode, $url, $donnees = null, $jar = null)
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $methode);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    if ($jar !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $jar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $jar);
    }
    if ($donnees !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($donnees));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    }
    $brut = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string) $brut, true)];
}

function contient_id($liste, $id)
{
    if (!is_array($liste)) {
        return false;
    }
    foreach ($liste as $c) {
        if (is_array($c) && isset($c['id']) && (string) $c['id'] === (string) $id) {
            return $c;
        }
    }
    return false;
}

$jar = tempnam(sys_get_temp_dir(), 'cookies_');
$email = 'test_' . bin2hex(random_bytes(4)) . '@example.ci';
$mdp = 'MotDePasse123';
$idContact = null;

/* ---------- 2. Authentification ---------- */

[$code, $r] = appel('POST', "$base/auth.php?action=register", ['nom' => '', 'email' => $email, 'motdepasse' => $mdp], null);
verifie(($r['success'] ?? null) === false, 'inscription refusee si le nom est vide');

[$code, $r] = appel('POST', "$base/auth.php?action=register", ['nom' => 'Awa Kone', 'email' => $email, 'motdepasse' => $mdp], $jar);
verifie(($r['success'] ?? null) === true, 'inscription reussie');

[$code, $r] = appel('GET', "$base/auth.php?action=me", null, $jar);
verifie($code === 200 && ($r['nom'] ?? '') === 'Awa Kone' && ($r['email'] ?? '') === $email, 'apres inscription, me renvoie le nom et l\'email');

[$code, $r] = appel('POST', "$base/auth.php?action=register", ['nom' => 'Autre', 'email' => strtoupper($email), 'motdepasse' => 'autre'], null);
verifie(($r['success'] ?? null) === false, 'email deja utilise refuse');

[$code, $r] = appel('GET', "$base/auth.php?action=logout", null, $jar);
verifie(($r['success'] ?? null) === true, 'deconnexion reussie');

[$code, $r] = appel('GET', "$base/auth.php?action=me", null, $jar);
verifie($code === 401, 'me renvoie 401 apres deconnexion');

[$code, $r] = appel('POST', "$base/auth.php?action=login", ['email' => $email, 'motdepasse' => 'mauvais'], $jar);
verifie(($r['success'] ?? null) === false, 'connexion refusee avec un mauvais mot de passe');

[$code, $r] = appel('POST', "$base/auth.php?action=login", ['email' => $email, 'motdepasse' => $mdp], $jar);
verifie(($r['success'] ?? null) === true && ($r['nom'] ?? '') === 'Awa Kone', 'connexion reussie');

/* ---------- 3. Contacts : ajout ---------- */

[$code, $r] = appel('POST', "$base/api.php", ['nom' => 'Contact Test', 'email' => 'contact@example.ci', 'telephone' => '0102030405'], $jar);
verifie(($r['success'] ?? null) === true && isset($r['id']), 'ajout d\'un contact');
$idContact = $r['id'] ?? null;

if ($idContact !== null) {
    [$code, $liste] = appel('GET', "$base/api.php", null, $jar);
    $c = contient_id($liste, $idContact);
    verifie($c !== false && $c['nom'] === 'Contact Test' && $c['telephone'] === '0102030405', 'le contact ajoute apparait dans la liste');

    /* ---------- 4. Modification ---------- */

    [$code, $r] = appel('PUT', "$base/api.php?id=$idContact", ['nom' => 'Contact Modifie', 'email' => 'nouveau@example.ci', 'telephone' => '0708091011'], $jar);
    verifie(($r['success'] ?? null) === true, 'modification du contact');

    [$code, $liste] = appel('GET', "$base/api.php", null, $jar);
    $c = contient_id($liste, $idContact);
    verifie($c !== false && $c['nom'] === 'Contact Modifie' && $c['email'] === 'nouveau@example.ci' && $c['telephone'] === '0708091011', 'la modification est visible dans la liste');

    /* ---------- 5. Suppression ---------- */

    [$code, $r] = appel('DELETE', "$base/api.php?id=$idContact", null, $jar);
    verifie(($r['success'] ?? null) === true, 'suppression du contact');

    [$code, $liste] = appel('GET', "$base/api.php", null, $jar);
    verifie(contient_id($liste, $idContact) === false, 'le contact supprime a disparu de la liste');
    $idContact = null;
}

/* ---------- 6. Acces sans connexion ---------- */

[$code, $r] = appel('GET', "$base/api.php", null, null);
verifie($code === 401, 'GET api.php sans connexion renvoie 401');

[$code, $r] = appel('POST', "$base/api.php", ['nom' => 'X', 'email' => 'x@example.ci', 'telephone' => '0'], null);
verifie($code === 401, 'POST api.php sans connexion renvoie 401');

/* ---------- Nettoyage ---------- */

if ($idContact !== null) {
    appel('DELETE', "$base/api.php?id=$idContact", null, $jar);
}
appel('GET', "$base/auth.php?action=logout", null, $jar);
@unlink($jar);

$candidates = [__DIR__ . '/../src/auth.php', __DIR__ . '/../html/auth.php', __DIR__ . '/../auth.php'];
$found = false;
foreach ($candidates as $c) {
    if (is_file($c)) {
        require $c;
        $found = true;
        break;
    }
}
if (!$found) {
    fwrite(STDERR, "auth.php introuvable\n");
    exit(1);
}

$ok = 0;
$ko = 0;
function check(string $label, bool $cond): void
{
    global $ok, $ko;
    if ($cond) {
        $ok++;
        echo "  OK  $label\n";
    } else {
        $ko++;
        echo "  ECHEC  $label\n";
    }
}

echo "Tests auth.php\n";

[$c, $r] = auth_register(['nom' => '', 'email' => 'a@b.ci', 'motdepasse' => 'x']);
check('inscription refusée si un champ est vide', $r['success'] === false && !empty($r['message']));

[$c, $r] = auth_register(['nom' => 'Awa', 'email' => 'pas-un-email', 'motdepasse' => 'secret1']);
check('inscription refusée si email invalide', $r['success'] === false);

[$c, $r] = auth_register(['nom' => 'Awa Koné', 'email' => 'Awa@Example.ci', 'motdepasse' => 'secret1']);
check('inscription réussie', $c === 200 && $r['success'] === true);
check('utilisateur connecté après inscription', ($_SESSION['email'] ?? '') === 'awa@example.ci');

$json = file_get_contents($tmp . '/users.json');
check('mot de passe non enregistré en clair', strpos($json, 'secret1') === false);

[$c, $r] = auth_me();
check('me renvoie nom et email', $c === 200 && $r['nom'] === 'Awa Koné' && $r['email'] === 'awa@example.ci');

[$c, $r] = auth_register(['nom' => 'Autre', 'email' => 'AWA@example.ci', 'motdepasse' => 'autre']);
check('email déjà utilisé refusé (casse ignorée)', $r['success'] === false);

[$c, $r] = auth_logout();
check('déconnexion réussie', $r['success'] === true && empty($_SESSION['email']));

[$c, $r] = auth_me();
check('me renvoie 401 hors connexion', $c === 401 && $r['success'] === false);

[$c, $r] = auth_login(['email' => 'awa@example.ci', 'motdepasse' => 'mauvais']);
check('connexion refusée avec mauvais mot de passe', $r['success'] === false);

[$c, $r] = auth_login(['email' => 'inconnu@example.ci', 'motdepasse' => 'secret1']);
check('connexion refusée avec email inconnu', $r['success'] === false);

[$c, $r] = auth_login(['email' => 'awa@example.ci', 'motdepasse' => 'secret1']);
check('connexion réussie', $r['success'] === true && $r['nom'] === 'Awa Koné');

[$c, $r] = auth_me();
check('me fonctionne après connexion', $c === 200 && $r['success'] === true);

@unlink($tmp . '/users.json');
@rmdir($tmp);

echo "\n$ok réussi(s), $ko échec(s)\n";
exit($ko > 0 ? 1 : 0);