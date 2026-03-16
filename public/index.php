<?php
/**
 * index.php — 首頁：選擇科目 + 觀看全部題目
 */
require_once dirname(__DIR__) . '/config.php';
requireLogin();

$db = getDB();
$uid = $_SESSION['user_id'];
$name = $_SESSION['display_name'];

// 取得各科目題數
$cats = $db->query(
    "SELECT category, COUNT(*) as cnt FROM questions WHERE is_active=1 GROUP BY category ORDER BY category"
)->fetchAll();

// 取得近期考試記錄（最新 5 筆）
$recentExams = $db->prepare(
    "SELECT id, category, score, correct_count, total_q, status, started_at, finished_at
     FROM exams WHERE user_id=? ORDER BY started_at DESC LIMIT 5"
);
$recentExams->execute([$uid]);
$recentExams = $recentExams->fetchAll();

// 全部題目（觀覽模式）
$viewCat = $_GET['view'] ?? '';
$page = max(1, (int) ($_GET['p'] ?? 1));
$perPage = 25;
$allQ = [];
$totalQ = 0;
if ($viewCat) {
    $cnt = $db->prepare("SELECT COUNT(*) FROM questions WHERE is_active=1 AND category=?");
    $cnt->execute([$viewCat]);
    $totalQ = (int) $cnt->fetchColumn();
    $offset = ($page - 1) * $perPage;
    $stmt = $db->prepare(
        "SELECT id,question_text,option_a,option_b,option_c,option_d,correct_answer,explanation
         FROM questions WHERE is_active=1 AND category=? ORDER BY id ASC LIMIT ? OFFSET ?"
    );
    $stmt->execute([$viewCat, $perPage, $offset]);
    $allQ = $stmt->fetchAll();
}
$totalPages = $totalQ ? ceil($totalQ / $perPage) : 1;

