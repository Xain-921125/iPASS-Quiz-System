<?php
/**
 * history.php — 完整成績歷史記錄
 */
require_once dirname(__DIR__) . '/config.php';
requireLogin();

$uid = (int) $_SESSION['user_id'];
$db = getDB();

// 所有考試記錄
$exams = $db->prepare(
    "SELECT id, category, score, correct_count, total_q, status, time_spent, started_at, finished_at
     FROM exams WHERE user_id=? ORDER BY started_at DESC"
);
$exams->execute([$uid]);
$exams = $exams->fetchAll();

// 各科目統計
$stats = $db->prepare(
    "SELECT category,
            COUNT(*) as total,
            SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed,
            ROUND(AVG(CASE WHEN status='completed' THEN score END),1) as avg_score,
            MAX(CASE WHEN status='completed' THEN score END) as best_score,
            SUM(CASE WHEN status='completed' AND score>=70 THEN 1 ELSE 0 END) as pass_count
     FROM exams WHERE user_id=?
     GROUP BY category"
);
$stats->execute([$uid]);
$statsByCat = [];
foreach ($stats->fetchAll() as $s)
    $statsByCat[$s['category']] = $s;
?>
<!DOCTYPE html>
<html lang="zh-Hant">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <title>成績記錄 — iPASS 練習系統</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .page-title {
            font-size: 20px;
            font-weight: 900;
            margin-bottom: 24px;
        }

        .cat-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 32px;
        }

        .cat-stat-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 20px;
            position: relative;
            overflow: hidden;
        }

        .cat-stat-card::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--accent), #a371f7);
        }

        .cat-stat-name {
            font-size: 14px;
            font-weight: 700;
            margin-bottom: 12px;
        }

        .cat-stat-row {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            margin-bottom: 6px;
        }

        .cat-stat-row .val {
            font-family: var(--font-mono);
            font-weight: 700;
        }

        .history-filters {
            display: flex;
            gap: 8px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }

        .hist-filter {
            padding: 6px 14px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all .15s;
        }

        .hist-filter.active {
            background: var(--accent);
            color: #0a0e17;
            border-color: var(--accent);
        }

        .empty-state {
            text-align: center;
            padding: 48px 20px;
            color: var(--text-muted);
        }

        .empty-state .icon {
            font-size: 48px;
            margin-bottom: 12px;
        }
    </style>
</head>

<body>

    <?php $currentPage = 'history';
    include '_nav.php'; ?>

    <div class="container page-content">
        <div
            style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;">
            <div class="page-title" style="margin-bottom:0;">📊 成績歷史記錄</div>
            <a href="index.php" class="btn btn-outline btn-sm">🏠 回首頁</a>
        </div>

        <!-- 各科統計 -->
        <?php if ($statsByCat): ?>
            <div class="cat-stats">
                <?php foreach ($statsByCat as $cat => $s): ?>
                    <div class="cat-stat-card">
                        <div class="cat-stat-name"><?= h($cat) ?></div>
                        <div class="cat-stat-row"><span>考試次數</span><span class="val"><?= $s['total'] ?> 次</span></div>
                        <div class="cat-stat-row"><span>完成次數</span><span class="val"><?= $s['completed'] ?> 次</span></div>
                        <div class="cat-stat-row">
                            <span>平均分數</span>
                            <span class="val" style="color:var(--accent)"><?= $s['avg_score'] ?? '—' ?></span>
                        </div>
                        <div class="cat-stat-row">
                            <span>最高分</span>
                            <span class="val" style="color:var(--green)"><?= $s['best_score'] ?? '—' ?></span>
                        </div>
                        <div class="cat-stat-row">
                            <span>通過次數</span>
                            <span class="val" style="color:var(--green)"><?= $s['pass_count'] ?> 次</span>
                        </div>
                        <?php if ($s['completed'] > 0): ?>
                            <div class="cat-stat-row">
                                <span>通過率</span>
                                <span class="val"><?= round($s['pass_count'] / $s['completed'] * 100) ?>%</span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- 篩選 -->
        <div class="history-filters">
            <div class="hist-filter active" onclick="filterTable('all', this)">全部</div>
            <div class="hist-filter" onclick="filterTable('completed', this)">✅ 已完成</div>
            <div class="hist-filter" onclick="filterTable('timeout', this)">⌛ 逾時</div>
        </div>

        <!-- 記錄表 -->
        <?php if ($exams): ?>
            <div class="card">
                <table class="table" id="histTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>科目</th>
                            <th>分數</th>
                            <th>答對/總題</th>
                            <th>耗時</th>
                            <th>狀態</th>
                            <th>日期</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($exams as $i => $ex):
                            $statusMap = [
                                'in_progress' => ['⏳', 'badge-yellow', '進行中'],
                                'completed' => ['✅', 'badge-green', '已完成'],
                                'timeout' => ['⌛', 'badge-red', '逾時'],
                            ];
                            [$ico, $cls, $lbl] = $statusMap[$ex['status']] ?? ['❓', 'badge-gray', '未知'];
                            $isPassed = $ex['score'] >= 70 && $ex['status'] === 'completed';
                            ?>
                            <tr data-status="<?= $ex['status'] ?>">
                                <td style="color:var(--text-muted);font-family:var(--font-mono);"><?= count($exams) - $i ?></td>
                                <td style="font-weight:600;"><?= h($ex['category']) ?></td>
                                <td>
                                    <?php if ($ex['status'] === 'completed'): ?>
                                        <span style="font-family:var(--font-mono);font-size:18px;font-weight:700;
                        color:<?= $isPassed ? 'var(--green)' : 'var(--red)' ?>;">
                                            <?= $ex['score'] ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color:var(--text-muted);">—</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-family:var(--font-mono);"><?= $ex['correct_count'] ?>/<?= $ex['total_q'] ?></td>
                                <td style="color:var(--text-muted);"><?= $ex['time_spent'] ?> 分</td>
                                <td><span class="badge <?= $cls ?>"><?= $ico ?>         <?= $lbl ?></span></td>
                                <td style="color:var(--text-muted);font-size:13px;">
                                    <?= date('Y/m/d H:i', strtotime($ex['started_at'])) ?>
                                </td>
                                <td>
                                    <?php if ($ex['status'] === 'in_progress'): ?>
                                        <a href="exam.php?exam_id=<?= $ex['id'] ?>" class="btn btn-primary btn-sm">繼續</a>
                                    <?php else: ?>
                                        <a href="result.php?exam_id=<?= $ex['id'] ?>" class="btn btn-outline btn-sm">詳情</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="icon">📝</div>
                <p>還沒有考試記錄<br>快去選擇科目開始練習吧！</p>
                <a href="index.php" class="btn btn-primary" style="margin-top:16px;">🚀 開始考試</a>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function filterTable(status, el) {
            document.querySelectorAll('.hist-filter').forEach(f => f.classList.remove('active'));
            el.classList.add('active');
            document.querySelectorAll('#histTable tbody tr').forEach(tr => {
                tr.style.display = (status === 'all' || tr.dataset.status === status) ? '' : 'none';
            });
        }
    </script>
</body>

</html>