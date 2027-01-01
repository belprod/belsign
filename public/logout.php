<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use Belsign\Auth;

Auth::logout();
header('Location: /login.php');
exit;
