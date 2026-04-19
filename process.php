<?php
require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

const MAX_FILES = 5;
const MIN_FILES = 1;
const MAX_FILE_SIZE = 10485760;
const MAX_TEXT_PER_FILE = 8000;
const MAX_COMBINED_TEXT = 15000;
const BACKUP_FILE = __DIR__ . '/backup.json';
const LOCAL_MOCK_DATA = [
    [
        'question' => 'Explain Activity Lifecycle',
        'unit' => 'Unit II',
        'marks' => 5,
        'years' => [2022, 2023, 2024, 2025],
    ],
    [
        'question' => 'Explain Android Architecture',
        'unit' => 'Unit I',
        'marks' => 5,
        'years' => [2022, 2023, 2025],
    ],
    [
        'question' => 'Write steps for linking activities using intents',
        'unit' => 'Unit II',
        'marks' => 4,
        'years' => [2022, 2023, 2025],
    ],
    [
        'question' => 'Explain ListView using adapter',
        'unit' => 'Unit IV',
        'marks' => 4,
        'years' => [2022, 2023],
    ],
    [
        'question' => 'How to create database in SQLite',
        'unit' => 'Unit V',
        'marks' => 5,
        'years' => [2022, 2023],
    ],
    [
        'question' => 'Differentiate between Geocoding and Reverse Geocoding',
        'unit' => 'Unit VI',
        'marks' => 5,
        'years' => [2022, 2023, 2024],
    ],
    [
        'question' => 'Explain features of Android',
        'unit' => 'Unit I',
        'marks' => 3,
        'years' => [2022, 2023, 2025],
    ],
    [
        'question' => 'What is VideoView? Explain with example',
        'unit' => 'Unit IV',
        'marks' => 3,
        'years' => [2022, 2025],
    ],
    [
        'question' => 'Explain scroll view with example',
        'unit' => 'Unit III',
        'marks' => 3,
        'years' => [2022, 2024],
    ],
    [
        'question' => 'Explain AutoCompleteTextView',
        'unit' => 'Unit IV',
        'marks' => 3,
        'years' => [2025],
    ],
];

