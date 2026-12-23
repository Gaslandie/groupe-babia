<?php
declare(strict_types=1);
require_once __DIR__.'/../app/admin/layout.php';
require_once __DIR__.'/../app/admin/uploads.php';
require_once __DIR__.'/../app/public/catalogue.php';
require_once __DIR__.'/../app/repositories/realisations.php';
admin_require_auth();

$errors = $defaults = $overrides = [];
$key = input_text($_GET,'product');
try {
    $defaults = product_defaults();
    $overrides = site_contents('product:');
} catch (Throwable) { $errors[] = admin_database_error(); }
$products = array_replace($defaults,$overrides);
if ($key && $key!=='new' && !isset($products[$key])) { http_response_code(404); exit('Produit introuvable.'); }
$p = $products[$key]??['status'=>'draft','category'=>'import'];
$categories = ['import'=>'Import','export'=>'Export'];
$fixed = isset($defaults[$key]);
if ($key && !$errors && $_SERVER['REQUEST_METHOD']==='POST') {
    admin_require_valid_post();
    $revision = (int)input_text($_POST,'revision','-1');
    $upload = null;
    try {
        if ($revision!==(int)($p['revision']??0)) throw new DomainException('Produit modifié. Rechargez le formulaire.');
        if (!$fixed) $p['category'] = input_text($_POST,'category');
        $p['status'] = input_text($_POST,'status');
        if (!isset(realisation_statuses()[$p['status']],$categories[$p['category']])) throw new DomainException('Vérifiez la famille et le statut.');
        foreach (['fr','en'] as $lang) {
            foreach (['name'=>120,'text'=>1500,'label'=>80,'facts'=>5000] as $part=>$max) {
                $k = $part.'_'.$lang;
                $p[$k] = input_text($_POST,$k);
                if (text_length($p[$k])>$max || ($p[$k]==='' && in_array($part,['name','text'],true) && ($lang==='fr'||$p['status']==='published'))) {
                    $errors[] = 'Vérifiez les noms et descriptions. Les deux langues sont requises pour publier.';
                }
            }
        }
        if (!$errors) {
            $upload = admin_handle_realisation_upload('image',$errors);
            if (!$upload && empty($p['image']) && $p['status']==='published') $errors[]='Ajoutez une image avant de publier.';
        }
        if (!$errors) {
            $code = $key==='new' ? 'gb-'.bin2hex(random_bytes(6)) : $key;
            $data = $p;
            if ($upload) $data['image'] = '/'.$upload;
            save_content('product:'.$code,$data,$revision);
            header('Location: catalogue.php?ok=1',true,303);
            exit;
        }
    } catch (Throwable $ex) {
        if ($upload && is_file(project_path($upload))) unlink(project_path($upload));
        $errors[] = $ex instanceof DomainException ? $ex->getMessage() : admin_database_error();
    }
}
admin_shell_start('Catalogue'); ?>
<header class="admin-topbar"><div><p class="eyebrow">Offre commerciale</p>
<h1><?= $key===''?'Catalogue':($key==='new'?'Nouveau produit':'Modifier le produit') ?></h1></div>
<?php if (!$key): ?><a class="button" href="?product=new">Ajouter un produit</a>
<?php else: ?><a href="catalogue.php">Retour au catalogue</a><?php endif; ?></header>
<?php notices($errors,isset($_GET['ok'])?'Produit enregistré.':'');
if ($key):
form_open('panel',true); ?>
<input type="hidden" name="revision" value="<?= (int)($p['revision']??0) ?>">
<div class="form-grid">
<?php if (!$fixed) choices('Famille','category',$categories,$p['category']);
choices('Statut','status',realisation_statuses(),$p['status']); ?></div>
<p class="muted">Seuls les produits publiés apparaissent sur l’accueil, le catalogue et les secteurs. L’archivage conserve les deux versions.</p>
<?php if (!empty($p['image'])): ?><img class="thumbnail" src="<?= e($p['image']) ?>" alt="Photo actuelle"><?php endif; ?>
<label>Photo du produit (JPG, PNG, WebP, 3 Mo maximum)<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
<div class="form-grid">
<?php foreach (['fr'=>'Français','en'=>'Anglais'] as $lang=>$heading): ?>
<div><h2><?= $heading ?></h2>
<?php field('Nom','name_'.$lang,$p,120,$lang==='fr');
field('Mention courte','label_'.$lang,$p,80);
field('Description','text_'.$lang,$p,1500,$lang==='fr',5);
field('Fiche technique facultative','facts_'.$lang,$p,5000,false,6); ?>
</div><?php endforeach; ?></div>
<?php if ($fixed): ?><p>En laissant la fiche technique vide, vous conservez les spécifications d’origine.</p><?php endif; ?>
<div class="button-row"><button class="button">Enregistrer</button><a href="catalogue.php">Annuler</a></div></form>
<?php else: ?>
<form class="filters"><label>Rechercher un produit<input type="search" name="q" value="<?= e(input_text($_GET,'q')) ?>"></label><button class="button secondary">Rechercher</button><a href="catalogue.php">Tout voir</a></form>
<?php foreach ($categories as $cat=>$label): ?><h2><?= $label ?></h2>
<?php foreach ($products as $code=>$product):
if ($product['category']!==$cat || stripos($product['name_fr'].' '.$product['name_en'],input_text($_GET,'q'))===false) continue; ?>
<article class="panel split">
<div class="button-row"><?php if (!empty($product['image'])): ?><img class="thumbnail" src="<?= e($product['image']) ?>" alt=""><?php endif; ?>
<div><h3><?= e($product['name_fr']) ?></h3><span class="tag <?= e($product['status']) ?>"><?= e(realisation_statuses()[$product['status']]) ?></span></div></div>
<a class="button secondary" href="?product=<?= e($code) ?>">Modifier</a>
</article><?php endforeach; endforeach; endif; admin_shell_end(); ?>
