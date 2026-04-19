<?php
require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/db.php';

$historyRows = [];
$dbError = '';

if (isset($_GET['view'])) {
    $id = (int) $_GET['view'];

    try {
        $connection = getDatabaseConnection();
        $stmt = $connection->prepare('SELECT file_names_json, file_count, top_topic, notice_text, analysis_json FROM analysis_history WHERE id = ? LIMIT 1');

        if ($stmt) {
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $stmt->close();
            $connection->close();

            if ($row) {
                $_SESSION['analysis_result'] = [
                    'file_names' => json_decode((string) $row['file_names_json'], true) ?: [],
                    'file_count' => (int) ($row['file_count'] ?? 0),
                    'analysis' => json_decode((string) $row['analysis_json'], true) ?: [],
                    'notice' => (string) ($row['notice_text'] ?? ''),
                    'summary' => [
                        'top_topic' => (string) ($row['top_topic'] ?? ''),
                    ],
                ];

                header('Location: result.php');
                exit;
            }
        }
    } catch (Throwable $exception) {
        $dbError = $exception->getMessage();
    }
}

try {
    $connection = getDatabaseConnection();
    $query = $connection->query('SELECT id, file_names_json, file_count, top_topic, used_backup, notice_text, created_at FROM analysis_history ORDER BY id DESC');

    if ($query) {
        while ($row = $query->fetch_assoc()) {
            $historyRows[] = $row;
        }
        $query->free();
    }

    $connection->close();
} catch (Throwable $exception) {
    $dbError = $exception->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LastDay AI | History</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="app-shell">
    <aside class="sidebar">
        <div class="brand-block">
            <div class="brand-mark">L</div>
            <div>
                <p class="brand-kicker">Exam Pattern Tool</p>
                <h1 class="brand-name">LastDay AI</h1>
            </div>
        </div>

        <nav class="sidebar-nav">
            <a class="nav-link" href="index.php">Analyze Papers</a>
            <a class="nav-link" href="result.php">View Result</a>
            <a class="nav-link active" href="history.php">History</a>
        </nav>

        <div class="sidebar-note">
            <h2>Saved runs</h2>
            <p>Open any previous analysis and continue from the same result page during your presentation.</p>
        </div>
    </aside>

    <main class="main-panel">
        <header class="hero-card compact-hero">
            <div class="hero-copy">
                <p class="eyebrow">ANALYSIS HISTORY</p>
                <h2>Previously generated exam analysis</h2>
                <p class="hero-text">Every run is stored with the full result so you can reopen it instantly.</p>
            </div>
            <div class="hero-actions">
                <a href="index.php" class="secondary-button">New Analysis</a>
            </div>
        </header>

        <?php if ($dbError !== ''): ?>
            <div class="info-banner warning-banner">
                <?php echo htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <section class="history-grid">
            <?php foreach ($historyRows as $row): ?>
                <?php $files = json_decode((string) $row['file_names_json'], true) ?: []; ?>
                <article class="panel history-card">
                    <div class="history-card-top">
                        <span class="history-date"><?php echo htmlspecialchars((string) ($row['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="history-badge"><?php echo !empty($row['used_backup']) ? 'Cached' : 'Fresh'; ?></span>
                    </div>
                    <h3><?php echo htmlspecialchars((string) ($row['top_topic'] ?? 'No topic'), ENT_QUOTES, 'UTF-8'); ?></h3>
                    <p class="history-meta"><?php echo (int) ($row['file_count'] ?? 0); ?> papers</p>
                    <p class="history-files"><?php echo htmlspecialchars(implode(', ', $files), ENT_QUOTES, 'UTF-8'); ?></p>
                    <a class="primary-button inline-button" href="history.php?view=<?php echo (int) ($row['id'] ?? 0); ?>">Open Result</a>
                </article>
            <?php endforeach; ?>
        </section>
    </main>
</body>
</html>
