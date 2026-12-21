<?php
declare(strict_types=1);
define('CERTOYD_CMS_ENTRY', true);
require __DIR__ . '/_cms.php';
cms_headers();
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    header('Allow: GET, HEAD');
    http_response_code(405);
    echo '{"error":"Method not allowed"}';
    exit;
}
try {
    $posts = cms_public_posts(cms_read_state());
    echo json_encode(['posts'=>$posts], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    error_log('Certoyd blogs: ' . $error->getMessage());
    http_response_code(503);
    echo '{"error":"News unavailable"}';
}
