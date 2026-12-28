<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/db.php';
require_once dirname(__DIR__) . '/src/helpers.php';

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
init_schema_and_seed($pdo);

$all = search_jobs($pdo);
if (count($all) !== 4) {
    fwrite(STDERR, "Expected 4 seeded jobs, got " . count($all) . "\n");
    exit(1);
}

$remote = search_jobs($pdo, '', 'Remote');
if (count($remote) !== 1 || $remote[0]['work_mode'] !== 'Remote') {
    fwrite(STDERR, "Remote filter test failed\n");
    exit(1);
}

$nlp = search_jobs($pdo, 'NLP');
if (count($nlp) < 1) {
    fwrite(STDERR, "Keyword search test failed\n");
    exit(1);
}

$escaped = e('<script>alert(1)</script>');
if (str_contains($escaped, '<script>')) {
    fwrite(STDERR, "XSS escaping test failed\n");
    exit(1);
}

echo "All CareerHub PHP smoke tests passed!\n";
