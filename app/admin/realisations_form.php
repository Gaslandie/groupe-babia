<?php
declare(strict_types=1);
require_once __DIR__.'/layout.php';
require_once __DIR__.'/uploads.php';
require_once dirname(__DIR__).'/public/realisations.php';
admin_require_auth();
$errors = [];
$initial = ['kind'=>input_text($_GET,'kind')==='article'?'article':'project', 'sector'=>'corporate',
    'status'=>'draft','revision'=>0, 'publish_at'=>null];
try {
    if ($id) {
        $initial = find_realisation($id);
        if (!$initial) {
            http_response_code(404);
            exit('Fiche introuvable.');
        }
    }
} catch (Throwable) {
    http_response_code(503);
    exit(admin_database_error());
}
$item = $initial;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    admin_require_valid_post();
    $revision = (int)input_text($_POST,'revision','-1');
    $item = publication_input($_POST,$initial,$errors);
    $item['revision'] = $revision;
    if ($revision !== (int)$initial['revision']) {
        $errors[] = 'Cette fiche a changé. Copiez votre texte et rechargez la page avant de réessayer.';
    }
    if (!$errors) {
        $upload = null;
        try {
            $upload = admin_handle_realisation_upload('cover_upload',$errors);
            if ($upload) $item['cover_image'] = $upload;
            if (!$errors) {
                save_publication($item,$id,$revision);
                header('Location: realisations.php?kind='.$item['kind'].'&ok='.($id?'updated':'created'),true,303);
                exit;
            }
        } catch (Throwable $ex) {
            if ($upload && is_file(project_path($upload))) unlink(project_path($upload));
            $item['cover_image'] = $initial['cover_image']??null;
            $errors[] = $ex instanceof DomainException ? $ex->getMessage() : admin_database_error();
        }
    }
}
$article = $item['kind']==='article';
$section = $article?'Articles':'Réalisations';
$when = substr(str_replace(' ','T',(string)$item['publish_at']),0,16);
admin_shell_start($section); ?>
<header class="admin-topbar"><div><p class="eyebrow">Publications</p>
<h1><?= $id?'Modifier la publication':($article?'Nouvel article':'Nouvelle réalisation') ?></h1>
<p class="muted">Les champs marqués d’un astérisque sont obligatoires.</p></div>
<a href="realisations.php?kind=<?= $article?'article':'project' ?>">Retour à la liste</a></header>
<?php notices($errors); form_open('editor',true); ?>
<input name="revision" type="hidden" value="<?= (int)$item['revision'] ?>">
<section class="panel">
<div class="form-grid"><?php choices('Type','kind',publication_kinds(),$item['kind']); choices('Secteur','sector',realisation_sectors(),$item['sector']); ?></div>
<div id="project-fields">
<?php field('Client ou partenaire public','client_partner',$item,180); ?>
<div class="form-grid"><?php field('Localisation','location',$item,160); ?>
<label>Date de réalisation<input type="date" name="realised_at" value="<?= e((string)($item['realised_at']??'')) ?>"></label>
</div></div></section>
<?php foreach ([''=>'Version française','_en'=>'Version anglaise'] as $suffix=>$label): ?>
<section class="panel">
<h2><?= $label ?></h2>
<?php if ($suffix): ?><p class="muted">Facultatif. Sans traduction, le site anglais indique que le contenu est disponible en français.</p><?php endif;
$suffixLabel = $suffix?' en anglais':'';
field('Titre'.$suffixLabel,'title'.$suffix,$item,180,!$suffix);
field('Résumé'.$suffixLabel,'summary'.$suffix,$item,320,!$suffix,3);
field('Contenu'.$suffixLabel,'body'.$suffix,$item,15000,!$suffix,8); ?>
<div class="tools" data-editor="body<?= $suffix ?>">
<button type="button" data-prefix="**">Gras</button><button type="button" data-prefix="## ">Sous-titre</button>
<button type="button" data-prefix="- ">Liste</button></div>
<p class="muted">Sélectionnez le texte à mettre en forme. Un retour à la ligne crée un paragraphe.</p>
</section>
<?php endforeach; ?>
<section class="panel"><h2>Image de couverture</h2>
<?php if ($image=publication_cover($item)): ?>
<img class="thumbnail" src="<?= e($image) ?>" alt="Image actuelle">
<label><input type="checkbox" name="remove_cover">Retirer la couverture</label>
<?php endif; ?>
<?php $library = available_covers(); if ($library): ?>
<details><summary>Réutiliser une image déjà importée</summary>
<div class="gallery">
<?php foreach ($library as $file): ?>
<label><input type="radio" name="library_cover" value="<?= e($file) ?>"><img loading="lazy" src="/<?= e($file) ?>" alt="Image du <?= e(substr(basename($file),0,8)) ?>"></label>
<?php endforeach; ?></div>
<label><input type="radio" name="library_cover" value="" checked>Conserver le choix actuel</label></details>
<?php endif; ?>
<label>Ajouter ou remplacer une image (JPG, PNG, WebP, 3 Mo maximum)
<input type="file" name="cover_upload" accept="image/jpeg,image/png,image/webp"></label>
<div class="form-grid"><?php field('Description de l’image','cover_alt',$item,255); field('Description en anglais','cover_alt_en',$item,255); ?></div>
</section>
<section class="panel"><h2>Diffusion</h2>
<div class="form-grid">
<?php choices('Statut','status',realisation_statuses(),$item['status']); ?>
<label>Date et heure de publication<input type="datetime-local" name="publish_at" value="<?= e($when) ?>"></label></div>
<p class="muted">Heure de Conakry. Pour programmer une publication, sélectionnez « Publié » et une date future. Sans date, elle paraît immédiatement. Un brouillon reste privé.</p>
<label><input type="checkbox" name="is_featured" value="1" <?= !empty($item['is_featured'])?'checked':'' ?>>Mettre en avant sur l’accueil</label>
<div class="button-row"><button type="submit" class="button">Enregistrer</button>
<button type="button" class="button secondary" data-preview="fr">Aperçu FR</button>
<button type="button" class="button secondary" data-preview="en">Aperçu EN</button>
<a href="realisations.php">Annuler</a></div>
<p role="alert" id="preview-error"></p>
</section></form>
<dialog id="preview"><button type="button" class="button secondary">Fermer l’aperçu</button>
<iframe title="Aperçu privé" sandbox></iframe></dialog>
<script src="/assets/js/editor.js?v=20261223" defer></script>
<?php admin_shell_end(); ?>
