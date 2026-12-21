<?php
declare(strict_types=1);
define('CERTOYD_CMS_ENTRY', true);
require __DIR__ . '/../api/_cms.php';

function redirect_admin(): never {
    header('Location: index.php', true, 303);
    exit;
}
function raw_secret(string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}
function flash_message(string $message): void { $_SESSION['flash'] = $message; }
function csrf_field(): void { echo '<input type="hidden" name="csrf" value="' . cms_escape(cms_csrf()) . '">'; }
function format_date(string $date): string {
    $value = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $value ? $value->format('d M Y') : $date;
}
$error = '';
$unavailable = false;
$authenticated = false;
$mode = 'unavailable';
$state = ['posts'=>[], 'admin'=>null, 'setupHash'=>''];
$submittedItem = null;
try {
    cms_start_admin_session();
    $state = cms_read_state();
    $authenticated = cms_is_admin($state);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            cms_check_csrf();
            $action = cms_post_string('action');
            if ($action === 'setup' && $state['admin'] === null && $state['setupHash'] !== '') {
                cms_setup(raw_secret('setupCode'), cms_post_string('username'), raw_secret('password'), raw_secret('confirm'));
                flash_message('Admin account created.');
                redirect_admin();
            }
            if ($action === 'login' && $state['admin'] !== null) {
                cms_login(cms_post_string('username'), raw_secret('password'));
                redirect_admin();
            }
            if (!$authenticated) throw new CmsValidation('Please sign in.');
            if ($action === 'logout') {
                cms_sign_out();
                redirect_admin();
            }
            if ($action === 'publish' || $action === 'draft') {
                $submittedItem = [
                    'id'=>cms_post_string('id'), 'title'=>cms_post_string('title'),
                    'date'=>cms_post_string('date'), 'paragraph'=>cms_post_string('paragraph'),
                    'linkedin'=>cms_post_string('linkedin'), 'alt'=>cms_post_string('alt')
                ];
                cms_save_post($_POST, $_FILES['image'] ?? null, $action === 'publish');
                flash_message($action === 'publish' ? 'News published.' : 'Draft saved. It will not appear on the public page.');
                redirect_admin();
            }
            if ($action === 'delete') {
                if (cms_post_string('confirmDelete') !== '1') throw new CmsValidation('Confirm deletion first.');
                cms_delete_post(cms_post_string('id'));
                flash_message('News deleted.');
                redirect_admin();
            }
            if ($action === 'password') {
                cms_change_password(raw_secret('currentPassword'), raw_secret('newPassword'), raw_secret('newConfirm'));
                flash_message('Password changed.');
                redirect_admin();
            }
            throw new CmsValidation('Invalid action.');
        } catch (CmsValidation $validation) {
            $error = $validation->getMessage();
            http_response_code(400);
        }
        $state = cms_read_state();
        $authenticated = cms_is_admin($state);
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        header('Allow: GET, POST');
        exit('Method not allowed');
    }
    $mode = $authenticated ? 'dashboard' : ($state['admin'] !== null ? 'login' : ($state['setupHash'] !== '' ? 'setup' : 'unavailable'));
} catch (Throwable $exception) {
    error_log('Certoyd admin: ' . $exception->getMessage());
    $unavailable = true;
    $mode = 'unavailable';
    http_response_code(503);
}

