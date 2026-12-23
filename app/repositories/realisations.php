<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/database.php';

function realisation_sectors(): array
{
    return [
        'agroalimentaire' => 'Agroalimentaire',
        'btp' => 'BTP',
        'mines' => 'Mines',
        'peche' => 'Pêche',
        'agro-industrie' => 'Agro-industrie',
        'corporate' => 'Corporate',
    ];
}

function realisation_statuses(): array
{
    return [
        'draft' => 'Brouillon',
        'published' => 'Publié',
        'archived' => 'Archivé',
    ];
}

function realisation_slugify(string $value): string
{
    $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');

    return $value === '' ? 'realisation' : $value;
}

function realisation_unique_slug(string $baseSlug, ?int $ignoreId = null): string
{
    $slug = substr(realisation_slugify($baseSlug), 0, 180);
    $candidate = $slug;
    $index = 2;

    while (realisation_slug_exists($candidate, $ignoreId)) {
        $candidate = $slug . '-' . $index;
        $index++;
    }

    return $candidate;
}

function realisation_slug_exists(string $slug, ?int $ignoreId = null): bool
{
    $sql = 'SELECT id FROM realisations WHERE slug = :slug';
    $params = ['slug' => $slug];

    if ($ignoreId !== null) {
        $sql .= ' AND id <> :id';
        $params['id'] = $ignoreId;
    }

    $sql .= ' LIMIT 1';
    $statement = db()->prepare($sql);
    $statement->execute($params);

    return $statement->fetch() !== false;
}


function publication_kinds(bool $en = false): array
{
    return ['project' => $en ? 'Project' : 'Réalisation', 'article' => 'Article'];
}

function publication_join(): string
{
    return ' FROM realisations r LEFT JOIN publication_details d ON d.realisation_id = r.id ';
}

function publication_columns(): string
{
    return "r.*, COALESCE(d.kind,'project') kind, d.title_en, d.summary_en, d.body_en,
        d.cover_alt_en, d.publish_at, COALESCE(d.revision,0) revision";
}

function publication_public(): string
{
    return "r.status = 'published' AND (d.publish_at IS NULL OR d.publish_at <= UTC_TIMESTAMP())";
}

function publication_state(array $item): string
{
    if ($item['status'] === 'published' && !empty($item['publish_at']) && $item['publish_at'] > gmdate('Y-m-d H:i:s')) {
        return 'scheduled';
    }
    return $item['status'];
}

function publication_list(bool $public, array $filters, int $size, bool $home = false): array
{
    $where = ['1=1'];
    $params = [];
    $status = $filters['status'] ?? '';
    if ($public || $status === 'published') {
        $where[] = publication_public();
    } elseif ($status === 'scheduled') {
        $where[] = "r.status = 'published' AND d.publish_at > UTC_TIMESTAMP()";
    } elseif (isset(realisation_statuses()[$status])) {
        $where[] = 'r.status = ?';
        $params[] = $status;
    }
    if (isset(publication_kinds()[$filters['kind'] ?? ''])) {
        $where[] = "COALESCE(d.kind,'project') = ?";
        $params[] = $filters['kind'];
    }
    if (!$public && ($filters['q'] ?? '') !== '') {
        $where[] = "LOCATE(?, CONCAT_WS(' ',r.title, r.summary, r.location, r.client_partner, d.title_en)) > 0";
        $params[] = $filters['q'];
    }
    $from = publication_join() . ' WHERE ' . implode(' AND ', $where);
    $total = 0;
    $page = 1;
    if (!$home) {
        $query = db()->prepare('SELECT COUNT(*)' . $from);
        $query->execute($params);
        $total = (int) $query->fetchColumn();
        $page = current_page($total, $size);
    }
    $order = $public ? 'r.is_featured DESC, COALESCE(d.publish_at,r.published_at,r.created_at)' : 'r.updated_at';
    $query = db()->prepare('SELECT ' . publication_columns() . $from . " ORDER BY $order DESC, r.id DESC LIMIT " . (int) $size . ' OFFSET ' . (($page-1)*$size));
    $query->execute($params);
    $items = $query->fetchAll();
    return compact('items', 'page', 'total');
}

