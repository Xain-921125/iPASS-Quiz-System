<?php
/**
 * start_exam.php — 建立考試場次（隨機抽題、打亂選項）
 */
require_once dirname(__DIR__) . '/config.php';
requireLogin();

$category = trim($_GET['category'] ?? '');
if (!$category) {
    header('Location: index.php');
    exit;
}

$db = getDB();
$uid = (int) $_SESSION['user_id'];

// ── 確認題庫數量 ─────────────────────────────────
$countStmt = $db->prepare("SELECT COUNT(*) FROM questions WHERE is_active = 1 AND category = ?");
$countStmt->execute([$category]);
$total = (int) $countStmt->fetchColumn();

if ($total < 10) {
    die("題庫題目不足（目前 {$total} 題），無法開始考試。<a href='index.php'>返回</a>");
}

// ── 若有未完成的同科目考試，先標記逾時 ──────────────
$db->prepare(
    "UPDATE exams SET status = 'timeout', finished_at = NOW()
     WHERE user_id = ? AND category = ? AND status = 'in_progress'"
)->execute([$uid, $category]);

// ── 隨機抽題（用 PHP 處理 LIMIT，避免 PDO 型別問題）──
$drawCount = min(EXAM_TOTAL, $total);

$allIdsStmt = $db->prepare(
    "SELECT id FROM questions WHERE is_active = 1 AND category = ? ORDER BY RAND()"
);
$allIdsStmt->execute([$category]);
$allIds = $allIdsStmt->fetchAll(PDO::FETCH_COLUMN);
$qIds = array_slice($allIds, 0, $drawCount);

if (empty($qIds)) {
    die("抽題失敗，請重試。<a href='index.php'>返回</a>");
}

// ── 建立考試場次 ──────────────────────────────────
$db->prepare(
    "INSERT INTO exams (user_id, category, total_q, time_limit) VALUES (?, ?, ?, ?)"
)->execute([$uid, $category, $drawCount, EXAM_TIME_MIN]);
$examId = (int) $db->lastInsertId();

if (!$examId) {
    die("建立考試失敗，請重試。<a href='index.php'>返回</a>");
}

// ── 選項打亂 ─────────────────────────────────────
function shuffleOptions(): string
{
    $opts = ['A', 'B', 'C', 'D'];
    shuffle($opts);
    return implode('', $opts);
}

// ── 插入考試題目清單 ──────────────────────────────
$insStmt = $db->prepare(
    "INSERT INTO exam_questions (exam_id, question_id, order_no, shuffled_opts)
     VALUES (?, ?, ?, ?)"
);
foreach ($qIds as $idx => $qId) {
    $insStmt->execute([$examId, (int) $qId, $idx + 1, shuffleOptions()]);
}

// ── 跳轉至考試頁面 ────────────────────────────────
header("Location: exam.php?exam_id={$examId}");
exit;