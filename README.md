# Gestion de contacts

Petit site web de carnet d'adresses en **HTML, CSS, JavaScript et PHP**. Un utilisateur s'inscrit avec un formulaire, puis il est redirigé vers la page principale où il peut **ajouter, modifier et supprimer** ses contacts. Il n'y a pas de base de données : le PHP enregistre les données dans des fichiers JSON sur le serveur.

## Équipe et rôles

| Membre | Rôle | Branche | Fichiers |
|---|---|---|---|
| (levi-akoute) | Lead / DevOps : Docker, CI, README, stockage commun, fusion des PR, image Docker | `docs/readme`, `fix/integration` | `Dockerfile`, `docker-compose.yml`, `.github/workflows/*`, `README.md`, `src/storage.php` |
| (angesibally) | Page d'inscription / connexion et design | `feature/inscription` | `src/index.html`, `src/auth.js`, `src/style.css` |
| (Achi-prog) | Page des contacts et API des contacts | `feature/contacts` | `src/contacts.html`, `src/contacts.js`, `src/api.php` |
| (moustaphasanfo379-ops) | Authentification PHP et tests | `feature/auth-tests` | `src/auth.php`, `tests/test_app.php` |
## Structure du projet

```
gestion-contacts/
├── Dockerfile
├── docker-compose.yml
├── .github/workflows/   ci.yml (a chaque push) et build.yml (sur main)
├── src/                 index.html, contacts.html, style.css, auth.js, contacts.js,
│                        storage.php, auth.php, api.php
└── tests/               test_app.php
```

Les données sont écrites dans `/var/www/data` (dans le conteneur) : `users.json` et un fichier `contacts_<code>.json` par utilisateur. `storage.php` fournit les fonctions communes (lecture/écriture JSON, session, réponse JSON).

## Contrat entre les pages et le PHP

Toutes les réponses sont en JSON. Les pages envoient du JSON avec `fetch` :

```js
fetch('auth.php?action=login', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ email, motdepasse })
}).then(r => r.json())
```

**auth.php** (Dev C) :

| Appel | Données envoyées | Réponse |
|---|---|---|
| `POST auth.php?action=register` | `{nom, email, motdepasse}` | `{success:true}` et l'utilisateur est connecté ; `{success:false, message}` si l'email existe déjà ou si un champ est vide |
| `POST auth.php?action=login` | `{email, motdepasse}` | `{success:true, nom}` ou `{success:false, message}` |
| `GET auth.php?action=logout` | | `{success:true}` |
| `GET auth.php?action=me` | | `{success:true, nom, email}` si connecté, sinon code 401 et `{success:false}` |

Le mot de passe est enregistré avec `password_hash()` et vérifié avec `password_verify()`. L'utilisateur connecté est gardé dans `$_SESSION['email']`.

**api.php** (Dev B), réservé aux utilisateurs connectés (sinon code 401 et `{success:false}`) :

| Appel | Données envoyées | Réponse |
|---|---|---|
| `GET api.php` | | tableau JSON de contacts `[{id, nom, email, telephone}, ...]` |
| `POST api.php` | `{nom, email, telephone}` | `{success:true, id}` |
| `PUT api.php?id=123` | `{nom, email, telephone}` | `{success:true}` |
| `DELETE api.php?id=123` | | `{success:true}` |

L'`id` d'un contact est `time()` ou un entier unique.

**Pages :**
- `index.html` : formulaire d'inscription (nom, email, mot de passe) avec un lien « Déjà inscrit ? » pour se connecter. Après succès, redirection vers `contacts.html`.
- `contacts.html` : au chargement, appeler `auth.php?action=me` ; si 401, rediriger vers `index.html`. Sinon afficher « Bienvenue, <nom> », le formulaire d'ajout, le tableau avec les boutons **Modifier** et **Supprimer**, et un bouton **Déconnexion**.

Noms de classes CSS communs : `container`, `card`, `field`, `btn`, `btn-danger`, `table`, `error`.

## Lancer le projet

```bash
docker compose up -d --build
```

Puis ouvrir http://localhost:8080 (la page PHP ne fonctionne pas en ouvrant simplement le fichier HTML dans le navigateur).

Lancer les tests :

```bash
docker compose exec web php /var/www/tests/test_app.php
```

Pour repartir de zéro (efface les données) : `docker compose down -v`.

## Image Docker (pour le correcteur)

L'image est construite automatiquement à chaque mise à jour de `main` et publiée sur GitHub Container Registry :

```bash
docker pull ghcr.io/COMPTE_GITHUB/gestion-contacts:latest
docker run -d -p 8080:80 ghcr.io/COMPTE_GITHUB/gestion-contacts:latest
```

Puis ouvrir http://localhost:8080.

## Intégration continue

- `ci.yml` : à chaque push et chaque Pull Request, démarre l'application avec Docker, vérifie la syntaxe de tous les fichiers PHP et lance `tests/test_app.php`.
- `build.yml` : à chaque mise à jour de `main`, construit et publie l'image Docker.

## Règles de travail Git

- Personne ne code directement sur `main` : chacun travaille sur sa branche puis ouvre une Pull Request.
- Maximum 10 commits et 5 Pull Requests par personne.
- Le Lead fusionne les Pull Requests avec le bouton « Merge pull request » une fois la CI verte.
