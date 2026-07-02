<?php
require_once __DIR__ . '/functions.php';

if (current_user()) {
    redirect('dashboard.php');
}

$errors = [];
$authMode = ($_GET['mode'] ?? 'login') === 'register' ? 'register' : 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesija beidzās. Atjauno lapu un mēģini vēlreiz.';
    } else {
        $action = $_POST['action'] ?? '';

        try {
            if ($action === 'login') {
                $authMode = 'login';
                $email = strtolower(clean_text($_POST['email'] ?? '', 190));
                $password = (string) ($_POST['password'] ?? '');
                $user = find_user_by_email($email);

                if (!$user || !password_verify($password, $user['password_hash'])) {
                    $errors[] = 'Nepareizs e-pasts vai parole.';
                } else {
                    login_user((int) $user['id']);
                    after_auth_redirect();
                }
            }

            if ($action === 'register') {
                $authMode = 'register';
                $name = clean_text($_POST['name'] ?? '', 100);
                $email = strtolower(clean_text($_POST['email'] ?? '', 190));
                $password = (string) ($_POST['password'] ?? '');
                $passwordRepeat = (string) ($_POST['password_repeat'] ?? '');

                if ($name === '') {
                    $errors[] = 'Ievadi vārdu.';
                }

                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Ievadi derīgu e-pastu.';
                }

                if (strlen($password) < 6) {
                    $errors[] = 'Parolei jābūt vismaz 6 simboliem.';
                }

                if ($password !== $passwordRepeat) {
                    $errors[] = 'Paroles nesakrīt.';
                }

                if (!$errors && find_user_by_email($email)) {
                    $errors[] = 'Profils ar šo e-pastu jau eksistē.';
                }

                if (!$errors) {
                    $userId = register_user($name, $email, $password);
                    login_user($userId);
                    after_auth_redirect();
                }
            }
        } catch (PDOException $exception) {
            $errors[] = 'Neizdevās pieslēgties MySQL datubāzei. Pārbaudi, vai XAMPP MySQL ir palaists.';
        }
    }
}

render_header('Login vai reģistrācija');
?>

<?php if (isset($_GET['invite'])): ?>
    <div class="alert alert-info">Ielogojies vai reģistrējies, lai pievienotos garāžai caur uzaicinājuma linku.</div>
<?php endif; ?>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?>
            <div><?= e($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="auth-shell">
    <section class="app-card auth-card">
        <ul class="nav nav-pills auth-switcher mb-4" id="authTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $authMode === 'login' ? 'active' : '' ?>" id="login-tab" data-bs-toggle="pill" data-bs-target="#loginPanel" type="button" role="tab" aria-controls="loginPanel" aria-selected="<?= $authMode === 'login' ? 'true' : 'false' ?>">Login</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $authMode === 'register' ? 'active' : '' ?>" id="register-tab" data-bs-toggle="pill" data-bs-target="#registerPanel" type="button" role="tab" aria-controls="registerPanel" aria-selected="<?= $authMode === 'register' ? 'true' : 'false' ?>">Reģistrācija</button>
            </li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade <?= $authMode === 'login' ? 'show active' : '' ?>" id="loginPanel" role="tabpanel" aria-labelledby="login-tab" tabindex="0">
                <div class="section-label">Login</div>
                <h1 class="h3 mb-3">Ienākt profilā</h1>
                <form method="post" class="vstack gap-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="login">

                    <div>
                        <label for="login_email" class="form-label">E-pasts</label>
                        <input type="email" class="form-control" id="login_email" name="email" autocomplete="email" required>
                    </div>

                    <div>
                        <label for="login_password" class="form-label">Parole</label>
                        <input type="password" class="form-control" id="login_password" name="password" autocomplete="current-password" required>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Ienākt</button>
                </form>
            </div>

            <div class="tab-pane fade <?= $authMode === 'register' ? 'show active' : '' ?>" id="registerPanel" role="tabpanel" aria-labelledby="register-tab" tabindex="0">
                <div class="section-label">Reģistrācija</div>
                <h2 class="h3 mb-3">Izveidot profilu</h2>
                <form method="post" class="vstack gap-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="register">

                    <div>
                        <label for="name" class="form-label">Vārds</label>
                        <input type="text" class="form-control" id="name" name="name" value="<?= e($_POST['name'] ?? '') ?>" autocomplete="name" required>
                    </div>

                    <div>
                        <label for="register_email" class="form-label">E-pasts</label>
                        <input type="email" class="form-control" id="register_email" name="email" value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email" required>
                    </div>

                    <div>
                        <label for="register_password" class="form-label">Parole</label>
                        <input type="password" class="form-control" id="register_password" name="password" autocomplete="new-password" minlength="6" required>
                    </div>

                    <div>
                        <label for="password_repeat" class="form-label">Atkārtot paroli</label>
                        <input type="password" class="form-control" id="password_repeat" name="password_repeat" autocomplete="new-password" minlength="6" required>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Reģistrēties</button>
                </form>
            </div>
        </div>
    </section>
</div>

<?php render_footer(); ?>
