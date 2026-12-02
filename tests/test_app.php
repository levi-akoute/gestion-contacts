<?php
// Tests de l'authentification (Dev C). Lancer : php tests/test_app.php

$tmp = sys_get_temp_dir() . '/auth_test_' . bin2hex(random_bytes(4));
mkdir($tmp, 0775, true);
putenv('DATA_DIR=' . $tmp);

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