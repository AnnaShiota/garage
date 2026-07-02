<?php
require_once __DIR__ . '/functions.php';

$user = require_login();
$errors = [];
$messages = [];
$activeProfileModal = null;
$postedRoomCount = max(1, min(20, (int) ($_POST['room_count'] ?? 3)));
$roomState = [];
$infoFieldNames = is_array($_POST['info_field_name'] ?? null) ? $_POST['info_field_name'] : [''];
$infoFieldValues = is_array($_POST['info_field_value'] ?? null) ? $_POST['info_field_value'] : [''];
$infoFieldState = [];

for ($i = 0; $i < $postedRoomCount; $i++) {
    $roomState[] = [
        'name' => $_POST['room_name'][$i] ?? ($i === 0 ? 'Galvenā telpa' : 'Telpa ' . ($i + 1)),
        'description' => $_POST['room_description'][$i] ?? '',
        'capacity' => $_POST['room_capacity'][$i] ?? '1',
    ];
}

for ($i = 0; $i < max(count($infoFieldNames), count($infoFieldValues)); $i++) {
    $infoFieldState[] = [
        'name' => $infoFieldNames[$i] ?? '',
        'value' => $infoFieldValues[$i] ?? '',
    ];
}

if (!$infoFieldState) {
    $infoFieldState[] = ['name' => '', 'value' => ''];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesija beidzās. Atjauno lapu un mēģini vēlreiz.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'create_garage') {
            $activeProfileModal = 'createGarageModal';
            $name = clean_text($_POST['garage_name'] ?? '', 140);
            $description = clean_text($_POST['description'] ?? '', 1400);
            $joinPassword = (string) ($_POST['join_password'] ?? '');
            $roomCount = max(1, min(20, (int) ($_POST['room_count'] ?? 1)));
            $infoFields = normalize_info_fields(
                is_array($_POST['info_field_name'] ?? null) ? $_POST['info_field_name'] : [],
                is_array($_POST['info_field_value'] ?? null) ? $_POST['info_field_value'] : []
            );

            if ($name === '') {
                $errors[] = 'Ievadi garāžas nosaukumu.';
            }

            if ($joinPassword !== '' && strlen($joinPassword) < 4) {
                $errors[] = 'Pievienošanās parolei jābūt vismaz 4 simboliem vai arī atstāj lauku tukšu.';
            }

            $rooms = [];
            for ($i = 0; $i < $roomCount; $i++) {
                $roomName = clean_text($_POST['room_name'][$i] ?? '', 120);
                $rooms[] = [
                    'name' => $roomName !== '' ? $roomName : 'Telpa ' . ($i + 1),
                    'description' => clean_text($_POST['room_description'][$i] ?? '', 900),
                    'capacity' => max(1, min(50, (int) ($_POST['room_capacity'][$i] ?? 1))),
                ];
            }

            if (!$errors) {
                try {
                    $garageId = create_garage([
                        'owner_id' => (int) $user['id'],
                        'name' => $name,
                        'description' => $description,
                        'join_password_hash' => $joinPassword !== '' ? password_hash($joinPassword, PASSWORD_DEFAULT) : null,
                        'info_fields' => $infoFields,
                    ], $rooms);

                    redirect('garage.php?id=' . $garageId . '&created=1');
                } catch (PDOException $exception) {
                    $errors[] = 'Neizdevās izveidot garāžu. Pārbaudi MySQL savienojumu.';
                }
            }
        }

        if ($action === 'update_theme') {
            $activeProfileModal = 'themeModal';
            $primary = sanitize_hex_color($_POST['primary_color'] ?? '', '#254f8f');
            $accent = sanitize_hex_color($_POST['accent_color'] ?? '', '#1f9d76');
            $surface = sanitize_hex_color($_POST['surface_color'] ?? '', '#f6f7f9');

            try {
                update_user_theme((int) $user['id'], $primary, $accent, $surface);
                $user = current_user() ?? $user;
                $messages[] = 'Aplikācijas krāsas saglabātas.';
                $activeProfileModal = null;
            } catch (PDOException $exception) {
                $errors[] = 'Neizdevās saglabāt aplikācijas krāsas.';
            }
        }
    }
}

$ownedGarages = [];
try {
    $ownedGarages = get_owned_garages((int) $user['id']);
} catch (PDOException $exception) {
    $errors[] = 'Neizdevās nolasīt izveidotās garāžas.';
}

