<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/repositories/realisations.php';

function publication_text(array $item, bool $en, string $key): string
{
    return (string)($en && ($item['title_en']??'')!=='' && ($item[$key.'_en']??'')!=='' ? $item[$key.'_en'] : ($item[$key]??''));
}

function publication_markup(string $text): string
{
    // Le seul balisage accepté est généré ici, après échappement du texte.
    $lines = preg_split('/\R/u',$text) ?: [];
    $html = '';
    $list = false;
    foreach ($lines as $line) {
        $line = trim($line);
        $bullet = str_starts_with($line,'- ');
        if ($list && !$bullet) $html .= '</ul>';
        if (!$list && $bullet) $html .= '<ul>';
        $list = $bullet;
        if ($line==='') continue;
        $tag = $bullet ? 'li' : (str_starts_with($line,'## ') ? 'h3' : 'p');
        $escaped = e(substr($line,$bullet ? 2 : ($tag==='h3'?3:0)));
        $html .= "<$tag>" . preg_replace('/\*\*([^*]+)\*\*/u','<strong>$1</strong>',$escaped) . "</$tag>";
    }
    return $html . ($list ? '</ul>' : '');
}

function publication_cover(array $item): string
{
    $path = ltrim((string)($item['cover_image']??''),'/');
    return preg_match('~^(?:uploads/realisations|assets/images)/[a-zA-Z0-9_-]+\.(?:jpe?g|png|webp)$~iD',$path) ? '/'.$path : '';
}

function publication_url(array $item, bool $en): string
{
    return '/realisations/'.rawurlencode($item['slug']).($en ? '?lang=en' : '');
}

function publication_caption(array $item,bool $en): string
{
    $parts = [publication_kinds($en)[$item['kind']]];
    $sectors = $en ? ['agroalimentaire'=>'Agri-food','btp'=>'Construction','mines'=>'Mining','peche'=>'Fishing','agro-industrie'=>'Agro-industry','corporate'=>'Corporate'] : realisation_sectors();
    if ($item['sector'] !== 'corporate') $parts[]=$sectors[$item['sector']]??'';
    $date = $item['realised_at'] ?: ($item['publish_at'] ?: ($item['published_at'] ?? null));
    if ($date) $parts[] = gmdate('d/m/Y',strtotime($date.' UTC'));
    if (!empty($item['location'])) $parts[] = $item['location'];
    return e(implode(' · ',$parts));
}

function publication_detail(array $item, bool $en): void
{
    $fallback = $en && (string)$item['title_en'] === '';
    $cover = publication_cover($item);
    ?>
    <section class="page-hero" style="display:block;overflow-wrap:anywhere">
      <p class="eyebrow"><?= publication_caption($item,$en) ?></p>
      <?php if ($fallback): ?><p>Original publication in French</p><?php endif; ?>
      <div lang="<?= $en&&!$fallback?'en':'fr' ?>">
        <h1><?= e(publication_text($item,$en,'title')) ?></h1>
        <p><?= e(publication_text($item,$en,'summary')) ?></p>
      </div>
      <?php if (!empty($item['client_partner'])): ?>
      <p><?= $en?'Client / partner':'Client ou partenaire' ?> · <?= e($item['client_partner']) ?></p>
      <?php endif; ?>
    </section>
    <section class="section" style="max-width:960px;margin:auto;overflow-wrap:anywhere">
      <?php if ($cover): ?><img src="<?= e($cover) ?>" style="width:100%;max-height:620px;object-fit:contain;border-radius:12px;margin-bottom:24px" alt="<?= e(publication_text($item,$en,'cover_alt')) ?>"><?php endif; ?>
      <article lang="<?= $en&&!$fallback?'en':'fr' ?>" class="content-panel realisation-detail"><?= publication_markup(publication_text($item,$en,'body')) ?></article>
      <div class="page-actions">
        <a class="button button-primary" href="<?= $en?'/en/projects.php':'/realisations.php' ?>"><?= $en?'All news':'Toutes les actualités' ?></a>
        <a class="button button-secondary" href="<?= $en?'/en/contact.php':'/contact.php' ?>#formulaire"><?= $en?'Contact us':'Nous contacter' ?></a>
      </div>
    </section>
    <?php
}

function render_news(bool $en, bool $home = false): string
{
    $kind = !$home && isset(publication_kinds()[input_text($_GET,'kind')]) ? $_GET['kind'] : '';
    $size = $home?3:12;
    $path = $en?'/en/projects.php':'/realisations.php';
    try {
        $result = publication_list(true,['kind'=>$kind],$size,$home);
    } catch (Throwable) {
        return $home?'':'<p class="empty-state">'.($en?'News temporarily unavailable.':'Publications momentanément indisponibles.').'</p>';
    }
    if (!$result['items'] && $home) return '';
    ob_start();
    if ($home): ?>
      <section class="section soft-section"><div class="section-heading">
        <p class="eyebrow"><?= $en?'News':'Actualités' ?></p>
        <h2><?= $en?'Latest publications':'Dernières publications' ?></h2>
      </div>
    <?php else: ?>
      <nav class="page-actions" style="margin-bottom:24px" aria-label="<?= $en?'Filter news':'Filtrer les publications' ?>">
      <?php foreach ([''=>$en?'All':'Tout','article'=>'Articles','project'=>$en?'Projects':'Réalisations'] as $key=>$label): ?>
        <a class="button <?= $kind===$key?'button-primary':'button-secondary' ?>" <?= $kind===$key?'aria-current="page"':'' ?> href="<?= $path.($key?'?kind='.$key:'') ?>"><?= $label ?></a>
      <?php endforeach; ?>
      </nav>
    <?php endif;
    if (!$result['items']): ?>
      <p class="empty-state"><?= $en?'No publications yet.':'Aucune publication pour le moment.' ?></p>
    <?php else: ?>
      <div class="news-grid realisations-grid">
        <?php foreach ($result['items'] as $item):
            $translation = (string)$item['title_en'] !== '';
            $url = publication_url($item,$en);
            $cover = publication_cover($item);
        ?>
        <article class="news-card realisation-card" style="min-width:0;overflow-wrap:anywhere">
          <?php if ($cover): ?><img src="<?= e($cover) ?>" alt="<?= e(publication_text($item,$en,'cover_alt')) ?>" loading="lazy" width="720" height="460"><?php endif; ?>
          <div>
            <small><?= publication_caption($item,$en) ?><?= $en&&!$translation?' · In French':'' ?></small>
            <h3 lang="<?= $en&&$translation?'en':'fr' ?>"><a href="<?= e($url) ?>"><?= e(publication_text($item,$en,'title')) ?></a></h3>
            <p lang="<?= $en&&$translation?'en':'fr' ?>"><?= e(publication_text($item,$en,'summary')) ?></p>
            <a class="button button-ghost" href="<?= e($url) ?>"><?= $en?'Read more':'Lire la suite' ?></a>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
    <?php endif;
    if ($home): ?>
      <div class="section-more"><a class="button button-primary" href="<?= $path ?>"><?= $en?'All news':'Toutes les actualités' ?></a></div></section>
    <?php else:
        page_links($result['total'],$size,$result['page'],['kind'=>$kind],$en);
    endif;
    return (string)ob_get_clean();
}
