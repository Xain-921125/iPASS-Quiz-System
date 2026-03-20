<?php
/**
 * practice.php — 練習模式主頁面
 * 支援：單題練習 / 依科目練習 / 錯題重練
 * 功能：立即顯示答案解說、書籤標記、歷史答對率、進度條
 */
require_once dirname(__DIR__) . '/config.php';
requireLogin();

$db = getDB();
$uid = (int) $_SESSION['user_id'];

// ── 取得參數 ──────────────────────────────────────
$mode = $_GET['mode'] ?? 'single';    // single | category | wrong
$category = $_GET['category'] ?? '';
$page = max(1, (int) ($_GET['p'] ?? 1));

// ── 驗證 mode ────────────────────────────────────
if (!in_array($mode, ['single', 'category', 'wrong']))
    $mode = 'single';

// ── 取得題目清單 ─────────────────────────────────
$questions = [];
$totalQ = 0;

if ($mode === 'wrong') {
    // 錯題重練：找曾經答錯且從未答對的題目
    $stmt = $db->prepare(
        "SELECT DISTINCT q.id, q.question_text, q.option_a, q.option_b,
                q.option_c, q.option_d, q.correct_answer, q.explanation, q.category
         FROM practice_logs pl
         JOIN questions q ON q.id = pl.question_id
         WHERE pl.user_id = ?
           AND pl.is_correct = 0
           AND q.is_active = 1
           AND q.id NOT IN (
               SELECT DISTINCT question_id FROM practice_logs
               WHERE user_id = ? AND is_correct = 1
           )
         ORDER BY q.id"
    );
    $stmt->execute([$uid, $uid]);
    $questions = $stmt->fetchAll();
    $totalQ = count($questions);

} elseif ($mode === 'category' && $category) {
    $cntStmt = $db->prepare(
        "SELECT COUNT(*) FROM questions WHERE is_active=1 AND category=?"
    );
    $cntStmt->execute([$category]);
    $totalQ = (int) $cntStmt->fetchColumn();

    $perPage = 1;
    $offset = $page - 1;
    $stmt = $db->prepare(
        "SELECT id, question_text, option_a, option_b, option_c, option_d,
                correct_answer, explanation, category
         FROM questions WHERE is_active=1 AND category=?
         ORDER BY id ASC LIMIT 1 OFFSET ?"
    );
    $stmt->execute([$category, $offset]);
    $questions = $stmt->fetchAll();

} else {
    // single：全科目，按 id 順序，一題一頁
    $cntStmt = $db->prepare("SELECT COUNT(*) FROM questions WHERE is_active=1");
    $cntStmt->execute();
    $totalQ = (int) $cntStmt->fetchColumn();

    $offset = $page - 1;
    $stmt = $db->prepare(
        "SELECT id, question_text, option_a, option_b, option_c, option_d,
                correct_answer, explanation, category
         FROM questions WHERE is_active=1
         ORDER BY id ASC LIMIT 1 OFFSET ?"
    );
    $stmt->execute([$offset]);
    $questions = $stmt->fetchAll();
}

$q = $questions[0] ?? null;
$qId = $q ? (int) $q['id'] : 0;
$totalPages = $totalQ;

// ── 取得此題歷史答對率 ────────────────────────────
$accuracy = null;
if ($qId) {
    $accStmt = $db->prepare(
        "SELECT COUNT(*) as total,
                SUM(is_correct) as correct
         FROM practice_logs WHERE user_id=? AND question_id=?"
    );
    $accStmt->execute([$uid, $qId]);
    $acc = $accStmt->fetch();
    if ($acc['total'] > 0) {
        $accuracy = [
            'total' => (int) $acc['total'],
            'correct' => (int) $acc['correct'],
            'rate' => round($acc['correct'] / $acc['total'] * 100),
        ];
    }
}

// ── 是否已書籤 ────────────────────────────────────
$isBookmarked = false;
if ($qId) {
    $bmStmt = $db->prepare(
        "SELECT id FROM bookmarks WHERE user_id=? AND question_id=?"
    );
    $bmStmt->execute([$uid, $qId]);
    $isBookmarked = (bool) $bmStmt->fetch();
}

// ── 取得科目列表（用於 category 模式選單）─────────
$cats = $db->query(
    "SELECT category, COUNT(*) as cnt
     FROM questions WHERE is_active=1
     GROUP BY category ORDER BY category"
)->fetchAll();

// ── 錯題統計 ─────────────────────────────────────
$wrongCount = 0;
$wrongStmt = $db->prepare(
    "SELECT COUNT(DISTINCT pl.question_id) FROM practice_logs pl
     WHERE pl.user_id=? AND pl.is_correct=0
       AND pl.question_id NOT IN (
           SELECT DISTINCT question_id FROM practice_logs
           WHERE user_id=? AND is_correct=1
       )"
);
$wrongStmt->execute([$uid, $uid]);
$wrongCount = (int) $wrongStmt->fetchColumn();

