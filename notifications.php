<?php
require_once __DIR__ . '/functions.php';

$user = require_login();
$messages = [];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesija beidzās. Atjauno lapu un mēģini vēlreiz.';
    } elseif (($_POST['action'] ?? '') === 'mark_read') {
        mark_notifications_read((int) $user['id']);
        $messages[] = 'Paziņojumi atzīmēti kā izlasīti.';
    }
}

$unreadCount = count_unread_notifications((int) $user['id']);
$notifications = get_user_notifications((int) $user['id']);

render_header('Paziņojumi');
?>

<?php if ($messages): ?>
    <div class="alert alert-success">
        <?php foreach ($messages as $message): ?>
            <div><?= e($message) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?>
            <div><?= e($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="page-head">
    <div>
        <div class="section-label">Paziņojumi</div>
        <h1>Paziņojumi</h1>
        <p>Ziņas īpašniekam un dalībniekiem par garāžas pieteikumiem, statusiem un pievienošanos.</p>
    </div>
    <div class="head-actions">
        <button type="button" class="btn btn-primary" data-enable-notifications>Ieslēgt telefona paziņojumus</button>
        <?php if ($unreadCount > 0): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="mark_read">
                <button type="submit" class="btn btn-outline-primary">Atzīmēt kā izlasītus</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<section class="app-card mb-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <div class="section-label">Telefons</div>
            <h2 class="h4 mb-1">Lietotnes paziņojumi</h2>
            <p class="text-secondary mb-0" data-notification-status>Paziņojumi nav ieslēgti.</p>
        </div>
        <span class="badge text-bg-light"><?= e((string) $unreadCount) ?> neizlasīti</span>
    </div>
</section>

<section class="app-card">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <div class="section-label">Vēsture</div>
            <h2 class="h4 mb-0">Pēdējie paziņojumi</h2>
        </div>
        <span class="badge text-bg-light"><?= e((string) count($notifications)) ?> ieraksti</span>
    </div>

    <?php if (!$notifications): ?>
        <div class="empty-state">Paziņojumu vēl nav.</div>
    <?php else: ?>
        <div class="notification-list">
            <?php foreach ($notifications as $notification): ?>
                <a class="notification-item <?= $notification['read_at'] ? '' : 'is-unread' ?>" href="<?= e($notification['url'] ?: 'notifications.php') ?>">
                    <div>
                        <div class="notification-meta">
                            <span><?= $notification['audience_role'] === 'owner' ? 'Īpašniekam' : 'Dalībniekam' ?></span>
                            <?php if (!empty($notification['garage_name'])): ?>
                                <span><?= e($notification['garage_name']) ?></span>
                            <?php endif; ?>
                        </div>
                        <h3><?= e($notification['title']) ?></h3>
                        <p><?= e($notification['body'] ?? '') ?></p>
                    </div>
                    <time datetime="<?= e($notification['created_at']) ?>"><?= e(format_datetime_lv($notification['created_at'])) ?></time>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php render_footer(); ?>
