<?php

declare(strict_types=1);

require __DIR__ . '/../app/admin/auth.php';
require __DIR__ . '/../app/admin/layout.php';

if (admin_is_authenticated()) {
    header('Location: index.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_valid_post();
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (admin_attempt_login($username, $password)) {
        header('Location: index.php');
        exit;
    }

    $error = 'Connexion impossible. Vérifiez vos identifiants ou contactez le responsable du site.';
}

admin_header('Connexion');
?>
    <main class="login-page">
      <form class="login-card" method="post" action="login.php">
        <?= admin_csrf_field() ?>
        <p class="eyebrow">Administration</p>
        <h1>Connexion</h1>
        <p class="muted">Accès réservé à l'équipe autorisée de Groupe Babia.</p>
        <?php if ($error !== null): ?>
          <p class="notice"><?= e($error) ?></p>
        <?php endif; ?>
        <label>
          Identifiant
          <input name="username" type="text" autocomplete="username" required>
        </label>
        <label>
          Mot de passe
          <input name="password" type="password" autocomplete="current-password" required>
        </label>
        <button class="button" type="submit">Se connecter</button>
      </form>
    </main>
<?php admin_footer(); ?>
