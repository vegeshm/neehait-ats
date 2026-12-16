<?php
/**
 * One-time installer.
 *  1. Creates the database tables (runs database/migrations/*.sql, which are re-runnable
 *     and never drop or change existing tables).
 *  2. Creates the first Super Admin account with a password you choose.
 * As soon as any user account exists this page locks itself and only links to the login page.
 */
define('SKIP_INSTALL_CHECK', true);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/auth-layout.php';

function run_sql_file(PDO $pdo, string $file): void
{
    $sql = file_get_contents($file);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (preg_split('/;[ \t]*(?:\r?\n|$)/', $sql) as $stmt) {
        if (trim($stmt) !== '') {
            $pdo->exec($stmt);
        }
    }
}

function db_state(): array
{
    try {
        $pdo = db();
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1049 || str_contains($e->getMessage(), 'Unknown database')) {
            return ['db' => false, 'reason' => 'missing_db'];
        }
        return ['db' => false, 'reason' => 'connect', 'error' => $e->getMessage()];
    }
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $need = ['schema_migrations', 'roles', 'users', 'app_modules', 'role_permissions', 'user_permissions', 'login_history', 'auth_tokens',
             'password_resets', 'activity_logs', 'settings', 'clients', 'requirements', 'candidates', 'submissions', 'submission_history'];
    $missing = array_values(array_diff($need, $tables));
    $applied = in_array('schema_migrations', $tables, true) ? $pdo->query('SELECT migration FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN) : [];
    $files = glob(APP_ROOT . '/database/migrations/*.sql');
    sort($files);
    $pending = array_values(array_filter($files, fn($f) => !in_array(basename($f, '.sql'), $applied, true)));
    $users = in_array('users', $tables, true) ? (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() : 0;
    $other = array_values(array_diff($tables, $need));
    return ['db' => true, 'missing' => $missing, 'pending' => $pending, 'users' => $users, 'other_tables' => $other];
}

$state = db_state();
$error = '';
$errors = [];
$old = ['full_name' => '', 'email' => '', 'username' => 'admin'];

if (is_post()) {
    if (!csrf_valid()) {
        $error = 'Your form expired. Please try again.';
    } elseif (($state['users'] ?? 0) > 0) {
        $error = 'Setup is already complete.';
    } elseif (($_POST['step'] ?? '') === 'create_db' && !$state['db'] && $state['reason'] === 'missing_db') {
        if (!preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
            $error = 'DB_NAME in config/config.php contains unsupported characters.';
        } else {
            try {
                $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                redirect('setup.php');
            } catch (PDOException $e) {
                $error = 'Could not create the database: ' . $e->getMessage();
            }
        }
    } elseif (($_POST['step'] ?? '') === 'migrate' && $state['db']) {
        try {
            foreach ($state['pending'] as $f) {
                run_sql_file(db(), $f);
            }
            redirect('setup.php');
        } catch (PDOException $e) {
            error_log('setup migrate: ' . $e->getMessage());
            $error = 'A migration failed: ' . $e->getMessage();
        }
    } elseif (($_POST['step'] ?? '') === 'admin' && $state['db'] && !$state['missing']) {
        $old = ['full_name' => input('full_name', 150), 'email' => mb_strtolower(input('email', 190)), 'username' => input('username', 60)];
        $p1 = (string) ($_POST['password'] ?? '');
        $p2 = (string) ($_POST['password2'] ?? '');
        if ($old['full_name'] === '') $errors[] = 'Full name is required.';
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $old['username'])) $errors[] = 'Username: 3-60 letters, numbers, dot, dash or underscore.';
        if ($p = password_problem($p1)) $errors[] = $p;
        if ($p1 !== $p2) $errors[] = 'The two passwords do not match.';
        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();
            // Lock: only proceeds if there is still no user at all
            $count = (int) $pdo->query('SELECT COUNT(*) FROM users FOR UPDATE')->fetchColumn();
            $roleId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'admin'")->fetchColumn();
            if ($count === 0 && $roleId) {
                $pdo->prepare("INSERT INTO users (role_id, full_name, email, username, password_hash, status) VALUES (?,?,?,?,?, 'active')")
                    ->execute([$roleId, $old['full_name'], $old['email'], $old['username'], password_hash($p1, PASSWORD_DEFAULT)]);
                $id = (int) $pdo->lastInsertId();
                $pdo->commit();
                log_activity('users', 'add', 'Created the first administrator during setup', $id, $id);
                $user = find_user($id);
                login_user($user);
                record_login($id, $user['username'], true, 'setup');
                redirect('dashboard.php');
            }
            $pdo->rollBack();
            $error = $roleId ? 'Setup is already complete.' : 'The roles table is empty. Run the database step first.';
        }
    }
    $state = db_state();
}

