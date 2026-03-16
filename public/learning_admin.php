<?php
/**
 * learning_admin.php — 教學資源管理
 * 所有登入用戶皆可新增，但只能編輯/刪除自己新增的資源
 * （created_by = NULL 的系統初始資料只有 uid=1 可管理）
 */
require_once dirname(__DIR__) . '/config.php';
requireLogin();

$db  = getDB();
$uid = (int)$_SESSION['user_id'];

$msg      = '';
$error    = '';
$editItem = null;

// ── 處理 POST 動作 ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── 刪除 ──
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            // 確認有權限（自己的 or uid=1 可刪所有）
            $check = $db->prepare(
                "SELECT id, created_by FROM learning_resources WHERE id=?"
            );
            $check->execute([$id]);
            $row = $check->fetch();

            if (!$row) {
                $error = '找不到該筆資源';
            } elseif ($uid !== 1 && $row['created_by'] !== $uid) {
                $error = '⚠️ 你只能刪除自己新增的資源';
            } else {
                $db->prepare("DELETE FROM learning_resources WHERE id=?")
                   ->execute([$id]);
                $msg = '✅ 已刪除該筆資源';
            }
        }

    // ── 新增 / 編輯 ──
    } elseif (in_array($action, ['add', 'edit'])) {
        $id          = (int)($_POST['id'] ?? 0);
        $title       = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $url         = trim($_POST['url'] ?? '');
        $type        = $_POST['type'] ?? 'article';
        $subject     = $_POST['subject'] ?? 'general';
        $icon        = trim($_POST['icon'] ?? '📄');
        $sort_order  = (int)($_POST['sort_order'] ?? 0);
        $is_active   = isset($_POST['is_active']) ? 1 : 0;

        // 驗證
        if (!$title || !$url) {
            $error = '標題與連結為必填欄位';
        } elseif (!filter_var($url, FILTER_VALIDATE_URL)) {
            $error = '連結格式不正確，請確認包含 https://';
        } elseif (!in_array($type, ['official','youtube','article','concept'])) {
            $error = '資源類型無效';
        } elseif (!in_array($subject, ['sci1','sci2','general'])) {
            $error = '科目選項無效';
        } else {
            if ($action === 'add') {
                $db->prepare(
                    "INSERT INTO learning_resources
                     (title, description, url, type, subject, icon, sort_order, is_active, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?)"
                )->execute([$title,$description,$url,$type,$subject,$icon,$sort_order,$is_active,$uid]);
                $msg = '✅ 新增成功！';

            } else {
                // 編輯：先確認有權限
                $check = $db->prepare(
                    "SELECT id, created_by FROM learning_resources WHERE id=?"
                );
                $check->execute([$id]);
                $row = $check->fetch();

                if (!$row) {
                    $error = '找不到該筆資源';
                } elseif ($uid !== 1 && $row['created_by'] !== $uid) {
                    $error = '⚠️ 你只能編輯自己新增的資源';
                } else {
                    $db->prepare(
                        "UPDATE learning_resources
                         SET title=?, description=?, url=?, type=?, subject=?,
                             icon=?, sort_order=?, is_active=?
                         WHERE id=?"
                    )->execute([
                        $title,$description,$url,$type,$subject,
                        $icon,$sort_order,$is_active,$id
                    ]);
                    $msg = '✅ 更新成功！';
                }
            }
        }
    }
}

// 若有 edit_id，撈取該筆資料（並確認有權限）
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM learning_resources WHERE id=?");
    $stmt->execute([(int)$_GET['edit']]);
    $item = $stmt->fetch();
    if ($item && ($uid === 1 || $item['created_by'] === $uid)) {
        $editItem = $item;
    } elseif ($item) {
        $error = '⚠️ 你只能編輯自己新增的資源';
    }
}

// 撈取所有資源（含新增者名稱）
$all = $db->query(
    "SELECT lr.*, u.display_name AS creator_name
     FROM learning_resources lr
     LEFT JOIN users u ON u.id = lr.created_by
     ORDER BY lr.subject, lr.sort_order, lr.id"
)->fetchAll();

