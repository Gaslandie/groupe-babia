<?php
declare(strict_types=1);
require_once __DIR__.'/app/public/realisations.php';
require_once __DIR__.'/app/partials/site.php';
require_once __DIR__.'/app/public/content.php';

$en = input_text($_GET,'lang') === 'en';
try {
    $item = find_published_realisation_by_slug(input_text($_GET,'slug'));
} catch (Throwable) {
    http_response_code(503);
    exit($en?'Temporarily unavailable':'Service momentanément indisponible');
}
if (!$item) {
    http_response_code(404);
    require $en ? __DIR__.'/en/404.php' : __DIR__.'/404.php';
    exit;
}
$bundle = require __DIR__.'/app/pages/'.($en?'en':'fr').'.php';
$base = $en?'/en/':'/';
$site = $bundle['site'];
$site['asset_prefix'] = '/';
$host = 'https://www.groupebabia.com';
$alt = publication_url($item,!$en);
ob_start();
publication_detail($item,$en);
$page = [
    'title'=>e(publication_text($item,$en,'title')).' | Groupe Babia',
    'description'=>e(publication_text($item,$en,'summary')),
    'canonical'=>$host.publication_url($item,$en), 'alternate_canonical'=>$host.$alt,
    'active'=>'news', 'alternate_href'=>$alt,'alternate_label'=>$en?'FR':'EN',
    'alternate_lang'=>$en?'fr':'en', 'cta_href'=>'contact.php#formulaire',
    'cta_label'=>$en?'Request a quote':'Demander un devis', 'body'=>(string)ob_get_clean(),
];
$html = babia_render_page($page,$site);
$html = str_replace('<head>','<head><base href="'.$base.'">',$html);
if ($cover = publication_cover($item)) {
    $html = str_replace('/assets/images/partage-social.jpg',e($cover),$html);
}
echo render_site_contacts($html);
