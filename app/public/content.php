<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/database.php';

function site_contents(string $prefix): array
{
    $stmt = db()->prepare('SELECT content_key,payload,revision FROM site_content WHERE content_key LIKE ? ORDER BY content_key');
    $stmt->execute([$prefix.'%']);
    $items = [];
    foreach ($stmt as $row) {
        $data = json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
        $data['revision'] = (int)$row['revision'];
        $items[substr($row['content_key'],strlen($prefix))] = $data;
    }
    return $items;
}

function save_content(string $key, array $data, int $revision): void
{
    unset($data['revision']);
    $payload = json_encode($data, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    if (!$revision) {
        try {
            db()->prepare('INSERT INTO site_content (content_key,payload) VALUES(?,?)')->execute([$key,$payload]);
            return;
        } catch (PDOException $ex) {
            if ($ex->getCode()!=='23000') throw $ex;
        }
    } else {
        $stmt = db()->prepare('UPDATE site_content SET payload=?, revision=revision+1 WHERE content_key=? AND revision=?');
        $stmt->execute([$payload,$key,$revision]);
        if ($stmt->rowCount()===1) return;
    }
    throw new DomainException('Ce contenu a été modifié ailleurs. Rechargez la page avant de reprendre.');
}

function render_site_contacts(string $html): string
{
    try {
        $info = site_contents('settings:')['contact'] ?? [];
    } catch (Throwable) {
        return $html;
    }
    if (!$info) return $html;
    $phone = $info['phone'];
    $wa = $info['whatsapp'];
    $email = $info['email'];
    $html = strtr($html, [
        'contact@groupebabia.com'=>e($email), '224620903333'=>$wa,
        '224 620 903 333'=>$wa, '224655903333'=>$phone, '224 655 903 333'=>$phone,
    ]);
    return str_replace('<body','<body data-contact-email="'.e($email).'" data-whatsapp="'.e($wa).'"',$html);
}

function editable_pages(): array
{
    return [
        'index'=>['index','Accueil'], 'groupe'=>['company','À propos'],
        'vision-valeurs'=>['vision-values','Vision et valeurs'], 'secteurs'=>['sectors','Secteurs'],
        'agroalimentaire'=>['agri-food','Agroalimentaire'], 'btp'=>['construction','BTP'],
        'mines'=>['mining','Mines'], 'catalogue'=>['catalog','Catalogue'], 'contact'=>['contact','Contact'],
    ];
}

function page_source(string $key, bool $en): string
{
    return $en ? 'en/'.editable_pages()[$key][0].'.php' : $key.'.html';
}

function page_template(string $source): string
{
    if (!str_starts_with($source,'en/')) return (string)file_get_contents(project_path($source));
    require_once dirname(__DIR__).'/partials/site.php';
    $bundle = require dirname(__DIR__).'/pages/en.php';
    $page = $bundle['pages'][basename($source,'.php')];
    return babia_render_page($page,$bundle['site']);
}

// Modifier uniquement les nœuds de texte simples et les diapositives des gabarits.
// Les formulaires, liens, produits et scripts restent sous le contrôle du site.
function page_editor(string $html, array $data, array &$fields): string
{
    $seen = [];
    $imageNo = 0;
    return preg_replace_callback('~<main\b[^>]*>.*?</main>~s',static function($main) use (&$seen,&$imageNo,$data,&$fields) {
        return preg_replace_callback(
            '~(?:<form\b.*?</form>|<article class="product-card".*?</article>|<script\b.*?</script>|<ul class="product-wall".*?</ul>)(*SKIP)(*F)|(<div class="hero-slide[^>]*>\s*<img (?:data-)?src=")([^"]+)"|(<(h[1-3]|p)\b[^>]*>)([^<]+)(</\4>)~s',
            static function($m) use (&$seen,&$imageNo,$data,&$fields) {
                if (!empty($m[1])) {
                    $key = 'slide'.(++$imageNo);
                    $fields[$key] = ['image','Image du bandeau '.$imageNo, $m[2]];
                    return isset($data[$key]) ? $m[1].e($data[$key]).'"' : $m[0];
                }
                $value = html_entity_decode(trim($m[5]),ENT_QUOTES|ENT_HTML5,'UTF-8');
                if ($value==='' || strlen($value)>5000) return $m[0];
                $base = 't'.substr(hash('sha256',$m[3].$m[5]),0,15);
                $seen[$base] = ($seen[$base]??0)+1;
                $key = $base.'_'.$seen[$base];
                $label = ['p'=>'Texte','h1'=>'Titre principal','h2'=>'Titre de section','h3'=>'Sous-titre'][$m[4]];
                $fields[$key] = [$m[4],$label,$value];
                return isset($data[$key]) ? $m[3].e($data[$key]).$m[6] : $m[0];
            },$main[0]);
    },$html);
}

function apply_page_content(string $html,string $source): string
{
    $en = str_starts_with($source,'en/');
    $lang = $en?'en':'fr';
    foreach (editable_pages() as $key=>$_) {
        if ($source!==page_source($key,$en)) continue;
        try {
            $data = site_contents("page:$lang:$key")['']??[];
            $fields = [];
            if ($data) $html = page_editor($html,$data,$fields);
            if (in_array($key,['index','secteurs','catalogue','contact'],true)) {
                require_once __DIR__.'/catalogue.php';
                $html = render_products($html,$key,$en);
            }
        } catch (Throwable) {
            error_log('Babia : contenu personnalisé momentanément indisponible.');
        }
        if ($key==='index') {
            require_once __DIR__.'/realisations.php';
            $news = render_news($en,true);
            if ($news!=='') {
                $html = preg_replace_callback('~<section class="section soft-section">.*?</section>~s',static fn()=>$news,$html,1);
            }
        }
        break;
    }
    if ($source==='en/projects.php') {
        require_once __DIR__.'/realisations.php';
        $html = preg_replace_callback('~<!-- published-news -->.*?<!-- end-news -->~s',static fn()=>render_news(true),$html);
    }
    return render_site_contacts($html);
}
