<?php
/**
 * result.php — 成績結果頁：分數、每題作答詳情、解說
 */
require_once dirname(__DIR__) . '/config.php';
requireLogin();

$examId = (int) ($_GET['exam_id'] ?? 0);
$uid = (int) $_SESSION['user_id'];
$db = getDB();

// 取得考試
$exam = $db->prepare("SELECT * FROM exams WHERE id=? AND user_id=?");
$exam->execute([$examId, $uid]);
$exam = $exam->fetch();
if (!$exam || $exam['status'] === 'in_progress') {
    header('Location: index.php');
    exit;
}

// 取得詳細作答記錄（含題目內容）
$detailStmt = $db->prepare(
    "SELECT
        al.user_answer, al.correct_answer, al.is_correct, al.answered_at,
        q.id as q_id, q.question_text, q.option_a, q.option_b, q.option_c, q.option_d,
        q.explanation, eq.order_no
     FROM answer_logs al
     JOIN questions q ON q.id = al.question_id
     JOIN exam_questions eq ON eq.exam_id=al.exam_id AND eq.question_id=al.question_id
     WHERE al.exam_id=?
     ORDER BY eq.order_no"
);
$detailStmt->execute([$examId]);
$details = $detailStmt->fetchAll();

$totalQ = count($details);
$correct = (int) $exam['correct_count'];
$wrong = $totalQ - $correct;
$score = (float) $exam['score'];
$isPassed = $score >= 70;

