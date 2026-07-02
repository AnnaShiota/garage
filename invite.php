<?php
require_once __DIR__ . '/functions.php';

$token = clean_text($_GET['token'] ?? '', 80);
$garage = $token !== '' ? get_garage_by_invite($token) : null;

if (!$garage) {
    render_header('Uzaicinājums nav atrasts');
    ?>
    <section class="app-card">
        <div class="section-label">Uzaicinājums</div>
        <h1 class="h3">Saite nav aktīva</h1>
        <p class="text-secondary mb-0">Pārbaudi linku vai palūdz garāžas veidotājam jaunu uzaicinājumu.</p>
    </section>
    <?php
    render_footer();
    exit;
}

$user = current_user();

if (!$user) {
    $_SESSION['pending_invite_token'] = $token;
    redirect('index.php?invite=1');
}

if (is_garage_member((int) $garage['id'], (int) $user['id'])) {
    redirect('garage.php?id=' . (int) $garage['id']);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesija beidzās. Atjauno lapu un mēģini vēlreiz.';
    } else {
        $joinPassword = (string) ($_POST['join_password'] ?? '');

        if ($garage['join_password_hash'] && !password_verify($joinPassword, $garage['join_password_hash'])) {
            $errors[] = 'Nepareiza pievienošanās parole.';
        }

        if (!$errors) {
            add_member_to_garage((int) $garage['id'], (int) $user['id']);
            if ((int) $garage['owner_id'] !== (int) $user['id']) {
                create_notification(
                    (int) $garage['owner_id'],
                    (int) $garage['id'],
                    'owner',
                    'Jauns dalībnieks garāžā',
                    $user['name'] . ' pievienojās garāžas sistēmai "' . $garage['name'] . '".',
                    'garage.php?id=' . (int) $garage['id']
                );
            }
            redirect('dashboard.php?joined=1');
        }
    }
}

render_header('Pievienoties - ' . $garage['name'], $garage);
?>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?>
            <div><?= e($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="page-head">
    <div>
        <div class="section-label">Uzaicinājums</div>
        <h1><?= e($garage['name']) ?></h1>
        <p><?= e($garage['description'] ?: 'Garāžas apraksts nav pievienots.') ?></p>
    </div>
    <div class="head-actions">
        <span class="id-chip">Veidotājs: <?= e($garage['owner_name']) ?></span>
    </div>
</div>

<section class="app-card join-card">
    <div class="section-label">Pievienošanās</div>
    <h2 class="h4 mb-3">Pievienoties garāžas sistēmai</h2>
    <form method="post" class="vstack gap-3">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <?php if ($garage['join_password_hash']): ?>
            <div>
                <label for="join_password" class="form-label">Pievienošanās parole</label>
                <input type="password" class="form-control" id="join_password" name="join_password" required>
            </div>
        <?php else: ?>
            <div class="alert alert-info mb-0">Šai garāžai nav uzlikta pievienošanās parole.</div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary btn-lg">Pievienoties</button>
    </form>
</section>

<?php render_footer(); ?>
