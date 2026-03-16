<?php
/**
 * exam.php — 考試主頁面
 * 功能：75分鐘倒計時、50題導覽、打亂選項、即時儲存作答
 */
require_once dirname(__DIR__) . '/config.php';
requireLogin();

$examId = (int) ($_GET['exam_id'] ?? 0);
$uid = (int) $_SESSION['user_id'];
$db = getDB();

// ── 取得考試資訊 ─────────────────────────────────
$examStmt = $db->prepare("SELECT * FROM exams WHERE id = ? AND user_id = ?");
$examStmt->execute([$examId, $uid]);
$exam = $examStmt->fetch();

if (!$exam) {
    header('Location: index.php');
    exit;
}
if ($exam['status'] !== 'in_progress') {
    header("Location: result.php?exam_id={$examId}");
    exit;
}

// ── 取得本場考試所有題目 ─────────────────────────
$qStmt = $db->prepare(
    "SELECT eq.order_no, eq.question_id, eq.shuffled_opts,
            q.question_text, q.option_a, q.option_b, q.option_c, q.option_d, q.correct_answer
     FROM exam_questions eq
     JOIN questions q ON q.id = eq.question_id
     WHERE eq.exam_id = ?
     ORDER BY eq.order_no ASC"
);
$qStmt->execute([$examId]);
$questions = $qStmt->fetchAll();

// 若題目清單是空的，表示建立時出問題
if (empty($questions)) {
    $db->prepare("UPDATE exams SET status='timeout' WHERE id=?")->execute([$examId]);
    die("考試題目載入失敗，請重新開始。<a href='index.php'>返回</a>");
}

// ── 取得已作答記錄 ────────────────────────────────
$logStmt = $db->prepare(
    "SELECT question_id, user_answer FROM answer_logs WHERE exam_id = ?"
);
$logStmt->execute([$examId]);
$answered = [];
foreach ($logStmt->fetchAll() as $row) {
    $answered[(int) $row['question_id']] = $row['user_answer'];
}

// ── 計算剩餘時間（秒）────────────────────────────
// 用 MySQL UNIX_TIMESTAMP 計算，完全避免 PHP/MySQL 時區差異
$timeStmt = $db->prepare(
    "SELECT UNIX_TIMESTAMP(started_at) AS start_ts,
            UNIX_TIMESTAMP(NOW()) AS now_ts,
            time_limit
     FROM exams WHERE id = ?"
);
$timeStmt->execute([$examId]);
$timeRow = $timeStmt->fetch();
$startTs = (int) $timeRow['start_ts'];
$nowTs = (int) $timeRow['now_ts'];
$limitSec = (int) $timeRow['time_limit'] * 60;
$elapsed = $nowTs - $startTs;
$remaining = max(0, $limitSec - $elapsed);

// 若時間已到，直接結算
if ($remaining <= 0) {
    $db->prepare(
        "UPDATE exams SET status='timeout', finished_at=NOW(), time_spent=? WHERE id=?"
    )->execute([ceil($elapsed / 60), $examId]);
    header("Location: result.php?exam_id={$examId}");
    exit;
}

