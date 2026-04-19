<?php
require_once __DIR__ . '/session_bootstrap.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LastDay AI | Smart PYQ Analysis</title>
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
            <a class="nav-link active" href="index.php">Analyze Papers</a>
            <a class="nav-link" href="result.php">View Result</a>
            <a class="nav-link" href="history.php">History</a>
        </nav>

        <div class="sidebar-note">
            <h2>Presentation Mode</h2>
            <p>This build uses a curated Android PYQ dataset so the full student flow stays reliable during your demo.</p>
        </div>
    </aside>

    <main class="main-panel">
        <header class="hero-card">
            <div class="hero-copy">
                <p class="eyebrow">LAST DAY REVISION HELPER</p>
                <h2>Understand what repeats before you walk into the exam hall</h2>
                <p class="hero-text">This tool turns previous year papers into a clean exam pattern view: repeated questions, new questions, year-wise shifts, and what carries the most weight.</p>
            </div>
            <div class="hero-badge-stack">
                <div class="hero-pill">Mock Data Ready</div>
                <div class="hero-pill muted">Android PYQ Demo</div>
            </div>
        </header>

        <section class="quick-stats">
            <article class="mini-card">
                <span class="mini-label">Coverage</span>
                <strong>2022 to 2025</strong>
                <p>Four academic years already included for pattern tracking.</p>
            </article>
            <article class="mini-card">
                <span class="mini-label">Output</span>
                <strong>Question-Level Insights</strong>
                <p>Repetition, marks weightage, recency, and cluster detection.</p>
            </article>
            <article class="mini-card">
                <span class="mini-label">Best For</span>
                <strong>Final Revision</strong>
                <p>Built for quick scanning before exams, not for technical reporting.</p>
            </article>
        </section>

        <section class="panel upload-panel">
            <div class="section-head">
                <div>
                    <p class="section-kicker">Step 1</p>
                    <h3>Start the analysis</h3>
                </div>
                <span class="section-meta" id="fileCount">No files selected</span>
            </div>

            <form id="uploadForm" action="process.php" method="post" enctype="multipart/form-data" class="upload-form">
                <label class="drop-zone" id="dropZone" for="pdfFiles">
                    <input type="file" id="pdfFiles" name="pdf_files[]" accept=".pdf,application/pdf" multiple hidden>
                    <div class="drop-icon">+</div>
                    <h4>Drag and drop PDFs here</h4>
                    <p>You can add your own question papers for preview, but this presentation build will analyze the built-in Android PYQ dataset every time for a stable demo.</p>
                    <span class="drop-hint">PDF only, up to 5 files</span>
                </label>

                <div class="selected-files">
                    <div class="section-head compact">
                        <h4>Selected files</h4>
                    </div>
                    <ul id="fileList" class="file-list">
                        <li class="empty-state">Your chosen PDFs will appear here.</li>
                    </ul>
                </div>

                <div id="formError" class="form-alert hidden" role="alert"></div>

                <div class="form-actions">
                    <div class="helper-note">
                        <strong>Demo-safe flow:</strong>
                        <span>The result page will always open with meaningful exam analysis for tomorrow's presentation.</span>
                    </div>
                    <button type="submit" class="primary-button" id="analyzeButton">Analyze Papers</button>
                </div>
            </form>
        </section>
    </main>

    <div class="loading-overlay hidden" id="loadingOverlay" aria-live="polite" aria-hidden="true">
        <div class="loading-card">
            <div class="spinner"></div>
            <h3>Preparing your exam analysis</h3>
            <p>Building repetition insights, year-wise patterns, and high-value questions.</p>
        </div>
    </div>

    <script src="assets/js/app.js"></script>
</body>
</html>
