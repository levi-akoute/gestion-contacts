document.addEventListener('DOMContentLoaded', () => {
  // Récupération des éléments du DOM
  const registerForm = document.getElementById('register-form');
  const loginForm = document.getElementById('login-form');
  const showLoginLink = document.getElementById('show-login');
  const showRegisterLink = document.getElementById('show-register');
  const errorBox = document.getElementById('error-box');

  // Fonction utilitaire pour afficher ou masquer les erreurs
  function showError(message) {
    errorBox.textContent = message;
    errorBox.style.display = 'block';
  }

  function clearError() {
    errorBox.textContent = '';
    errorBox.style.display = 'none';
  }

  // 1. Basculer vers le formulaire de connexion
  showLoginLink.addEventListener('click', (e) => {
    e.preventDefault();
    clearError();
    registerForm.style.display = 'none';
    loginForm.style.display = 'block';
  });

  // 2. Basculer vers le formulaire d'inscription
  showRegisterLink.addEventListener('click', (e) => {
    e.preventDefault();
    clearError();
    loginForm.style.display = 'none';
    registerForm.style.display = 'block';
  });

  // 3. Gestion de la soumission du formulaire d'INSCRIPTION
  registerForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearError();

    const nom = document.getElementById('reg-nom').value.trim();
    const email = document.getElementById('reg-email').value.trim();
    const motdepasse = document.getElementById('reg-password').value;

    try {
      const response = await fetch('auth.php?action=register', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({ nom, email, motdepasse })
      });

      const data = await response.json();

      if (data.success) {
        window.location.href = 'contacts.html';
      } else {
        showError(data.message || "Erreur lors de l'inscription.");
      }
    } catch (error) {
      showError("Impossible de contacter le serveur. Vérifiez votre connexion.");
    }
  });

  // 4. Gestion de la soumission du formulaire de CONNEXION
  loginForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearError();

    const email = document.getElementById('login-email').value.trim();
    const motdepasse = document.getElementById('login-password').value;

    try {
      const response = await fetch('auth.php?action=login', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({ email, motdepasse })
      });

      const data = await response.json();

      if (data.success) {
        window.location.href = 'contacts.html';
      } else {
        showError(data.message || "Email ou mot de passe incorrect.");
      }
    } catch (error) {
      showError("Impossible de contacter le serveur. Vérifiez votre connexion.");
    }
  });
});
