<?php
declare(strict_types=1);
$id = (int)filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if ($id < 1) { http_response_code(404); exit; }
require __DIR__.'/../app/admin/realisations_form.php';
