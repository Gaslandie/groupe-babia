<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function admin_header(string $title): void
{
    ?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> | Administration Groupe Babia</title>
  <link rel="icon" href="/assets/images/favicon.png">
  <link rel="stylesheet" href="/assets/css/admin.css?v=20261223">
</head>
<body>
<?php
}

function admin_footer(): void
{
    echo '</body></html>';
}

function admin_shell_start(string $title): void
{
    admin_header($title);
    $links = ['index.php'=>'Tableau de bord','realisations.php?kind=article'=>'Articles',
        'realisations.php?kind=project'=>'Réalisations','catalogue.php'=>'Catalogue','pages.php'=>'Pages'];
    if (can_manage_contacts()) $links['messages.php'] = 'Messages';
    $links['comptes.php'] = is_site_owner() ? 'Accès' : 'Mon compte';
    ?>
    <div class="admin-shell">
      <aside class="admin-sidebar">
        <a class="brand" href="index.php"><img src="/assets/images/logo.webp" alt="" width="46" height="46">
          <span>Groupe Babia<small>Administration</small></span></a>
        <nav class="admin-nav" aria-label="Navigation administration">
        <?php foreach ($links as $href=>$name): ?>
          <a href="<?= e($href) ?>" <?= $name === $title ? 'aria-current="page"' : '' ?>><?= e($name) ?></a>
        <?php endforeach; ?>
          <a href="/" target="_blank" rel="noopener">Voir le site ↗</a>
          <form method="post" action="logout.php"><?= admin_csrf_field() ?><button>Déconnexion</button></form>
        </nav>
      </aside>
      <main class="admin-main">
<?php
}

function admin_shell_end(): void
{
    echo '</main></div>';
    admin_footer();
}

function form_open(string $class = 'panel', bool $upload = false): void
{
    echo '<form method="post" class="' . e($class) . '"' . ($upload ? ' enctype="multipart/form-data"' : '') . '>' . admin_csrf_field();
}

function notices(array $errors, string $success = ''): void
{
    if ($errors) {
        echo '<div class="notice" role="alert">' . implode('<br>',array_map('e',array_unique($errors))) . '</div>';
    } elseif ($success !== '') {
        echo '<p class="notice success" role="status">' . e($success) . '</p>';
    }
}

function field(string $label, string $key, array $item, int $limit, bool $required = false, int $rows = 0): void
{
    $value = e((string) ($item[$key] ?? ''));
    $attrs = ' name="'. e($key) .'" maxlength="' . $limit . '"' . ($required ? ' required' : '');
    echo '<label>' . e($label) . ($required ? ' *' : '');
    echo $rows ? '<textarea rows="'.$rows.'"'.$attrs.'>'.$value.'</textarea>'
        : '<input type="text"'.$attrs.' value="'.$value.'">';
    echo '</label>';
}

function choices(string $label, string $key, array $options, string $selected): void
{
    echo '<label>'.e($label).'<select name="'.e($key).'">';
    foreach ($options as $k=>$text) {
        echo '<option value="'.e((string)$k).'"'.($k===$selected?' selected':'').'>'.e($text).'</option>';
    }
    echo '</select></label>';
}
