<?php
declare(strict_types=1);
if (!defined('CERTOYD_CMS_ENTRY')) { http_response_code(404); exit; }

ini_set('display_errors', '0');
ini_set('log_errors', '1');

final class CmsValidation extends RuntimeException {}
final class CmsUnavailable extends RuntimeException {}

function cms_private_dir(): string {
    static $directory = null;
    if ($directory !== null) return $directory;
    $settings = require __DIR__ . '/_settings.php';
    $root = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($root === '') throw new CmsUnavailable('Missing document root');
    $docroot = realpath($root);
    if ($docroot === false || !is_dir($docroot)) throw new CmsUnavailable('Missing document root');
    $configured = trim((string)($settings['private_directory'] ?? ''));
    $candidate = $configured !== '' ? $configured : dirname($docroot) . DIRECTORY_SEPARATOR . 'certoyd-blog-data';
    $resolved = realpath($candidate);
    if ($resolved === false || !is_dir($resolved) || !is_readable($resolved)) throw new CmsUnavailable('Private storage not installed');
    $docPrefix = rtrim($docroot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (str_starts_with(rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR, $docPrefix)) {
        throw new CmsUnavailable('Private directory must be outside the public document root');
    }
    $directory = $resolved;
    return $directory;
}
function cms_state_path(): string { return cms_private_dir() . DIRECTORY_SEPARATOR . 'state.json'; }

function cms_read_state(): array {
    $path = cms_state_path();
    if (!is_file($path) || !is_readable($path)) throw new CmsUnavailable('Private state file missing');
    $raw = file_get_contents($path);
    if ($raw === false) throw new CmsUnavailable('Cannot read state');
    $state = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($state) || ($state['version'] ?? null) !== 1 ||
        !array_key_exists('admin', $state) || !is_array($state['posts'] ?? null) ||
        !is_array($state['attempts'] ?? null) || !is_string($state['setupHash'] ?? null) ||
        !is_string($state['rateSalt'] ?? null)) throw new CmsUnavailable('Invalid state');
    if ($state['admin'] !== null && (!is_array($state['admin']) ||
        !is_string($state['admin']['username'] ?? null) || !is_string($state['admin']['passwordHash'] ?? null))) {
        throw new CmsUnavailable('Invalid admin state');
    }
    return $state;
}

