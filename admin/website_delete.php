<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/telegram.php';
require_once dirname(__DIR__) . '/includes/monitor_engine.php';

require_login();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$back = $_GET['back'] ?? 'websites.php';
$allowedBack = ['websites.php', 'dashboard.php'];
if (!in_array($back, $allowedBack, true)) {
    $back = 'websites.php';
}
$site = get_website_by_id($id);
if (!$site) {
    flash_set('error', 'Website not found.');
    redirect($back);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash_set('error', 'Invalid request. Please try again.');
        redirect($back);
    }
    $stmt = $conn->prepare('DELETE FROM websites WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    flash_set('success', 'Website deleted.');
    redirect($back);
}

$pageTitle = 'Delete website';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="card form-card">
    <h2>Delete this website?</h2>
    <p>This will also delete its monitoring logs. This cannot be undone.</p>
    <p><strong><?php echo h($site['name']); ?></strong><br><?php echo h($site['url']); ?></p>
    <form method="post">
        <?php echo csrf_field(); ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-danger">Delete</button>
            <a class="btn" href="<?php echo h($back); ?>">Cancel</a>
        </div>
    </form>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