function find_realisation(int $id, bool $lock = false): ?array
{
    $q = db()->prepare('SELECT ' . publication_columns() . publication_join() . ' WHERE r.id = ?' . ($lock ? ' FOR UPDATE' : ''));
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function find_published_realisation_by_slug(string $slug): ?array
{
    $q = db()->prepare('SELECT ' . publication_columns() . publication_join() . ' WHERE r.slug = ? AND ' . publication_public());
    $q->execute([$slug]);
    return $q->fetch() ?: null;
}

function count_realisations_by_status(): array
{
    $sql = "SELECT CASE WHEN r.status='published' AND d.publish_at > UTC_TIMESTAMP()
        THEN 'scheduled' ELSE r.status END state, COUNT(*) n" . publication_join() . ' GROUP BY state';
    return db()->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
}

// Une ancienne couverture peut encore être partagée ou utilisée dans le catalogue.
function available_covers(): array
{
    $files = glob(project_path('uploads/realisations/*')) ?: [];
    rsort($files);
    $covers = [];
    foreach ($files as $file) {
        $base = basename($file);
        if (is_file($file) && preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{12}\\.(jpg|png|webp)$/D',$base)) {
            $covers[]='uploads/realisations/'.$base;
        }
    }
    return $covers;
}

function publication_input(array $input, array $original, array &$errors): array
{
    $data = [];
    $labels = [
        'title' => ['Titre',180], 'summary' => ['Résumé',320], 'body' => ['Contenu',15000],
        'title_en' => ['Titre anglais',180], 'summary_en' => ['Résumé anglais',320],
        'body_en' => ['Contenu anglais',15000], 'client_partner' => ['Partenaire',180],
        'location' => ['Lieu',160], 'cover_alt' => ['Description de l’image',255],
        'cover_alt_en' => ['Description anglaise',255],
    ];
    foreach ($labels as $key => [$label,$limit]) {
        $data[$key] = input_text($input, $key);
        if (text_length($data[$key]) > $limit) {
            $errors[$key] = "$label • $limit caractères maximum.";
        }
    }
    foreach (['title','summary','body'] as $key) {
        if ($data[$key] === '') {
            $errors[$key] = $labels[$key][0] . ' obligatoire.';
        }
    }
    $english = array_filter([$data['title_en'], $data['summary_en'], $data['body_en']], 'strlen');
    if ($english && count($english) !== 3) {
        $errors['english'] = 'Complétez le titre, le résumé et le texte anglais, ou laissez les trois champs vides.';
    }
    foreach (['kind'=>publication_kinds(), 'sector'=>realisation_sectors(), 'status'=>realisation_statuses()] as $key=>$choices) {
        $data[$key] = input_text($input, $key);
        if (!isset($choices[$data[$key]])) {
            $errors[$key] = 'Choix non valide. Vérifiez le type, le secteur et le statut.';
        }
    }
    $data['realised_at'] = input_text($input, 'realised_at');
    if ($data['kind'] === 'article') {
        $data['client_partner'] = $data['location'] = $data['realised_at'] = '';
    }
    $data['publish_at'] = input_text($input,'publish_at');
    foreach (['realised_at'=>'Y-m-d','publish_at'=>'Y-m-d\TH:i'] as $key=>$format) {
        $v = $data[$key];
        if ($v === '') {
            $data[$key] = null;
            continue;
        }
        $date = DateTimeImmutable::createFromFormat('!'.$format, $v, new DateTimeZone('UTC'));
        if (!$date || $date->format($format) !== $v || (int)$date->format('Y') < 1000) {
            $errors[$key] = 'Vérifiez la date saisie.';
        } else {
            $data[$key] = $date->format($key === 'realised_at' ? 'Y-m-d' : 'Y-m-d H:i:s');
        }
    }
    $data['cover_image'] = isset($input['remove_cover']) ? null : ($original['cover_image'] ?? null);
    $selected = input_text($input,'library_cover');
    if ($selected !== '' && !isset($input['remove_cover'])) {
        if (in_array($selected, available_covers(),true)) $data['cover_image'] = $selected;
        else $errors['cover_image'] = 'Cette image n’est plus disponible.';
    }
    $data['is_featured'] = isset($input['is_featured']) ? 1 : 0;
    return $data;
}

// Le titre peut changer, mais jamais le lien déjà partagé.
function save_publication(array $data, int $id, int $revision): int
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $old = $id ? find_realisation($id, true) : null;
        if ($id && (!$old || (int)$old['revision'] !== $revision)) {
            throw new DomainException('Cette fiche a changé. Rechargez-la avant d’enregistrer.');
        }
        $published = $data['status'] === 'published'
            ? ($data['publish_at'] ?? ($old['published_at'] ?? gmdate('Y-m-d H:i:s'))) : null;
        if ($old && !empty($old['publish_at']) && !$data['publish_at'] && $published) {
            $published = gmdate('Y-m-d H:i:s');
        }
        $values = [$data['title'], $data['sector'], $data['summary'], $data['body'], $data['client_partner'],
            $data['location'], $data['realised_at'], $data['cover_image'], $data['cover_alt'], $data['is_featured'],
            $data['status'], $published];
        $fields = 'title=?, sector=?, summary=?, body=?, client_partner=?, location=?, realised_at=?,
            cover_image=?, cover_alt=?, is_featured=?, status=?, published_at=?';
        if ($old) {
            $pdo->prepare("UPDATE realisations SET $fields, updated_at=UTC_TIMESTAMP() WHERE id=?")
                ->execute(array_merge($values, [$id]));
        } else {
            $pdo->prepare("INSERT INTO realisations SET $fields, slug=?, created_at=UTC_TIMESTAMP(), updated_at=UTC_TIMESTAMP()")
                ->execute(array_merge($values, [realisation_unique_slug($data['title'])]));
            $id = (int) $pdo->lastInsertId();
        }
        $details = 'kind=?, title_en=?, summary_en=?, body_en=?, cover_alt_en=?, publish_at=?';
        $sql = $old && $revision
            ? "UPDATE publication_details SET $details, revision=revision+1 WHERE realisation_id=?"
            : "INSERT INTO publication_details SET $details, realisation_id=?";
        $pdo->prepare($sql)->execute([$data['kind'], $data['title_en'], $data['summary_en'],
            $data['body_en'], $data['cover_alt_en'], $data['publish_at'], $id]);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
