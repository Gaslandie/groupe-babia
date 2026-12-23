<?php
declare(strict_types=1);
require_once __DIR__.'/../app/admin/layout.php';
require_once __DIR__.'/../app/repositories/realisations.php';
require_once __DIR__.'/../app/repositories/contact_messages.php';
admin_require_auth();
$counts = $messages = [];
$errors = [];
try {
    $counts = count_realisations_by_status();
    if (can_manage_contacts()) $messages = count_contact_messages_by_status();
} catch (Throwable) { $errors[] = admin_database_error(); }
admin_shell_start('Tableau de bord'); ?>
<header class="admin-topbar"><div><p class="eyebrow">Espace de gestion</p><h1>Tableau de bord</h1></div>
<div class="button-row"><a class="button" href="realisation-new.php?kind=article">Nouvel article</a>
<a class="button secondary" href="realisation-new.php?kind=project">Nouvelle réalisation</a></div></header>
<?php notices($errors); ?>
<h2>Publications</h2>
<div class="grid">
<?php foreach (['published'=>'En ligne','draft'=>'Brouillons','scheduled'=>'Programmées','archived'=>'Archivées'] as $key=>$label): ?>
<a class="panel metric" href="realisations.php?status=<?= $key ?>"><strong><?= (int)($counts[$key]??0) ?></strong><?= $label ?></a>
<?php endforeach; ?>
</div>
<?php if (can_manage_contacts()): ?>
<h2>Demandes de contact</h2>
<div class="grid">
<?php foreach (['new'=>'Nouveaux messages','processed'=>'Traités','archived'=>'Archives'] as $key=>$label): ?>
<a class="panel metric" href="messages.php?status=<?= $key ?>"><strong><?= (int)($messages[$key]??0) ?></strong><?= $label ?></a>
<?php endforeach; ?>
</div>
<?php endif; ?>
<section class="panel"><h2>Contenus du site</h2>
<p>Actualisez le catalogue, les textes et les visuels en français et en anglais.</p>
<div class="button-row"><a class="button secondary" href="catalogue.php">Gérer le catalogue</a>
<a class="button secondary" href="pages.php">Modifier les pages</a></div></section>
<?php admin_shell_end(); ?>
