<?php
declare(strict_types=1);
require_once __DIR__.'/../app/admin/layout.php';
require_once __DIR__.'/../app/repositories/realisations.php';
admin_require_auth();
$filters = ['kind'=>input_text($_GET,'kind'),'status'=>input_text($_GET,'status'),'q'=>input_text($_GET,'q')];
$kinds = publication_kinds();
$statuses = realisation_statuses()+['scheduled'=>'Programmé'];
$kind = $filters['kind'];
$title = ['project'=>'Réalisations','article'=>'Articles'][$kind] ?? 'Publications';
$feedback = ['created'=>'Publication enregistrée.','updated'=>'Modification enregistrée.','deleted'=>'Fiche supprimée.'];
$errors = [];
$data=['items'=>[],'total'=>0,'page'=>1];
try {
    $data = publication_list(false,$filters,20);
} catch (Throwable) { $errors[] = admin_database_error(); }
admin_shell_start($title); ?>
<header class="admin-topbar"><div><p class="eyebrow">Publications</p><h1><?= e($title) ?></h1></div>
<a class="button" href="realisation-new.php?kind=<?= $kind==='article'?'article':'project' ?>"><?= $kind==='article'?'Ajouter un article':'Ajouter une réalisation' ?></a></header>
<?php notices($errors,$feedback[input_text($_GET,'ok')]??''); ?>
<form class="filters" method="get">
<?php choices('Type','kind',[''=>'Tous']+$kinds,$kind); choices('Statut','status',[''=>'Tous']+$statuses,$filters['status']); ?>
<label>Rechercher<input type="search" placeholder="Titre, lieu, partenaire…" name="q" maxlength="120" value="<?= e($filters['q']) ?>"></label>
<button class="button secondary">Filtrer</button><a href="realisations.php">Tout voir</a></form>
<?php if (!$errors): ?><p class="muted"><?= $data['total'] ?> résultat<?= $data['total']>1?'s':'' ?></p><?php endif; ?>
<?php foreach ($data['items'] as $row):
$id=(int)$row['id']; $status=publication_state($row); ?>
<article class="panel record">
<div><span class="tag <?= e($status) ?>"><?= e($statuses[$status]) ?></span>
<span class="muted"><?= e($kinds[$row['kind']]) ?> · <?= $row['title_en']?'FR + EN':'FR' ?><?= $row['is_featured']?' · À la une':'' ?></span>
<h2><?= e($row['title']) ?></h2>
<p><?= e($row['summary']) ?></p>
<?php if ($status==='scheduled'): ?><p>Publication le <?= e(gmdate('d/m/Y à H:i',strtotime($row['publish_at'].' UTC'))) ?> à Conakry</p><?php endif; ?>
</div><div class="button-row">
<?php if ($status==='published'): ?><a href="/realisations/<?= rawurlencode($row['slug']) ?>" class="button secondary" target="_blank" rel="noopener">Voir</a><?php endif; ?>
<a class="button" href="realisation-edit.php?id=<?= $id ?>">Modifier</a>
<a class="button danger" href="realisation-delete.php?id=<?= $id ?>">Supprimer</a></div></article>
<?php endforeach; page_links($data['total'],20,$data['page'],$filters); admin_shell_end(); ?>
