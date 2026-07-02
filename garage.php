<?php
require_once __DIR__ . '/functions.php';

$user = require_login();
$garageId = (int) ($_GET['id'] ?? 0);
$garage = $garageId > 0 ? get_garage_for_user($garageId, (int) $user['id']) : null;

if (!$garage) {
    redirect('dashboard.php');
}

$isOwner = ($garage['role'] ?? '') === 'owner';
$errors = [];
$messages = [];

if (isset($_GET['created'])) {
    $messages[] = 'Garāžas sistēma izveidota. Tagad vari kopēt uzaicinājuma linku draugiem.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesija beidzās. Atjauno lapu un mēģini vēlreiz.';
    } elseif (!$isOwner) {
        $errors[] = 'Tikai garāžas īpašnieks var mainīt iestatījumus.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'update_garage') {
            $name = clean_text($_POST['garage_name'] ?? '', 140);
            $description = clean_text($_POST['description'] ?? '', 1400);
            $joinPassword = (string) ($_POST['join_password'] ?? '');
            $clearJoinPassword = isset($_POST['clear_join_password']);
            $infoFields = normalize_info_fields(
                is_array($_POST['info_field_name'] ?? null) ? $_POST['info_field_name'] : [],
                is_array($_POST['info_field_value'] ?? null) ? $_POST['info_field_value'] : []
            );

            if ($name === '') {
                $errors[] = 'Garāžas nosaukums nevar būt tukšs.';
            }

            if ($joinPassword !== '' && strlen($joinPassword) < 4) {
                $errors[] = 'Pievienošanās parolei jābūt vismaz 4 simboliem.';
            }

            if (!$errors) {
                $joinHash = $garage['join_password_hash'];
                if ($clearJoinPassword) {
                    $joinHash = null;
                }
                if ($joinPassword !== '') {
                    $joinHash = password_hash($joinPassword, PASSWORD_DEFAULT);
                }

                update_garage_settings($garageId, [
                    'name' => $name,
                    'description' => $description,
                    'join_password_hash' => $joinHash,
                    'info_fields' => $infoFields,
                ]);
                $messages[] = 'Garāžas informācija saglabāta.';
            }
        }

        if ($action === 'add_room') {
            $roomName = clean_text($_POST['room_name'] ?? '', 120);
            $roomDescription = clean_text($_POST['room_description'] ?? '', 900);
            $capacity = max(1, min(50, (int) ($_POST['room_capacity'] ?? 1)));

            if ($roomName === '') {
                $errors[] = 'Ievadi telpas nosaukumu.';
            }

            if (!$errors) {
                add_room($garageId, $roomName, $roomDescription, $capacity);
                $messages[] = 'Telpa pievienota.';
            }
        }

        if ($action === 'regenerate_invite') {
            regenerate_invite_token($garageId);
            $messages[] = 'Uzaicinājuma links atjaunots.';
        }
    }

    $garage = get_garage_for_user($garageId, (int) $user['id']) ?? $garage;
}

$rooms = get_garage_rooms($garageId);
$infoFields = get_garage_info_fields($garageId);
$infoFieldState = array_map(static fn($field) => [
    'name' => $field['field_name'] ?? '',
    'value' => $field['field_value'] ?? '',
], $infoFields);
if (!$infoFieldState) {
    $infoFieldState[] = ['name' => '', 'value' => ''];
}
$invite = invite_url($garage);

render_header($garage['name'], $garage);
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

<nav class="navbar garage-section-navbar" aria-label="Garāžas navigācija">
    <div class="navbar-nav flex-row gap-2">
        <a class="nav-link active" href="garage.php?id=<?= e((string) $garageId) ?>">Info</a>
        <?php foreach ($rooms as $room): ?>
            <a class="nav-link" href="room.php?id=<?= e((string) $room['id']) ?>"><?= e($room['name']) ?></a>
        <?php endforeach; ?>
    </div>
</nav>