function jsonResponse(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function normalizeFilesArray(array $fileInput): array
{
    $normalized = [];
    if (!isset($fileInput['name']) || !is_array($fileInput['name'])) {
        return $normalized;
    }

    foreach ($fileInput['name'] as $index => $name) {
        $normalized[] = [
            'name' => $name,
            'type' => $fileInput['type'][$index] ?? '',
            'tmp_name' => $fileInput['tmp_name'][$index] ?? '',
            'error' => $fileInput['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size' => $fileInput['size'][$index] ?? 0,
        ];
    }

    return $normalized;
}

function extractTextWithLibrary(string $filePath): string
{
    $autoloadPaths = [
        __DIR__ . '/vendor/autoload.php',
        __DIR__ . '/pdfparser/vendor/autoload.php',
    ];

    foreach ($autoloadPaths as $autoloadPath) {
        if (is_file($autoloadPath)) {
            require_once $autoloadPath;
            if (class_exists(\Smalot\PdfParser\Parser::class)) {
                try {
                    $parser = new \Smalot\PdfParser\Parser();
                    $pdf = $parser->parseFile($filePath);
                    return trim($pdf->getText());
                } catch (Throwable $exception) {
                    return '';
                }
            }
        }
    }

    return '';
}

function decodePdfStream(string $stream): string
{
    $decoded = @gzuncompress($stream);
    if ($decoded === false) {
        $decoded = @gzinflate($stream);
    }
    if ($decoded === false && substr($stream, 0, 1) === "\x78") {
        $decoded = @gzuncompress(substr($stream, 2));
    }
    return $decoded === false ? '' : $decoded;
}

function cleanPdfText(string $text): string
{
    $text = preg_replace('/\\\\([nrtbf()\\\\])/', ' ', $text);
    $text = preg_replace('/\s+/', ' ', $text ?? '');
    return trim((string) $text);
}

function ensureUtf8(string $text): string
{
    if ($text === '') {
        return '';
    }

    if (function_exists('mb_check_encoding') && mb_check_encoding($text, 'UTF-8')) {
        return $text;
    }

    $converted = @mb_convert_encoding($text, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252, ASCII');
    if (is_string($converted) && $converted !== '') {
        return $converted;
    }

    return iconv('UTF-8', 'UTF-8//IGNORE', $text) ?: '';
}

function extractTextFallback(string $filePath): string
{
    $content = @file_get_contents($filePath);
    if ($content === false) {
        return '';
    }

    $segments = [];

    if (preg_match_all('/stream[\r\n]+(.*?)endstream/s', $content, $matches)) {
        foreach ($matches[1] as $stream) {
            $decoded = decodePdfStream($stream);
            $candidate = $decoded !== '' ? $decoded : $stream;

            if (preg_match_all('/\((.*?)\)/s', $candidate, $textMatches)) {
                foreach ($textMatches[1] as $fragment) {
                    $clean = cleanPdfText($fragment);
                    if ($clean !== '') {
                        $segments[] = $clean;
                    }
                }
            }
        }
    }

    if (!$segments && preg_match_all('/\((.*?)\)/s', $content, $allTextMatches)) {
        foreach ($allTextMatches[1] as $fragment) {
            $clean = cleanPdfText($fragment);
            if ($clean !== '') {
                $segments[] = $clean;
            }
        }
    }

    return trim(implode(' ', array_unique($segments)));
}

function extractPdfText(string $filePath): string
{
    $text = extractTextWithLibrary($filePath);
    if ($text !== '') {
        return ensureUtf8($text);
    }

    return ensureUtf8(extractTextFallback($filePath));
}

function buildPrompt(string $combinedText): string
{
    $combinedText = ensureUtf8($combinedText);

    return <<<PROMPT
Analyze previous year exam papers as an EXAM ANALYSIS ENGINE.

STRICT RULES:
- Use only given text
- Do NOT assume outside syllabus
- Group questions by exact repeated question text
- Keep question text unchanged
- Group questions inside Unit I to Unit VI
- Use the YEAR labels provided before each paper
- Merge repeated questions across years
- Focus on repetition, marks weightage, recency, and probability

For each question calculate:
- frequency = number of years asked
- marks_weight: 5M=5, 4M=4, 3M=3, 1M=1
- recent_bonus = 2 if asked in last 2 years, otherwise 0
- score = (frequency * 2) + marks_weight + recent_bonus

Return JSON:

{
  "summary": {
    "total_papers_analyzed": 3,
    "total_unique_questions": 20,
    "total_repeated_questions": 8,
    "most_repeated_question": {
      "question_text": "string",
      "frequency": 3
    },
    "most_weighted_question": {
      "question_text": "string",
      "score": 11
    }
  },
  "units": {
    "Unit I": [
      {
        "question_text": "string",
        "unit": "Unit I",
        "marks": "3M",
        "years_asked": [2022, 2023, 2025],
        "frequency": 3,
        "first_appearance_year": 2022,
        "last_appearance_year": 2025,
        "is_recent": true,
        "marks_weight": 3,
        "recent_bonus": 2,
        "score": 11
      }
    ],
    "Unit II": [],
    "Unit III": [],
    "Unit IV": [],
    "Unit V": [],
    "Unit VI": []
  },
  "repeat_pattern_insights": {
    "high_confidence": [
      {
        "question_text": "string",
        "frequency": 3
      }
    ],
    "medium_confidence": [
      {
        "question_text": "string",
        "frequency": 2
      }
    ],
    "low_new": [
      {
        "question_text": "string",
        "frequency": 1
      }
    ]
  },
  "year_distribution": [
    {
      "year": 2022,
      "question_count": 10,
      "new_question_count": 4,
      "repeated_question_count": 6
    }
  ],
  "concept_clusters": [
    {
      "cluster": "INTENT CLUSTER",
      "question_count": 4
    }
  ]
}

TEXT:
$combinedText
PROMPT;
}

function limitTextForPrompt(array $textParts): string
{
    $limitedParts = [];
    $currentLength = 0;

    foreach ($textParts as $part) {
        $part = trim(ensureUtf8($part));
        if ($part === '') {
            continue;
        }

        if (mb_strlen($part) > MAX_TEXT_PER_FILE) {
            $part = mb_substr($part, 0, MAX_TEXT_PER_FILE);
        }

        $remaining = MAX_COMBINED_TEXT - $currentLength;
        if ($remaining <= 0) {
            break;
        }

        if (mb_strlen($part) > $remaining) {
            $part = mb_substr($part, 0, $remaining);
        }

        $limitedParts[] = $part;
        $currentLength += mb_strlen($part);
    }

    return trim(implode("\n\n", $limitedParts));
}

function defaultAnalysis(): array
{
    return [
        'summary' => [
            'total_papers_analyzed' => 0,
            'total_unique_questions' => 0,
            'total_repeated_questions' => 0,
            'most_repeated_question' => [
                'question_text' => '',
                'frequency' => 0,
            ],
            'most_weighted_question' => [
                'question_text' => '',
                'score' => 0,
            ],
        ],
        'units' => defaultUnits(),
        'year_distribution' => [],
        'concept_clusters' => [],
        'repeated_questions' => [],
        'new_questions' => [],
        'student_help' => [],
        'exam_strategy' => [],
    ];
}

function defaultUnits(): array
{
    return [
        'Unit I' => [],
        'Unit II' => [],
        'Unit III' => [],
        'Unit IV' => [],
        'Unit V' => [],
        'Unit VI' => [],
    ];
}

function detectTopicKeywords(): array
{
    return [
        'INTENTS' => ['intent', 'linking activities'],
        'SQLITE' => ['sqlite', 'database'],
        'UI' => ['listview', 'autocomplete', 'scroll view', 'videoview'],
        'MAPS' => ['geocoding', 'reverse geocoding'],
    ];
}

function extractYearFromFileName(string $fileName): ?int
{
    if (preg_match('/\b(20\d{2})\b/', $fileName, $matches)) {
        return (int) $matches[1];
    }

    return null;
}

function normalizeQuestionText(string $question): string
{
    $question = preg_replace('/^\s*(q(?:uestion)?[\s.:_-]*\d+|[\divx]+\)|\d+[.)-])\s*/i', '', trim($question));
    $question = preg_replace('/\b\d+\s*(marks?|m)\b/i', '', $question);
    $question = preg_replace('/\s+/', ' ', $question ?? '');
    return trim((string) $question, " \t\n\r\0\x0B:-");
}

function formatMarksLabel(int $marks): string
{
    return $marks . 'M';
}

function buildMockAnalysis(): array
{
    $analysis = defaultAnalysis();
    $questionList = [];
    $yearBuckets = [];
    $clusterCounts = [];
    $allYears = [];

    foreach (LOCAL_MOCK_DATA as $entry) {
        $questionText = normalizeQuestionText((string) $entry['question']);
        $yearsAsked = array_map('intval', $entry['years']);
        sort($yearsAsked);
        $marks = (int) $entry['marks'];
        $frequency = count($yearsAsked);
        $lastYear = max($yearsAsked);
        $recent = in_array(2024, $yearsAsked, true) || in_array(2025, $yearsAsked, true);
        $recentBonus = $recent ? 2 : 0;
        $score = ($frequency * 2) + $marks + $recentBonus;

        $question = [
            'question_text' => (string) $entry['question'],
            'unit' => (string) $entry['unit'],
            'marks' => formatMarksLabel($marks),
            'years_asked' => $yearsAsked,
            'frequency' => $frequency,
            'first_appearance_year' => min($yearsAsked),
            'last_appearance_year' => $lastYear,
            'is_recent' => $recent,
            'marks_weight' => $marks,
            'recent_bonus' => $recentBonus,
            'score' => $score,
        ];

        $analysis['units'][(string) $entry['unit']][] = $question;
        $questionList[] = $question;

        foreach ($yearsAsked as $year) {
            $yearBuckets[$year][] = $question;
            $allYears[$year] = $year;
        }

        foreach (detectTopicKeywords() as $cluster => $keywords) {
            foreach ($keywords as $keyword) {
                if (stripos($questionText, $keyword) !== false) {
                    $clusterCounts[$cluster][] = $questionText;
                    break;
                }
            }
        }
    }

    foreach ($analysis['units'] as &$questions) {
        usort($questions, static function (array $a, array $b): int {
            return [$b['score'], $b['frequency'], $b['marks_weight']] <=> [$a['score'], $a['frequency'], $a['marks_weight']];
        });
    }
    unset($questions);

    usort($questionList, static function (array $a, array $b): int {
        return [$b['score'], $b['frequency'], $b['marks_weight']] <=> [$a['score'], $a['frequency'], $a['marks_weight']];
    });

    $analysis['summary']['total_papers_analyzed'] = count($allYears);
    $analysis['summary']['total_unique_questions'] = count($questionList);
    $analysis['summary']['total_repeated_questions'] = count(array_filter($questionList, static fn(array $q): bool => ($q['frequency'] ?? 0) > 1));

    if ($questionList) {
        $analysis['summary']['most_repeated_question'] = [
            'question_text' => $questionList[0]['question_text'],
            'frequency' => $questionList[0]['frequency'],
        ];

        $weighted = $questionList;
        usort($weighted, static fn(array $a, array $b): int => [$b['score'], $b['marks_weight'], $b['frequency']] <=> [$a['score'], $a['marks_weight'], $a['frequency']]);
        $analysis['summary']['most_weighted_question'] = [
            'question_text' => $weighted[0]['question_text'],
            'score' => $weighted[0]['score'],
        ];
    }

    ksort($yearBuckets);
    foreach ($yearBuckets as $year => $questions) {
        $newCount = 0;
        $repeatedCount = 0;

        foreach ($questions as $question) {
            if (($question['frequency'] ?? 0) <= 1) {
                $newCount++;
            } else {
                $repeatedCount++;
            }
        }

        $analysis['year_distribution'][] = [
            'year' => (int) $year,
            'question_count' => count($questions),
            'new_question_count' => $newCount,
            'repeated_question_count' => $repeatedCount,
        ];
    }

    foreach ($clusterCounts as $cluster => $keys) {
        $analysis['concept_clusters'][] = [
            'cluster' => $cluster,
            'question_count' => count(array_unique($keys)),
        ];
    }

    usort($analysis['concept_clusters'], static fn(array $a, array $b): int => ($b['question_count'] ?? 0) <=> ($a['question_count'] ?? 0));

    $analysis['repeated_questions'] = array_values(array_filter($questionList, static fn(array $q): bool => ($q['frequency'] ?? 0) > 1));
    $analysis['new_questions'] = array_values(array_filter($questionList, static fn(array $q): bool => ($q['frequency'] ?? 0) === 1));

    $analysis['student_help'] = [
        'Questions repeated 3+ times have very high probability in the exam.',
        '5 mark questions with repetition should be treated as the highest-value scoring targets.',
        'Recent repeated questions from 2024-2025 carry stronger probability because they are still active in the pattern.',
        'Core questions like Activity Lifecycle and Android Architecture appear as repeated high-score questions.',
    ];

    $analysis['exam_strategy'] = [
        'Focus first on questions repeated 3+ times.',
        'Practice at least 2 application-based questions such as SQLite and intents.',
        'Do not ignore 3-mark questions because they also repeat across years.',
        'Treat new questions as lower-confidence but keep them for final revision.',
    ];

    return sanitizeAnalysis($analysis);
}

function saveBackupResponse(string $responseText): void
{
    $responseText = trim(ensureUtf8($responseText));
    if ($responseText === '') {
        return;
    }

    @file_put_contents(BACKUP_FILE, $responseText);
}

function loadBackupAnalysis(): ?array
{
    if (!is_file(BACKUP_FILE)) {
        return null;
    }

    $content = @file_get_contents(BACKUP_FILE);
    if ($content === false || trim($content) === '') {
        return null;
    }

    $decoded = json_decode($content, true);
    if (is_array($decoded)) {
        if (isset($decoded['candidates'])) {
            $rawText = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $parsed = parseAiJson((string) $rawText);
            return is_array($parsed) ? sanitizeAnalysis($parsed) : null;
        }

        return sanitizeAnalysis($decoded);
    }

    $parsed = parseAiJson($content);
    return is_array($parsed) ? sanitizeAnalysis($parsed) : null;
}

function loadBackupOrDefault(): array
{
    $backup = loadBackupAnalysis();
    return $backup ?? defaultAnalysis();
}

function parseAiJson(string $text): ?array
{
    $trimmed = trim($text);
    if ($trimmed === '') {
        return null;
    }

    $decoded = json_decode($trimmed, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        return $decoded;
    }

    if (preg_match('/\{.*\}/s', $trimmed, $match)) {
        $decoded = json_decode($match[0], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }
    }

    return null;
}

function sanitizeAnalysis(array $analysis): array
{
    $safe = defaultAnalysis();

    if (isset($analysis['summary']) && is_array($analysis['summary'])) {
        $safe['summary']['total_papers_analyzed'] = (int) ($analysis['summary']['total_papers_analyzed'] ?? 0);
        $safe['summary']['total_unique_questions'] = (int) ($analysis['summary']['total_unique_questions'] ?? 0);
        $safe['summary']['total_repeated_questions'] = (int) ($analysis['summary']['total_repeated_questions'] ?? 0);
        $safe['summary']['most_repeated_question'] = [
            'question_text' => (string) (($analysis['summary']['most_repeated_question']['question_text'] ?? '')),
            'frequency' => (int) (($analysis['summary']['most_repeated_question']['frequency'] ?? 0)),
        ];
        $safe['summary']['most_weighted_question'] = [
            'question_text' => (string) (($analysis['summary']['most_weighted_question']['question_text'] ?? '')),
            'score' => (int) (($analysis['summary']['most_weighted_question']['score'] ?? 0)),
        ];
    }

    if (isset($analysis['units']) && is_array($analysis['units'])) {
        foreach (defaultUnits() as $unitLabel => $_) {
            $unitQuestions = $analysis['units'][$unitLabel] ?? [];
            if (!is_array($unitQuestions)) {
                continue;
            }

            foreach ($unitQuestions as $question) {
                if (!is_array($question)) {
                    continue;
                }

                $yearsAsked = [];
                if (isset($question['years_asked']) && is_array($question['years_asked'])) {
                    foreach ($question['years_asked'] as $year) {
                        $yearsAsked[] = (int) $year;
                    }
                }
                sort($yearsAsked);

                $safe['units'][$unitLabel][] = [
                    'question_text' => (string) ($question['question_text'] ?? ''),
                    'unit' => $unitLabel,
                    'marks' => (string) ($question['marks'] ?? '5M'),
                    'years_asked' => $yearsAsked,
                    'frequency' => (int) ($question['frequency'] ?? count($yearsAsked)),
                    'first_appearance_year' => isset($question['first_appearance_year']) ? (int) $question['first_appearance_year'] : ($yearsAsked ? min($yearsAsked) : null),
                    'last_appearance_year' => isset($question['last_appearance_year']) ? (int) $question['last_appearance_year'] : ($yearsAsked ? max($yearsAsked) : null),
                    'is_recent' => (bool) ($question['is_recent'] ?? false),
                    'marks_weight' => (int) ($question['marks_weight'] ?? extractMarksValue((string) ($question['marks'] ?? '5M'))),
                    'recent_bonus' => (int) ($question['recent_bonus'] ?? 0),
                    'score' => (int) ($question['score'] ?? 0),
                ];
            }
        }
    }

    if (isset($analysis['year_distribution']) && is_array($analysis['year_distribution'])) {
        foreach ($analysis['year_distribution'] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $safe['year_distribution'][] = [
                'year' => (int) ($item['year'] ?? 0),
                'question_count' => (int) ($item['question_count'] ?? 0),
                'new_question_count' => (int) ($item['new_question_count'] ?? 0),
                'repeated_question_count' => (int) ($item['repeated_question_count'] ?? 0),
            ];
        }
    }

    if (isset($analysis['concept_clusters']) && is_array($analysis['concept_clusters'])) {
        foreach ($analysis['concept_clusters'] as $item) {
            if (!is_array($item)) {
                continue;
            }

            $safe['concept_clusters'][] = [
                'cluster' => (string) ($item['cluster'] ?? ''),
                'question_count' => (int) ($item['question_count'] ?? 0),
            ];
        }
    }

    foreach (['repeated_questions', 'new_questions'] as $listKey) {
        if (!isset($analysis[$listKey]) || !is_array($analysis[$listKey])) {
            continue;
        }

        foreach ($analysis[$listKey] as $question) {
            if (!is_array($question)) {
                continue;
            }

            $yearsAsked = [];
            if (isset($question['years_asked']) && is_array($question['years_asked'])) {
                foreach ($question['years_asked'] as $year) {
                    $yearsAsked[] = (int) $year;
                }
            }
            sort($yearsAsked);

            $safe[$listKey][] = [
                'question_text' => (string) ($question['question_text'] ?? ''),
                'unit' => (string) ($question['unit'] ?? ''),
                'marks' => (string) ($question['marks'] ?? '5M'),
                'years_asked' => $yearsAsked,
                'frequency' => (int) ($question['frequency'] ?? count($yearsAsked)),
                'first_appearance_year' => isset($question['first_appearance_year']) ? (int) $question['first_appearance_year'] : null,
                'last_appearance_year' => isset($question['last_appearance_year']) ? (int) $question['last_appearance_year'] : null,
                'is_recent' => (bool) ($question['is_recent'] ?? false),
                'marks_weight' => (int) ($question['marks_weight'] ?? 0),
                'recent_bonus' => (int) ($question['recent_bonus'] ?? 0),
                'score' => (int) ($question['score'] ?? 0),
            ];
        }
    }

    foreach (['student_help', 'exam_strategy'] as $listKey) {
        if (!isset($analysis[$listKey]) || !is_array($analysis[$listKey])) {
            continue;
        }

        foreach ($analysis[$listKey] as $item) {
            $safe[$listKey][] = (string) $item;
        }
    }

    return $safe;
}

function callGemini(string $prompt): array
{
    $apiKey = 'AIzaSyBmJbhP0e6kvd7tHgvz4Ik499teUlWnvEk';
    if ($apiKey === '') {
        return [
            'ok' => false,
            'message' => 'Gemini API key is missing. Set GEMINI_API_KEY in your server environment.',
        ];
    }

    $model = 'gemini-2.0-flash';
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent';
    $payload = [
        'contents' => [
            [
                'parts' => [
                    ['text' => ensureUtf8($prompt)],
                ],
            ],
        ],
        'generationConfig' => [
            'temperature' => 0.2,
            'maxOutputTokens' => 2048,
            'responseMimeType' => 'application/json',
        ],
    ];

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonPayload === false) {
        return [
            'ok' => false,
            'message' => 'Failed to encode Gemini request payload: ' . json_last_error_msg(),
        ];
    }

    sleep(2);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ],
        CURLOPT_POSTFIELDS => $jsonPayload,
        CURLOPT_TIMEOUT => 45,
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        return [
            'ok' => false,
            'message' => 'Failed to connect to Gemini API: ' . $curlError,
            'http_code' => $httpCode,
        ];
    }

    $decoded = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return [
            'ok' => false,
            'message' => 'Gemini API returned invalid JSON.',
            'http_code' => $httpCode,
            'raw_response' => $response,
        ];
    }

    if ($httpCode >= 400) {
        $message = $decoded['error']['message'] ?? ('Gemini API returned HTTP ' . $httpCode . '.');
        return [
            'ok' => false,
            'message' => $message,
            'http_code' => $httpCode,
            'raw_response' => $response,
        ];
    }

    $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if ($text === '') {
        return [
            'ok' => false,
            'message' => 'Gemini API returned an empty response.',
            'http_code' => $httpCode,
            'raw_response' => $response,
        ];
    }

    $analysis = parseAiJson($text);
    if ($analysis === null) {
        return [
            'ok' => false,
            'message' => 'Gemini response was not valid JSON.',
            'http_code' => $httpCode,
            'raw_text' => $text,
            'raw_response' => $response,
        ];
    }

    return [
        'ok' => true,
        'analysis' => sanitizeAnalysis($analysis),
        'raw_text' => $text,
        'raw_response' => $response,
        'http_code' => $httpCode,
    ];
}

