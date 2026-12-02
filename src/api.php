<?php
require __DIR__ . '/storage.php';
$email = exiger_connexion();

$fichier  = fichier_contacts($email);
$contacts = lire_json($fichier);
$methode  = $_SERVER['REQUEST_METHOD'];
$id       = isset($_GET['id']) ? (int)$_GET['id'] : null;

if ($methode === 'GET') {
    reponse(array_values($contacts));
}

if ($methode === 'POST') {
    $c = corps_json();
    $nom = trim($c['nom'] ?? '');
    $mail = trim($c['email'] ?? '');
    if ($nom === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        reponse(['success' => false, 'message' => 'Nom ou email invalide'], 400);
    }
    // ... le reste inchangé, en utilisant $nom et $mail
}
    $contacts[] = [
        'id'        => $nouvelId,
        'nom'       => $c['nom'] ?? '',
        'email'     => $c['email'] ?? '',
        'telephone' => $c['telephone'] ?? '',
    ];
    ecrire_json($fichier, $contacts);
    reponse(['success' => true, 'id' => $nouvelId]);
}

if ($methode === 'PUT') {
    if ($id === null) {
        reponse(['success' => false, 'message' => 'ID manquant'], 400);
    }
    $c = corps_json();
    foreach ($contacts as &$ct) {
        if ($ct['id'] === $id) {
            $ct['nom']       = $c['nom'] ?? $ct['nom'];
            $ct['email']     = $c['email'] ?? $ct['email'];
            $ct['telephone'] = $c['telephone'] ?? $ct['telephone'];
            unset($ct);
            ecrire_json($fichier, $contacts);
            reponse(['success' => true]);
        }
    }
    unset($ct);
    reponse(['success' => false, 'message' => 'Contact introuvable'], 404);
}