// ── 建構前端用題目 JSON（含打亂選項對應）─────────
$jsQuestions = [];
foreach ($questions as $q) {
    // shuffled_opts 例："CADB" 表示：顯示A=原始C、顯示B=原始A、顯示C=原始D、顯示D=原始B
    $shuffleArr = str_split($q['shuffled_opts']);
    $origMap = [
        'A' => $q['option_a'],
        'B' => $q['option_b'],
        'C' => $q['option_c'],
        'D' => $q['option_d'],
    ];

    $displayOpts = [];
    foreach ($shuffleArr as $dispIdx => $origKey) {
        $dispLetter = chr(65 + $dispIdx); // 0→A, 1→B, 2→C, 3→D
        $displayOpts[$dispLetter] = $origMap[$origKey] ?? '';
    }

    $jsQuestions[] = [
        'order_no' => (int) $q['order_no'],
        'question_id' => (int) $q['question_id'],
        'question_text' => $q['question_text'],
        'options' => $displayOpts,
        'user_answer' => $answered[(int) $q['question_id']] ?? null,
    ];
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <title>考試中 — <?= h($exam['category']) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body {
            overflow-x: hidden;
        }

        /* 考試頂部 */
        .exam-header {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(10, 14, 23, .96);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border);
            padding: 10px 20px;
        }

        .exam-header-inner {
            max-width: 1100px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .exam-info {
            flex: 1;
            min-width: 160px;
        }

        .exam-cat {
            font-size: 14px;
            font-weight: 700;
        }

        .exam-prog {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 2px;
        }

        /* 倒計時 */
        .timer-box {
            display: flex;
            align-items: center;
            gap: 6px;
            background: var(--surface2);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 8px 16px;
            font-family: var(--font-mono);
            font-size: 20px;
            font-weight: 700;
            letter-spacing: .05em;
            min-width: 110px;
            justify-content: center;
            transition: border-color .3s, color .3s;
        }

        .timer-box.warn {
            border-color: var(--yellow);
            color: var(--yellow);
            animation: pulse 1s infinite;
        }

        .timer-box.danger {
            border-color: var(--red);
            color: var(--red);
            animation: pulse .5s infinite;
        }

        @keyframes pulse {

            0%,
            100% {
                opacity: 1
            }

            50% {
                opacity: .5
            }
        }

        /* 佈局 */
        .exam-layout {
            display: grid;
            grid-template-columns: 220px 1fr;
            gap: 20px;
            max-width: 1100px;
            margin: 20px auto;
            padding: 0 20px;
            align-items: start;
        }

        /* 左側題號面板 */
        .q-panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 16px;
            position: sticky;
            top: 80px;
        }

        .q-panel-title {
            font-size: 13px;
            color: var(--text-muted);
            font-weight: 600;
            margin-bottom: 12px;
        }

        .q-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 5px;
        }

        .q-dot {
            aspect-ratio: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            font-family: var(--font-mono);
            cursor: pointer;
            border: 1.5px solid var(--border);
            background: var(--surface2);
            color: var(--text-muted);
            transition: all .12s;
        }

        .q-dot:hover {
            border-color: var(--accent);
            color: var(--accent);
        }

        .q-dot.answered {
            background: var(--accent-dim);
            border-color: var(--accent);
            color: var(--accent);
        }

        .q-dot.current {
            background: var(--accent);
            border-color: var(--accent);
            color: #0a0e17;
        }

        .q-legend {
            display: flex;
            gap: 10px;
            margin-top: 12px;
            font-size: 11px;
            color: var(--text-muted);
            flex-wrap: wrap;
        }

        .q-legend span {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .leg-dot {
            width: 10px;
            height: 10px;
            border-radius: 3px;
        }

        /* 題目區 */
        .q-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 24px;
            animation: fadeUp .25s ease;
        }

        .q-number {
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 8px;
            font-family: var(--font-mono);
        }

        .q-text {
            font-size: 16px;
            font-weight: 600;
            line-height: 1.8;
            margin-bottom: 20px;
        }

        .opts-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .q-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 20px;
            gap: 12px;
            flex-wrap: wrap;
        }

        /* 交卷區 */
        .submit-area {
            margin-top: 20px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 20px;
            text-align: center;
        }

        .submit-hint {
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 8px;
        }

        .submit-count {
            font-size: 15px;
            margin-bottom: 16px;
        }

        .submit-count strong {
            color: var(--accent);
            font-family: var(--font-mono);
        }

        @media (max-width: 700px) {
            .exam-layout {
                grid-template-columns: 1fr;
            }

            .q-panel {
                position: static;
            }

            .q-grid {
                grid-template-columns: repeat(10, 1fr);
            }
        }
    </style>
</head>

