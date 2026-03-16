<?php
/**
 * api_answer.php — 即時儲存單題作答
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
$qId = (int) ($input['question_id'] ?? 0);
$userAns = strtoupper(trim($input['user_answer'] ?? ''));
$uid = (int) $_SESSION['user_id'];

if (!$examId || !$qId || !in_array($userAns, ['A', 'B', 'C', 'D'])) {
    jsonResponse(['ok' => false, 'msg' => '參數錯誤'], 400);
}

$db = getDB();

// 確認這場考試屬於此用戶且進行中
$exam = $db->prepare("SELECT id FROM exams WHERE id=? AND user_id=? AND status='in_progress'");
$exam->execute([$examId, $uid]);
if (!$exam->fetch()) {
    jsonResponse(['ok' => false, 'msg' => '考試不存在或已結束'], 403);
}

// 取得正確答案（從打亂對照表反推）
$eqStmt = $db->prepare(
    "SELECT eq.shuffled_opts, q.correct_answer
     FROM exam_questions eq
     JOIN questions q ON q.id = eq.question_id
     WHERE eq.exam_id=? AND eq.question_id=?"
);
$eqStmt->execute([$examId, $qId]);
$eq = $eqStmt->fetch();
if (!$eq) {
    jsonResponse(['ok' => false, 'msg' => '題目不存在'], 404);
}

// shuffled_opts 例：「CADB」表示顯示A=原始C、顯示B=原始A...
// 用戶看到的 userAns 是顯示字母，要轉回原始字母
$shuffleArr = str_split($eq['shuffled_opts']); // ['C','A','D','B']
$dispIdx = ord($userAns) - 65;              // A=0,B=1,C=2,D=3
$origLetter = $shuffleArr[$dispIdx] ?? $userAns;
$isCorrect = (int) ($origLetter === $eq['correct_answer']);

// UPSERT 作答記錄
$db->prepare(
    "INSERT INTO answer_logs (exam_id,user_id,question_id,user_answer,correct_answer,is_correct,answered_at)
     VALUES (?,?,?,?,?,?,NOW())
     ON DUPLICATE KEY UPDATE user_answer=VALUES(user_answer), is_correct=VALUES(is_correct), answered_at=NOW()"
)->execute([$examId, $uid, $qId, $origLetter, $eq['correct_answer'], $isCorrect]);

jsonResponse(['ok' => true]);