function saveAnalysisHistory(array $fileNames, array $analysis, string $topTopic, bool $usedBackup, ?string $notice): void
{
    try {
        $connection = getDatabaseConnection();
        $stmt = $connection->prepare(
            'INSERT INTO analysis_history (file_names_json, file_count, top_topic, used_backup, notice_text, analysis_json)
             VALUES (?, ?, ?, ?, ?, ?)'
        );

        if (!$stmt) {
            $connection->close();
            return;
        }

        $fileNamesJson = json_encode(array_values($fileNames), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $analysisJson = json_encode($analysis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $fileCount = count($fileNames);
        $usedBackupInt = $usedBackup ? 1 : 0;
        $noticeText = $notice;

        $stmt->bind_param(
            'sisiss',
            $fileNamesJson,
            $fileCount,
            $topTopic,
            $usedBackupInt,
            $noticeText,
            $analysisJson
        );
        $stmt->execute();
        $stmt->close();
        $connection->close();
    } catch (Throwable $exception) {
        // Keep the main analysis flow alive even if history storage fails.
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Invalid request method.'], 405);
}

$analysis = buildMockAnalysis();
$fileNames = ['Android PYQ 2022.pdf', 'Android PYQ 2023.pdf', 'Android PYQ 2024.pdf', 'Android PYQ 2025.pdf'];
$usedBackup = false;
$fallbackMessage = 'Using local Android PYQ mock data because API mode is disabled for this build.';
$topTopic = $analysis['summary']['most_repeated_question']['question_text'] ?? 'No data';

$_SESSION['analysis_result'] = [
    'file_names' => $fileNames,
    'file_count' => count($fileNames),
    'combined_text_preview' => '',
    'analysis' => $analysis,
    'notice' => $fallbackMessage,
    'summary' => [
        'top_topic' => $topTopic,
    ],
];

saveAnalysisHistory(
    $fileNames,
    $analysis,
    $topTopic,
    (bool) ($usedBackup ?? false),
    $fallbackMessage
);

jsonResponse([
    'success' => true,
    'redirect' => 'result.php',
    'data' => $analysis,
    'used_backup' => $usedBackup ?? false,
]);
