<?php
// Test de l'application. Lancer avec :
//   docker compose exec web php /var/www/tests/test_app.php
// Le script se termine avec le code 1 en cas d'echec : c'est ce qui fait echouer la CI.
//
// Dev C : ajouter ici le scenario complet (voir le README) :
//   1. inscription (POST auth.php?action=register) puis connexion
//   2. ajout d'un contact (POST api.php), verification dans la liste (GET api.php)
//   3. modification (PUT api.php?id=...), verification
//   4. suppression (DELETE api.php?id=...), verification
//   5. api.php sans connexion renvoie bien 401
// Astuce : utiliser curl en PHP avec CURLOPT_COOKIEJAR / CURLOPT_COOKIEFILE pour garder la session.
// Penser a nettoyer (supprimer le contact de test) a la fin.

$echecs = 0;
function ok($message) { echo "OK     $message\n"; }
function ko($message) { global $echecs; echo "ECHEC  $message\n"; $echecs++; }

$dossier = '/var/www/html';
$requis = ['index.html', 'contacts.html', 'style.css', 'auth.js', 'contacts.js', 'auth.php', 'api.php', 'storage.php'];
foreach ($requis as $fichier) {
    file_exists("$dossier/$fichier") ? ok("$fichier existe") : ko("$fichier est manquant");
}

$page = @file_get_contents('http://localhost/index.html');
($page !== false && stripos($page, '<html') !== false) ? ok('index.html repond en HTTP') : ko('index.html ne repond pas');

if ($echecs > 0) {
    echo "\n$echecs test(s) en echec\n";
    exit(1);
}
echo "\nTOUS LES TESTS SONT PASSES AVEC SUCCES\n";
