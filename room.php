<?php
require_once __DIR__ . '/functions.php';

$user = require_login();
$roomId = (int) ($_GET['id'] ?? 0);
$room = $roomId > 0 ? get_room_for_user($roomId, (int) $user['id']) : null;

if (!$room) {
    redirect('dashboard.php');
}

$isOwner = ($room['role'] ?? '') === 'owner';
$errors = [];
$messages = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesija beidzās. Atjauno lapu un mēģini vēlreiz.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'update_room') {
            if (!$isOwner) {
                $errors[] = 'Tikai īpašnieks var rediģēt telpu.';
            } else {
                $roomName = clean_text($_POST['room_name'] ?? '', 120);
                $roomDescription = clean_text($_POST['room_description'] ?? '', 900);
                $capacity = max(1, min(50, (int) ($_POST['room_capacity'] ?? 1)));

                if ($roomName === '') {
                    $errors[] = 'Telpas nosaukums nevar būt tukšs.';
                }

                if (!$errors) {
                    update_room($roomId, $roomName, $roomDescription, $capacity);
                    $messages[] = 'Telpa saglabāta.';
                }
            }
        }

        if ($action === 'add_occupation') {
            $personName = clean_text($_POST['person_name'] ?? $user['name'], 100);
            $carName = clean_text($_POST['car_name'] ?? '', 140);
            $purpose = clean_text($_POST['purpose'] ?? '', 700);
            $start = normalize_datetime($_POST['start'] ?? '');
            $end = normalize_datetime($_POST['end'] ?? '');

            if ($personName === '') {
                $errors[] = 'Ievadi cilvēka vārdu.';
            }

            if ($carName === '') {
                $errors[] = 'Ievadi mašīnas nosaukumu.';
            }

            if (!$start || !$end || !valid_time_range($start, $end)) {
                $errors[] = 'Ievadi korektu sākuma un beigu laiku.';
            }

            if (!$errors) {
                $status = $isOwner ? 'approved' : 'pending';
                $source = $isOwner ? 'owner' : 'member';
                $stmt = db()->prepare("
                    INSERT INTO occupations (room_id, user_id, person_name, car_name, purpose, start_at, end_at, status, source)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$roomId, (int) $user['id'], $personName, $carName, $purpose, $start, $end, $status, $source]);
                $occupationId = (int) db()->lastInsertId();

                if (!$isOwner && (int) $room['owner_id'] !== (int) $user['id']) {
                    create_notification(
                        (int) $room['owner_id'],
                        (int) $room['garage_id'],
                        'owner',
                        'Jauns okupācijas pieteikums',
                        $personName . ' pieteica "' . $carName . '" telpā "' . $room['name'] . '".',
                        'room.php?id=' . $roomId . '#occupation-' . $occupationId
                    );
                }

                $messages[] = $isOwner ? 'Okupācija pievienota.' : 'Pieteikums nosūtīts apstiprināšanai.';
            }
        }

        if ($action === 'set_status') {
            if (!$isOwner) {
                $errors[] = 'Tikai īpašnieks var mainīt statusu.';
            } else {
                $occupationId = (int) ($_POST['occupation_id'] ?? 0);
                $newStatus = clean_text($_POST['status'] ?? '', 20);
                $allowed = ['pending', 'approved', 'rejected'];

                if (!in_array($newStatus, $allowed, true)) {
                    $errors[] = 'Nederīgs statuss.';
                }

                $stmt = db()->prepare('SELECT * FROM occupations WHERE id = ? AND room_id = ?');
                $stmt->execute([$occupationId, $roomId]);
                $occupation = $stmt->fetch();

                if (!$occupation) {
                    $errors[] = 'Pieteikums nav atrasts.';
                }

                if (!$errors) {
                    $update = db()->prepare('UPDATE occupations SET status = ? WHERE id = ? AND room_id = ?');
                    $update->execute([$newStatus, $occupationId, $roomId]);

                    if (!empty($occupation['user_id']) && (int) $occupation['user_id'] !== (int) $user['id']) {
                        $statusNotification = [
                            'approved' => [
                                'title' => 'Okupācijas pieteikums apstiprināts',
                                'body' => 'Tavs pieteikums mašīnai "' . $occupation['car_name'] . '" telpā "' . $room['name'] . '" ir apstiprināts.',
                            ],
                            'rejected' => [
                                'title' => 'Okupācijas pieteikums noraidīts',
                                'body' => 'Tavs pieteikums mašīnai "' . $occupation['car_name'] . '" telpā "' . $room['name'] . '" ir noraidīts.',
                            ],
                            'pending' => [
                                'title' => 'Okupācijas pieteikums gaida lēmumu',
                                'body' => 'Tavs pieteikums mašīnai "' . $occupation['car_name'] . '" telpā "' . $room['name'] . '" atkal gaida īpašnieka lēmumu.',
                            ],
                        ][$newStatus];

                        create_notification(
                            (int) $occupation['user_id'],
                            (int) $room['garage_id'],
                            'member',
                            $statusNotification['title'],
                            $statusNotification['body'],
                            'room.php?id=' . $roomId . '#occupation-' . $occupationId
                        );
                    }

                    $messages[] = 'Pieteikuma statuss atjaunots.';
                }
            }
        }

        if ($action === 'delete_occupation') {
            if (!$isOwner) {
                $errors[] = 'Tikai īpašnieks var dzēst pieteikumus.';
            } else {
                $occupationId = (int) ($_POST['occupation_id'] ?? 0);
                $stmt = db()->prepare('DELETE FROM occupations WHERE id = ? AND room_id = ?');
                $stmt->execute([$occupationId, $roomId]);
                $messages[] = 'Pieteikums dzēsts.';
            }
        }
    }

    $room = get_room_for_user($roomId, (int) $user['id']) ?? $room;
}

