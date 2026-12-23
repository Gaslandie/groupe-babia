<?php
declare(strict_types=1);
require_once __DIR__.'/content.php';

function product_codes(string $group): array
{
    return $group === 'export'
        ? ['cocoa','coffee','cashew','sesame','soybeans','honey','hevea','cotton']
        : ['juice','tomato','spaghetti','sardines','rice','sugar','onions','materials'];
}

function product_defaults(): array
{
    $out = [];
    $codes = array_merge(product_codes('import'),product_codes('export'));
    foreach (['fr'=>'fr/catalogue','en'=>'en/catalog'] as $lang=>$file) {
        $source = file_get_contents(project_path("app/pages/$file.html"));
        preg_match_all('~<article class="product-card"[^>]*>(.*?)</article>~s',$source,$cards);
        if (count($codes)!==count($cards[1])) throw new RuntimeException('Catalogue de référence incomplet.');
        foreach ($cards[1] as $index=>$body) {
            $key = $codes[$index];
            $out[$key]['category'] = $index<8?'import':'export';
            $out[$key]['status'] = 'published';
            foreach (['name'=>'h3','text'=>'p','label'=>'small'] as $part=>$tag) {
                preg_match("~<$tag>(.*?)</$tag>~s",$body,$m);
                $out[$key][$part.'_'.$lang] = html_entity_decode(strip_tags($m[1]??''),ENT_QUOTES|ENT_HTML5,'UTF-8');
            }
            if ($lang==='fr') {
                preg_match('~<img src="([^"]+)"~',$body,$m);
                $out[$key]['image'] = '/'.ltrim($m[1],'/');
            }
        }
    }
    return $out;
}

function product_card(string $key, array $product, string $lang, bool $wall, string $original): string
{
    if ($product['status']!=='published') return '';
    $en = $lang==='en';
    $title = e($product['name_'.$lang]);
    $name = e($key);
    $image = '<img src="'.e($product['image']).'" alt="'.$title.'" width="720" height="540" loading="lazy" decoding="async">';
    if ($wall) {
        $url = ($en?'/en/catalog.php':'/catalogue.php').'#'.$name;
        return '<li><a href="'.$url.'">'.$image.'<span><small>'.ucfirst($product['category']).'</small>'.$title.'</span></a></li>';
    }
    $url = ($en?'/en/contact.php?need=':'/contact.php?besoin=').rawurlencode($key).'#formulaire';
    preg_match('~<details\b.*?</details>~s',$original,$details);
    $facts = $product['facts_'.$lang]??'';
    $extra = $facts==='' ? ($details[0]??'') : '<details class="product-specifications"><summary>'.
        ($en?'Product information':'Informations produit').'</summary><p>'.nl2br(e($facts)).'</p></details>';
    return '<article class="product-card" id="'.$name.'" style="overflow-wrap:anywhere">'.$image.
        '<div><small>'.e($product['label_'.$lang] ?: ucfirst($product['category'])).'</small><h3>'.$title.'</h3><p>'.
        nl2br(e($product['text_'.$lang])).'</p>'.$extra.'<div class="card-actions"><a class="button button-primary" href="'.
        $url.'">'.($en?'Request a price':'Demander un prix').'</a><a class="button button-dark" href="https://wa.me/224620903333" data-product-whatsapp="'.$title.'">WhatsApp</a></div></div></article>';
}

function render_products(string $html,string $page,bool $en): string
{
    $products = site_contents('product:');
    if (!$products) return $html;
    $lang = $en?'en':'fr';
    if ($page==='contact') {
        $names = [];
        foreach ($products as $key=>$p) {
            if ($p['status']==='published') $names[$key]=$p['name_'.$lang];
        }
        return str_replace('data-contact-form>', 'data-contact-form data-product-names="'.
            e(json_encode($names,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)).'">',$html);
    }
    $wall = $page==='index';
    $groups = $page==='catalogue'?['import','export']:['export','import'];
    $pattern = $wall ? '~(<ul class="product-wall"[^>]*>)(.*?)</ul>~s'
                     : '~(<div class="product-grid">)(.*?</article>)\s*</div>~s';
    $i = 0;
    return preg_replace_callback($pattern,static function($m) use ($wall,$groups,$products,$lang,&$i) {
        $types = $wall ? $groups : [$groups[$i++]??''];
        $keys = [];
        foreach ($types as $type) $keys = array_merge($keys,product_codes($type));
        $card = $wall?'~<li>.*?</li>~s':'~<article class="product-card"[^>]*>.*?</article>~s';
        preg_match_all($card,$m[2],$source);
        if (count($keys)!==count($source[0])) return $m[0];
        $body = '';
        foreach ($keys as $n=>$key) {
            $original = $source[0][$n];
            $body .= isset($products[$key]) ? product_card($key,$products[$key],$lang,$wall,$original) : $original;
        }
        foreach ($products as $key=>$product) {
            if (str_starts_with($key,'gb-') && in_array($product['category'],$types,true)) {
                $body .= product_card($key,$product,$lang,$wall,'');
            }
        }
        if ($body==='') return '';
        return $m[1].$body.($wall?'</ul>':'</div>');
    },$html);
}
