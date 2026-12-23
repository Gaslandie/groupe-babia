<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/database.php';

function contact_message_statuses(): array
{
    return [
        'new' => 'Nouveau',
        'processed' => 'Traité',
        'archived' => 'Archivé',
    ];
}

function contact_text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
}

function contact_field(array $input, string $field): string
{
    $value = $input[$field] ?? '';
    return is_string($value) ? trim($value) : '';
}

function contact_message_validate(array $input): array
{
    $errors = [];

    $name = contact_field($input, 'name');
    $company = contact_field($input, 'company');
    $email = contact_field($input, 'email');
    $phone = contact_field($input, 'phone');
    $need = contact_field($input, 'need');
    $destination = contact_field($input, 'destination');
    $timeline = contact_field($input, 'timeline');
    $message = contact_field($input, 'message');

    if ($name === '') {
        $errors['name'] = 'Le nom est obligatoire.';
    } elseif (contact_text_length($name) > 160) {
        $errors['name'] = 'Le nom ne doit pas dépasser 160 caractères.';
    }

    if ($company === '') {
        $errors['company'] = "Le nom de l'entreprise est obligatoire.";
    } elseif (contact_text_length($company) > 180) {
        $errors['company'] = "Le nom de l'entreprise ne doit pas dépasser 180 caractères.";
    }

    if ($email === '') {
        $errors['email'] = "L'e-mail est obligatoire.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "L'e-mail ne semble pas valide.";
    } elseif (contact_text_length($email) > 190) {
        $errors['email'] = "L'e-mail ne doit pas dépasser 190 caractères.";
    }

    if ($phone !== '' && contact_text_length($phone) > 80) {
        $errors['phone'] = 'Le téléphone ne doit pas dépasser 80 caractères.';
    }

    $needs = require dirname(__DIR__) . '/data/contact_needs.php';
    $language = contact_field($input, 'lang') === 'en' ? 'en' : 'fr';
    if (!in_array($need, array_column($needs, $language), true)) {
        $errors['need'] = 'Le type de demande est obligatoire.';
    }

    if ($destination !== '' && contact_text_length($destination) > 160) {
        $errors['destination'] = 'La destination ne doit pas dépasser 160 caractères.';
    }

    if ($timeline !== '' && contact_text_length($timeline) > 160) {
        $errors['timeline'] = 'Le calendrier ne doit pas dépasser 160 caractères.';
    }

    if ($message === '') {
        $errors['message'] = 'Le message est obligatoire.';
    } elseif (contact_text_length($message) > 5000) {
        $errors['message'] = 'Le message ne doit pas dépasser 5000 caractères.';
    }

    return [
        'errors' => $errors,
        'data' => [
            'name' => $name,
            'company' => $company,
            'email' => $email,
            'phone' => $phone === '' ? null : $phone,
            'need' => $need,
            'destination' => $destination === '' ? null : $destination,
            'timeline' => $timeline === '' ? null : $timeline,
            'message' => $message,
        ],
    ];
}

function create_contact_message(array $data): int
{
    $statement = db()->prepare(
        'INSERT INTO contact_messages
        (name, company, email, phone, need, destination, timeline, message)
        VALUES
        (:name, :company, :email, :phone, :need, :destination, :timeline, :message)'
    );

    $statement->execute([
        'name' => $data['name'],
        'company' => $data['company'],
        'email' => $data['email'],
        'phone' => $data['phone'],
        'need' => $data['need'],
        'destination' => $data['destination'],
        'timeline' => $data['timeline'],
        'message' => $data['message'],
    ]);

    return (int) db()->lastInsertId();
}

function find_contact_message(int $id): ?array
{
    $statement = db()->prepare('SELECT * FROM contact_messages WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $id]);
    $item = $statement->fetch();

    return $item === false ? null : $item;
}

function list_contact_messages(string $status, string $search, int $size): array
{
    $from = ' FROM contact_messages m LEFT JOIN contact_notifications n ON n.message_id=m.id WHERE 1=1';
    $params = [];
    if (isset(contact_message_statuses()[$status])) {
        $from .= ' AND m.status=?';
        $params[] = $status;
    }
    if ($status === 'failed') {
        $from .= " AND n.result='failed'";
    }
    if ($search !== '') {
        $from .= " AND LOCATE(?,CONCAT_WS(' ',m.name,m.company,m.email,m.need,m.message,m.phone))>0";
        $params[] = $search;
    }
    $stmt = db()->prepare('SELECT COUNT(*)'.$from);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
    $page = current_page($total,$size);
    // Les DATETIME existants sont en heure locale MySQL. Convertir à la lecture
    // pour respecter le fuseau de chaque date sans modifier les messages.
    $stmt = db()->prepare('SELECT m.id,m.status,UNIX_TIMESTAMP(m.created_at) AS created_at,
        m.name,m.company,m.phone,m.email,m.message,m.destination,m.timeline,m.need,
        UNIX_TIMESTAMP(m.archived_at) AS archived_at,n.result'.$from.
        ' ORDER BY m.created_at DESC,m.id DESC LIMIT '.$size.' OFFSET '.(($page-1)*$size));
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    foreach ($items as $i => $item) {
        foreach (['created_at', 'archived_at'] as $field) {
            if ($item[$field] !== null) {
                $items[$i][$field] = gmdate('d/m/Y à H:i:s', (int) $item[$field]);
            }
        }
    }
    return compact('total','page','items');
}

function count_contact_messages_by_status(): array
{
    $statement = db()->query('SELECT status, COUNT(*) AS total FROM contact_messages GROUP BY status');
    $counts = [
        'new' => 0,
        'processed' => 0,
        'archived' => 0,
    ];

    foreach ($statement->fetchAll() as $row) {
        $counts[(string) $row['status']] = (int) $row['total'];
    }

    return $counts;
}

function update_contact_message_status(int $id, string $status): void
{
    if (!array_key_exists($status, contact_message_statuses())) {
        throw new RuntimeException('Statut de message invalide.');
    }

    // Un second enregistrement du même statut ne doit pas repousser la purge.
    $statement = db()->prepare(
        'UPDATE contact_messages SET status = :status,
         archived_at = CASE WHEN :archive = 1 THEN COALESCE(archived_at, NOW()) ELSE NULL END
         WHERE id = :id'
    );
    $statement->bindValue(':id', $id, PDO::PARAM_INT);
    $statement->bindValue(':status', $status);
    $statement->bindValue(':archive', (int) ($status === 'archived'), PDO::PARAM_INT);
    $statement->execute();
}

function archive_contact_message(int $id): void
{
    update_contact_message_status($id, 'archived');
}

function purge_old_archived_contact_messages(int $days = 30): int
{
    $days = max(1, min($days, 365));
    $statement = db()->prepare(
        'DELETE FROM contact_messages
        WHERE status = :status
          AND archived_at IS NOT NULL
          AND archived_at < DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)'
    );
    $statement->execute(['status' => 'archived']);

    return $statement->rowCount();
}

function contact_recipient_email(): string
{
    $email = env_value('CONTACT_RECIPIENT_EMAIL', 'contact@groupebabia.com');

    return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : 'contact@groupebabia.com';
}