render_header('Profils');
$palettes = theme_palettes();
$selectedPalette = selected_palette_key($user);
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
        <div class="section-label">Profils</div>
        <h1><?= e($user['name']) ?></h1>
        <p><?= e($user['email']) ?></p>
    </div>
    <div class="head-actions">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createGarageModal">Jauna garāžas sistēma</button>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#themeModal">Krāsu tēmas</button>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-4">
        <section class="app-card mb-4">
            <div class="section-label">Manas sistēmas</div>
            <h2 class="h4 mb-3">Izveidotās garāžas</h2>

            <?php if (!$ownedGarages): ?>
                <div class="empty-state">Tu vēl neesi izveidojis garāžas sistēmu.</div>
            <?php else: ?>
                <div class="vstack gap-2">
                    <?php foreach ($ownedGarages as $garage): ?>
                        <a class="mini-garage-link" href="garage.php?id=<?= e((string) $garage['id']) ?>">
                            <span><?= e($garage['name']) ?></span>
                            <small>Atvērt</small>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="app-card">
            <div class="section-label">Profila dati</div>
            <h2 class="h4 mb-3">Konts</h2>
            <div class="profile-lines">
                <div>
                    <span>Vārds</span>
                    <strong><?= e($user['name']) ?></strong>
                </div>
                <div>
                    <span>E-pasts</span>
                    <strong><?= e($user['email']) ?></strong>
                </div>
                <div>
                    <span>Izveidots</span>
                    <strong><?= e(format_datetime_lv($user['created_at'])) ?></strong>
                </div>
            </div>
        </section>
    </div>
</div>

<div class="modal fade" id="createGarageModal" tabindex="-1" aria-labelledby="createGarageModalLabel" aria-hidden="true" <?= $activeProfileModal === 'createGarageModal' ? 'data-auto-open-modal' : '' ?>>
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="createGarageModalLabel">Izveidot savu garāžas sistēmu</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Aizvērt"></button>
                </div>
                <div class="modal-body vstack gap-4">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="create_garage">

                    <div class="row g-3">
                        <div class="col-md-7">
                            <label for="garage_name" class="form-label">Garāžas nosaukums</label>
                            <input type="text" class="form-control" id="garage_name" name="garage_name" value="<?= e($_POST['garage_name'] ?? '') ?>" required>
                        </div>
                        <div class="col-md-5">
                            <label for="join_password" class="form-label">Pievienošanās parole</label>
                            <input type="password" class="form-control" id="join_password" name="join_password" autocomplete="new-password" placeholder="Nav obligāta">
                        </div>
                        <div class="col-12">
                            <label for="description" class="form-label">Apraksts par visu garāžu</label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?= e($_POST['description'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-4">
                            <label for="room_count" class="form-label">Telpu daudzums</label>
                            <input type="number" class="form-control" id="room_count" name="room_count" min="1" max="20" value="<?= e((string) $postedRoomCount) ?>" data-room-count required>
                        </div>
                    </div>

                    <div data-info-fields>
                        <div class="d-flex align-items-center justify-content-between gap-3 mb-2">
                            <h3 class="h5 mb-0">Papildu info lauki</h3>
                            <button type="button" class="btn btn-outline-primary btn-sm" data-add-info-field>Pievienot lauku</button>
                        </div>
                        <div class="text-secondary small mb-2">Šie lauki pēc tam rādīsies garāžas Info sadaļā.</div>
                        <div class="info-fields-builder" data-info-fields-container data-info-field-state='<?= e(json_encode($infoFieldState, JSON_UNESCAPED_UNICODE)) ?>'></div>
                    </div>

                    <div>
                        <div class="d-flex align-items-center justify-content-between gap-3 mb-2">
                            <h3 class="h5 mb-0">Telpas</h3>
                            <span class="badge text-bg-light">Nosaukums, apraksts, vietu skaits</span>
                        </div>
                        <div class="rooms-builder" data-rooms-container data-room-state='<?= e(json_encode($roomState, JSON_UNESCAPED_UNICODE)) ?>'></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Aizvērt</button>
                    <button type="submit" class="btn btn-primary">Izveidot garāžu</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="themeModal" tabindex="-1" aria-labelledby="themeModalLabel" aria-hidden="true" <?= $activeProfileModal === 'themeModal' ? 'data-auto-open-modal' : '' ?>>
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <form method="post" data-palette-form>
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="themeModalLabel">Krāsu tēmas</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Aizvērt"></button>
                </div>
                <div class="modal-body vstack gap-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_theme">
                    <input type="hidden" name="primary_color" value="<?= e($user['primary_color'] ?? '#0d47ff') ?>" data-theme-input="primary">
                    <input type="hidden" name="accent_color" value="<?= e($user['accent_color'] ?? '#16c7df') ?>" data-theme-input="accent">
                    <input type="hidden" name="surface_color" value="<?= e($user['surface_color'] ?? '#f3f8ff') ?>" data-theme-input="surface">

                    <div class="palette-grid">
                        <?php foreach ($palettes as $key => $palette): ?>
                            <?php $checked = $key === $selectedPalette; ?>
                            <label class="palette-card <?= $checked ? 'is-selected' : '' ?>" data-theme-palette='<?= e(json_encode($palette, JSON_UNESCAPED_UNICODE)) ?>'>
                                <input type="radio" name="palette_key" value="<?= e($key) ?>" <?= $checked ? 'checked' : '' ?>>
                                <span class="palette-swatch" aria-hidden="true">
                                    <?php foreach ($palette['bands'] as $band): ?>
                                        <span style="background: <?= e($band) ?>"></span>
                                    <?php endforeach; ?>
                                </span>
                                <span class="palette-name"><?= e($palette['name']) ?></span>
                                <span class="palette-description"><?= e($palette['description']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Aizvērt</button>
                    <button type="submit" class="btn btn-primary">Saglabāt krāsas</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php render_footer(); ?>
