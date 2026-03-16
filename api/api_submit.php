<?php
/**
 * api_submit.php — 結算考試（計算分數、寫入成績）
 */
require_once dirname(__DIR__) . '/config.php';
// config.php 已呼叫 session_start()，此處直接使用 $_SESSION
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'msg' => '未登入']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$examId = (int) ($input['exam_id'] ?? 0);
$timeout = (bool) ($input['timeout'] ?? false);
$uid = (int) $_SESSION['user_id'];

if (!$examId)
    jsonResponse(['ok' => false, 'msg' => '參數錯誤'], 400);

$db = getDB();

// 確認考試
$exam = $db->prepare("SELECT * FROM exams WHERE id=? AND user_id=? AND status='in_progress'");
$exam->execute([$examId, $uid]);
$exam = $exam->fetch();
if (!$exam)
    jsonResponse(['ok' => false, 'msg' => '考試不存在或已結束'], 403);

// 統計答對題數
$correct = (int) $db->prepare("SELECT COUNT(*) FROM answer_logs WHERE exam_id=? AND is_correct=1")
    ->execute([$examId]) ? $db->query("SELECT COUNT(*) FROM answer_logs WHERE exam_id=$examId AND is_correct=1")->fetchColumn() : 0;

// 重新查（安全方式）
$cStmt = $db->prepare("SELECT COUNT(*) FROM answer_logs WHERE exam_id=? AND is_correct=1");
$cStmt->execute([$examId]);
$correctCount = (int) $cStmt->fetchColumn();

$totalQ = (int) $exam['total_q'];
$score = round($correctCount / max($totalQ, 1) * 100, 1);

// 用 MySQL 計算耗時，避免時區差異
$tsStmt = $db->prepare(
    "SELECT UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(started_at) AS elapsed_sec FROM exams WHERE id=?"
);
$tsStmt->execute([$examId]);
$elapsed = (int) $tsStmt->fetchColumn();
$timeSpentMin = max(1, ceil($elapsed / 60));

$status = $timeout ? 'timeout' : 'completed';

// 更新考試
$db->prepare(
    "UPDATE exams SET status=?, correct_count=?, score=?, time_spent=?, finished_at=NOW() WHERE id=?"
)->execute([$status, $correctCount, $score, $timeSpentMin, $examId]);

// 補齊未作答題目（寫入 NULL 記錄）
$allQStmt = $db->prepare("SELECT question_id, correct_answer FROM exam_questions eq JOIN questions q ON q.id=eq.question_id WHERE eq.exam_id=?");
$allQStmt->execute([$examId]);
$allQs = $allQStmt->fetchAll();

$insLog = $db->prepare(
    "INSERT IGNORE INTO answer_logs (exam_id,user_id,question_id,user_answer,correct_answer,is_correct)
     VALUES (?,?,?,NULL,?,0)"
);
foreach ($allQs as $q) {
    $insLog->execute([$examId, $uid, $q['question_id'], $q['correct_answer']]);
}

jsonResponse(['ok' => true, 'score' => $score, 'correct' => $correctCount, 'total' => $totalQ]);