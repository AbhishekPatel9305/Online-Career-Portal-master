<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';
require_once dirname(__DIR__) . '/src/helpers.php';

start_secure_session();
$pdo = get_pdo();
$user = current_user();
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? null)) {
        set_flash('err', 'Security token mismatch. Please try again.');
        header('Location: index.php');
        exit;
    }

    if ($action === 'register') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? 'seeker') === 'employer' ? 'employer' : 'seeker';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            set_flash('err', 'Provide a name, valid email, and password (8+ chars).');
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, email, password_hash, role, created_at) VALUES (:n, :e, :p, :r, :c)'
                );
                $stmt->execute([
                    ':n' => $name,
                    ':e' => $email,
                    ':p' => password_hash($password, PASSWORD_DEFAULT),
                    ':r' => $role,
                    ':c' => gmdate('c'),
                ]);
                $_SESSION['user'] = ['id' => (int) $pdo->lastInsertId(), 'name' => $name, 'email' => $email, 'role' => $role];
                set_flash('ok', 'Account created and signed in.');
            } catch (PDOException) {
                set_flash('err', 'That email is already registered.');
            }
        }
        header('Location: index.php');
        exit;
    }

    if ($action === 'login') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :e LIMIT 1');
        $stmt->execute([':e' => $email]);
        $row = $stmt->fetch();
        if ($row && password_verify($password, $row['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'email' => $row['email'],
                'role' => $row['role'],
            ];
            set_flash('ok', 'Welcome back, ' . $row['name'] . '.');
        } else {
            set_flash('err', 'Invalid email or password.');
        }
        header('Location: index.php');
        exit;
    }

    if ($action === 'post_job' && $user && $user['role'] === 'employer') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $company = trim((string) ($_POST['company'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? 'Remote'));
        $mode = in_array($_POST['work_mode'] ?? '', ['Remote', 'Hybrid', 'Onsite'], true) ? $_POST['work_mode'] : 'Hybrid';
        $type = trim((string) ($_POST['job_type'] ?? 'Full-time'));
        $salary = trim((string) ($_POST['salary_range'] ?? 'Competitive'));
        $desc = trim((string) ($_POST['description'] ?? ''));

        if ($title === '' || $company === '' || $desc === '') {
            set_flash('err', 'Title, company, and description are required.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO jobs (employer_id, title, company, location, work_mode, job_type, salary_range, description, created_at)
                 VALUES (:emp, :t, :co, :loc, :mode, :type, :sal, :desc, :c)'
            );
            $stmt->execute([
                ':emp' => $user['id'],
                ':t' => $title,
                ':co' => $company,
                ':loc' => $location,
                ':mode' => $mode,
                ':type' => $type,
                ':sal' => $salary,
                ':desc' => $desc,
                ':c' => gmdate('c'),
            ]);
            set_flash('ok', 'Job posted live.');
        }
        header('Location: index.php#jobs');
        exit;
    }

    if ($action === 'apply' && $user && $user['role'] === 'seeker') {
        $jobId = (int) ($_POST['job_id'] ?? 0);
        $note = trim((string) ($_POST['cover_note'] ?? ''));
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO applications (job_id, seeker_id, cover_note, status, applied_at) VALUES (:j, :s, :n, :st, :t)'
            );
            $stmt->execute([':j' => $jobId, ':s' => $user['id'], ':n' => $note, ':st' => 'Submitted', ':t' => gmdate('c')]);
            set_flash('ok', 'Application submitted.');
        } catch (PDOException) {
            set_flash('err', 'You already applied to this role.');
        }
        header('Location: index.php#jobs');
        exit;
    }

    if ($action === 'update_status' && $user && $user['role'] === 'employer') {
        $appId = (int) ($_POST['application_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['Submitted', 'Reviewing', 'Shortlisted', 'Rejected'], true)
            ? $_POST['status']
            : 'Reviewing';
        $stmt = $pdo->prepare(
            'UPDATE applications SET status = :st WHERE id = :id AND job_id IN (SELECT id FROM jobs WHERE employer_id = :emp)'
        );
        $stmt->execute([':st' => $status, ':id' => $appId, ':emp' => $user['id']]);
        set_flash('ok', 'Application status updated.');
        header('Location: index.php#dashboard');
        exit;
    }
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

$searchQ = (string) ($_GET['q'] ?? '');
$searchMode = (string) ($_GET['mode'] ?? '');
$jobs = search_jobs($pdo, $searchQ, $searchMode);
$flash = pop_flash();
$csrf = csrf_token();

$myApps = [];
$empApps = [];
if ($user && $user['role'] === 'seeker') {
    $stmt = $pdo->prepare(
        'SELECT a.*, j.title, j.company, j.location FROM applications a JOIN jobs j ON j.id = a.job_id WHERE a.seeker_id = :s ORDER BY a.id DESC'
    );
    $stmt->execute([':s' => $user['id']]);
    $myApps = $stmt->fetchAll();
} elseif ($user && $user['role'] === 'employer') {
    $stmt = $pdo->prepare(
        'SELECT a.*, j.title, u.name AS seeker_name, u.email AS seeker_email
         FROM applications a
         JOIN jobs j ON j.id = a.job_id
         JOIN users u ON u.id = a.seeker_id
         WHERE j.employer_id = :emp ORDER BY a.id DESC'
    );
    $stmt->execute([':emp' => $user['id']]);
    $empApps = $stmt->fetchAll();
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CareerHub — Modern Secure PHP Job Portal</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <header class="topbar">
    <div>
      <h1>CareerHub</h1>
      <p class="sub">PDO + prepared statements · bcrypt auth · CSRF protection · Zero-config SQLite</p>
    </div>
    <div class="nav">
      <?php if ($user): ?>
        <span class="pill"><?= e($user['name']) ?> (<?= e($user['role']) ?>)</span>
        <a class="btn" href="?action=logout">Log out</a>
      <?php else: ?>
        <a class="btn btn-primary" href="#auth">Sign in / Join</a>
      <?php endif; ?>
    </div>
  </header>

  <main class="container">
    <?php if ($flash): ?>
      <div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <section class="panel" id="jobs">
      <div class="row-between">
        <h2>Open Roles (<?= count($jobs) ?>)</h2>
        <form method="get" class="search-form">
          <input name="q" value="<?= e($searchQ) ?>" placeholder="Search title, company, city...">
          <select name="mode">
            <option value="">All modes</option>
            <?php foreach (['Remote', 'Hybrid', 'Onsite'] as $m): ?>
              <option value="<?= e($m) ?>" <?= $searchMode === $m ? 'selected' : '' ?>><?= e($m) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-primary" type="submit">Filter</button>
        </form>
      </div>

      <div class="job-grid">
        <?php foreach ($jobs as $job): ?>
          <article class="card">
            <div class="row-between">
              <h3><?= e($job['title']) ?></h3>
              <span class="pill"><?= e($job['work_mode']) ?></span>
            </div>
            <p class="meta"><?= e($job['company']) ?> · <?= e($job['location']) ?> · <?= e($job['job_type']) ?> · <strong><?= e($job['salary_range']) ?></strong></p>
            <p><?= e($job['description']) ?></p>
            <?php if ($user && $user['role'] === 'seeker'): ?>
              <form method="post" class="inline-form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="apply">
                <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                <input name="cover_note" placeholder="Short note (optional)">
                <button class="btn btn-primary" type="submit">Apply</button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

    <?php if (!$user): ?>
      <section class="grid-2" id="auth">
        <div class="panel">
          <h2>Sign In</h2>
          <form method="post" class="form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="login">
            <input name="email" type="email" placeholder="Email" required>
            <input name="password" type="password" placeholder="Password" required>
            <button class="btn btn-primary" type="submit">Log in</button>
          </form>
          <p class="hint">Demo seeker: <code>seeker@careerhub.local</code> / <code>DemoSeeker!2026</code><br>Demo employer: <code>employer@careerhub.local</code> / <code>DemoEmployer!2026</code></p>
        </div>

        <div class="panel">
          <h2>Create Account</h2>
          <form method="post" class="form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="register">
            <input name="name" placeholder="Full name" required>
            <input name="email" type="email" placeholder="Email" required>
            <input name="password" type="password" minlength="8" placeholder="Password (8+ chars)" required>
            <select name="role">
              <option value="seeker">Job Seeker</option>
              <option value="employer">Employer</option>
            </select>
            <button class="btn btn-primary" type="submit">Register</button>
          </form>
        </div>
      </section>
    <?php elseif ($user['role'] === 'employer'): ?>
      <section class="grid-2" id="dashboard">
        <div class="panel">
          <h2>Post a New Job</h2>
          <form method="post" class="form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="post_job">
            <input name="title" placeholder="Role title" required>
            <input name="company" placeholder="Company" required>
            <input name="location" placeholder="Location" required>
            <select name="work_mode">
              <option>Hybrid</option><option>Remote</option><option>Onsite</option>
            </select>
            <input name="salary_range" placeholder="Salary range">
            <textarea name="description" rows="3" placeholder="Role summary" required></textarea>
            <button class="btn btn-primary" type="submit">Publish Job</button>
          </form>
        </div>

        <div class="panel">
          <h2>Applicant Pipeline (<?= count($empApps) ?>)</h2>
          <?php if (!$empApps): ?>
            <p class="hint">No applicants yet.</p>
          <?php else: foreach ($empApps as $app): ?>
            <div class="card">
              <strong><?= e($app['seeker_name']) ?></strong> → <?= e($app['title']) ?>
              <p class="meta"><?= e($app['seeker_email']) ?> · <?= e($app['cover_note'] ?: 'No note') ?></p>
              <form method="post" class="inline-form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="application_id" value="<?= (int) $app['id'] ?>">
                <select name="status">
                  <?php foreach (['Submitted', 'Reviewing', 'Shortlisted', 'Rejected'] as $st): ?>
                    <option <?= $app['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                  <?php endforeach; ?>
                </select>
                <button class="btn" type="submit">Update</button>
              </form>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </section>
    <?php else: ?>
      <section class="panel" id="dashboard">
        <h2>My Applications (<?= count($myApps) ?>)</h2>
        <?php if (!$myApps): ?>
          <p class="hint">You haven't applied to any roles yet.</p>
        <?php else: foreach ($myApps as $app): ?>
          <div class="card row-between">
            <div>
              <strong><?= e($app['title']) ?></strong>
              <p class="meta"><?= e($app['company']) ?> · <?= e($app['location']) ?></p>
            </div>
            <span class="pill"><?= e($app['status']) ?></span>
          </div>
        <?php endforeach; endif; ?>
      </section>
    <?php endif; ?>
  </main>
</body>
</html>
