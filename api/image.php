<?php
declare(strict_types=1);
define('CERTOYD_CMS_ENTRY', true);
require __DIR__ . '/_cms.php';
cms_headers();
header("Content-Security-Policy: default-src 'none'; object-src 'none'; frame-ancestors 'none'");
if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    header('Allow: GET, HEAD'); http_response_code(405); exit;
}
$name = cms_string($_GET['name'] ?? '');
if (!cms_image_name($name)) { http_response_code(404); exit; }
try {
    $found = false;
    foreach (cms_public_posts(cms_read_state()) as $post) {
        if ($post['image'] === $name) { $found = true; break; }
    }
    if (!$found) { http_response_code(404); exit; }
    $path = cms_image_path($name);
    if (!is_file($path) || is_link($path)) { http_response_code(404); exit; }
    $mime = ['jpg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp'][pathinfo($path, PATHINFO_EXTENSION)];
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    if ($_SERVER['REQUEST_METHOD'] === 'GET') readfile($path);
} catch (Throwable $error) {
    error_log('Certoyd image: ' . $error->getMessage());
    http_response_code(404);
}