$flash = isset($_SESSION['flash']) ? cms_string($_SESSION['flash']) : '';
unset($_SESSION['flash']);
$editing = false;
$item = ['id'=>'', 'title'=>'', 'date'=>gmdate('Y-m-d'), 'paragraph'=>'', 'linkedin'=>'', 'alt'=>'', 'image'=>''];
if ($mode === 'dashboard') {
    $editId = cms_string($_GET['edit'] ?? '');
    if ($editId !== '' && cms_hex_id($editId)) {
        $existing = cms_find_post($state['posts'], $editId);
        if ($existing) { $item = $existing; $editing = true; }
        else { $error = 'News item not found.'; }
    }
    if (is_array($submittedItem)) {
        $editing = $submittedItem['id'] !== '' && cms_find_post($state['posts'], $submittedItem['id']) !== null;
        if ($editing) $item = cms_find_post($state['posts'], $submittedItem['id']);
        $item = array_merge($item, $submittedItem);
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Certoyd | Blog Admin</title>
<link rel="icon" href="../assets/images/certoyd-favicon-32.png" type="image/png">
<link rel="stylesheet" href="../assets/css/styles.css">
<link rel="stylesheet" href="admin.css">
</head>
<body class="admin-body">
<header class="admin-header"><div class="admin-wrap admin-nav">
<a href="../index.html" aria-label="Certoyd home"><img src="../assets/images/certoyd-logo.png" alt="Certoyd" width="962" height="181"></a>
<div class="admin-header-actions"><a class="button secondary admin-view" href="../blogs.html" target="_blank" rel="noopener">View Blogs ↗</a>
<?php if ($mode === 'dashboard'): ?>
<form method="post"><?php csrf_field(); ?><button type="submit" name="action" value="logout" class="button secondary">Sign out</button></form>
<?php endif; ?>
</div></div></header>
<main class="admin-wrap admin-main">
<?php if ($error !== ''): ?><div class="admin-alert error" role="alert"><?= cms_escape($error) ?></div><?php endif; ?>
<?php if ($flash !== ''): ?><div class="admin-alert success" role="status"><?= cms_escape($flash) ?></div><?php endif; ?>

<?php if ($mode === 'unavailable'): ?>
<section class="admin-auth admin-panel">
<h1>Blog admin unavailable</h1>
<p>The private news storage has not been installed correctly. Follow the hosting setup instructions, including keeping the data folder outside the public website directory.</p>
</section>
<?php elseif ($mode === 'setup'): ?>
<section class="admin-auth admin-panel">
<h1>Create admin account</h1>
<p>Enter the private one-time setup code and choose your own login credentials. The setup code will stop working after your account is created.</p>
<form method="post" class="admin-form">
<?php csrf_field(); ?>
<label>One-time setup code<input name="setupCode" type="password" required autocomplete="off" maxlength="200"></label>
<label>Username<input name="username" required minlength="3" maxlength="80" autocomplete="username"></label>
<label>Password<input name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<label>Confirm password<input name="confirm" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<button class="button" name="action" value="setup" type="submit">Create admin account</button>
</form>
</section>
<?php elseif ($mode === 'login'): ?>
<section class="admin-auth admin-panel">
<h1>Sign in</h1><p>Certoyd blog administration.</p>
<form method="post" class="admin-form">
<?php csrf_field(); ?>
<label>Username<input name="username" required autocomplete="username" maxlength="80"></label>
<label>Password<input name="password" type="password" required autocomplete="current-password" maxlength="72"></label>
<button class="button" name="action" value="login" type="submit">Sign in</button>
</form>
</section>
<?php else: ?>
<div class="admin-heading"><h1>Blogs</h1><a href="index.php#editor" class="button">Add news +</a></div>
<div class="admin-grid">
<section class="admin-panel editor-panel" id="editor">
<div class="admin-section-heading"><h2><?= $editing ? 'Edit news' : 'Add news' ?></h2><?php if ($editing): ?><a href="index.php#editor" class="admin-link">New post</a><?php endif; ?></div>
<form method="post" enctype="multipart/form-data" class="admin-form">
<?php csrf_field(); ?>
<input type="hidden" name="id" value="<?= cms_escape($item['id']) ?>">
<label>Title<input name="title" value="<?= cms_escape($item['title']) ?>" required maxlength="220"></label>
<label>Publication date<input type="date" name="date" value="<?= cms_escape($item['date']) ?>" required><span class="admin-hint">Choose any date, including an earlier date.</span></label>
<label>Featured image<input type="file" name="image" accept="image/jpeg,image/png,image/webp" <?= $editing ? '' : 'required' ?>><span class="admin-hint">JPEG, PNG or WebP, up to 8 MB.<?= $editing ? ' Leave empty to keep the current image.' : '' ?></span></label>
<label>Image alternative text (optional)<input name="alt" value="<?= cms_escape($item['alt']) ?>" maxlength="350"></label>
<label>Paragraph<textarea name="paragraph" rows="6" required maxlength="12000"><?= cms_escape($item['paragraph']) ?></textarea></label>
<label>LinkedIn post URL<input type="url" name="linkedin" value="<?= cms_escape($item['linkedin']) ?>" placeholder="https://www.linkedin.com/…" required maxlength="2048"></label>
<div class="admin-buttons"><button class="button" type="submit" name="action" value="publish">Publish news</button><button class="button secondary" type="submit" name="action" value="draft">Save as draft</button></div>
</form>
</section>
<section class="admin-panel">
<div class="admin-section-heading"><h2>Your news</h2><span class="admin-count"><?= count($state['posts']) ?></span></div>
<?php if (empty($state['posts'])): ?><p>No news yet.</p><?php endif; ?>
<div class="admin-post-list">
<?php foreach (cms_sort_posts($state['posts']) as $post): ?>
<article class="admin-post">
<div class="admin-post-meta"><span><?= cms_escape(format_date($post['date'])) ?></span><span class="admin-tag <?= $post['published'] ? 'published' : 'draft' ?>"><?= $post['published'] ? 'Published' : 'Draft' ?></span></div>
<h3><?= cms_escape($post['title']) ?></h3>
<div class="admin-post-actions"><a class="admin-link" href="?edit=<?= rawurlencode($post['id']) ?>#editor">Edit</a>
<details class="admin-delete"><summary>Delete</summary>
<form method="post"><?php csrf_field(); ?><input type="hidden" name="id" value="<?= cms_escape($post['id']) ?>"><label class="admin-confirm"><input type="checkbox" name="confirmDelete" value="1" required> Confirm deletion</label><button type="submit" class="admin-delete-button" name="action" value="delete">Delete news</button></form>
</details></div>
</article>
<?php endforeach; ?>
</div>
<details class="admin-password">
<summary>Change password</summary>
<form method="post" class="admin-form"><?php csrf_field(); ?>
<label>Current password<input type="password" name="currentPassword" autocomplete="current-password" required maxlength="72"></label>
<label>New password<input type="password" name="newPassword" autocomplete="new-password" required minlength="12" maxlength="72"></label>
<label>Confirm new password<input type="password" name="newConfirm" autocomplete="new-password" required minlength="12" maxlength="72"></label>
<button name="action" value="password" type="submit" class="button secondary">Change password</button>
</form>
</details>
</section>
</div>
<?php endif; ?>
</main>
</body></html>
