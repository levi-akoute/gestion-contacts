// const erreur = document.getElementById('erreur');
const liste = document.getElementById('liste');

function afficherErreur(msg) {
  erreur.textContent = msg || '';
}

function echapper(t) {
  const d = document.createElement('div');
  d.textContent = t == null ? '' : t;
  return d.innerHTML;
}

async function init() {
  const r = await fetch('auth.php?action=me');
  if (r.status === 401) {
    window.location.href = 'index.html';
    return;
  }
  const data = await r.json();
  document.getElementById('bienvenue').textContent = 'Bienvenue, ' + data.nom;
  chargerContacts();
}

async function chargerContacts() {
  const r = await fetch('api.php');
  if (r.status === 401) {
    window.location.href = 'index.html';
    return;
  }
  const contacts = await r.json();
  liste.innerHTML = '';
  contacts.forEach(c => {
    const tr = document.createElement('tr');
    tr.innerHTML =
      '<td>' + echapper(c.nom) + '</td>' +
      '<td>' + echapper(c.email) + '</td>' +
      '<td>' + echapper(c.telephone) + '</td>' +
      '<td>' +
        '<button class="btn" data-action="modifier">Modifier</button> ' +
        '<button class="btn btn-danger" data-action="supprimer">Supprimer</button>' +
      '</td>';
    tr.querySelector('[data-action="modifier"]').onclick = () => modifierContact(c);
    tr.querySelector('[data-action="supprimer"]').onclick = () => supprimerContact(c.id);
    liste.appendChild(tr);
  });
}

async function ajouterContact() {
  const nom = document.getElementById('nom').value.trim();
  const email = document.getElementById('email').value.trim();
  const telephone = document.getElementById('telephone').value.trim();
  if (!nom || !email || !telephone) {
    afficherErreur('Tous les champs sont obligatoires.');
    return;
  }
  afficherErreur('');
  await fetch('api.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ nom, email, telephone })
  });
  document.getElementById('nom').value = '';
  document.getElementById('email').value = '';
  document.getElementById('telephone').value = '';
  chargerContacts();
}

async function modifierContact(c) {
  const nom = prompt('Nom :', c.nom);
  if (nom === null) return;
  const email = prompt('Email :', c.email);
  if (email === null) return;
  const telephone = prompt('Téléphone :', c.telephone);
  if (telephone === null) return;
  await fetch('api.php?id=' + encodeURIComponent(c.id), {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ nom, email, telephone })
  });
  chargerContacts();
}

async function supprimerContact(id) {
  if (!confirm('Supprimer ce contact ?')) return;
  await fetch('api.php?id=' + encodeURIComponent(id), { method: 'DELETE' });
  chargerContacts();
}

document.getElementById('btn-ajouter').onclick = ajouterContact;
document.getElementById('btn-deconnexion').onclick = async () => {
  await fetch('auth.php?action=logout');
  window.location.href = 'index.html';
};

init();Dev B : ajouter, modifier, supprimer des contacts (voir le contrat dans le README).
