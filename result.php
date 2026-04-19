<?php
require_once __DIR__ . '/session_bootstrap.php';

$result = $_SESSION['analysis_result'] ?? null;

if (!is_array($result) || !isset($result['analysis']) || !is_array($result['analysis'])) {
    header('Location: index.php');
    exit;
}

$analysis = $result['analysis'];
$summary = $analysis['summary'] ?? [];
$repeatedQuestions = $analysis['repeated_questions'] ?? [];
$newQuestions = $analysis['new_questions'] ?? [];
$yearDistribution = $analysis['year_distribution'] ?? [];
$clusters = $analysis['concept_clusters'] ?? [];
$studentHelp = $analysis['student_help'] ?? [];
$examStrategy = $analysis['exam_strategy'] ?? [];
$notice = trim((string) ($result['notice'] ?? ''));
$paperCount = (int) ($result['file_count'] ?? 0);
$fileNames = $result['file_names'] ?? [];

function renderYears(array $years): string
{
    return implode(', ', array_map('intval', $years));
}

function renderQuestionMeta(array $question): string
{
    $years = renderYears($question['years_asked'] ?? []);
    $marks = htmlspecialchars((string) ($question['marks'] ?? ''), ENT_QUOTES, 'UTF-8');
    $frequency = (int) ($question['frequency'] ?? 0);
    $repeatLabel = $frequency > 1 ? "Repeated {$frequency} times" : 'New';
    $recent = !empty($question['is_recent']) ? ' <span class="recent-tag">Recent</span>' : '';

    return '&rarr; (' . htmlspecialchars($years, ENT_QUOTES, 'UTF-8') . ' - ' . $marks . ') [' . $repeatLabel . ']' . $recent;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LastDay AI | Exam Analysis</title>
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
            <a class="nav-link active" href="result.php">View Result</a>
            <a class="nav-link" href="history.php">History</a>
        </nav>

        <div class="sidebar-note">
            <h2>What this page tells you</h2>
            <p>Which questions repeat, which years introduced change, and which questions carry the strongest exam probability.</p>
        </div>
    </aside>

    <main class="main-panel">
        <header class="hero-card compact-hero">
            <div class="hero-copy">
                <p class="eyebrow">EXAM ANALYSIS ENGINE</p>
                <h2>Your exam pattern, cleaned up for quick revision</h2>
                <p class="hero-text">We analyzed <?php echo $paperCount; ?> papers and arranged the result so you can scan what repeats, what is new, and what matters most.</p>
            </div>
            <div class="hero-actions">
                <a href="index.php" class="secondary-button">Analyze Again</a>
            </div>
        </header>

        <?php if ($notice !== ''): ?>
            <div class="info-banner">
                <?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <section class="summary-grid">
            <article class="summary-card">
                <span class="summary-label">Papers Analyzed</span>
                <strong><?php echo (int) ($summary['total_papers_analyzed'] ?? 0); ?></strong>
                <p><?php echo htmlspecialchars(implode(', ', $fileNames), ENT_QUOTES, 'UTF-8'); ?></p>
            </article>
            <article class="summary-card">
                <span class="summary-label">Total Questions</span>
                <strong><?php echo (int) ($summary['total_unique_questions'] ?? 0); ?></strong>
                <p>Unique questions tracked across all included years.</p>
            </article>
            <article class="summary-card">
                <span class="summary-label">Repeated Questions</span>
                <strong><?php echo (int) ($summary['total_repeated_questions'] ?? 0); ?></strong>
                <p>Questions seen in more than one year.</p>
            </article>
            <article class="summary-card">
                <span class="summary-label">Most Repeated</span>
                <strong><?php echo htmlspecialchars((string) ($summary['most_repeated_question']['question_text'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></strong>
                <p><?php echo (int) ($summary['most_repeated_question']['frequency'] ?? 0); ?> repeats</p>
            </article>
        </section>

        <section class="panel analysis-section featured-section">
            <div class="section-head">
                <div>
                    <p class="section-kicker">Main Insight</p>
                    <h3>Repeated Questions</h3>
                </div>
                <span class="section-meta">Sorted by importance score</span>
            </div>
            <div class="question-stack">
                <?php foreach ($repeatedQuestions as $question): ?>
                    <article class="question-card repeated">
                        <div class="question-topline">
                            <span class="question-unit"><?php echo htmlspecialchars((string) ($question['unit'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="score-chip">Score <?php echo (int) ($question['score'] ?? 0); ?></span>
                        </div>
                        <h4><?php echo htmlspecialchars((string) ($question['question_text'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h4>
                        <p class="question-meta"><?php echo renderQuestionMeta($question); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="two-column-layout">
            <section class="panel analysis-section">
                <div class="section-head">
                    <div>
                        <p class="section-kicker">New Entries</p>
                        <h3>New Questions</h3>
                    </div>
                </div>
                <div class="question-stack compact-stack">
                    <?php foreach ($newQuestions as $question): ?>
                        <article class="question-card new">
                            <div class="question-topline">
                                <span class="question-unit"><?php echo htmlspecialchars((string) ($question['unit'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="score-chip">Score <?php echo (int) ($question['score'] ?? 0); ?></span>
                            </div>
                            <h4><?php echo htmlspecialchars((string) ($question['question_text'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h4>
                            <p class="question-meta"><?php echo renderQuestionMeta($question); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel analysis-section">
                <div class="section-head">
                    <div>
                        <p class="section-kicker">Year Tracking</p>
                        <h3>Year-wise Pattern</h3>
                    </div>
                </div>
                <div class="year-list">
                    <?php foreach ($yearDistribution as $item): ?>
                        <article class="pattern-row">
                            <strong><?php echo (int) ($item['year'] ?? 0); ?></strong>
                            <p>
                                <?php echo (int) ($item['question_count'] ?? 0); ?> total
                                <span>/</span>
                                <?php echo (int) ($item['new_question_count'] ?? 0); ?> new
                                <span>/</span>
                                <?php echo (int) ($item['repeated_question_count'] ?? 0); ?> repeated
                            </p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        </section>

        <section class="two-column-layout">
            <section class="panel analysis-section">
                <div class="section-head">
                    <div>
                        <p class="section-kicker">Pattern Families</p>
                        <h3>Concept Clusters</h3>
                    </div>
                </div>
                <div class="cluster-list">
                    <?php foreach ($clusters as $cluster): ?>
                        <article class="cluster-item">
                            <h4><?php echo htmlspecialchars((string) ($cluster['cluster'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h4>
                            <p><?php echo (int) ($cluster['question_count'] ?? 0); ?> questions</p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel analysis-section insight-panel">
                <div class="section-head">
                    <div>
                        <p class="section-kicker">Student Helper</p>
                        <h3>How to Use This Analysis</h3>
                    </div>
                </div>
                <ul class="insight-list">
                    <?php foreach ($studentHelp as $item): ?>
                        <li><?php echo htmlspecialchars((string) $item, ENT_QUOTES, 'UTF-8'); ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        </section>

        <section class="panel strategy-panel">
            <div class="section-head">
                <div>
                    <p class="section-kicker">Exam Strategy</p>
                    <h3>What this data says to do next</h3>
                </div>
            </div>
            <ol class="strategy-list">
                <?php foreach ($examStrategy as $item): ?>
                    <li><?php echo htmlspecialchars((string) $item, ENT_QUOTES, 'UTF-8'); ?></li>
                <?php endforeach; ?>
            </ol>
        </section>
    </main>
</body>
</html>
