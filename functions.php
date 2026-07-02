<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Riga');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const DB_HOST = '127.0.0.1';
const DB_NAME = 'garage_sitem';
const DB_USER = 'root';
const DB_PASS = '';
const DB_CHARSET = 'utf8mb4';

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $pdo = connect_db(true);
    } catch (PDOException $exception) {
        if ((int) $exception->getCode() !== 1049) {
            throw $exception;
        }

        $server = connect_db(false);
        $server->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = connect_db(true);
    }

    ensure_schema($pdo);
    return $pdo;
}

function connect_db(bool $withDatabase): PDO
{
    $dsn = 'mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET;

    if ($withDatabase) {
        $dsn .= ';dbname=' . DB_NAME;
    }

    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function ensure_schema(PDO $pdo): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            primary_color CHAR(7) NOT NULL DEFAULT '#0d47ff',
            accent_color CHAR(7) NOT NULL DEFAULT '#16c7df',
            surface_color CHAR(7) NOT NULL DEFAULT '#f3f8ff',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    ensure_column($pdo, 'users', 'primary_color', "ALTER TABLE users ADD COLUMN primary_color CHAR(7) NOT NULL DEFAULT '#0d47ff' AFTER password_hash");
    ensure_column($pdo, 'users', 'accent_color', "ALTER TABLE users ADD COLUMN accent_color CHAR(7) NOT NULL DEFAULT '#16c7df' AFTER primary_color");
    ensure_column($pdo, 'users', 'surface_color', "ALTER TABLE users ADD COLUMN surface_color CHAR(7) NOT NULL DEFAULT '#f3f8ff' AFTER accent_color");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS garages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            owner_id INT UNSIGNED NOT NULL,
            name VARCHAR(140) NOT NULL,
            description TEXT NULL,
            primary_color CHAR(7) NOT NULL DEFAULT '#254f8f',
            accent_color CHAR(7) NOT NULL DEFAULT '#1f9d76',
            surface_color CHAR(7) NOT NULL DEFAULT '#f6f7f9',
            invite_token CHAR(32) NOT NULL UNIQUE,
            join_password_hash VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_garages_owner (owner_id),
            CONSTRAINT fk_garages_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS garage_members (
            garage_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            role ENUM('owner', 'member') NOT NULL DEFAULT 'member',
            joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (garage_id, user_id),
            INDEX idx_garage_members_user (user_id),
            CONSTRAINT fk_garage_members_garage FOREIGN KEY (garage_id) REFERENCES garages(id) ON DELETE CASCADE,
            CONSTRAINT fk_garage_members_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rooms (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            garage_id INT UNSIGNED NOT NULL,
            name VARCHAR(120) NOT NULL,
            description TEXT NULL,
            capacity INT UNSIGNED NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_rooms_garage (garage_id),
            CONSTRAINT fk_rooms_garage FOREIGN KEY (garage_id) REFERENCES garages(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS garage_info_fields (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            garage_id INT UNSIGNED NOT NULL,
            field_name VARCHAR(120) NOT NULL,
            field_value TEXT NULL,
            sort_order INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_garage_info_fields_garage (garage_id, sort_order),
            CONSTRAINT fk_garage_info_fields_garage FOREIGN KEY (garage_id) REFERENCES garages(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS occupations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            room_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            person_name VARCHAR(100) NOT NULL,
            car_name VARCHAR(140) NOT NULL,
            purpose TEXT NULL,
            start_at DATETIME NOT NULL,
            end_at DATETIME NOT NULL,
            status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
            source ENUM('member', 'owner') NOT NULL DEFAULT 'member',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_occupations_room_time (room_id, start_at, end_at),
            INDEX idx_occupations_user (user_id),
            CONSTRAINT fk_occupations_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
            CONSTRAINT fk_occupations_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notifications (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            garage_id INT UNSIGNED NULL,
            audience_role ENUM('owner', 'member') NOT NULL DEFAULT 'member',
            title VARCHAR(160) NOT NULL,
            body TEXT NULL,
            url VARCHAR(255) NULL,
            read_at DATETIME NULL,
            browser_sent_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_notifications_user_read (user_id, read_at, created_at),
            INDEX idx_notifications_browser (user_id, browser_sent_at, created_at),
            INDEX idx_notifications_garage (garage_id),
            CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_notifications_garage FOREIGN KEY (garage_id) REFERENCES garages(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $done = true;
}

function ensure_column(PDO $pdo, string $table, string $column, string $alterSql): void
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);

    if ((int) $stmt->fetchColumn() === 0) {
        $pdo->exec($alterSql);
    }
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function clean_text($value, int $max = 1000): string
{
    $value = trim((string) $value);
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';
    return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
}

function sanitize_hex_color($value, string $fallback): string
{
    $value = trim((string) $value);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $fallback;
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare('SELECT id, name, email, primary_color, accent_color, surface_color, created_at FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    return $user ?: null;
}

function require_login(): array
{
    $user = current_user();

    if (!$user) {
        redirect('index.php');
    }

    return $user;
}

function login_user(int $userId): void
{
    $_SESSION['user_id'] = $userId;
}

function after_auth_redirect(): void
{
    if (!empty($_SESSION['pending_invite_token'])) {
        $token = $_SESSION['pending_invite_token'];
        unset($_SESSION['pending_invite_token']);
        redirect('invite.php?token=' . urlencode((string) $token));
    }

    redirect('dashboard.php');
}

function register_user(string $name, string $email, string $password): int
{
    $defaultTheme = theme_palettes()['blue'];
    $stmt = db()->prepare('INSERT INTO users (name, email, password_hash, primary_color, accent_color, surface_color) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $name,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        $defaultTheme['primary'],
        $defaultTheme['accent'],
        $defaultTheme['surface'],
    ]);

    return (int) db()->lastInsertId();
}

function find_user_by_email(string $email): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    return $user ?: null;
}

function get_user_garages(int $userId): array
{
    $stmt = db()->prepare("
        SELECT g.*, gm.role, gm.joined_at, u.name AS owner_name,
               COUNT(DISTINCT r.id) AS room_count,
               COUNT(DISTINCT o.id) AS occupation_count
        FROM garage_members gm
        INNER JOIN garages g ON g.id = gm.garage_id
        INNER JOIN users u ON u.id = g.owner_id
        LEFT JOIN rooms r ON r.garage_id = g.id
        LEFT JOIN occupations o ON o.room_id = r.id AND o.status = 'approved'
        WHERE gm.user_id = ?
        GROUP BY g.id, gm.role, gm.joined_at, u.name
        ORDER BY gm.joined_at DESC
    ");
    $stmt->execute([$userId]);

    return $stmt->fetchAll();
}

function get_owned_garages(int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM garages WHERE owner_id = ? ORDER BY created_at DESC');
    $stmt->execute([$userId]);

    return $stmt->fetchAll();
}

function get_garage_for_user(int $garageId, int $userId): ?array
{
    $stmt = db()->prepare("
        SELECT g.*, gm.role, u.name AS owner_name, u.email AS owner_email
        FROM garages g
        INNER JOIN garage_members gm ON gm.garage_id = g.id AND gm.user_id = ?
        INNER JOIN users u ON u.id = g.owner_id
        WHERE g.id = ?
    ");
    $stmt->execute([$userId, $garageId]);
    $garage = $stmt->fetch();

    return $garage ?: null;
}

function get_garage_by_invite(string $token): ?array
{
    $stmt = db()->prepare("
        SELECT g.*, u.name AS owner_name
        FROM garages g
        INNER JOIN users u ON u.id = g.owner_id
        WHERE g.invite_token = ?
    ");
    $stmt->execute([$token]);
    $garage = $stmt->fetch();

    return $garage ?: null;
}

function is_garage_member(int $garageId, int $userId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM garage_members WHERE garage_id = ? AND user_id = ?');
    $stmt->execute([$garageId, $userId]);

    return (bool) $stmt->fetchColumn();
}

function get_garage_rooms(int $garageId): array
{
    $stmt = db()->prepare("
        SELECT r.*,
               SUM(CASE WHEN o.status = 'approved' THEN 1 ELSE 0 END) AS approved_count,
               SUM(CASE WHEN o.status = 'pending' THEN 1 ELSE 0 END) AS pending_count
        FROM rooms r
        LEFT JOIN occupations o ON o.room_id = r.id
        WHERE r.garage_id = ?
        GROUP BY r.id
        ORDER BY r.id ASC
    ");
    $stmt->execute([$garageId]);

    return $stmt->fetchAll();
}

function get_garage_info_fields(int $garageId): array
{
    $stmt = db()->prepare('SELECT * FROM garage_info_fields WHERE garage_id = ? ORDER BY sort_order ASC, id ASC');
    $stmt->execute([$garageId]);

    return $stmt->fetchAll();
}

function normalize_info_fields(array $names, array $values): array
{
    $fields = [];
    $count = max(count($names), count($values));

    for ($i = 0; $i < $count; $i++) {
        $name = clean_text($names[$i] ?? '', 120);
        $value = clean_text($values[$i] ?? '', 1200);

        if ($name === '' && $value === '') {
            continue;
        }

        if ($name === '') {
            $name = 'Papildu informācija';
        }

        $fields[] = [
            'name' => $name,
            'value' => $value,
        ];
    }

    return $fields;
}

function replace_garage_info_fields(int $garageId, array $fields): void
{
    $pdo = db();
    $delete = $pdo->prepare('DELETE FROM garage_info_fields WHERE garage_id = ?');
    $delete->execute([$garageId]);

    if (!$fields) {
        return;
    }

    $insert = $pdo->prepare('INSERT INTO garage_info_fields (garage_id, field_name, field_value, sort_order) VALUES (?, ?, ?, ?)');
    foreach (array_values($fields) as $index => $field) {
        $insert->execute([$garageId, $field['name'], $field['value'], $index]);
    }
}

function get_room_for_user(int $roomId, int $userId): ?array
{
    $stmt = db()->prepare("
        SELECT r.*, g.name AS garage_name, g.description AS garage_description,
               g.primary_color, g.accent_color, g.surface_color, g.owner_id,
               g.invite_token, gm.role, u.name AS owner_name
        FROM rooms r
        INNER JOIN garages g ON g.id = r.garage_id
        INNER JOIN garage_members gm ON gm.garage_id = g.id AND gm.user_id = ?
        INNER JOIN users u ON u.id = g.owner_id
        WHERE r.id = ?
    ");
    $stmt->execute([$userId, $roomId]);
    $room = $stmt->fetch();

    return $room ?: null;
}

function get_room_occupations(int $roomId): array
{
    $stmt = db()->prepare("
        SELECT o.*, u.name AS account_name
        FROM occupations o
        LEFT JOIN users u ON u.id = o.user_id
        WHERE o.room_id = ?
        ORDER BY o.start_at ASC
    ");
    $stmt->execute([$roomId]);

    return $stmt->fetchAll();
}

function create_garage(array $data, array $rooms): int
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare("
            INSERT INTO garages (owner_id, name, description, invite_token, join_password_hash)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['owner_id'],
            $data['name'],
            $data['description'],
            bin2hex(random_bytes(16)),
            $data['join_password_hash'],
        ]);

        $garageId = (int) $pdo->lastInsertId();

        $memberStmt = $pdo->prepare('INSERT INTO garage_members (garage_id, user_id, role) VALUES (?, ?, ?)');
        $memberStmt->execute([$garageId, $data['owner_id'], 'owner']);

        $roomStmt = $pdo->prepare('INSERT INTO rooms (garage_id, name, description, capacity) VALUES (?, ?, ?, ?)');
        foreach ($rooms as $room) {
            $roomStmt->execute([$garageId, $room['name'], $room['description'], $room['capacity']]);
        }

        if (!empty($data['info_fields'])) {
            $fieldStmt = $pdo->prepare('INSERT INTO garage_info_fields (garage_id, field_name, field_value, sort_order) VALUES (?, ?, ?, ?)');
            foreach (array_values($data['info_fields']) as $index => $field) {
                $fieldStmt->execute([$garageId, $field['name'], $field['value'], $index]);
            }
        }

        $pdo->commit();
        return $garageId;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function add_member_to_garage(int $garageId, int $userId): void
{
    $stmt = db()->prepare('INSERT IGNORE INTO garage_members (garage_id, user_id, role) VALUES (?, ?, ?)');
    $stmt->execute([$garageId, $userId, 'member']);
}

function create_notification(
    int $userId,
    ?int $garageId,
    string $audienceRole,
    string $title,
    string $body,
    string $url
): void {
    if ($userId <= 0) {
        return;
    }

    $audienceRole = in_array($audienceRole, ['owner', 'member'], true) ? $audienceRole : 'member';

    $stmt = db()->prepare("
        INSERT INTO notifications (user_id, garage_id, audience_role, title, body, url)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $userId,
        $garageId,
        $audienceRole,
        clean_text($title, 160),
        clean_text($body, 1200),
        clean_text($url, 255),
    ]);
}

function count_unread_notifications(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
    $stmt->execute([$userId]);

    return (int) $stmt->fetchColumn();
}

function get_user_notifications(int $userId, int $limit = 40): array
{
    $limit = max(1, min(100, $limit));
    $stmt = db()->prepare("
        SELECT n.*, g.name AS garage_name
        FROM notifications n
        LEFT JOIN garages g ON g.id = n.garage_id
        WHERE n.user_id = ?
        ORDER BY n.created_at DESC
        LIMIT $limit
    ");
    $stmt->execute([$userId]);

    return $stmt->fetchAll();
}

function get_unsent_browser_notifications(int $userId, int $limit = 5): array
{
    $limit = max(1, min(20, $limit));
    $stmt = db()->prepare("
        SELECT id, title, body, url, created_at
        FROM notifications
        WHERE user_id = ?
          AND browser_sent_at IS NULL
        ORDER BY created_at ASC
        LIMIT $limit
    ");
    $stmt->execute([$userId]);

    return $stmt->fetchAll();
}

function mark_browser_notifications_sent(int $userId, array $notificationIds): void
{
    $notificationIds = array_values(array_filter(array_map('intval', $notificationIds), static fn($id) => $id > 0));

    if (!$notificationIds) {
        return;
    }

    $placeholders = implode(',', array_fill(0, count($notificationIds), '?'));
    $stmt = db()->prepare("
        UPDATE notifications
        SET browser_sent_at = NOW()
        WHERE user_id = ?
          AND id IN ($placeholders)
    ");
    $stmt->execute(array_merge([$userId], $notificationIds));
}

function mark_notifications_read(int $userId): void
{
    $stmt = db()->prepare('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL');
    $stmt->execute([$userId]);
}

function update_garage_settings(int $garageId, array $data): void
{
    $stmt = db()->prepare("
        UPDATE garages
        SET name = ?, description = ?, join_password_hash = ?
        WHERE id = ?
    ");
    $stmt->execute([
        $data['name'],
        $data['description'],
        $data['join_password_hash'],
        $garageId,
    ]);

    replace_garage_info_fields($garageId, $data['info_fields'] ?? []);
}

function update_user_theme(int $userId, string $primary, string $accent, string $surface): void
{
    $stmt = db()->prepare('UPDATE users SET primary_color = ?, accent_color = ?, surface_color = ? WHERE id = ?');
    $stmt->execute([
        sanitize_hex_color($primary, '#254f8f'),
        sanitize_hex_color($accent, '#1f9d76'),
        sanitize_hex_color($surface, '#f6f7f9'),
        $userId,
    ]);
}

function theme_palettes(): array
{
    return [
        'blue' => [
            'name' => 'Zils',
            'description' => 'Stabilitāte, drošība un mierīgs darba ritms.',
            'primary' => '#0d47ff',
            'accent' => '#16c7df',
            'surface' => '#f3f8ff',
            'bands' => ['#12f1dc', '#16c7df', '#139be8', '#0d47ff'],
        ],
        'green' => [
            'name' => 'Zaļš',
            'description' => 'Kārtība, praktiskums un mierīga garāžas vide.',
            'primary' => '#2f8f35',
            'accent' => '#7bc943',
            'surface' => '#f3f8ef',
            'bands' => ['#efff2f', '#7bc943', '#4fb233', '#2f8f35'],
        ],
        'yellow' => [
            'name' => 'Dzeltens',
            'description' => 'Enerģija, optimisms un ātra pārskatāmība.',
            'primary' => '#f2a900',
            'accent' => '#ffde00',
            'surface' => '#fff9df',
            'bands' => ['#efff2f', '#ffde00', '#ffc400', '#f2a900'],
        ],
        'orange' => [
            'name' => 'Oranžs',
            'description' => 'Siltums, aktivitāte un draudzīga sajūta.',
            'primary' => '#ff5b0a',
            'accent' => '#ffa600',
            'surface' => '#fff3e8',
            'bands' => ['#ffa600', '#ff9b13', '#ff7b19', '#ff5b0a'],
        ],
        'red' => [
            'name' => 'Sarkans',
            'description' => 'Jauda, steidzamība un izteikti akcenti.',
            'primary' => '#b11218',
            'accent' => '#ff2f36',
            'surface' => '#fff0f1',
            'bands' => ['#ff555d', '#ff2f36', '#d8171f', '#9e1015'],
        ],
        'pink' => [
            'name' => 'Rozā',
            'description' => 'Vieglums, radošums un maigāks interfeiss.',
            'primary' => '#e85f7e',
            'accent' => '#f7aeb3',
            'surface' => '#fff2f5',
            'bands' => ['#f7aeb3', '#dc8588', '#db5c70', '#f26b8b'],
        ],
        'purple' => [
            'name' => 'Violets',
            'description' => 'Radošums, dziļums un izteiksmīgs profils.',
            'primary' => '#8d3a78',
            'accent' => '#d47aab',
            'surface' => '#fbf1f7',
            'bands' => ['#8d3a78', '#9f6296', '#d47aab', '#ffa3b3'],
        ],
        'maroon' => [
            'name' => 'Bordo',
            'description' => 'Kontrasts, elegance un spēcīga identitāte.',
            'primary' => '#5b0034',
            'accent' => '#e32682',
            'surface' => '#fbf0f6',
            'bands' => ['#5b0034', '#99105b', '#c01772', '#e32682'],
        ],
        'gray' => [
            'name' => 'Pelēks',
            'description' => 'Neitrāls, tehnisks un mierīgs darba panelis.',
            'primary' => '#42485f',
            'accent' => '#778099',
            'surface' => '#f4f5f7',
            'bands' => ['#42485f', '#515a78', '#65708f', '#778099'],
        ],
    ];
}

function selected_palette_key(array $user): string
{
    foreach (theme_palettes() as $key => $palette) {
        if (
            strcasecmp((string) ($user['primary_color'] ?? ''), $palette['primary']) === 0
            && strcasecmp((string) ($user['accent_color'] ?? ''), $palette['accent']) === 0
            && strcasecmp((string) ($user['surface_color'] ?? ''), $palette['surface']) === 0
        ) {
            return $key;
        }
    }

    return 'blue';
}

function add_room(int $garageId, string $name, string $description, int $capacity): int
{
    $stmt = db()->prepare('INSERT INTO rooms (garage_id, name, description, capacity) VALUES (?, ?, ?, ?)');
    $stmt->execute([$garageId, $name, $description, $capacity]);

    return (int) db()->lastInsertId();
}

function update_room(int $roomId, string $name, string $description, int $capacity): void
{
    $stmt = db()->prepare('UPDATE rooms SET name = ?, description = ?, capacity = ? WHERE id = ?');
    $stmt->execute([$name, $description, $capacity, $roomId]);
}

function regenerate_invite_token(int $garageId): string
{
    $token = bin2hex(random_bytes(16));
    $stmt = db()->prepare('UPDATE garages SET invite_token = ? WHERE id = ?');
    $stmt->execute([$token, $garageId]);

    return $token;
}

function normalize_datetime($value): ?string
{
    $value = trim((string) $value);

    if ($value === '') {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    $errors = DateTimeImmutable::getLastErrors();

    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        return null;
    }

    return $date->format('Y-m-d H:i:00');
}

function datetime_local_value(?string $value): string
{
    if (!$value || strtotime($value) === false) {
        return '';
    }

    return date('Y-m-d\TH:i', strtotime($value));
}

function valid_time_range(string $start, string $end): bool
{
    return strtotime($end) !== false && strtotime($start) !== false && strtotime($end) > strtotime($start);
}

function has_time_conflict(int $roomId, string $start, string $end, ?int $ignoreOccupationId = null): bool
{
    $roomStmt = db()->prepare('SELECT capacity FROM rooms WHERE id = ?');
    $roomStmt->execute([$roomId]);
    $capacity = max(1, (int) $roomStmt->fetchColumn());

    $sql = "
        SELECT COUNT(*)
        FROM occupations
        WHERE room_id = ?
          AND status = 'approved'
          AND start_at < ?
          AND end_at > ?
    ";
    $params = [$roomId, $end, $start];

    if ($ignoreOccupationId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $ignoreOccupationId;
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn() >= $capacity;
}

function format_datetime_lv(?string $value): string
{
    if (!$value || strtotime($value) === false) {
        return '-';
    }

    return date('d.m.Y H:i', strtotime($value));
}

function duration_label(?string $start, ?string $end): string
{
    if (!$start || !$end || strtotime($start) === false || strtotime($end) === false) {
        return '-';
    }

    $minutes = max(0, (int) floor((strtotime($end) - strtotime($start)) / 60));
    $days = intdiv($minutes, 1440);
    $hours = intdiv($minutes % 1440, 60);
    $mins = $minutes % 60;
    $parts = [];

    if ($days > 0) {
        $parts[] = $days . ' d';
    }

    if ($hours > 0) {
        $parts[] = $hours . ' h';
    }

    if ($mins > 0 || !$parts) {
        $parts[] = $mins . ' min';
    }

    return implode(' ', $parts);
}

function status_label(string $status): string
{
    return [
        'pending' => 'Gaida apstiprinājumu',
        'approved' => 'Apstiprināts',
        'rejected' => 'Noraidīts',
    ][$status] ?? $status;
}

function status_badge_class(string $status): string
{
    return [
        'pending' => 'text-bg-warning',
        'approved' => 'text-bg-success',
        'rejected' => 'text-bg-secondary',
    ][$status] ?? 'text-bg-light';
}

function theme_vars(?array $theme = null): string
{
    $primary = sanitize_hex_color($theme['primary_color'] ?? '#0d47ff', '#0d47ff');
    $accent = sanitize_hex_color($theme['accent_color'] ?? '#16c7df', '#16c7df');
    $surface = sanitize_hex_color($theme['surface_color'] ?? '#f3f8ff', '#f3f8ff');

    return '--app-primary:' . $primary . ';--app-accent:' . $accent . ';--app-surface:' . $surface . ';';
}

function app_url(string $path = ''): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = ($base === '/' || $base === '.') ? '' : rtrim($base, '/');

    if ($base !== '') {
        $segments = array_map('rawurlencode', array_filter(explode('/', trim($base, '/')), 'strlen'));
        $base = '/' . implode('/', $segments);
    }

    $path = ltrim($path, '/');

    return $scheme . '://' . $host . $base . ($path ? '/' . $path : '');
}

function invite_url(array $garage): string
{
    return app_url('invite.php?token=' . urlencode($garage['invite_token'] ?? ''));
}

function render_header(string $title, ?array $garage = null): void
{
    $user = current_user();
    $theme = $user ?: $garage;
    $themeColor = sanitize_hex_color($theme['primary_color'] ?? '#0d47ff', '#0d47ff');
    $unreadNotifications = $user ? count_unread_notifications((int) $user['id']) : 0;
    ?>
    <!doctype html>
    <html lang="lv">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="<?= e($themeColor) ?>">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="Garāžas sistēma">
        <title><?= e($title) ?></title>
        <link rel="icon" href="assets/icon.svg" type="image/svg+xml">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="assets/style.css" rel="stylesheet">
    </head>
    <body style="<?= e(theme_vars($theme)) ?>">
    <nav class="navbar navbar-expand-lg app-navbar">
        <div class="container">
            <a class="navbar-brand fw-semibold" href="<?= $user ? 'dashboard.php' : 'index.php' ?>">Garāžas sistēma</a>
            <?php if ($user): ?>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Atvērt izvēlni">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="mainNav">
                    <div class="navbar-nav ms-auto gap-lg-2">
                        <a class="nav-link" href="dashboard.php">Manas garāžas</a>
                        <a class="nav-link notification-nav-link" href="notifications.php">
                            Paziņojumi
                            <span class="notification-badge <?= $unreadNotifications > 0 ? '' : 'd-none' ?>" data-notification-count><?= e((string) $unreadNotifications) ?></span>
                        </a>
                        <a class="nav-link" href="profile.php">Profils</a>
                        <a class="nav-link" href="logout.php">Iziet</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </nav>
    <main class="container py-4">
    <?php
}

function render_footer(): void
{
    ?>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/app.js"></script>
    </body>
    </html>
    <?php
}