// 篩選
$filter = $_GET['filter'] ?? 'all'; // all | wrong | correct
$filtered = array_filter($details, function ($d) use ($filter) {
    if ($filter === 'wrong')
        return !$d['is_correct'];
    if ($filter === 'correct')
        return $d['is_correct'];
    return true;
});
?>
<!DOCTYPE html>
<html lang="zh-Hant">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <title>考試結果 — <?= h($exam['category']) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* 成績大卡 */
        .result-hero {
            background: linear-gradient(135deg, #0a1628, #0e2040, #0a0e17);
            border-bottom: 1px solid var(--border);
            padding: 36px 0 32px;
            margin-bottom: 28px;
            text-align: center;
        }

        .score-circle {
            width: 130px;
            height: 130px;
            border-radius: 50%;
            border: 6px solid;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
            position: relative;
        }

        .score-circle.pass {
            border-color: var(--green);
            background: var(--green-dim);
        }

        .score-circle.fail {
            border-color: var(--red);
            background: var(--red-dim);
        }

        .score-num {
            font-size: 36px;
            font-weight: 900;
            font-family: var(--font-mono);
            line-height: 1;
        }

        .score-label {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 2px;
        }

        .result-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .result-sub {
            font-size: 14px;
            color: var(--text-muted);
        }

        /* 統計格 */
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 12px;
            margin: 20px 0 28px;
        }

        .stat-box {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 16px;
            text-align: center;
        }

        .stat-val {
            font-size: 26px;
            font-weight: 900;
            font-family: var(--font-mono);
        }

        .stat-name {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 4px;
        }

        .stat-pass {
            color: var(--green);
        }

        .stat-fail {
            color: var(--red);
        }

        .stat-acc {
            color: var(--accent);
        }

        /* 篩選列 */
        .filter-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .filter-tab {
            padding: 7px 16px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text-muted);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: all .15s;
        }

        .filter-tab.active,
        .filter-tab:hover {
            background: var(--accent);
            color: #0a0e17;
            border-color: var(--accent);
        }

        /* 作答詳情 */
        .detail-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .detail-item {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
            animation: fadeUp .25s ease both;
        }

        .detail-item.correct-item {
            border-left: 4px solid var(--green);
        }

        .detail-item.wrong-item {
            border-left: 4px solid var(--red);
        }

        .detail-item.unanswered-item {
            border-left: 4px solid var(--yellow);
        }

        .detail-header {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            background: var(--surface2);
            cursor: pointer;
            user-select: none;
        }

        .detail-header:hover {
            background: var(--surface3);
        }

        .detail-q-no {
            font-family: var(--font-mono);
            font-size: 13px;
            color: var(--text-muted);
            min-width: 50px;
        }

        .detail-q-text {
            flex: 1;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.5;
        }

        .detail-verdict {
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }

        .verdict-correct {
            color: var(--green);
        }

        .verdict-wrong {
            color: var(--red);
        }

        .verdict-skip {
            color: var(--yellow);
        }

        .chevron {
            transition: transform .2s;
            font-size: 12px;
            color: var(--text-muted);
        }

        .chevron.open {
            transform: rotate(180deg);
        }

        .detail-body {
            display: none;
            padding: 16px;
            border-top: 1px solid var(--border);
        }

        .detail-body.open {
            display: block;
        }

        .ans-row {
            display: flex;
            gap: 10px;
            margin-bottom: 12px;
            font-size: 14px;
            flex-wrap: wrap;
        }

        .ans-mine {
            padding: 5px 12px;
            border-radius: 6px;
            background: var(--red-dim);
            color: var(--red);
            font-weight: 600;
        }

        .ans-correct {
            padding: 5px 12px;
            border-radius: 6px;
            background: var(--green-dim);
            color: var(--green);
            font-weight: 600;
        }

        .ans-skip {
            padding: 5px 12px;
            border-radius: 6px;
            background: var(--yellow-dim);
            color: var(--yellow);
            font-weight: 600;
        }

        .opts-review {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
            margin-bottom: 12px;
        }

        .opt-r {
            font-size: 13px;
            padding: 8px 12px;
            border-radius: 7px;
            background: var(--surface2);
            display: flex;
            gap: 8px;
        }

        .opt-r.is-correct {
            background: var(--green-dim);
            color: var(--green);
        }

        .opt-r.is-mine {
            background: var(--red-dim);
            color: var(--red);
        }

        .opt-r.is-both {
            background: var(--green-dim);
            color: var(--green);
        }

        .exp-box {
            padding: 12px 14px;
            background: var(--accent-dim);
            border-radius: 8px;
            font-size: 13px;
            color: var(--text);
            border-left: 3px solid var(--accent);
            line-height: 1.7;
        }

        .exp-box strong {
            color: var(--accent);
            font-size: 12px;
            display: block;
            margin-bottom: 4px;
        }

        @media(max-width:600px) {
            .opts-review {
                grid-template-columns: 1fr;
            }

            .stat-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>

<body>

    <?php $currentPage = 'result';
    include '_nav.php'; ?>

    <!-- ── 成績 Hero ──────────────────────────────── -->
    <div class="result-hero">
        <div class="score-circle <?= $isPassed ? 'pass' : 'fail' ?>">
            <div class="score-num <?= $isPassed ? 'stat-pass' : 'stat-fail' ?>">
                <?= number_format($score, 1) ?>
            </div>
            <div class="score-label">分</div>
        </div>
        <div class="result-title">
            <?php if ($exam['status'] === 'timeout'): ?>
                ⌛ 時間到！自動交卷
            <?php elseif ($isPassed): ?>
                🎉 恭喜通過！
            <?php else: ?>
                📚 繼續加油！
            <?php endif; ?>
        </div>
        <div class="result-sub">
            <?= h($exam['category']) ?> ·
            作答 <?= $exam['time_spent'] ?> 分鐘 ·
            <?= date('Y/m/d H:i', strtotime($exam['started_at'])) ?>
        </div>
    </div>

    <div class="container page-content" style="padding-top:0;">

        <!-- 統計 -->
        <div class="stat-grid">
            <div class="stat-box">
                <div class="stat-val stat-acc"><?= number_format($score, 1) ?></div>
                <div class="stat-name">總分（100分制）</div>
            </div>
            <div class="stat-box">
                <div class="stat-val stat-pass"><?= $correct ?></div>
                <div class="stat-name">答對題數</div>
            </div>
            <div class="stat-box">
                <div class="stat-val stat-fail"><?= $wrong ?></div>
                <div class="stat-name">答錯/未答</div>
            </div>
            <div class="stat-box">
                <div class="stat-val" style="color:var(--yellow)"><?= $exam['time_spent'] ?><span
                        style="font-size:14px;"> 分</span></div>
                <div class="stat-name">作答時間</div>
            </div>
            <div class="stat-box">
                <div class="stat-val <?= $isPassed ? 'stat-pass' : 'stat-fail' ?>">
                    <?= $isPassed ? '✅ 通過' : '❌ 未過' ?>
                </div>
                <div class="stat-name">及格標準 70 分</div>
            </div>
        </div>

        <div style="display:flex;gap:10px;margin-bottom:20px;flex-wrap:wrap;">
            <a href="start_exam.php?category=<?= urlencode($exam['category']) ?>" class="btn btn-primary">🔄 再考一次</a>
            <a href="history.php" class="btn btn-outline">📊 歷史記錄</a>
            <a href="index.php" class="btn btn-outline">🏠 回首頁</a>
        </div>

        <!-- 篩選 -->
        <div class="filter-tabs">
            <a href="?exam_id=<?= $examId ?>&filter=all" class="filter-tab <?= $filter === 'all' ? 'active' : '' ?>">全部
                (<?= $totalQ ?>)</a>
            <a href="?exam_id=<?= $examId ?>&filter=wrong" class="filter-tab <?= $filter === 'wrong' ? 'active' : '' ?>">❌ 錯誤/未答
                (<?= $wrong ?>)</a>
            <a href="?exam_id=<?= $examId ?>&filter=correct" class="filter-tab <?= $filter === 'correct' ? 'active' : '' ?>">✅ 答對
                (<?= $correct ?>)</a>
        </div>

        <!-- 詳細作答 -->
        <div class="detail-list">
            <?php foreach ($filtered as $d):
                $isCorrect = (bool) $d['is_correct'];
                $isUnanswered = is_null($d['user_answer']);
                $itemClass = $isUnanswered ? 'unanswered-item' : ($isCorrect ? 'correct-item' : 'wrong-item');
                $verdictClass = $isUnanswered ? 'verdict-skip' : ($isCorrect ? 'verdict-correct' : 'verdict-wrong');
                $verdict = $isUnanswered ? '⬜ 未作答' : ($isCorrect ? '✅ 答對' : '❌ 答錯');
                $opts = ['A' => $d['option_a'], 'B' => $d['option_b'], 'C' => $d['option_c'], 'D' => $d['option_d']];
                ?>
                <div class="detail-item <?= $itemClass ?>">
                    <div class="detail-header" onclick="toggleDetail(this)">
                        <span class="detail-q-no">第 <?= $d['order_no'] ?> 題</span>
                        <span class="detail-q-text"><?= h(mb_substr($d['question_text'], 0, 60)) ?>...</span>
                        <span class="detail-verdict <?= $verdictClass ?>"><?= $verdict ?></span>
                        <span class="chevron">▼</span>
                    </div>
                    <div class="detail-body">
                        <!-- 題幹 -->
                        <p style="font-size:14px;font-weight:600;margin-bottom:12px;line-height:1.7;">
                            <?= h($d['question_text']) ?>
                        </p>
                        <!-- 我的答案 vs 正確答案 -->
                        <div class="ans-row">
                            <?php if ($isUnanswered): ?>
                                <span class="ans-skip">⬜ 未作答</span>
                            <?php else: ?>
                                <span class="<?= $isCorrect ? 'ans-correct' : 'ans-mine' ?>">
                                    我的答案：<?= h($d['user_answer']) ?>
                                </span>
                            <?php endif; ?>
                            <span class="ans-correct">✅ 正確答案：<?= h($d['correct_answer']) ?></span>
                        </div>
                        <!-- 選項列表 -->
                        <div class="opts-review">
                            <?php foreach ($opts as $k => $v): ?>
                                <?php
                                $cls = '';
                                if ($k === $d['correct_answer'] && !is_null($d['user_answer']) && $k === $d['user_answer'])
                                    $cls = 'is-both';
                                elseif ($k === $d['correct_answer'])
                                    $cls = 'is-correct';
                                elseif ($k === $d['user_answer'])
                                    $cls = 'is-mine';
                                ?>
                                <div class="opt-r <?= $cls ?>">
                                    <strong><?= $k ?>.</strong> <?= h($v) ?>
                                    <?php if ($k === $d['correct_answer']): ?> ✅<?php endif; ?>
                                    <?php if ($k === $d['user_answer'] && !$isCorrect): ?> ❌<?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <!-- 解說 -->
                        <?php if ($d['explanation']): ?>
                            <div class="exp-box">
                                <strong>📖 解說</strong>
                                <?= h($d['explanation']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

    </div>

    <script>
        function toggleDetail(header) {
            const body = header.nextElementSibling;
            const chevron = header.querySelector('.chevron');
            body.classList.toggle('open');
            chevron.classList.toggle('open');
        }
        // 預設展開錯題
        document.querySelectorAll('.wrong-item .detail-body, .unanswered-item .detail-body').forEach(b => {
            b.classList.add('open');
            b.previousElementSibling.querySelector('.chevron').classList.add('open');
        });
    </script>
</body>

</html>