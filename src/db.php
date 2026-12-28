<?php
declare(strict_types=1);

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = getenv('CAREERHUB_DSN') ?: '';
    if ($dsn !== '') {
        $user = getenv('CAREERHUB_DB_USER') ?: null;
        $pass = getenv('CAREERHUB_DB_PASS') ?: null;
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return $pdo;
    }

    $dataDir = dirname(__DIR__) . '/data';
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0775, true);
    }
    $dbPath = $dataDir . '/careerhub.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    init_schema_and_seed($pdo);
    return $pdo;
}

function init_schema_and_seed(PDO $pdo): void
{
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL CHECK (role IN ('seeker', 'employer')),
            headline TEXT DEFAULT '',
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS jobs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employer_id INTEGER NOT NULL,
            title TEXT NOT NULL,
            company TEXT NOT NULL,
            location TEXT NOT NULL,
            work_mode TEXT NOT NULL DEFAULT 'Hybrid',
            job_type TEXT NOT NULL DEFAULT 'Full-time',
            salary_range TEXT DEFAULT 'Competitive',
            description TEXT NOT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY (employer_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS applications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            job_id INTEGER NOT NULL,
            seeker_id INTEGER NOT NULL,
            cover_note TEXT DEFAULT '',
            status TEXT NOT NULL DEFAULT 'Submitted',
            applied_at TEXT NOT NULL,
            UNIQUE(job_id, seeker_id),
            FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE,
            FOREIGN KEY (seeker_id) REFERENCES users(id) ON DELETE CASCADE
        );
    SQL);

    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $now = gmdate('c');
    $insUser = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, role, headline, created_at) VALUES (:n, :e, :p, :r, :h, :c)'
    );
    $insUser->execute([
        ':n' => 'Priya Nair',
        ':e' => 'employer@careerhub.local',
        ':p' => password_hash('DemoEmployer!2026', PASSWORD_DEFAULT),
        ':r' => 'employer',
        ':h' => 'Talent Lead · Applied AI Teams',
        ':c' => $now,
    ]);
    $empId = (int) $pdo->lastInsertId();

    $insUser->execute([
        ':n' => 'Aarav Mehta',
        ':e' => 'seeker@careerhub.local',
        ':p' => password_hash('DemoSeeker!2026', PASSWORD_DEFAULT),
        ':r' => 'seeker',
        ':h' => 'B.Tech CSE · Python, ML & Web',
        ':c' => $now,
    ]);

    $insJob = $pdo->prepare(
        'INSERT INTO jobs (employer_id, title, company, location, work_mode, job_type, salary_range, description, created_at)
         VALUES (:emp, :t, :co, :loc, :mode, :type, :sal, :desc, :c)'
    );
    $seedJobs = [
        ['AI / ML Engineer Intern', 'NovaMetrics Labs', 'Bengaluru', 'Hybrid', 'Internship', '₹35k–₹50k/mo', 'Build and evaluate scikit-learn & NLP pipelines with automated pytest CI.'],
        ['NLP Engineer (Multilingual)', 'CivicPulse AI', 'Remote', 'Remote', 'Full-time', '₹12L–₹18L/yr', 'Design sentiment, topic modeling, and LLM summarization workflows for Indian languages.'],
        ['Frontend Engineer (React / TS)', 'LaunchGrid SaaS', 'Hyderabad', 'Hybrid', 'Full-time', '₹10L–₹15L/yr', 'Ship fast, accessible TypeScript dashboards with tight Core Web Vitals budgets.'],
        ['Backend PHP & SQL Developer', 'ScaleStack India', 'Noida', 'Onsite', 'Full-time', '₹8L–₹12L/yr', 'Maintain secure REST APIs, PDO data access layers, and role-based workflows.'],
    ];
    foreach ($seedJobs as $j) {
        $insJob->execute([
            ':emp' => $empId,
            ':t' => $j[0],
            ':co' => $j[1],
            ':loc' => $j[2],
            ':mode' => $j[3],
            ':type' => $j[4],
            ':sal' => $j[5],
            ':desc' => $j[6],
            ':c' => $now,
        ]);
    }
}
