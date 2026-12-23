<?php

declare(strict_types=1);

require __DIR__ . '/app/repositories/contact_messages.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

function contact_json(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function contact_is_english_request(): bool
{
    return contact_field($_POST, 'lang') === 'en';
}

function contact_response_text(string $key): string
{
    $english = contact_is_english_request();
    $messages = [
        'method_title' => ['Méthode non autorisée', 'Method not allowed'],
        'method_message' => ['Ce point de contact accepte uniquement les envois du formulaire.', 'This contact endpoint only accepts form submissions.'],
        'success_title' => ['Demande reçue', 'Request received'],
        'success_short' => ['Merci. Votre demande a bien été reçue.', 'Thank you. Your request has been received.'],
        'success_message' => ["Votre demande a été enregistrée. L'équipe Groupe Babia vous recontactera avec les informations transmises.", 'Your request has been recorded. The Groupe Babia team will get back to you using the information provided.'],
        'validation_title' => ['Quelques informations manquent', 'Some information is missing'],
        'validation_message' => ['Corrigez les champs signalés, puis renvoyez votre demande.', 'Please correct the highlighted fields, then send your request again.'],
        'unavailable_title' => ['Envoi momentanément indisponible', 'Submission temporarily unavailable'],
        'unavailable_message' => ["Votre demande n'a pas pu être enregistrée. Utilisez l'e-mail ou WhatsApp pour transmettre votre message.", 'Your request could not be saved. Please use email or WhatsApp to send your message.'],
    ];

    return $messages[$key][$english ? 1 : 0] ?? $key;
}

function contact_translate_errors(array $errors): array
{
    if (!contact_is_english_request()) {
        return $errors;
    }

    $english = [
        'name' => 'Enter a name of up to 160 characters.',
        'company' => 'Enter a company name of up to 180 characters.',
        'email' => 'A valid email address is required.',
        'phone' => 'Phone number must not exceed 80 characters.',
        'need' => 'Request type is required.',
        'destination' => 'Destination must not exceed 160 characters.',
        'timeline' => 'Timing must not exceed 160 characters.',
        'message' => 'Message is required and must not exceed 5000 characters.',
    ];

    foreach ($errors as $field => $message) {
        $errors[$field] = $english[$field] ?? (string) $message;
    }

    return $errors;
}

function contact_email_body(array $data): string
{
    $value = static fn (string $key): string => trim((string) ($data[$key] ?? '')) !== '' ? trim((string) $data[$key]) : '-';

    return implode("\n", [
        'Nouvelle demande reçue depuis groupebabia.com',
        '',
        'Nom : ' . $value('name'),
        'Entreprise : ' . $value('company'),
        'E-mail : ' . $value('email'),
        'Téléphone : ' . $value('phone'),
        'Besoin : ' . $value('need'),
        'Pays / destination : ' . $value('destination'),
        'Calendrier souhaité : ' . $value('timeline'),
        '',
        'Message :',
        $value('message'),
        '',
        'Ce message est aussi enregistré dans l’espace privé du site.',
    ]);
}

// Retire retours à la ligne et caractères de contrôle : sans cela, un nom contenant
// « \r\nBcc: ... » ajoute des en-têtes et fait envoyer l'e-mail à des tiers.
function contact_header_text(string $value): string
{
    return trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));
}

function notify_contact_recipient(array $data): bool
{
    $recipient = contact_recipient_email();
    $subject = 'Nouvelle demande Groupe Babia';
    $replyName = str_replace(['"', '\\'], '', contact_header_text((string) $data['name']));
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: Groupe Babia <no-reply@groupebabia.com>',
        'Reply-To: =?UTF-8?B?' . base64_encode($replyName) . '?= <' . (string) $data['email'] . '>',
    ];

    // Un avertissement du transport ne doit pas corrompre la réponse JSON.
    return @mail($recipient, $subject, contact_email_body($data), implode("\r\n", $headers));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    contact_json(405, [
        'ok' => false,
        'title' => contact_response_text('method_title'),
        'message' => contact_response_text('method_message'),
    ]);
}

if (!is_string($_POST['website'] ?? '') || contact_field($_POST, 'website') !== '') {
    contact_json(200, [
        'ok' => true,
        'title' => contact_response_text('success_title'),
        'message' => contact_response_text('success_short'),
    ]);
}

$validation = contact_message_validate($_POST);
if ($validation['errors'] !== []) {
    contact_json(422, [
        'ok' => false,
        'title' => contact_response_text('validation_title'),
        'message' => contact_response_text('validation_message'),
        'errors' => contact_translate_errors($validation['errors']),
    ]);
}

if (!database_is_configured()) {
    contact_json(503, [
        'ok' => false,
        'title' => contact_response_text('unavailable_title'),
        'saved' => false,
        'message' => contact_response_text('unavailable_message'),
    ]);
}

// Les coordonnées et le besoin suffisent au suivi commercial.
try {
    $messageId = create_contact_message($validation['data']);
} catch (Throwable) {
    error_log('Babia contact: enregistrement impossible.');
    contact_json(500, [
        'ok' => false,
        'saved' => false,
        'title' => contact_response_text('unavailable_title'),
        'message' => contact_response_text('unavailable_message'),
    ]);
}

// La demande est déjà enregistrée. Ne jamais inciter à la renvoyer si le
// transport de la copie échoue. L'acceptation locale ne prouve pas sa livraison.
try {
    $accepted = notify_contact_recipient($validation['data']);
} catch (Throwable) {
    $accepted = false;
}

try {
    db()->prepare('INSERT INTO contact_notifications(message_id,result) VALUES (?,?)')
        ->execute([$messageId, $accepted ? 'accepted' : 'failed']);
} catch (Throwable) {
    error_log('Babia contact: suivi de notification indisponible pour la demande #' . $messageId);
}

if (!$accepted) {
    error_log('Babia contact: notification non acceptée pour la demande #' . $messageId);
}

contact_json(200, [
    'ok' => true,
    'saved' => true,
    'title' => contact_response_text('success_title'),
    'message' => contact_response_text('success_message'),
]);
