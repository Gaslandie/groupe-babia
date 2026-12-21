<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/helpers.php';
require project_path('app/partials/site.php');

$english = require project_path('app/pages/en.php');
$site = $english['site'];
$pages = $english['pages'];

$directory = project_path('en');
if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
    throw new RuntimeException('Unable to create English directory.');
}

foreach ($pages as $page) {
    $html = babia_render_page($page, $site);

    // La page 404 anglaise doit repondre 404, comme son equivalent francais :
    // servie en 200, elle serait indexee comme une page normale.
    $statusPrefix = isset($page['status_code'])
        ? sprintf('<?php http_response_code(%d); ?>', (int) $page['status_code']) . "\n"
        : '';

    // Les deux listes lisent les mêmes publications. L’aperçu HTML reste autonome.
    $php = $html;
    if ($page['file'] === 'projects.php') {
        $php = strtr($html, [
            '<!-- published-news -->' => <<<'NEWS'
<?php
        require_once dirname(__DIR__) . '/app/public/realisations.php';
        $news = public_fetch_realisations(12);
        if ($news['items'] !== []): ?>
          <div class="news-grid realisations-grid">
            <?php foreach ($news['items'] as $item): ?>
              <article class="news-card realisation-card">
                <div>
                  <small>In French</small>
                  <h3 lang="fr"><a hreflang="fr" href="../<?= e(public_realisation_url((string) $item['slug'])) ?>"><?= e((string) $item['title']) ?></a></h3>
                  <p lang="fr"><?= e((string) $item['summary']) ?></p>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php elseif ($news['error']): ?>
          <p class="empty-state">Publications are temporarily unavailable. Please check back later.</p>
        <?php else: ?>
NEWS,
            '<!-- end-news -->' => '<?php endif; ?>',
        ]);
    }
    write_file($directory . DIRECTORY_SEPARATOR . $page['file'], $statusPrefix . $php);
    echo 'Generated en/' . $page['file'] . PHP_EOL;

    $previewFile = preg_replace('/\.php$/', '.html', (string) $page['file']);
    if ($previewFile === null) {
        throw new RuntimeException('Unable to create preview filename.');
    }

    write_file($directory . DIRECTORY_SEPARATOR . $previewFile, babia_local_preview_html($html));
    echo 'Generated en/' . $previewFile . PHP_EOL;
}
