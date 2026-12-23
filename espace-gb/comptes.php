<?php
declare(strict_types=1);

require_once __DIR__.'/../app/admin/layout.php';
require_once __DIR__.'/../app/database.php';
admin_require_auth();

$owner = is_site_owner();
$roles = ['editor'=>'Rédacteur', 'manager'=>'Responsable'];
$errors = $accounts = [];
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        admin_require_valid_post();
        $id = (int)input_text($_POST,'id');
        $action = input_text($_POST,'action');
        if (!$owner && ($id !== $_SESSION['account_id'] || $action!=='password')) {
            http_response_code(403);
            exit('Action réservée au propriétaire.');
        }
        if ($owner && $action==='toggle' && $id>0) {
            db()->prepare('UPDATE team_accounts SET active=?, revision=revision+1 WHERE id=?')
                ->execute([input_text($_POST,'active')==='1'?1:0,$id]);
        } elseif ($action==='create' || $action==='password') {
            $password = $_POST['password'] ?? '';
            if (!is_string($password) || text_length($password) < 12 || strlen($password)>72 || $password !== ($_POST['confirm']??null)) {
                throw new DomainException('Utilisez deux mots de passe identiques de 12 caractères minimum et 72 octets maximum.');
            }
            $hash = password_hash($password,PASSWORD_DEFAULT);
            if ($action==='create' && $owner) {
                $name = input_text($_POST,'username');
                $role = input_text($_POST,'role');
                if (!preg_match('/^[a-z0-9._@+-]{3,100}$/iD',$name) || strcasecmp($name,(string)env_value('ADMIN_USERNAME'))===0 || !isset($roles[$role])) {
                    throw new DomainException('Choisissez un autre identifiant ou rôle.');
                }
                db()->prepare('INSERT INTO team_accounts(username,password_hash,role) VALUES(?,?,?)')->execute([$name,$hash,$role]);
            } elseif ($action==='password' && $id>0) {
                if (!$owner) {
                    $account = team_account($_SESSION['admin_username']);
                    if (!password_verify((string)($_POST['current']??''),$account['password_hash'])) {
                        throw new DomainException('Le mot de passe actuel est incorrect.');
                    }
                }
                db()->prepare('UPDATE team_accounts SET password_hash=?, revision=revision+1 WHERE id=?')->execute([$hash,$id]);
                if (!$owner) {
                    admin_logout();
                    header('Location: login.php',true,303);
                    exit;
                }
            } else throw new DomainException('Compte non valide.');
        } else throw new DomainException('Opération non valide.');
        header('Location: comptes.php?ok=1',true,303);
        exit;
    }
} catch (DomainException $ex) {
    $errors[] = $ex->getMessage();
} catch (Throwable $ex) {
    $errors[] = $ex->getCode()==='23000' ? 'Cet identifiant existe déjà.' : admin_database_error();
}
if ($owner) {
    try {
        $accounts = db()->query('SELECT id,username,active,role FROM team_accounts ORDER BY username')->fetchAll();
    } catch (Throwable) { $errors[] = admin_database_error(); }
} else {
    $accounts[] = ['id'=>$_SESSION['account_id'], 'username'=>$_SESSION['admin_username'], 'role'=>$_SESSION['account_role'], 'active'=>1];
}
function password_fields(): void { ?>
<div class="form-grid">
<label>Nouveau mot de passe<input type="password" required minlength="12" maxlength="72" name="password" autocomplete="new-password"></label>
<label>Confirmation<input type="password" required name="confirm" autocomplete="new-password"></label>
</div>
<p class="muted">Au moins 12 caractères. Le mot de passe ne sera plus affiché.</p>
<?php }
$title = $owner ? 'Accès' : 'Mon compte';
admin_shell_start($title); ?>
<h1><?= e($title) ?></h1>
<?php notices($errors,isset($_GET['ok']) ? 'Mise à jour enregistrée.' : ''); ?>
<?php if ($owner): ?>
<p>Le rédacteur gère les contenus. Le responsable peut aussi consulter les messages. Seul le propriétaire gère les accès.</p>
<details class="panel"><summary>Ajouter un accès client</summary>
<?php form_open(''); ?>
<input type="hidden" name="action" value="create">
<?php field('Identifiant','username',[],100,true); choices('Rôle','role',$roles,'editor'); password_fields(); ?>
<button class="button">Créer le compte</button></form></details>
<?php endif; ?>
<?php foreach ($accounts as $a): ?>
<section class="panel">
<div class="split"><h2><?= e($a['username']) ?></h2><span><?= e($roles[$a['role']]) ?> · <?= $a['active'] ? 'Actif' : 'Suspendu' ?></span></div>
<details><summary><?= $owner?'Réinitialiser le mot de passe':'Modifier mon mot de passe' ?></summary>
<?php form_open(''); ?>
<input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="action" value="password">
<?php if (!$owner): ?><label>Mot de passe actuel<input name="current" required type="password" autocomplete="current-password"></label><?php endif; ?>
<?php password_fields(); ?>
<p>Les sessions de ce compte seront déconnectées.</p><button class="button">Enregistrer</button></form></details>
<?php if ($owner): ?>
<?php form_open(''); ?>
<input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="action" value="toggle">
<input type="hidden" name="active" value="<?= $a['active']?0:1 ?>">
<button class="button secondary"><?= $a['active']?'Suspendre':'Réactiver' ?></button>
</form><?php endif; ?>
</section>
<?php endforeach; admin_shell_end(); ?>