<div class="page-head">
    <div>
        <h1><?= e($garage['name']) ?></h1>
        <p><?= e($garage['description'] ?: 'Apraksts nav pievienots.') ?></p>
    </div>
    <div class="head-actions">
        <span class="id-chip"><?= $isOwner ? 'Īpašnieks' : 'Dalībnieks' ?></span>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <section class="app-card">
            <div class="section-label">Par sistēmu</div>
            <h2 class="h4 mb-3">Garāžas informācija</h2>
            <div class="info-grid">
                <div>
                    <span>Nosaukums</span>
                    <strong><?= e($garage['name']) ?></strong>
                </div>
                <div>
                    <span>Veidotājs</span>
                    <strong><?= e($garage['owner_name']) ?></strong>
                </div>
                <div>
                    <span>Izveidota</span>
                    <strong><?= e(format_datetime_lv($garage['created_at'])) ?></strong>
                </div>
                <div>
                    <span>Drošība</span>
                    <strong><?= $garage['join_password_hash'] ? 'Invite parole ieslēgta' : 'Invite parole nav ieslēgta' ?></strong>
                </div>
                <?php foreach ($infoFields as $field): ?>
                    <div>
                        <span><?= e($field['field_name']) ?></span>
                        <strong><?= e($field['field_value'] !== '' ? $field['field_value'] : '-') ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

    <div class="col-xl-4">
        <?php if ($isOwner): ?>
            <section class="app-card mb-4">
                <div class="section-label">Uzaicinājums</div>
                <h2 class="h4 mb-3">Uzaicināt draugus</h2>
                <label for="inviteLink" class="form-label">Publiskais links</label>
                <div class="input-group mb-3">
                    <input type="text" class="form-control" id="inviteLink" value="<?= e($invite) ?>" readonly>
                    <button class="btn btn-outline-secondary" type="button" data-copy-target="#inviteLink">Kopēt</button>
                </div>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="regenerate_invite">
                    <button type="submit" class="btn btn-outline-danger w-100">Atjaunot linku</button>
                </form>
            </section>

            <section class="app-card mb-4">
                <div class="section-label">Telpas</div>
                <h2 class="h4 mb-3">Pievienot telpu</h2>
                <form method="post" class="vstack gap-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="add_room">

                    <div>
                        <label for="room_name" class="form-label">Telpas nosaukums</label>
                        <input type="text" class="form-control" id="room_name" name="room_name" required>
                    </div>
                    <div>
                        <label for="room_capacity" class="form-label">Vietu skaits</label>
                        <input type="number" class="form-control" id="room_capacity" name="room_capacity" min="1" max="50" value="1" required>
                    </div>
                    <div>
                        <label for="room_description" class="form-label">Apraksts</label>
                        <textarea class="form-control" id="room_description" name="room_description" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Pievienot telpu</button>
                </form>
            </section>

            <section class="app-card">
                <div class="section-label">Iestatījumi</div>
                <h2 class="h4 mb-3">Rediģēt sistēmu</h2>
                <form method="post" class="vstack gap-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_garage">

                    <div>
                        <label for="garage_name" class="form-label">Nosaukums</label>
                        <input type="text" class="form-control" id="garage_name" name="garage_name" value="<?= e($garage['name']) ?>" required>
                    </div>

                    <div>
                        <label for="description" class="form-label">Apraksts</label>
                        <textarea class="form-control" id="description" name="description" rows="3"><?= e($garage['description'] ?? '') ?></textarea>
                    </div>

                    <div data-info-fields>
                        <div class="d-flex align-items-center justify-content-between gap-3 mb-2">
                            <h3 class="h6 mb-0">Papildu info lauki</h3>
                            <button type="button" class="btn btn-outline-primary btn-sm" data-add-info-field>Pievienot</button>
                        </div>
                        <div class="info-fields-builder" data-info-fields-container data-info-field-state='<?= e(json_encode($infoFieldState, JSON_UNESCAPED_UNICODE)) ?>'></div>
                    </div>

                    <div>
                        <label for="join_password" class="form-label">Jauna pievienošanās parole</label>
                        <input type="password" class="form-control" id="join_password" name="join_password" autocomplete="new-password" placeholder="Atstāj tukšu, lai nemainītu">
                    </div>

                    <?php if ($garage['join_password_hash']): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="clear_join_password" name="clear_join_password">
                            <label class="form-check-label" for="clear_join_password">Noņemt pievienošanās paroli</label>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-primary">Saglabāt</button>
                </form>
            </section>
        <?php else: ?>
            <section class="app-card">
                <div class="section-label">Dalībnieks</div>
                <h2 class="h4 mb-3">Tava piekļuve</h2>
                <p class="text-secondary mb-0">Tu vari apskatīt garāžas info un atvērt telpas tieši no navigācijas joslas.</p>
            </section>
        <?php endif; ?>
    </div>
</div>

<?php render_footer(); ?>
