<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use Belsign\Auth;
use Belsign\ModelRepository;

Auth::requireRole('admin');

$model = ModelRepository::find((int) ($_GET['id'] ?? 0));

if ($model === null || empty($model['logo_path']) || !is_file($model['logo_path'])) {
    http_response_code(404);
    exit;
}

$mime = mime_content_type($model['logo_path']) ?: 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Cache-Control: private, max-age=3600');
readfile($model['logo_path']);
