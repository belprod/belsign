<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;

$user = Auth::requireLogin();

if ($user['role'] === 'admin') {
    header('Location: /admin/index.php');
} else {
    header('Location: /app/choix-modele.php');
}
exit;
