<?php
/**
 * api_bookmark.php — 書籤新增/移除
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
$action = $input['action'] ?? 'add';

if (!$qId)
    jsonResponse(['ok' => false, 'msg' => '參數錯誤'], 400);

$db = getDB();

if ($action === 'add') {
    $db->prepare(
        "INSERT IGNORE INTO bookmarks (user_id, question_id) VALUES (?,?)"
    )->execute([$uid, $qId]);
    jsonResponse(['ok' => true, 'bookmarked' => true]);
} else {
    $db->prepare(
        "DELETE FROM bookmarks WHERE user_id=? AND question_id=?"
    )->execute([$uid, $qId]);
    jsonResponse(['ok' => true, 'bookmarked' => false]);
}