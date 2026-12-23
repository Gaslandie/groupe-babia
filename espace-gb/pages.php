<?php
declare(strict_types=1);
require_once __DIR__.'/../app/admin/layout.php';
require_once __DIR__.'/../app/admin/uploads.php';
require_once __DIR__.'/../app/public/content.php';
admin_require_auth();
$pages = editable_pages();
$key = input_text($_GET,'edit');
$en = input_text($_GET,'lang')==='en';
$lang = $en?'en':'fr';
$contact = $key==='settings';
if ($contact && !is_site_owner()) { http_response_code(403); exit('Accès réservé au propriétaire.'); }
if ($key && !$contact && !isset($pages[$key])) { http_response_code(404); exit('Page introuvable.'); }
$fields = $values = $errors = $uploads = [];
$revision = 0;
$ready = !$key;
if ($key) {
    $storage = $contact ? 'settings:contact' : "page:$lang:$key";
    try {
        $values = site_contents($storage)['']??[];
        $revision = (int)($values['revision']??0);
        if ($contact) {
            $fields = [
                'email'=>['email','E-mail public','contact@groupebabia.com'],
                'phone'=>['tel','Téléphone international sans le signe +','224655903333'],
                'whatsapp'=>['tel','WhatsApp international sans le signe +','224620903333'],
            ];
        } else {
            $source = page_source($key,$en);
            page_editor(page_template($source),$values,$fields);
        }
        $ready = true;
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            admin_require_valid_post();
            if ((int)input_text($_POST,'revision','-1')!==$revision) throw new DomainException('Page modifiée. Rechargez-la avant de reprendre.');
            $data = [];
            foreach ($fields as $field=>[$type,$label,$default]) {
                if ($type==='image') continue;
                $value = input_text($_POST,$field);
                if ($value==='' || text_length($value)>5000) $errors[] = 'Complétez les champs de texte (5 000 caractères maximum).';
                if ($type==='email' && (!filter_var($value,FILTER_VALIDATE_EMAIL) || !preg_match('/^[A-Za-z0-9._+@-]+$/D',$value))) $errors[]='Adresse e-mail non valide.';
                if ($type==='tel' && !preg_match('/^[1-9][0-9]{7,14}$/D',$value)) $errors[]='Vérifiez les numéros internationaux, sans espaces ni +.';
                if ($value!==$default || $contact) $data[$field]=$value;
            }
            if (!$errors) {
                foreach ($fields as $field=>[$type]) {
                    if ($type!=='image') continue;
                    $image = admin_handle_realisation_upload($field,$errors);
                    if ($image) {
                        $uploads[] = $image;
                        $data[$field] = '/'.$image;
                    } elseif (isset($values[$field]) && !isset($_POST['reset_'.$field])) {
                        $data[$field] = $values[$field];
                    }
                }
            }
            if (!$errors) {
                save_content($storage,$data,$revision);
                header('Location: pages.php?'.http_build_query(['edit'=>$key,'lang'=>$lang,'ok'=>1]),true,303);
                exit;
            }
            foreach ($fields as $field=>[$type]) {
                if ($type!=='image') $values[$field] = input_text($_POST,$field);
            }
        }
    } catch (Throwable $ex) {
        $errors[] = $ex instanceof DomainException ? $ex->getMessage() : admin_database_error();
    }
    foreach ($uploads as $file) if (is_file(project_path($file))) unlink(project_path($file));
}
admin_shell_start('Pages'); ?>
<header class="admin-topbar"><div><p class="eyebrow">Contenus du site</p>
<h1><?= $contact?'Coordonnées':($key?e($pages[$key][1]).' · '.strtoupper($lang):'Pages') ?></h1></div>
<?php if ($key): ?><a href="pages.php">Toutes les pages</a><?php endif; ?></header>
<?php notices($errors,isset($_GET['ok'])?'Modifications enregistrées sur le site.':'');
if (!$key): ?>
<p>Modifiez les textes et les images du bandeau. Les produits et les publications ont leurs propres rubriques.</p>
<?php if (is_site_owner()): ?><p><a class="button secondary" href="?edit=settings">Coordonnées publiques</a></p><?php endif; ?>
<?php foreach ($pages as $code=>$page): ?>
<section class="panel split"><h2><?= e($page[1]) ?></h2>
<div class="button-row"><a class="button secondary" href="?edit=<?= $code ?>&amp;lang=fr">Français</a>
<a class="button secondary" href="?edit=<?= $code ?>&amp;lang=en">Anglais</a></div></section>
<?php endforeach;
elseif ($ready):
if ($contact): ?><p>Ces coordonnées seront publiques. Le destinataire privé des demandes reste configuré sur le serveur.</p>
<?php else: $href = $key==='index'?($en?'/en/':'/'):($en?'/'.$source:'/'.$key.'.php'); ?>
<p><a href="<?= e($href) ?>" target="_blank" rel="noopener">Ouvrir la page publique ↗</a></p>
<?php endif;
form_open('panel',true); ?>
<input type="hidden" name="revision" value="<?= $revision ?>">
<?php foreach ($fields as $field=>[$type,$label,$default]):
$value = $values[$field]??$default;
if ($type==='image'): ?>
<div class="button-row"><img class="thumbnail" src="<?= e('/'.ltrim($value,'./')) ?>" alt="">
<label><?= e($label) ?> · 3 Mo maximum<input type="file" accept="image/jpeg,image/png,image/webp" name="<?= e($field) ?>"></label></div>
<?php if (isset($values[$field])): ?><label><input type="checkbox" name="reset_<?= e($field) ?>">Reprendre l’image d’origine</label><?php endif; ?>
<?php else:
field($label,$field,[$field=>$value],5000,true,text_length($value)>85 ? max(3,min(10,(int)ceil(text_length($value)/70))) : 0);
endif; endforeach; ?>
<div class="button-row"><button class="button">Enregistrer sur le site</button><a href="pages.php">Annuler</a></div>
</form><?php endif; admin_shell_end(); ?>
