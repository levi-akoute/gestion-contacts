<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

const FICHIER_CONTACTS = __DIR__ . '/contacts.json';

function repondre(array $donnees, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function lireContacts(): array
{
    if (!is_file(FICHIER_CONTACTS)) {
        return [];
    }

    $contenu = file_get_contents(FICHIER_CONTACTS);
    $contacts = $contenu === false ? null : json_decode($contenu, true);

    if (!is_array($contacts)) {
        repondre(['erreur' => 'Le fichier des contacts est illisible.'], 500);
    }

    return $contacts;
}

function enregistrerContacts(array $contacts): void
{
    $contenu = json_encode($contacts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($contenu === false || file_put_contents(FICHIER_CONTACTS, $contenu, LOCK_EX) === false) {
        repondre(['erreur' => 'Impossible d’enregistrer les contacts.'], 500);
    }
}

function lireDonneesEnvoyees(): array
{
    $contenu = file_get_contents('php://input');
    $donnees = json_decode($contenu === false ? '' : $contenu, true);

    if (!is_array($donnees)) {
        repondre(['erreur' => 'Les données JSON envoyées sont invalides.'], 400);
    }

    return $donnees;
}

function validerContact(array $donnees): array
{
    $nom = trim((string) ($donnees['nom'] ?? ''));
    $email = trim((string) ($donnees['email'] ?? ''));
    $telephone = trim((string) ($donnees['telephone'] ?? ''));

    if ($nom === '' || $telephone === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        repondre(['erreur' => 'Un nom, un e-mail valide et un téléphone sont requis.'], 422);
    }

    return ['nom' => $nom, 'email' => $email, 'telephone' => $telephone];
}

$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$contacts = lireContacts();

if ($methode === 'GET') {
    repondre($contacts);
}

if ($methode === 'POST') {
    $contact = validerContact(lireDonneesEnvoyees());
    $ids = array_column($contacts, 'id');
    $contact['id'] = $ids === [] ? 1 : max(array_map('intval', $ids)) + 1;
    $contacts[] = $contact;
    enregistrerContacts($contacts);
    repondre(['message' => 'Contact ajouté.', 'id' => $contact['id']], 201);
}

if ($methode === 'PUT') {
    $donnees = lireDonneesEnvoyees();
    $id = filter_var($_GET['id'] ?? $donnees['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        repondre(['erreur' => 'Identifiant de contact invalide.'], 400);
    }

    foreach ($contacts as &$contact) {
        if ((int) ($contact['id'] ?? 0) === $id) {
            $contact = [...$contact, ...validerContact($donnees), 'id' => $id];
            unset($contact);
            enregistrerContacts($contacts);
            repondre(['message' => 'Contact modifié.']);
        }
    }
    unset($contact);
    repondre(['erreur' => 'Contact introuvable.'], 404);
}

if ($methode === 'DELETE') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        repondre(['erreur' => 'Identifiant de contact invalide.'], 400);
    }

    $contactsModifies = array_values(array_filter(
        $contacts,
        static fn (array $contact): bool => (int) ($contact['id'] ?? 0) !== $id
    ));
    if (count($contactsModifies) === count($contacts)) {
        repondre(['erreur' => 'Contact introuvable.'], 404);
    }

    enregistrerContacts($contactsModifies);
    repondre(['message' => 'Contact supprimé.']);
}

header('Allow: GET, POST, PUT, DELETE');
repondre(['erreur' => 'Méthode non autorisée.'], 405);