$subjectLabel = ['sci1'=>'第一科','sci2'=>'第二科','general'=>'通用'];
$typeLabel    = ['official'=>'官方文件','youtube'=>'YouTube','article'=>'文章','concept'=>'知識點'];
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
<title>教學資源管理 — iPASS 練習系統</title>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
.admin-hero {
    background: linear-gradient(135deg,#0a1628,#0d1f3a,#0a0e17);
    border-bottom:1px solid var(--border); padding:24px 0; margin-bottom:28px;
}
.admin-hero-title { font-size:20px; font-weight:900; }

/* 表單 */
.form-card {
    background:var(--surface); border:1px solid var(--border);
    border-radius:var(--radius); padding:24px; margin-bottom:28px;
}
.form-card h3 {
    font-size:16px; font-weight:700; margin-bottom:20px;
    padding-bottom:12px; border-bottom:1px solid var(--border);
}
.form-grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
.form-group { display:flex; flex-direction:column; gap:6px; }
.form-group.full { grid-column:1/-1; }
.form-group label { font-size:13px; color:var(--text-muted); font-weight:500; }
.form-group input,
.form-group select,
.form-group textarea {
    background:var(--surface2); border:1px solid var(--border);
    color:var(--text); border-radius:8px; padding:10px 12px;
    font-family:var(--font); font-size:14px; transition:border-color .15s;
}
.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus { outline:none; border-color:var(--accent); }
.form-group textarea { resize:vertical; min-height:90px; }
.form-actions {
    display:flex; gap:10px; margin-top:20px;
    padding-top:16px; border-top:1px solid var(--border);
}
.checkbox-row {
    display:flex; align-items:center; gap:8px;
    font-size:14px; cursor:pointer;
}
.checkbox-row input { width:16px; height:16px; cursor:pointer; }

/* 訊息 */
.alert { padding:12px 16px; border-radius:8px; margin-bottom:20px; font-size:14px; font-weight:600; }
.alert-success { background:var(--green-dim); color:var(--green); border:1px solid var(--green); }
.alert-error   { background:var(--red-dim);   color:var(--red);   border:1px solid var(--red); }

/* 表格 */
.res-table { width:100%; }
.res-table th {
    background:var(--surface2); color:var(--text-muted); font-size:12px;
    text-transform:uppercase; letter-spacing:.05em;
    padding:10px 14px; text-align:left; border-bottom:1px solid var(--border);
}
.res-table td { padding:11px 14px; border-bottom:1px solid var(--border); font-size:14px; vertical-align:middle; }
.res-table tr:last-child td { border-bottom:none; }
.res-table tr:hover td { background:var(--surface2); }
.res-table .inactive td { opacity:.4; }

.url-cell { max-width:180px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.url-cell a { color:var(--accent); font-size:12px; }

/* 提示 */
.permission-note {
    background:var(--accent-dim); border:1px solid var(--accent);
    border-radius:8px; padding:10px 14px; font-size:13px;
    color:var(--text-muted); margin-bottom:20px;
}
.permission-note strong { color:var(--accent); }

.no-perm { opacity:.35; cursor:not-allowed; pointer-events:none; }

@media(max-width:700px){
    .form-grid { grid-template-columns:1fr; }
    .form-group.full { grid-column:1; }
    .hide-mobile { display:none; }
}
</style>
</head>
<body>

<?php $currentPage = 'learning'; include '_nav.php'; ?>

<!-- Hero -->
<div class="admin-hero">
    <div class="container">
        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
            <div>
                <div class="admin-hero-title">⚙️ 教學資源管理</div>
                <div style="font-size:13px;color:var(--text-muted);margin-top:4px;">
                    新增、編輯、刪除教學資源
                </div>
            </div>
            <a href="learning.php" class="btn btn-outline">← 返回教學頁面</a>
        </div>
    </div>
</div>

<div class="container page-content" style="padding-top:0;">

    <!-- 訊息 -->
    <?php if ($msg):  ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($error):?><div class="alert alert-error">⚠️ <?= h($error) ?></div><?php endif; ?>

    <!-- 權限說明 -->
    <div class="permission-note">
        💡 <strong>說明：</strong>所有登入用戶皆可新增教學資源。
        編輯與刪除僅限<strong>自己新增的資源</strong>。
        系統內建的初始資料僅管理員可修改。
    </div>

    <!-- ── 新增 / 編輯表單 ────────────────────────── -->
    <div class="form-card">
        <h3><?= $editItem ? '✏️ 編輯資源' : '➕ 新增教學資源' ?></h3>
        <form method="POST" action="learning_admin.php">
            <input type="hidden" name="action" value="<?= $editItem ? 'edit' : 'add' ?>">
            <?php if ($editItem): ?>
            <input type="hidden" name="id" value="<?= (int)$editItem['id'] ?>">
            <?php endif; ?>

            <div class="form-grid">

                <!-- 標題 -->
                <div class="form-group full">
                    <label>標題 <span style="color:var(--red)">*</span></label>
                    <input type="text" name="title" required maxlength="200"
                           placeholder="例：Google 機器學習速成課程"
                           value="<?= h($editItem['title'] ?? '') ?>">
                </div>

                <!-- URL -->
                <div class="form-group full">
                    <label>連結 URL <span style="color:var(--red)">*</span></label>
                    <input type="url" name="url" required maxlength="500"
                           placeholder="https://..."
                           value="<?= h($editItem['url'] ?? '') ?>">
                </div>

                <!-- 描述 -->
                <div class="form-group full">
                    <label>說明描述</label>
                    <textarea name="description" maxlength="1000"
                              placeholder="簡要說明這個資源的內容與適合學習的場景（80~150字為佳）"
                    ><?= h($editItem['description'] ?? '') ?></textarea>
                </div>

                <!-- 資源類型 -->
                <div class="form-group">
                    <label>資源類型</label>
                    <select name="type">
                        <?php foreach ([
                            'official' => '📋 官方文件',
                            'youtube'  => '▶️ YouTube 影片',
                            'article'  => '📝 文章 / 部落格',
                            'concept'  => '💡 知識點整理',
                        ] as $val => $lbl): ?>
                        <option value="<?= $val ?>"
                            <?= ($editItem['type'] ?? 'article') === $val ? 'selected' : '' ?>>
                            <?= $lbl ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 對應科目 -->
                <div class="form-group">
                    <label>對應科目</label>
                    <select name="subject">
                        <option value="sci1"    <?= ($editItem['subject'] ?? '') === 'sci1'    ? 'selected' : '' ?>>第一科：AI 基礎概論</option>
                        <option value="sci2"    <?= ($editItem['subject'] ?? '') === 'sci2'    ? 'selected' : '' ?>>第二科：生成式 AI</option>
                        <option value="general" <?= ($editItem['subject'] ?? 'general') === 'general' ? 'selected' : '' ?>>通用（兩科皆適用）</option>
                    </select>
                </div>

                <!-- 圖示 Emoji -->
                <div class="form-group">
                    <label>圖示 Emoji</label>
                    <input type="text" name="icon" maxlength="10" placeholder="📄"
                           value="<?= h($editItem['icon'] ?? '📄') ?>">
                </div>

                <!-- 排序 -->
                <div class="form-group">
                    <label>排序順序（數字小的排前面）</label>
                    <input type="number" name="sort_order" min="0" max="9999"
                           value="<?= (int)($editItem['sort_order'] ?? 0) ?>">
                </div>

                <!-- 啟用 -->
                <div class="form-group full">
                    <label class="checkbox-row">
                        <input type="checkbox" name="is_active" value="1"
                               <?= ($editItem['is_active'] ?? 1) ? 'checked' : '' ?>>
                        啟用顯示（取消勾選則隱藏但不刪除）
                    </label>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <?= $editItem ? '💾 儲存修改' : '➕ 新增資源' ?>
                </button>
                <?php if ($editItem): ?>
                <a href="learning_admin.php" class="btn btn-outline">取消</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- ── 資源列表 ────────────────────────────────── -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">📋 所有教學資源（共 <?= count($all) ?> 筆）</span>
            <span style="font-size:12px;color:var(--text-muted);">
                灰色列 = 你無權編輯（他人或系統資料）
            </span>
        </div>
        <div style="overflow-x:auto;">
        <table class="res-table">
            <thead>
                <tr>
                    <th>圖示</th>
                    <th>標題</th>
                    <th>科目</th>
                    <th>類型</th>
                    <th class="hide-mobile">排序</th>
                    <th class="hide-mobile">連結</th>
                    <th class="hide-mobile">新增者</th>
                    <th>狀態</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($all as $r):
                // 判斷目前用戶是否有權限操作此列
                $canEdit = ($uid === 1 || $r['created_by'] === $uid);
            ?>
            <tr class="<?= !$r['is_active'] ? 'inactive' : '' ?>">
                <td style="font-size:20px;"><?= h($r['icon']) ?></td>
                <td style="font-weight:600;max-width:180px;"><?= h($r['title']) ?></td>
                <td>
                    <?php
                    $subBadge = ['sci1'=>'badge-blue','sci2'=>'badge-blue','general'=>'badge-gray'];
                    ?>
                    <span class="badge <?= $subBadge[$r['subject']] ?? 'badge-gray' ?>">
                        <?= $subjectLabel[$r['subject']] ?? $r['subject'] ?>
                    </span>
                </td>
                <td>
                    <?php
                    $typeBadge = ['official'=>'badge-blue','youtube'=>'badge-red','article'=>'badge-green','concept'=>'badge-yellow'];
                    ?>
                    <span class="badge <?= $typeBadge[$r['type']] ?? 'badge-gray' ?>">
                        <?= $typeLabel[$r['type']] ?? $r['type'] ?>
                    </span>
                </td>
                <td class="hide-mobile" style="font-family:var(--font-mono);color:var(--text-muted);">
                    <?= $r['sort_order'] ?>
                </td>
                <td class="url-cell hide-mobile">
                    <a href="<?= h($r['url']) ?>" target="_blank">
                        <?= h(parse_url($r['url'], PHP_URL_HOST) ?: '連結') ?>
                    </a>
                </td>
                <td class="hide-mobile" style="font-size:12px;color:var(--text-muted);">
                    <?= $r['created_by'] ? h($r['creator_name'] ?: '用戶#'.$r['created_by']) : '系統' ?>
                </td>
                <td>
                    <?php if ($r['is_active']): ?>
                    <span class="badge badge-green">顯示</span>
                    <?php else: ?>
                    <span class="badge badge-gray">隱藏</span>
                    <?php endif; ?>
                </td>
                <td>
                    <div style="display:flex;gap:6px;">
                        <?php if ($canEdit): ?>
                        <!-- 有權限 -->
                        <a href="learning_admin.php?edit=<?= $r['id'] ?>"
                           class="btn btn-outline btn-sm">✏️ 編輯</a>
                        <form method="POST" action="learning_admin.php"
                              onsubmit="return confirm('確定刪除「<?= h(addslashes($r['title'])) ?>」？\n此動作無法復原。')">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">🗑️</button>
                        </form>
                        <?php else: ?>
                        <!-- 無權限：灰色鎖定按鈕 -->
                        <span class="btn btn-outline btn-sm no-perm"
                              title="僅限新增者才能編輯">🔒 編輯</span>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$all): ?>
            <tr>
                <td colspan="9" style="text-align:center;color:var(--text-muted);padding:32px;">
                    尚無資料，請從上方表單新增第一筆教學資源
                </td>
            </tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>

</div>
</body>
</html>