auth_head('Setup', false);
?>
    <h2>Set up Neeha ATS</h2>
    <small>One-time installation. This page locks itself once the first administrator exists.</small>
    <div style="margin-top:22px;display:flex;flex-direction:column;gap:14px">
    <?php if ($error): ?><div class="msg-err" role="alert"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$state['db']): ?>
      <?php if ($state['reason'] === 'missing_db'): ?>
        <div class="notice"><b>Step 1 of 3 · Database</b><br>The database <code><?= e(DB_NAME) ?></code> does not exist yet. Create it here, or in phpMyAdmin (New → <?= e(DB_NAME) ?> → utf8mb4_unicode_ci).</div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="create_db"><button class="primary" type="submit">Create database <?= e(DB_NAME) ?></button></form>
      <?php else: ?>
        <div class="msg-err">Cannot connect to MySQL. Start MySQL in the XAMPP Control Panel and check DB_HOST, DB_USER and DB_PASS in <code>config/config.php</code>.</div>
      <?php endif; ?>

    <?php elseif ($state['users'] > 0): ?>
      <div class="msg-ok">Setup is complete. This page is now locked.</div>
      <?php if ($state['pending']): ?>
        <div class="notice">New migration files are waiting: <?= e(implode(', ', array_map('basename', $state['pending']))) ?>. Import them in phpMyAdmin (they are safe to run on existing data).</div>
      <?php endif; ?>
      <p><a class="primary btnlink" href="<?= e(url('login.php')) ?>">Go to sign in</a></p>

    <?php elseif ($state['missing'] || $state['pending']): ?>
      <div class="notice"><b>Step 2 of 3 · Tables</b><br>
        <?= $state['missing'] ? count($state['missing']) . ' table(s) to create.' : 'Seed data to load.' ?>
        These scripts only add tables and rows; they never drop or change existing tables.
        <?php if ($state['other_tables']): ?><br><br>Existing tables found and left untouched: <?= e(implode(', ', $state['other_tables'])) ?>.<?php endif; ?>
      </div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="migrate"><button class="primary" type="submit">Install database tables</button></form>
      <div class="info">Prefer phpMyAdmin? Import <code>database/migrations/001_core_schema.sql</code> then <code>002_seed_data.sql</code> into <?= e(DB_NAME) ?>, and reload this page.</div>

    <?php else: ?>
      <div class="notice"><b>Step 3 of 3 · First administrator</b><br>Choose the Super Admin login. No default password exists anywhere in the code.</div>
      <?php if ($errors): ?><div class="msg-err" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
      <form method="post" style="margin-top:0">
        <?= csrf_field() ?><input type="hidden" name="step" value="admin">
        <label>Full name<input type="text" name="full_name" value="<?= e($old['full_name']) ?>" required autofocus></label>
        <label>Email<input type="email" name="email" value="<?= e($old['email']) ?>" required></label>
        <label>Username<input type="text" name="username" value="<?= e($old['username']) ?>" required autocomplete="username"></label>
        <?= pw_input('password', 'Password (8+ characters, a letter and a number)', 'new-password') ?>
        <?= pw_input('password2', 'Confirm password', 'new-password') ?>
        <button class="primary" type="submit">Create administrator and sign in</button>
      </form>
    <?php endif; ?>
    </div>
<?php auth_foot();