<body>

    <!-- ── 考試頂部 ─────────────────────────────── -->
    <div class="exam-header">
        <div class="exam-header-inner">
            <div style="display:flex;align-items:center;gap:8px;">
                <a href="index.php" style="display:flex;align-items:center;gap:8px;text-decoration:none;">
                    <div class="nav-logo-wrap">
                        <span class="nav-logo-icon">iP</span>
                        <div class="nav-logo-dot"></div>
                    </div>
                </a>
                <button class="btn btn-outline btn-sm" onclick="confirmBack()">← 返回</button>
                <a href="learning.php" class="btn btn-learning btn-sm" title="教學資源">📚</a>
            </div>
            <div class="exam-info">
                <div class="exam-cat">📝 <?= h($exam['category']) ?></div>
                <div class="exam-prog" id="progressText">第 1 / <?= count($questions) ?> 題</div>
            </div>
            <div style="flex:1;">
                <div class="progress-bar" style="max-width:280px;">
                    <div class="progress-bar-fill" id="progressBar" style="width:0%"></div>
                </div>
            </div>
            <div class="timer-box" id="timerBox">⏱ <?= sprintf('%02d:%02d', floor($remaining / 60), $remaining % 60) ?>
            </div>
            <button class="btn btn-danger btn-sm" onclick="confirmSubmit()">交卷</button>
        </div>
    </div>

    <!-- ── 考試主體 ─────────────────────────────── -->
    <div class="exam-layout">

        <!-- 左：題號面板 -->
        <div class="q-panel">
            <div class="q-panel-title">📋 題目導覽</div>
            <div class="q-grid" id="qGrid"></div>
            <div class="q-legend">
                <span><span class="leg-dot" style="background:var(--accent)"></span>目前</span>
                <span><span class="leg-dot"
                        style="background:var(--accent-dim);border:1px solid var(--accent)"></span>已答</span>
                <span><span class="leg-dot"
                        style="background:var(--surface2);border:1px solid var(--border)"></span>未答</span>
            </div>
            <div style="margin-top:14px;font-size:12px;color:var(--text-muted);">
                已答 <span id="answeredCount" style="color:var(--accent);font-weight:700;">0</span> /
                <?= count($questions) ?> 題
            </div>
        </div>

        <!-- 右：題目 -->
        <div>
            <div id="qContent"></div>
            <div class="submit-area">
                <div class="submit-hint">所有題目完成後按下交卷，或倒計時結束自動結算</div>
                <div class="submit-count">
                    已作答 <strong id="submitAnsweredCount">0</strong> / <?= count($questions) ?> 題
                </div>
                <button class="btn btn-primary" onclick="confirmSubmit()" style="padding:12px 32px;font-size:15px;">
                    ✅ 立即交卷
                </button>
            </div>
        </div>
    </div>

    <!-- ── JavaScript ─────────────────────────────── -->
    <script>
        const EXAM_ID = <?= $examId ?>;
        const REMAINING_SEC = <?= $remaining ?>;
        const QUESTIONS = <?= json_encode($jsQuestions, JSON_UNESCAPED_UNICODE) ?>;

        let currentIdx = 0;
        let answers = {};
        let timerLeft = REMAINING_SEC;
        let timerHandle = null;

        // ── 初始化已作答記錄 ──────────────────────────
        QUESTIONS.forEach(q => {
            if (q.user_answer) answers[q.question_id] = q.user_answer;
        });

        // ── 倒計時 ───────────────────────────────────
        function updateTimerDisplay() {
            const box = document.getElementById('timerBox');
            const m = Math.floor(timerLeft / 60);
            const s = timerLeft % 60;
            box.textContent = `⏱ ${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
            box.className = 'timer-box';
            if (timerLeft <= 300) box.classList.add('warn');
            if (timerLeft <= 60) box.classList.add('danger');
        }

        function startTimer() {
            updateTimerDisplay();
            timerHandle = setInterval(() => {
                timerLeft--;
                updateTimerDisplay();
                if (timerLeft <= 0) {
                    clearInterval(timerHandle);
                    autoSubmit();
                }
            }, 1000);
        }

        // ── 題號格渲染 ───────────────────────────────
        function renderGrid() {
            const grid = document.getElementById('qGrid');
            grid.innerHTML = '';
            QUESTIONS.forEach((q, i) => {
                const dot = document.createElement('div');
                dot.className = 'q-dot' +
                    (answers[q.question_id] ? ' answered' : '') +
                    (i === currentIdx ? ' current' : '');
                dot.textContent = q.order_no;
                dot.onclick = () => goTo(i);
                grid.appendChild(dot);
            });
            const cnt = Object.keys(answers).length;
            document.getElementById('answeredCount').textContent = cnt;
            document.getElementById('submitAnsweredCount').textContent = cnt;
            const pct = ((currentIdx + 1) / QUESTIONS.length * 100).toFixed(1);
            document.getElementById('progressBar').style.width = pct + '%';
            document.getElementById('progressText').textContent =
                `第 ${currentIdx + 1} / ${QUESTIONS.length} 題`;
        }

        // ── 題目渲染 ─────────────────────────────────
        function escHtml(s) {
            return String(s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function renderQuestion() {
            const q = QUESTIONS[currentIdx];
            const sel = answers[q.question_id] || null;

            let optsHtml = '';
            Object.entries(q.options).forEach(([letter, text]) => {
                const isSelected = sel === letter;
                optsHtml += `
        <label class="option-label${isSelected ? ' selected' : ''}"
               onclick="selectOpt('${letter}')">
            <input type="radio" name="answer" value="${letter}" ${isSelected ? 'checked' : ''}>
            <span class="option-key">${letter}</span>
            <span class="option-text">${escHtml(text)}</span>
        </label>`;
            });

            const isFirst = currentIdx === 0;
            const isLast = currentIdx === QUESTIONS.length - 1;

            document.getElementById('qContent').innerHTML = `
    <div class="q-card">
        <div class="q-number">第 ${q.order_no} 題（共 ${QUESTIONS.length} 題）</div>
        <div class="q-text">${escHtml(q.question_text)}</div>
        <div class="opts-list">${optsHtml}</div>
    </div>
    <div class="q-nav">
        <button class="btn btn-outline" onclick="goTo(${currentIdx - 1})"
                ${isFirst ? 'disabled' : ''}>← 上一題</button>
        <span style="font-size:13px;color:var(--text-muted);">
            已答 ${Object.keys(answers).length}/${QUESTIONS.length}
        </span>
        ${isLast
                    ? `<button class="btn btn-primary" onclick="confirmSubmit()">✅ 交卷</button>`
                    : `<button class="btn btn-primary" onclick="goTo(${currentIdx + 1})">下一題 →</button>`
                }
    </div>`;
        }

        // ── 選答案 ───────────────────────────────────
        function selectOpt(letter) {
            const q = QUESTIONS[currentIdx];
            answers[q.question_id] = letter;
            renderGrid();

            // 更新樣式
            document.querySelectorAll('.option-label').forEach(el => {
                const val = el.querySelector('input').value;
                el.classList.toggle('selected', val === letter);
            });

            // 非同步儲存
            saveAnswer(q.question_id, letter);
        }

        async function saveAnswer(qId, letter) {
            try {
                await fetch('../api/api_answer.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        exam_id: EXAM_ID, question_id: qId, user_answer: letter
                    })
                });
            } catch (e) { console.warn('儲存失敗', e); }
        }

        // ── 切換題目 ─────────────────────────────────
        function goTo(idx) {
            if (idx < 0 || idx >= QUESTIONS.length) return;
            currentIdx = idx;
            renderGrid();
            renderQuestion();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        // ── 返回 ─────────────────────────────────────
        function confirmBack() {
            if (confirm('確定要離開考試嗎？\n作答進度會保留，可從首頁繼續作答。')) {
                clearInterval(timerHandle);
                window.location.href = 'index.php';
            }
        }

        // ── 交卷 ─────────────────────────────────────
        function confirmSubmit() {
            const unanswered = QUESTIONS.length - Object.keys(answers).length;
            const msg = unanswered > 0
                ? `還有 ${unanswered} 題未作答，確定要交卷嗎？`
                : '確定交卷並查看成績？';
            if (confirm(msg)) submitExam(false);
        }

        async function autoSubmit() {
            await submitExam(true);
        }

        async function submitExam(isTimeout) {
            clearInterval(timerHandle);
            try {
                const res = await fetch('../api/api_submit.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ exam_id: EXAM_ID, timeout: isTimeout })
                });
                const data = await res.json();
                if (data.ok) {
                    window.location.href = `result.php?exam_id=${EXAM_ID}`;
                }
            } catch (e) {
                window.location.href = `result.php?exam_id=${EXAM_ID}`;
            }
        }

        // ── 啟動 ─────────────────────────────────────
        renderGrid();
        renderQuestion();
        startTimer();
    </script>
</body>

</html>