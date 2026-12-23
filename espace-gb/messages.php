<?php
declare(strict_types=1);
require_once __DIR__.'/../app/admin/layout.php';
require_once __DIR__.'/../app/repositories/contact_messages.php';
admin_require_auth();
if (!can_manage_contacts()) {
    http_response_code(403);
    exit('Accès réservé aux responsables.');
}
$statuses = contact_message_statuses();
$filters = ['status'=>input_text($_GET,'status'),'q'=>input_text($_GET,'q')];
$errors = [];
$size = 20;
$data = ['total'=>0,'items'=>[],'page'=>1];
$delivery = ['accepted'=>'Notification acceptée par le serveur', 'failed'=>'Échec de la notification'];
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        admin_require_valid_post();
        $id = (int)input_text($_POST,'id');
        $action = input_text($_POST,'action');
        $status = input_text($_POST,'status');
        if ($action==='purge' && is_site_owner() && input_text($_POST,'confirm')==='purge') {
            $count = purge_old_archived_contact_messages(30);
            $_SESSION['feedback'] = "$count demande(s) supprimée(s) après plus de 30 jours d’archivage.";
        } elseif ($action==='status' && isset($statuses[$status]) && $id>0 && find_contact_message($id)) {
            update_contact_message_status($id,$status);
            $_SESSION['feedback'] = 'Statut de la demande mis à jour.';
        } else {
            throw new DomainException('Opération non valide.');
        }
        header('Location: messages.php?'.http_build_query($filters+['page'=>(int)input_text($_GET,'page','1')]),true,303);
        exit;
    }
    $data = list_contact_messages($filters['status'],$filters['q'],$size);
} catch (DomainException $ex) {
    $errors[] = $ex->getMessage();
} catch (Throwable) {
    $errors[] = admin_database_error();
}
admin_shell_start('Messages'); ?>
<header class="admin-topbar"><div><p class="eyebrow">Contacts</p><h1>Messages</h1></div>
<a href="/contact.php" class="button secondary">Voir le formulaire</a></header>
<?php notices($errors,$_SESSION['feedback']??''); unset($_SESSION['feedback']); ?>
<p>Chaque demande apparaît ici, même en cas d’échec de la notification. L’acceptation par le serveur ne garantit pas la réception dans la boîte.</p>
<p class="muted">Les dates de réception et d’archivage sont affichées à l’heure de Conakry.</p>
<?php if (is_site_owner()): ?>
<p class="muted">Destinataire configuré pour les notifications : <?= e(contact_recipient_email()) ?></p>
<?php endif; ?>
<form class="filters" method="get">
<?php choices('Filtrer','status',[''=>'Tous']+$statuses+['failed'=>'Notifications en échec'],$filters['status']); ?>
<label>Rechercher<input name="q" type="search" maxlength="150" value="<?= e($filters['q']) ?>" placeholder="Contact, entreprise, besoin…"></label>
<button class="button secondary">Filtrer</button><a href="messages.php">Tout voir</a></form>
<?php if (!$errors): ?><p class="muted"><?= $data['total'] ?> résultat<?= $data['total']>1?'s':'' ?></p><?php endif; ?>
<?php foreach ($data['items'] as $item): ?>
<article class="panel">
<div class="split"><h2><?= e($item['name']) ?> · <?= e($item['company']) ?></h2>
<span class="tag <?= e($item['status']) ?>"><?= e($statuses[$item['status']]) ?></span></div>
<p class="muted">Reçu le <?= e($item['created_at']) ?> · <?= e($delivery[$item['result']]??'Suivi de notification indisponible') ?></p>
<p><a href="mailto:<?= e($item['email']) ?>"><?= e($item['email']) ?></a>
<?php if ($item['phone']): ?> · <a href="tel:<?= e(preg_replace('/[^0-9+]/','',$item['phone'])) ?>"><?= e($item['phone']) ?></a><?php endif; ?></p>
<strong><?= e(implode(' · ',array_filter([$item['need'],$item['destination'],$item['timeline']]))) ?></strong>
<p class="message"><?= e($item['message']) ?></p>
<?php if ($item['archived_at']): ?><p class="muted">Archivé le <?= e($item['archived_at']) ?>. Modifiez le statut pour restaurer.</p><?php endif; ?>
<?php form_open('filters'); ?>
<input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="action" value="status">
<?php choices('Statut','status',$statuses,$item['status']); ?>
<button class="button secondary">Mettre à jour</button>
<?php if ($item['status']!=='archived'): ?>
<button class="button" name="status" value="archived">Archiver</button>
<?php endif; ?>
</form></article>
<?php endforeach;
page_links($data['total'],$size,$data['page'],$filters);
if ($filters['status']==='archived' && is_site_owner()): ?>
<details class="panel"><summary>Gestion des archives anciennes</summary>
<p>La consultation ne supprime rien. Cette action concerne toutes les archives de plus de 30 jours, même en dehors de cette page et de cette recherche.</p>
<?php form_open(''); ?>
<input type="hidden" name="action" value="purge">
<label><input type="checkbox" required name="confirm" value="purge">Je confirme la suppression définitive de toutes ces archives.</label>
<button class="button danger">Supprimer les archives de plus de 30 jours</button></form></details>
<?php endif; admin_shell_end(); ?>
