<?php

declare(strict_types=1);

require __DIR__ . '/../app/admin/auth.php';

admin_require_auth();
admin_require_valid_post();
admin_logout();
header('Location: login.php');
exit;
