<?php
require _DIR_ . '/storage.php';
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
    $nouvelId = time();
    $ids = array_column($contacts, 'id');
    while (in_array($nouvelId, $ids)) {
        $nouvelId++;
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
    $c = corps_json();
    foreach ($contacts as &$ct) {
        if ($ct['id'] === $id) {
            $ct['nom']       = $c['nom'] ?? $ct['nom'];
            $ct['email']     = $c['email'] ?? $ct['email'];
            $ct['telephone'] = $c['telephone'] ?? $ct['telephone'];
            ecrire_json($fichier, $contacts);
            reponse(['success' => true]);
        }
    }
    reponse(['success' => false, 'message' => 'Contact introuvable'], 404);
}

if ($methode === 'DELETE') {
    $contacts = array_values(array_filter($contacts, fn($ct) => $ct['id'] !== $id));
    ecrire_json($fichier, $contacts);
    reponse(['success' => true]);
}

reponse(['success' => false, 'message' => 'Méthode non autorisée'], 405);