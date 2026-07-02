<?php
require_once __DIR__ . '/functions.php';

$user = require_login();
$garages = [];
$dbError = null;

try {
    $garages = get_user_garages((int) $user['id']);
} catch (PDOException $exception) {
    $dbError = 'Neizdevās nolasīt garāžu sarakstu. Pārbaudi, vai XAMPP MySQL ir palaists.';
}

render_header('Manas garāžas');
?>

<?php if ($dbError): ?>
    <div class="alert alert-danger"><?= e($dbError) ?></div>
<?php endif; ?>

<?php if (isset($_GET['joined'])): ?>
    <div class="alert alert-success">Tu esi pievienots garāžas sistēmai.</div>
<?php endif; ?>

<?php if (isset($_GET['created'])): ?>
    <div class="alert alert-success">Garāžas sistēma izveidota.</div>
<?php endif; ?>

<div class="page-head">
    <div>
        <div class="section-label">Pirmais skats</div>
        <h1>Manas garāžas</h1>
        <p>Saraksts ar visām garāžas sistēmām, kurām esi pievienojies vai kuras pats izveidoji.</p>
    </div>
    <div class="head-actions">
        <a class="btn btn-primary" href="profile.php">Profils un jauna garāža</a>
    </div>
</div>

<?php if (!$garages && !$dbError): ?>
    <section class="app-card">
        <div class="empty-state">
            Tev vēl nav pievienotu garāžu. Atver profilu, izveido savu garāžu vai izmanto drauga uzaicinājuma linku.
        </div>
    </section>
<?php else: ?>
    <div class="garage-grid">
        <?php foreach ($garages as $garage): ?>
            <a class="garage-card" href="garage.php?id=<?= e((string) $garage['id']) ?>">
                <div class="garage-card-bar"></div>
                <div class="garage-card-body">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <div>
                            <span class="section-label"><?= $garage['role'] === 'owner' ? 'Mana sistēma' : 'Pievienots' ?></span>
                            <h2><?= e($garage['name']) ?></h2>
                        </div>
                        <span class="badge <?= $garage['role'] === 'owner' ? 'text-bg-primary' : 'text-bg-light' ?>">
                            <?= $garage['role'] === 'owner' ? 'Īpašnieks' : 'Dalībnieks' ?>
                        </span>
                    </div>
                    <p><?= e($garage['description'] ?: 'Garāžas apraksts nav pievienots.') ?></p>
                    <div class="metric-row">
                        <span><strong><?= e((string) $garage['room_count']) ?></strong> telpas</span>
                        <span><strong><?= e((string) $garage['occupation_count']) ?></strong> aktīvas okupācijas</span>
                        <span>Veidotājs: <?= e($garage['owner_name']) ?></span>
                    </div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php render_footer(); ?>