$modeLabels = [
    'single' => '📖 單題練習',
    'category' => '📂 依科目練習',
    'wrong' => '🔁 錯題重練',
];
?>
<!DOCTYPE html>
<html lang="zh-Hant">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <title>練習模式 — iPASS AI 應用規劃師</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* ── Hero ── */
        .practice-hero {
            background: linear-gradient(135deg, #0a1628 0%, #0d2040 50%, #0a0e17 100%);
            border-bottom: 1px solid var(--border);
            padding: 28px 0 24px;
            margin-bottom: 28px;
        }

        .hero-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
        }

        .hero-title {
            font-size: 22px;
            font-weight: 900;
            margin-bottom: 4px;
        }

        .hero-sub {
            font-size: 13px;
            color: var(--text-muted);
        }

        /* ── 模式選擇 tabs ── */
        .mode-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 24px;
        }

        .mode-tab {
            padding: 9px 18px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text-muted);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all .15s;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .mode-tab:hover {
            border-color: var(--accent);
            color: var(--accent);
        }

        .mode-tab.active {
            background: var(--accent);
            border-color: var(--accent);
            color: #0a0e17;
        }

        .mode-tab .cnt {
            background: rgba(0, 0, 0, .2);
            border-radius: 99px;
            padding: 1px 7px;
            font-size: 11px;
        }

        .mode-tab.active .cnt {
            background: rgba(0, 0, 0, .25);
        }

        /* ── 科目選擇（category 模式）── */
        .cat-select-wrap {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .cat-select-wrap label {
            font-size: 13px;
            color: var(--text-muted);
            font-weight: 600;
        }

        .cat-select-wrap select {
            background: var(--surface2);
            border: 1px solid var(--border);
            color: var(--text);
            border-radius: 8px;
            padding: 8px 14px;
            font-family: var(--font);
            font-size: 14px;
            cursor: pointer;
        }

        .cat-select-wrap select:focus {
            outline: none;
            border-color: var(--accent);
        }

        /* ── 進度條 ── */
        .progress-wrap {
            margin-bottom: 20px;
        }

        .progress-info {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 6px;
        }

        .progress-info strong {
            color: var(--text);
        }

        /* ── 題目卡片 ── */
        .q-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 26px;
            margin-bottom: 16px;
            animation: fadeUp .3s ease;
        }

        .q-meta {
            display: flex;
            gap: 8px;
            align-items: center;
            margin-bottom: 14px;
            flex-wrap: wrap;
        }

        .q-text {
            font-size: 16px;
            font-weight: 600;
            line-height: 1.8;
            margin-bottom: 22px;
        }

        .opts-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        /* ── 解說區 ── */
        .answer-reveal {
            margin-top: 18px;
            border-radius: 10px;
            overflow: hidden;
            animation: fadeUp .25s ease;
            display: none;
        }

        .answer-reveal.show {
            display: block;
        }

        .answer-header {
            padding: 13px 18px;
            font-size: 15px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .answer-correct .answer-header {
            background: var(--green-dim);
            color: var(--green);
            border: 1px solid var(--green);
            border-bottom: none;
        }

        .answer-wrong .answer-header {
            background: var(--red-dim);
            color: var(--red);
            border: 1px solid var(--red);
            border-bottom: none;
        }

        .answer-body {
            padding: 16px 18px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 0 0 10px 10px;
        }

        .answer-body h4 {
            font-size: 12px;
            color: var(--accent);
            text-transform: uppercase;
            letter-spacing: .05em;
            margin-bottom: 8px;
        }

        .answer-body p {
            font-size: 14px;
            line-height: 1.8;
            color: var(--text);
        }

        /* ── 底部操作列 ── */
        .action-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 18px;
        }

        .action-left {
            display: flex;
            gap: 8px;
        }

        .action-right {
            display: flex;
            gap: 8px;
        }

        /* ── 書籤按鈕 ── */
        .btn-bookmark {
            background: var(--surface2);
            border: 1px solid var(--border);
            color: var(--text-muted);
            border-radius: 8px;
            padding: 8px 14px;
            font-size: 14px;
            cursor: pointer;
            font-family: var(--font);
            font-weight: 600;
            transition: all .15s;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .btn-bookmark:hover {
            border-color: var(--yellow);
            color: var(--yellow);
        }

        .btn-bookmark.bookmarked {
            background: var(--yellow-dim);
            border-color: var(--yellow);
            color: var(--yellow);
        }

        /* ── 歷史答對率 ── */
        .accuracy-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 99px;
            font-size: 12px;
            font-weight: 600;
            background: var(--surface2);
            border: 1px solid var(--border);
        }

        .accuracy-chip .rate {
            font-family: var(--font-mono);
            color: var(--accent);
        }

        /* ── 導覽按鈕 ── */
        .nav-btns {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        /* ── 空白狀態 ── */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }

        .empty-state .icon {
            font-size: 52px;
            margin-bottom: 16px;
        }

        .empty-state h3 {
            font-size: 18px;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 8px;
        }

        @media(max-width:600px) {
            .q-text {
                font-size: 15px;
            }

            .action-bar {
                flex-direction: column;
                align-items: stretch;
            }

            .action-left,
            .action-right {
                justify-content: center;
            }

            .nav-btns {
                justify-content: center;
            }
        }
    </style>