function cms_change_state(callable $change): mixed {
    $dir = cms_private_dir();
    $lock = fopen($dir . DIRECTORY_SEPARATOR . 'state.lock', 'c+b');
    if ($lock === false) throw new CmsUnavailable('Cannot lock state');
    $tmp = null;
    try {
        if (!flock($lock, LOCK_EX)) throw new CmsUnavailable('Cannot acquire state lock');
        $state = cms_read_state();
        $result = $change($state);
        $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $tmp = tempnam($dir, '.news-');
        if ($tmp === false) throw new CmsUnavailable('Cannot write private state');
        if (file_put_contents($tmp, $json . "\n") === false) throw new CmsUnavailable('Cannot save private state');
        @chmod($tmp, 0600);
        if (!rename($tmp, cms_state_path())) throw new CmsUnavailable('Cannot replace private state');
        $tmp = null;
        return $result;
    } finally {
        if (is_string($tmp) && is_file($tmp)) @unlink($tmp);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function cms_string(mixed $value): string { return is_string($value) ? trim($value) : ''; }
function cms_post_string(string $key): string { return cms_string($_POST[$key] ?? ''); }
function cms_escape(mixed $value): string { return htmlspecialchars(cms_string($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function cms_hex_id(string $id): bool { return (bool)preg_match('/\A[a-f0-9]{32}\z/D', $id); }
function cms_image_name(string $name): bool { return (bool)preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/D', $name); }
function cms_valid_date(string $date): bool {
    if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $date)) return false;
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}
function cms_linkedin_url(string $url): bool {
    if (strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false) return false;
    $parts = parse_url($url);
    if (!$parts || strtolower((string)($parts['scheme'] ?? '')) !== 'https' ||
        isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return false;
    $host = strtolower((string)($parts['host'] ?? ''));
    if ($host !== 'linkedin.com' && !str_ends_with($host, '.linkedin.com') && $host !== 'lnkd.in') return false;
    return trim((string)($parts['path'] ?? ''), '/') !== '';
}

function cms_validate_post(array $input): array {
    $title = cms_string($input['title'] ?? '');
    $paragraph = cms_string($input['paragraph'] ?? '');
    $date = cms_string($input['date'] ?? '');
    $linkedin = cms_string($input['linkedin'] ?? '');
    $alt = cms_string($input['alt'] ?? '');
    if ($title === '' || strlen($title) > 220) throw new CmsValidation('Enter a title (maximum 220 bytes).');
    if ($paragraph === '' || strlen($paragraph) > 12000) throw new CmsValidation('Enter a paragraph (maximum 12,000 bytes).');
    if (!cms_valid_date($date)) throw new CmsValidation('Choose a valid publication date.');
    if (!cms_linkedin_url($linkedin)) throw new CmsValidation('Enter the HTTPS link to a specific LinkedIn post.');
    if (strlen($alt) > 350) throw new CmsValidation('Image alternative text is too long.');
    return compact('title', 'paragraph', 'date', 'linkedin', 'alt');
}

function cms_images_dir(): string {
    $dir = cms_private_dir() . DIRECTORY_SEPARATOR . 'images';
    $real = realpath($dir);
    if ($real === false || !is_dir($real) ||
        dirname($real) !== cms_private_dir()) throw new CmsUnavailable('Private images directory is missing');
    return $real;
}
function cms_image_path(string $name): string {
    if (!cms_image_name($name)) throw new CmsValidation('Invalid image name.');
    return cms_images_dir() . DIRECTORY_SEPARATOR . $name;
}
function cms_store_upload(mixed $upload): ?string {
    if ($upload === null) return null;
    if (!is_array($upload) || !is_int($upload['error'] ?? null)) throw new CmsValidation('Invalid image upload.');
    if ($upload['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($upload['error'] !== UPLOAD_ERR_OK) throw new CmsValidation('The upload failed. Check the server upload limit and try again.');
    $tmp = $upload['tmp_name'] ?? '';
    if (!is_string($tmp) || !is_uploaded_file($tmp)) throw new CmsValidation('Invalid uploaded file.');
    $size = filesize($tmp);
    if ($size === false || $size < 1 || $size > 8 * 1024 * 1024) throw new CmsValidation('Images must be no larger than 8 MB.');
    if (!class_exists('finfo')) throw new CmsUnavailable('PHP fileinfo must be enabled');
    $detected = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $allow = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $info = @getimagesize($tmp);
    if (!isset($allow[$detected]) || $info === false || ($info['mime'] ?? '') !== $detected ||
        $info[0] < 1 || $info[1] < 1 || $info[0] > 8000 || $info[1] > 8000 || $info[0]*$info[1] > 35000000) {
        throw new CmsValidation('Upload a valid JPEG, PNG or WebP image (up to 8,000 px per side and 35 MP).');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $allow[$detected];
    $dest = cms_image_path($name);
    if (!move_uploaded_file($tmp, $dest)) throw new CmsUnavailable('Cannot store image');
    @chmod($dest, 0600);
    return $name;
}
function cms_remove_image(mixed $name): void {
    if (is_string($name) && cms_image_name($name)) {
        $path = cms_image_path($name);
        if (is_file($path)) @unlink($path);
    }
}
function cms_find_post(array $posts, string $id): ?array {
    foreach ($posts as $post) if (is_array($post) && ($post['id'] ?? null) === $id) return $post;
    return null;
}
function cms_save_post(array $input, mixed $upload, bool $publish): void {
    $data = cms_validate_post($input);
    $id = cms_string($input['id'] ?? '');
    if ($id !== '' && !cms_hex_id($id)) throw new CmsValidation('Invalid news item.');
    $image = cms_store_upload($upload);
    try {
        $oldImage = cms_change_state(function (array &$state) use ($id, $data, $image, $publish) {
            $existing = $id === '' ? null : cms_find_post($state['posts'], $id);
            if ($id !== '' && $existing === null) throw new CmsValidation('News item no longer exists.');
            if ($image === null && $existing === null) throw new CmsValidation('Please upload a featured image.');
            $chosen = $image ?? ($existing['image'] ?? '');
            if (!cms_image_name((string)$chosen) || !is_file(cms_image_path((string)$chosen))) {
                throw new CmsValidation('The image is missing. Please upload it again.');
            }
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $record = array_merge($data, [
                'id' => $id !== '' ? $id : bin2hex(random_bytes(16)),
                'image' => $chosen,
                'published' => $publish,
                'createdAt' => $existing['createdAt'] ?? $now,
                'updatedAt' => $now
            ]);
            $state['posts'] = array_values(array_filter($state['posts'], fn($p) => ($p['id'] ?? '') !== $record['id']));
            $state['posts'][] = $record;
            return $image !== null && $existing ? ($existing['image'] ?? null) : null;
        });
    } catch (Throwable $error) {
        cms_remove_image($image);
        throw $error;
    }
    cms_remove_image($oldImage);
}
function cms_delete_post(string $id): void {
    if (!cms_hex_id($id)) throw new CmsValidation('Invalid news item.');
    $image = cms_change_state(function (array &$state) use ($id) {
        $existing = cms_find_post($state['posts'], $id);
        if (!$existing) throw new CmsValidation('News item no longer exists.');
        $state['posts'] = array_values(array_filter($state['posts'], fn($p) => ($p['id'] ?? '') !== $id));
        return $existing['image'] ?? null;
    });
    cms_remove_image($image);
}
function cms_sort_posts(array $posts): array {
    usort($posts, function ($a, $b) {
        return strcmp((string)($b['date'] ?? ''), (string)($a['date'] ?? ''))
            ?: strcmp((string)($b['createdAt'] ?? ''), (string)($a['createdAt'] ?? ''));
    });
    return $posts;
}
function cms_public_posts(array $state): array {
    $posts = array_values(array_filter($state['posts'], fn($post) =>
        ($post['published'] ?? false) === true &&
        cms_image_name((string)($post['image'] ?? '')) &&
        cms_valid_date((string)($post['date'] ?? '')) &&
        cms_linkedin_url((string)($post['linkedin'] ?? ''))
    ));
    return array_map(function ($p) {
        return [
            'id' => $p['id'],
            'title' => $p['title'],
            'paragraph' => $p['paragraph'],
            'date' => $p['date'],
            'linkedin' => $p['linkedin'],
            'alt' => $p['alt'] ?? '',
            'image' => $p['image'],
            'createdAt' => $p['createdAt']
        ];
    }, cms_sort_posts($posts));
}
function cms_headers(): void {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
}
function cms_secure_request(): bool {
    $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
    if ($https === 'on' || $https === '1' || (string)($_SERVER['SERVER_PORT'] ?? '') === '443') return true;
    // The built-in PHP development server may use HTTP only on loopback.
    return PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true);
}
function cms_start_admin_session(): void {
    cms_headers();
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    if (!cms_secure_request()) {
        http_response_code(403);
        exit('HTTPS is required for the Certoyd admin page. Enable SSL on your hosting account.');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('CERTOYD_BLOG_ADMIN');
    $path = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'))), '/') . '/';
    if (!str_starts_with($path, '/')) $path = '/admin/';
    session_set_cookie_params([
        'lifetime' => 0, 'path' => $path, 'secure' => strtolower((string)($_SERVER['HTTPS'] ?? '')) === 'on' ||
            (string)($_SERVER['HTTPS'] ?? '') === '1' || (string)($_SERVER['SERVER_PORT'] ?? '') === '443',
        'httponly' => true, 'samesite' => 'Strict'
    ]);
    if (!session_start()) throw new CmsUnavailable('Cannot start session');
    if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
function cms_csrf(): string { return (string)($_SESSION['csrf'] ?? ''); }
function cms_check_csrf(): void {
    $given = cms_post_string('csrf');
    if ($given === '' || cms_csrf() === '' || !hash_equals(cms_csrf(), $given)) throw new CmsValidation('Session expired. Reload the page and try again.');
}
function cms_is_admin(array $state): bool {
    $name = $_SESSION['admin'] ?? null;
    $last = $_SESSION['lastActivity'] ?? 0;
    if (!is_string($name) || $state['admin'] === null ||
        !hash_equals($state['admin']['username'], $name) || !is_int($last) || time() - $last > 1800) {
        unset($_SESSION['admin'], $_SESSION['lastActivity']);
        return false;
    }
    $_SESSION['lastActivity'] = time();
    return true;
}
function cms_sign_in(string $name): void {
    session_regenerate_id(true);
    $_SESSION = ['admin' => $name, 'lastActivity' => time(), 'csrf' => bin2hex(random_bytes(32))];
}
function cms_sign_out(): void {
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
function cms_rate_key(array &$state): string {
    $now = time();
    foreach ($state['attempts'] as $key => $attempt) {
        if (!is_array($attempt) || ($attempt['until'] ?? 0) <= $now) unset($state['attempts'][$key]);
    }
    $key = hash('sha256', $state['rateSalt'] . '|' . (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    if (count($state['attempts']) >= 1000 && !isset($state['attempts'][$key])) throw new CmsValidation('Too many sign-in attempts. Try again later.');
    return $key;
}
function cms_rate_blocked(array $state, string $key): bool {
    return ($state['attempts'][$key]['count'] ?? 0) >= 5;
}
function cms_rate_failure(array &$state, string $key): void {
    $current = $state['attempts'][$key] ?? ['count'=>0, 'until'=>time()+900];
    $current['count']++;
    $state['attempts'][$key] = $current;
}
function cms_validate_username(string $name): void {
    if (!preg_match('/\A[A-Za-z0-9_.@-]{3,80}\z/D', $name)) throw new CmsValidation('Username must be 3–80 letters, numbers, or . _ @ -');
}
function cms_validate_password(string $password, string $confirm): void {
    if (strlen($password) < 12 || strlen($password) > 72) throw new CmsValidation('Choose a password of 12 to 72 bytes.');
    if (!hash_equals($password, $confirm)) throw new CmsValidation('Password confirmation does not match.');
}
function cms_setup(string $key, string $name, string $password, string $confirm): void {
    cms_validate_username($name);
    cms_validate_password($password, $confirm);
    $result = cms_change_state(function (array &$state) use ($key, $name, $password) {
        if ($state['admin'] !== null || $state['setupHash'] === '') return 'Setup is already complete.';
        $rate = cms_rate_key($state);
        if (cms_rate_blocked($state, $rate)) return 'Too many attempts. Try again in 15 minutes.';
        if (strlen($key)>200 || !hash_equals($state['setupHash'], hash('sha256', $key))) {
            cms_rate_failure($state, $rate);
            return 'Incorrect setup code.';
        }
        $state['admin'] = ['username' => $name, 'passwordHash' => password_hash($password, PASSWORD_DEFAULT)];
        $state['setupHash'] = '';
        unset($state['attempts'][$rate]);
        return '';
    });
    if ($result !== '') throw new CmsValidation($result);
    cms_sign_in($name);
}
function cms_login(string $name, string $password): void {
    $result = cms_change_state(function (array &$state) use ($name, $password) {
        $rate = cms_rate_key($state);
        if (cms_rate_blocked($state, $rate)) return 'Too many attempts. Try again in 15 minutes.';
        $admin = $state['admin'];
        $match = is_array($admin) && strlen($password) <= 72 && password_verify($password, $admin['passwordHash']);
        if (!$match || !hash_equals($admin['username'], $name)) {
            cms_rate_failure($state, $rate);
            return 'Incorrect username or password.';
        }
        if (password_needs_rehash($admin['passwordHash'], PASSWORD_DEFAULT)) {
            $state['admin']['passwordHash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        unset($state['attempts'][$rate]);
        return '';
    });
    if ($result !== '') throw new CmsValidation($result);
    cms_sign_in($name);
}
function cms_change_password(string $current, string $password, string $confirm): void {
    cms_validate_password($password, $confirm);
    $name = (string)($_SESSION['admin'] ?? '');
    cms_change_state(function (array &$state) use ($name, $current, $password) {
        if ($state['admin'] === null || !hash_equals($state['admin']['username'], $name) ||
            strlen($current)>72 || !password_verify($current, $state['admin']['passwordHash'])) {
            throw new CmsValidation('Incorrect current password.');
        }
        $state['admin']['passwordHash'] = password_hash($password, PASSWORD_DEFAULT);
    });
    cms_sign_in($name);
}