$occupations = get_room_occupations($roomId);
$garageRooms = get_garage_rooms((int) $room['garage_id']);

render_header($room['name'] . ' - ' . $room['garage_name'], $room);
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
        <a class="nav-link" href="garage.php?id=<?= e((string) $room['garage_id']) ?>">Info</a>
        <?php foreach ($garageRooms as $garageRoom): ?>
            <a class="nav-link <?= (int) $garageRoom['id'] === $roomId ? 'active' : '' ?>" href="room.php?id=<?= e((string) $garageRoom['id']) ?>"><?= e($garageRoom['name']) ?></a>
        <?php endforeach; ?>
    </div>
</nav>

<div class="page-head">
    <div>
        <h1><?= e($room['name']) ?></h1>
        <p><?= e($room['description'] ?: 'Apraksts nav pievienots.') ?></p>
    </div>
</div>

<div class="room-action-bar">
    <?php if ($isOwner): ?>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#roomSettingsModal">Iestatījumi</button>
    <?php endif; ?>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#occupationModal">
        <?= $isOwner ? 'Pievienot okupāciju' : 'Pieteikt okupāciju' ?>
    </button>
</div>

<section class="app-card">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div>
            <div class="section-label">Okupācijas sistēma</div>
            <h2 class="h4 mb-0">Pieteikumi un okupētās mašīnas</h2>
        </div>
        <span class="badge text-bg-light"><?= e((string) count($occupations)) ?> ieraksti</span>
    </div>

    <?php if (!$occupations): ?>
        <div class="empty-state">Šai telpai vēl nav pieteikumu.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle app-table">
                <thead>
                <tr>
                    <th>Mašīna</th>
                    <th>Darbība</th>
                    <th>Cilvēks</th>
                    <th>Laiks</th>
                    <th>Ilgums</th>
                    <th>Statuss</th>
                    <?php if ($isOwner): ?>
                        <th class="text-end">Darbības</th>
                    <?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($occupations as $occupation): ?>
                    <tr id="occupation-<?= e((string) $occupation['id']) ?>">
                        <td>
                            <div class="fw-semibold"><?= e($occupation['car_name']) ?></div>
                        </td>
                        <td>
                            <?= e($occupation['purpose'] ?: 'Nav norādīta') ?>
                        </td>
                        <td>
                            <div><?= e($occupation['person_name']) ?></div>
                        </td>
                        <td>
                            <div><?= e(format_datetime_lv($occupation['start_at'])) ?></div>
                            <div class="text-secondary small">līdz <?= e(format_datetime_lv($occupation['end_at'])) ?></div>
                        </td>
                        <td><?= e(duration_label($occupation['start_at'], $occupation['end_at'])) ?></td>
                        <td><span class="badge <?= e(status_badge_class($occupation['status'])) ?>"><?= e(status_label($occupation['status'])) ?></span></td>
                        <?php if ($isOwner): ?>
                            <td>
                                <div class="row-actions">
                                    <?php if ($occupation['status'] !== 'approved'): ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="set_status">
                                            <input type="hidden" name="occupation_id" value="<?= e((string) $occupation['id']) ?>">
                                            <input type="hidden" name="status" value="approved">
                                            <button type="submit" class="btn btn-sm btn-outline-success">Apstiprināt</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($occupation['status'] !== 'rejected'): ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="set_status">
                                            <input type="hidden" name="occupation_id" value="<?= e((string) $occupation['id']) ?>">
                                            <input type="hidden" name="status" value="rejected">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Noraidīt</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" onsubmit="return confirm('Dzēst šo pieteikumu?')">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_occupation">
                                        <input type="hidden" name="occupation_id" value="<?= e((string) $occupation['id']) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Dzēst</button>
                                    </form>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($isOwner): ?>
    <div class="modal fade" id="roomSettingsModal" tabindex="-1" aria-labelledby="roomSettingsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="roomSettingsModalLabel">Telpas iestatījumi</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Aizvērt"></button>
                    </div>
                    <div class="modal-body vstack gap-3">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="update_room">

                        <div>
                            <label for="modal_room_name" class="form-label">Nosaukums</label>
                            <input type="text" class="form-control" id="modal_room_name" name="room_name" value="<?= e($room['name']) ?>" required>
                        </div>
                        <div>
                            <label for="modal_room_capacity" class="form-label">Vietu skaits</label>
                            <input type="number" class="form-control" id="modal_room_capacity" name="room_capacity" min="1" max="50" value="<?= e((string) $room['capacity']) ?>" required>
                        </div>
                        <div>
                            <label for="modal_room_description" class="form-label">Apraksts</label>
                            <textarea class="form-control" id="modal_room_description" name="room_description" rows="4"><?= e($room['description'] ?? '') ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Aizvērt</button>
                        <button type="submit" class="btn btn-primary">Saglabāt telpu</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="modal fade" id="occupationModal" tabindex="-1" aria-labelledby="occupationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="occupationModalLabel"><?= $isOwner ? 'Pievienot okupāciju' : 'Pieteikt okupāciju' ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Aizvērt"></button>
                </div>
                <div class="modal-body vstack gap-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="add_occupation">

                    <div>
                        <label for="modal_person_name" class="form-label">Cilvēks</label>
                        <input type="text" class="form-control" id="modal_person_name" name="person_name" value="<?= e($_POST['person_name'] ?? $user['name']) ?>" required>
                    </div>
                    <div>
                        <label for="modal_car_name" class="form-label">Okupētās mašīnas nosaukums</label>
                        <input type="text" class="form-control" id="modal_car_name" name="car_name" value="<?= e($_POST['car_name'] ?? '') ?>" required>
                    </div>
                    <div>
                        <label for="modal_purpose" class="form-label">Ko darīs okupācijas laikā</label>
                        <textarea class="form-control" id="modal_purpose" name="purpose" rows="3"><?= e($_POST['purpose'] ?? '') ?></textarea>
                    </div>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label for="modal_start" class="form-label">No</label>
                            <input type="datetime-local" class="form-control" id="modal_start" name="start" value="<?= e($_POST['start'] ?? '') ?>" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="modal_end" class="form-label">Līdz</label>
                            <input type="datetime-local" class="form-control" id="modal_end" name="end" value="<?= e($_POST['end'] ?? '') ?>" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Aizvērt</button>
                    <button type="submit" class="btn btn-primary"><?= $isOwner ? 'Pievienot' : 'Nosūtīt pieteikumu' ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php render_footer(); ?>