</head>

<body>

    <?php $currentPage = 'practice';
    include '_nav.php'; ?>

    <!-- Hero -->
    <div class="practice-hero">
        <div class="container">
            <div class="hero-row">
                <div>
                    <div class="hero-title">🏋️ 練習模式</div>
                    <div class="hero-sub">立即作答，立即看解說，針對弱點強化練習</div>
                </div>
                <a href="index.php" class="btn btn-outline btn-sm">🏠 回首頁</a>
            </div>
        </div>
    </div>

    <div class="container page-content" style="padding-top:0;">

        <!-- 模式 Tabs -->
        <div class="mode-tabs">
            <a href="practice.php?mode=single&p=<?= $page ?>" class="mode-tab <?= $mode === 'single' ? 'active' : '' ?>">
                📖 單題練習
            </a>
            <?php foreach ($cats as $cat): ?>
                <a href="practice.php?mode=category&category=<?= urlencode($cat['category']) ?>&p=1"
                    class="mode-tab <?= ($mode === 'category' && $category === $cat['category']) ? 'active' : '' ?>">
                    <?= h($cat['category']) ?>
                    <span class="cnt">
                        <?= $cat['cnt'] ?>
                    </span>
                </a>
            <?php endforeach; ?>
            <a href="practice.php?mode=wrong&p=1" class="mode-tab <?= $mode === 'wrong' ? 'active' : '' ?>">
                🔁 錯題重練
                <?php if ($wrongCount > 0): ?>
                    <span class="cnt">
                        <?= $wrongCount ?>
                    </span>
                <?php endif; ?>
            </a>
        </div>

        <?php if ($q): ?>

            <!-- 進度條 -->
            <div class="progress-wrap">
                <div class="progress-info">
                    <span>
                        <?php if ($mode === 'wrong'): ?>
                            錯題第 <strong>
                                <?= $page ?>
                            </strong> 題，共 <strong>
                                <?= $totalQ ?>
                            </strong> 題待複習
                        <?php else: ?>
                            第 <strong>
                                <?= $page ?>
                            </strong> 題，共 <strong>
                                <?= $totalQ ?>
                            </strong> 題
                        <?php endif; ?>
                    </span>
                    <span>
                        <?= round($page / max($totalQ, 1) * 100) ?>%
                    </span>
                </div>
                <div class="progress-bar">
                    <div class="progress-bar-fill" style="width:<?= round($page / max($totalQ, 1) * 100) ?>%"></div>
                </div>
            </div>

            <!-- 題目卡片 -->
            <div class="q-card">
                <!-- Meta -->
                <div class="q-meta">
                    <span class="badge badge-gray" style="font-family:var(--font-mono);">
                        #
                        <?= $qId ?>
                    </span>
                    <span class="badge badge-blue">
                        <?= h($q['category']) ?>
                    </span>
                    <?php if ($accuracy): ?>
                        <span class="accuracy-chip">
                            📊 歷史答對率
                            <span class="rate">
                                <?= $accuracy['rate'] ?>%
                            </span>
                            <span style="color:var(--text-muted);">(
                                <?= $accuracy['total'] ?>次)
                            </span>
                        </span>
                    <?php endif; ?>
                    <button class="btn-bookmark <?= $isBookmarked ? 'bookmarked' : '' ?>" id="bmBtn"
                        onclick="toggleBookmark(<?= $qId ?>)">
                        <?= $isBookmarked ? '🔖 已書籤' : '🔖 書籤' ?>
                    </button>
                </div>

                <!-- 題幹 -->
                <div class="q-text">
                    <?= h($q['question_text']) ?>
                </div>

                <!-- 選項 -->
                <div class="opts-list" id="optsList">
                    <?php foreach (['A' => $q['option_a'], 'B' => $q['option_b'], 'C' => $q['option_c'], 'D' => $q['option_d']] as $k => $v): ?>
                        <label class="option-label" id="opt-<?= $k ?>" onclick="selectOpt('<?= $k ?>')">
                            <input type="radio" name="answer" value="<?= $k ?>">
                            <span class="option-key">
                                <?= $k ?>
                            </span>
                            <span class="option-text">
                                <?= h($v) ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <!-- 解說區（作答後顯示）-->
                <div class="answer-reveal" id="answerReveal">
                    <div class="answer-header" id="answerHeader"></div>
                    <div class="answer-body">
                        <h4>📖 詳細解說</h4>
                        <p>
                            <?= h($q['explanation'] ?: '（暫無解說）') ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- 底部操作列 -->
            <div class="action-bar">
                <div class="action-left">
                    <!-- 上一題 -->
                    <?php
                    $prevPage = $page - 1;
                    $prevUrl = "practice.php?mode=$mode&p=$prevPage" . ($category ? "&category=" . urlencode($category) : '');
                    ?>
                    <?php if ($page > 1): ?>
                        <a href="<?= $prevUrl ?>" class="btn btn-outline">← 上一題</a>
                    <?php else: ?>
                        <button class="btn btn-outline" disabled>← 上一題</button>
                    <?php endif; ?>
                </div>

                <div style="display:flex;gap:8px;align-items:center;">
                    <span id="submitHint" style="font-size:13px;color:var(--text-muted);">
                        選擇選項後立即顯示解說
                    </span>
                </div>

                <div class="action-right">
                    <!-- 下一題 -->
                    <?php
                    $nextPage = $page + 1;
                    $nextUrl = "practice.php?mode=$mode&p=$nextPage" . ($category ? "&category=" . urlencode($category) : '');
                    ?>
                    <?php if ($page < $totalQ): ?>
                        <a href="<?= $nextUrl ?>" class="btn btn-primary" id="nextBtn">下一題 →</a>
                    <?php else: ?>
                        <button class="btn btn-primary" disabled>已是最後一題</button>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($mode === 'wrong'): ?>
            <!-- 錯題為空 -->
            <div class="empty-state">
                <div class="icon">🎉</div>
                <h3>目前沒有錯題！</h3>
                <p>你之前答錯的題目都已經答對了<br>繼續保持，表現很棒！</p>
                <a href="practice.php?mode=single&p=1" class="btn btn-primary" style="margin-top:16px;">
                    📖 繼續單題練習
                </a>
            </div>

        <?php else: ?>
            <!-- 無題目 -->
            <div class="empty-state">
                <div class="icon">📭</div>
                <h3>找不到題目</h3>
                <p>請先至 phpMyAdmin 匯入考題資料</p>
            </div>
        <?php endif; ?>

    </div>

    <script>
        const CORRECT_ANSWER = '<?= $q ? $q['correct_answer'] : '' ?>';
        const QUESTION_ID = <?= $qId ?>;
        const MODE = '<?= $mode ?>';
        let answered = false;

        // ── 選答案 ────────────────────────────────────────
        function selectOpt(key) {
            if (answered) return;
            answered = true;

            // 標記選中
            document.querySelectorAll('.option-label').forEach(el => {
                el.classList.add('locked');
                const k = el.querySelector('input').value;
                if (k === CORRECT_ANSWER) {
                    el.classList.add('correct');
                } else if (k === key && k !== CORRECT_ANSWER) {
                    el.classList.add('wrong');
                }
            });

            // 顯示解說
            const reveal = document.getElementById('answerReveal');
            const header = document.getElementById('answerHeader');
            const isCorrect = (key === CORRECT_ANSWER);

            reveal.className = 'answer-reveal show ' + (isCorrect ? 'answer-correct' : 'answer-wrong');
            header.textContent = isCorrect
                ? '🎉 答對了！'
                : `❌ 答錯了！正確答案是 ${CORRECT_ANSWER}`;

            document.getElementById('submitHint').textContent = isCorrect ? '✅ 答對' : '❌ 答錯，看看解說再繼續';

            // 儲存作答記錄
            savePractice(QUESTION_ID, key, isCorrect);

            // 捲動到解說
            reveal.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        // ── 儲存練習記錄 ──────────────────────────────────
        async function savePractice(qId, answer, isCorrect) {
            try {
                await fetch('../api/api_practice.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        question_id: qId,
                        user_answer: answer,
                        is_correct: isCorrect ? 1 : 0,
                        mode: MODE
                    })
                });
            } catch (e) { console.warn('記錄失敗', e); }
        }

        // ── 書籤切換 ──────────────────────────────────────
        async function toggleBookmark(qId) {
            const btn = document.getElementById('bmBtn');
            const isNowBookmarked = btn.classList.contains('bookmarked');
            try {
                const res = await fetch('../api/api_bookmark.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ question_id: qId, action: isNowBookmarked ? 'remove' : 'add' })
                });
                const data = await res.json();
                if (data.ok) {
                    btn.classList.toggle('bookmarked');
                    btn.textContent = btn.classList.contains('bookmarked') ? '🔖 已書籤' : '🔖 書籤';
                }
            } catch (e) { console.warn('書籤失敗', e); }
        }
    </script>
</body>

</html>