// 登出
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <title>iPASS AI 應用規劃師 — 練習系統</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .hero {
            background: linear-gradient(135deg, #0a1628 0%, #0e2040 50%, #0a0e17 100%);
            border-bottom: 1px solid var(--border);
            padding: 32px 0 28px;
            margin-bottom: 32px;
        }

        .hero-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .hero-title {
            font-size: 24px;
            font-weight: 900;
            margin-bottom: 6px;
        }

        .hero-sub {
            font-size: 14px;
            color: var(--text-muted);
        }

        .stats-row {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-top: 8px;
        }

        .stat-chip {
            background: var(--surface2);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 6px 14px;
            font-size: 13px;
            display: flex;
            gap: 6px;
            align-items: center;
        }

        .stat-chip strong {
            color: var(--accent);
            font-family: var(--font-mono);
        }

        /* 科目卡片 */
        .subject-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 16px;
            margin-bottom: 32px;
        }

        .subject-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 24px;
            transition: all .2s;
            position: relative;
            overflow: hidden;
        }

        .subject-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--accent), #a371f7);
            transform: scaleX(0);
            transition: transform .2s;
            transform-origin: left;
        }

        .subject-card:hover {
            border-color: var(--accent);
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .subject-card:hover::before {
            transform: scaleX(1);
        }

        .subject-icon {
            font-size: 32px;
            margin-bottom: 12px;
        }

        .subject-name {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .subject-meta {
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 16px;
        }

        .subject-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        /* 題目總覽 */
        .q-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .q-item {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 16px 18px;
            animation: fadeUp .25s ease both;
        }

        .q-item:nth-child(2) {
            animation-delay: .04s;
        }

        .q-item:nth-child(3) {
            animation-delay: .08s;
        }

        .q-meta {
            display: flex;
            gap: 8px;
            margin-bottom: 10px;
            flex-wrap: wrap;
            align-items: center;
        }

        .q-no {
            font-family: var(--font-mono);
            font-size: 13px;
            color: var(--text-muted);
        }

        .q-body {
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 12px;
            line-height: 1.7;
        }

        .q-opts {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
        }

        .q-opt {
            font-size: 13px;
            padding: 7px 10px;
            border-radius: 7px;
            background: var(--surface2);
        }

        .q-opt.is-ans {
            background: var(--green-dim);
            color: var(--green);
            font-weight: 600;
        }

        .q-exp {
            margin-top: 10px;
            padding: 10px 12px;
            background: var(--accent-dim);
            border-radius: 8px;
            font-size: 13px;
            color: var(--text-muted);
            border-left: 3px solid var(--accent);
        }

        /* 近期記錄 */
        .score-big {
            font-family: var(--font-mono);
            font-size: 22px;
            font-weight: 700;
        }

        .score-pass {
            color: var(--green);
        }

        .score-fail {
            color: var(--red);
        }

        /* 分頁 */
        .pagination {
            display: flex;
            gap: 8px;
            justify-content: center;
            margin-top: 24px;
            flex-wrap: wrap;
        }

        .page-btn {
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: all .15s;
        }

        .page-btn.active,
        .page-btn:hover {
            background: var(--accent);
            color: #0a0e17;
            border-color: var(--accent);
        }

        @media(max-width:600px) {
            .q-opts {
                grid-template-columns: 1fr;
            }

            .hero-title {
                font-size: 20px;
            }
        }
    </style>
</head>

<body>

    <!-- ── 導覽列 ─────────────────────────────── -->
    <?php $currentPage = 'home';
    include '_nav.php'; ?>

    <!-- ── Hero ─────────────────────────────────── -->
    <div class="hero">
        <div class="container">
            <div class="hero-inner">
                <div>
                    <div class="hero-title">👋 歡迎，<?= h($name) ?>！</div>
                    <div class="hero-sub">選擇科目開始練習，或瀏覽所有題目</div>
                    <?php
                    $myStats = $db->prepare("SELECT COUNT(*) as cnt, ROUND(AVG(score),1) as avg, MAX(score) as best FROM exams WHERE user_id=? AND status='completed'");
                    $myStats->execute([$uid]);
                    $ms = $myStats->fetch();
                    ?>
                    <div class="stats-row">
                        <div class="stat-chip">考試次數 <strong><?= $ms['cnt'] ?? 0 ?></strong></div>
                        <div class="stat-chip">平均分數 <strong><?= $ms['avg'] ?? '—' ?></strong></div>
                        <div class="stat-chip">最高分 <strong><?= $ms['best'] ?? '—' ?></strong></div>
                    </div>
                </div>
                <a href="history.php" class="btn btn-outline">查看完整記錄 →</a>
            </div>
        </div>
    </div>

    <div class="container page-content">

        <!-- ── 科目選擇 ────────────────────────────── -->
        <h2 style="font-size:17px;margin-bottom:16px;">📚 選擇科目開始考試</h2>
        <div class="subject-grid">
            <?php foreach ($cats as $cat): ?>
                <div class="subject-card anim-up">
                    <div class="subject-icon">
                        <?= $cat['category'] === 'AI基礎概論' ? '🤖' : '✨' ?>
                    </div>
                    <div class="subject-name"><?= h($cat['category']) ?></div>
                    <div class="subject-meta">共 <?= $cat['cnt'] ?> 題 · 隨機抽 50 題 · 限時 75 分鐘</div>
                    <div class="subject-actions">
                        <a href="start_exam.php?category=<?= urlencode($cat['category']) ?>"
                            class="btn btn-primary btn-sm">🚀 開始考試</a>
                        <a href="?view=<?= urlencode($cat['category']) ?>&p=1" class="btn btn-outline btn-sm">👁 瀏覽題目</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- ── 題目瀏覽 ────────────────────────────── -->
        <?php if ($viewCat && $allQ): ?>
            <div
                style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px;">
                <h2 style="font-size:17px;">
                    👁 <?= h($viewCat) ?> — 全部題目
                    <span class="badge badge-gray" style="margin-left:8px;"><?= $totalQ ?> 題</span>
                </h2>
                <a href="index.php" class="btn btn-outline btn-sm">✕ 關閉瀏覽</a>
            </div>

            <div class="q-list">
                <?php foreach ($allQ as $idx => $q): ?>
                    <?php $qNo = ($page - 1) * $perPage + $idx + 1; ?>
                    <div class="q-item">
                        <div class="q-meta">
                            <span class="q-no">第 <?= $qNo ?> 題</span>
                            <span class="badge badge-green">答案：<?= h($q['correct_answer']) ?></span>
                        </div>
                        <div class="q-body"><?= h($q['question_text']) ?></div>
                        <div class="q-opts">
                            <?php foreach (['A' => $q['option_a'], 'B' => $q['option_b'], 'C' => $q['option_c'], 'D' => $q['option_d']] as $k => $v): ?>
                                <div class="q-opt <?= $k === $q['correct_answer'] ? 'is-ans' : '' ?>">
                                    <strong><?= $k ?>.</strong> <?= h($v) ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($q['explanation']): ?>
                            <div class="q-exp">📖 <?= h($q['explanation']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="?view=<?= urlencode($viewCat) ?>&p=<?= $i ?>"
                            class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- ── 近期考試 ────────────────────────────── -->
        <?php if ($recentExams): ?>
            <h2 style="font-size:17px;margin:32px 0 16px;">🕐 近期考試記錄</h2>
            <div class="card">
                <table class="table">
                    <thead>
                        <tr>
                            <th>科目</th>
                            <th>分數</th>
                            <th>答對</th>
                            <th>狀態</th>
                            <th>日期</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentExams as $ex): ?>
                            <tr>
                                <td><?= h($ex['category']) ?></td>
                                <td>
                                    <span class="score-big <?= $ex['score'] >= 70 ? 'score-pass' : 'score-fail' ?>">
                                        <?= $ex['status'] === 'completed' ? $ex['score'] : '—' ?>
                                    </span>
                                </td>
                                <td><?= $ex['correct_count'] ?>/<?= $ex['total_q'] ?></td>
                                <td>
                                    <?php $statusMap = ['in_progress' => ['⏳', 'badge-yellow', '進行中'], 'completed' => ['✅', 'badge-green', '完成'], 'timeout' => ['⌛', 'badge-red', '逾時']]; ?>
                                    <?php [$ico, $cls, $lbl] = $statusMap[$ex['status']] ?? ['❓', 'badge-gray', '未知']; ?>
                                    <span class="badge <?= $cls ?>"><?= $ico ?>         <?= $lbl ?></span>
                                </td>
                                <td style="color:var(--text-muted);font-size:13px;"><?= substr($ex['started_at'], 0, 10) ?></td>
                                <td>
                                    <?php if ($ex['status'] === 'in_progress'): ?>
                                        <a href="exam.php?exam_id=<?= $ex['id'] ?>" class="btn btn-primary btn-sm">繼續作答</a>
                                    <?php else: ?>
                                        <a href="result.php?exam_id=<?= $ex['id'] ?>" class="btn btn-outline btn-sm">查看</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

    </div>
</body>

</html>