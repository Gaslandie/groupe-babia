<?php
declare(strict_types=1);
require_once __DIR__.'/../app/admin/auth.php';
require_once __DIR__.'/../app/public/realisations.php';
admin_require_auth();
admin_require_valid_post();
$errors = [];
$id = (int)input_text($_POST,'id');
$original = $id ? find_realisation($id) : [];
$item = publication_input($_POST,$original??[],$errors);
if ($errors) {
    http_response_code(422);
    exit(implode(' ', $errors));
}
$en = input_text($_POST,'lang')==='en';
?><!doctype html><html lang="<?= $en?'en':'fr' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/assets/css/styles.css?v=20261223-editor"></head><body><main>
<?php publication_detail($item,$en); ?>
</main></body></html>
