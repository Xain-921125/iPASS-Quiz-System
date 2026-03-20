<?php
/**
 * api_practice.php — 儲存練習作答記錄
 */
require_once dirname(__DIR__) . '/config.php';
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'msg' => '未登入']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$uid = (int) $_SESSION['user_id'];
$qId = (int) ($input['question_id'] ?? 0);
$userAnswer = strtoupper(trim($input['user_answer'] ?? ''));
$isCorrect = (int) ($input['is_correct'] ?? 0);
$mode = $input['mode'] ?? 'single';

if (!$qId || !in_array($userAnswer, ['A', 'B', 'C', 'D'])) {
    jsonResponse(['ok' => false, 'msg' => '參數錯誤'], 400);
}
if (!in_array($mode, ['single', 'category', 'wrong']))
    $mode = 'single';

$db = getDB();

// 取得正確答案
$qStmt = $db->prepare("SELECT correct_answer FROM questions WHERE id=? AND is_active=1");
$qStmt->execute([$qId]);
$qRow = $qStmt->fetch();
if (!$qRow)
    jsonResponse(['ok' => false, 'msg' => '題目不存在'], 404);

$correctAnswer = $qRow['correct_answer'];
$isCorrect = (int) ($userAnswer === $correctAnswer);

$db->prepare(
    "INSERT INTO practice_logs (user_id, question_id, mode, user_answer, correct_answer, is_correct)
     VALUES (?,?,?,?,?,?)"
)->execute([$uid, $qId, $mode, $userAnswer, $correctAnswer, $isCorrect]);

jsonResponse(['ok' => true, 'is_correct' => $isCorrect, 'correct_answer' => $correctAnswer]);