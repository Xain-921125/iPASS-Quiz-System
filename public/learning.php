<?php
/**
 * learning.php — 教學資源頁面（資料庫版）
 */
require_once dirname(__DIR__) . '/config.php';
requireLogin();

$db = getDB();
$currentPage = 'learning';

// 從資料庫撈取所有啟用的教學資源
$stmt = $db->query(
    "SELECT * FROM learning_resources
     WHERE is_active = 1
     ORDER BY subject ASC, sort_order ASC, id ASC"
);
$resources = $stmt->fetchAll();

// 依科目分組
$grouped = ['sci1' => [], 'sci2' => [], 'general' => []];
foreach ($resources as $r) {
    $grouped[$r['subject']][] = $r;
}

// 類型對應樣式
$typeMap = [
    'official' => ['label' => '官方文件', 'badge' => 'badge-blue', 'card' => 'type-official', 'icon_bg' => 'icon-official'],
    'youtube' => ['label' => 'YouTube', 'badge' => 'badge-red', 'card' => 'type-youtube', 'icon_bg' => 'icon-youtube'],
    'article' => ['label' => '文章', 'badge' => 'badge-green', 'card' => 'type-article', 'icon_bg' => 'icon-article'],
    'concept' => ['label' => '知識點', 'badge' => 'badge-yellow', 'card' => 'type-concept', 'icon_bg' => 'icon-concept'],
];
$subjectLabel = [
    'sci1' => ['title' => '🤖 第一科：人工智慧基礎概論', 'sub' => '涵蓋機器學習、深度學習、資料處理、AI 法規'],
    'sci2' => ['title' => '✨ 第二科：生成式 AI 應用與規劃', 'sub' => '涵蓋 LLM、Prompt Engineering、RAG、AI Agent'],
    'general' => ['title' => '📌 通用資源', 'sub' => '兩科皆適用的學習資源'],
];
?>
<!DOCTYPE html>
<html lang="zh-Hant">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <title>教學資源 — iPASS AI 應用規劃師練習系統</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .learning-hero {
            background: linear-gradient(135deg, #0a1628 0%, #0d1f3a 40%, #0a0e17 100%);
            border-bottom: 1px solid var(--border);
            padding: 36px 0 32px;
            margin-bottom: 36px;
        }

        .learning-hero-title {
            font-size: 26px;
            font-weight: 900;
            margin-bottom: 6px;
            background: linear-gradient(90deg, var(--accent), #a371f7);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .learning-hero-sub {
            font-size: 14px;
            color: var(--text-muted);
        }

        .hero-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
        }

        /* 篩選 Tab */
        .category-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 28px;
            flex-wrap: wrap;
        }

        .cat-tab {
            padding: 8px 18px;
            border-radius: 99px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text-muted);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all .15s;
            font-family: var(--font);
        }

        .cat-tab:hover {
            border-color: var(--accent);
            color: var(--accent);
        }

        .cat-tab.active {
            background: var(--accent);
            border-color: var(--accent);
            color: #0a0e17;
        }

        /* 資源 Grid */
        .resource-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 18px;
            margin-bottom: 48px;
        }

        .resource-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 20px;
            text-decoration: none;
            color: var(--text);
            transition: all .2s;
            display: flex;
            flex-direction: column;
            gap: 12px;
            position: relative;
            overflow: hidden;
        }

        .resource-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            transition: opacity .2s;
            opacity: 0;
        }

        .resource-card.type-official::before {
            background: linear-gradient(90deg, #4f9eff, #79b8ff);
        }

        .resource-card.type-youtube::before {
            background: linear-gradient(90deg, #ff4444, #ff6b6b);
        }

        .resource-card.type-article::before {
            background: linear-gradient(90deg, #34d058, #6ee08a);
        }

        .resource-card.type-concept::before {
            background: linear-gradient(90deg, #f0b429, #ffd166);
        }

        .resource-card:hover {
            border-color: var(--border2);
            transform: translateY(-3px);
            box-shadow: var(--shadow);
        }

        .resource-card:hover::before {
            opacity: 1;
        }

        .card-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
        }

        .card-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            flex-shrink: 0;
        }

        .icon-official {
            background: var(--accent-dim);
        }

        .icon-youtube {
            background: #2c1010;
        }

        .icon-article {
            background: var(--green-dim);
        }

        .icon-concept {
            background: var(--yellow-dim);
        }

        .card-badges {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .card-title {
            font-size: 15px;
            font-weight: 700;
            line-height: 1.5;
            margin-bottom: 4px;
        }

        .card-desc {
            font-size: 13px;
            color: var(--text-muted);
            line-height: 1.6;
            flex: 1;
        }

        .card-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 4px;
            padding-top: 10px;
            border-top: 1px solid var(--border);
        }

        .card-link-hint {
            color: var(--accent);
            font-weight: 600;
        }

        /* 科目區標題 */
        .section-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 36px 0 18px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--border);
        }

        .section-header h2 {
            font-size: 17px;
            font-weight: 700;
        }

        .section-header span {
            font-size: 12px;
            color: var(--text-muted);
            background: var(--surface2);
            padding: 3px 10px;
            border-radius: 99px;
        }

        /* 官方快捷 */
        .syllabus-card {
            background: linear-gradient(135deg, var(--accent-dim), #0a0e17);
            border: 1px solid var(--accent);
            border-radius: var(--radius);
            padding: 24px;
            margin-bottom: 32px;
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .syllabus-icon {
            font-size: 40px;
        }

        .syllabus-info h3 {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .syllabus-info p {
            font-size: 13px;
            color: var(--text-muted);
        }

        .syllabus-actions {
            margin-left: auto;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        /* 管理按鈕（右上角小按鈕） */
        .admin-btn {
            position: fixed;
            bottom: 84px;
            right: 28px;
            background: linear-gradient(135deg, var(--accent), #a371f7);
            color: #fff;
            border: none;
            border-radius: 50px;
            padding: 12px 22px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 4px 20px rgba(79, 158, 255, .4);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all .2s;
            z-index: 50;
        }

        .admin-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 28px rgba(79, 158, 255, .5);
        }

        .resource-card.hidden {
            display: none;
        }

        @media(max-width:600px) {
            .resource-grid {
                grid-template-columns: 1fr;
            }

            .learning-hero-title {
                font-size: 20px;
            }

            .syllabus-actions {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>

    <?php $currentPage = 'learning';
    include '_nav.php'; ?>

    <!-- Hero -->
    <div class="learning-hero">
        <div class="container">
            <div class="hero-inner">
                <div>
                    <div class="learning-hero-title">📚 教學資源中心</div>
                    <div class="learning-hero-sub">官方文件、影片教學、知識文章，幫你系統性備考 iPASS AI 應用規劃師</div>
                </div>
                <a href="index.php" class="btn btn-outline">← 回首頁</a>
            </div>
        </div>
    </div>

    <div class="container page-content" style="padding-top:0;">

        <!-- 官方快捷 -->
        <div class="syllabus-card">
            <div class="syllabus-icon">🏛️</div>
            <div class="syllabus-info">
                <h3>iPASS AI 應用規劃師 — 官方能力鑑定資訊</h3>
                <p>考試簡章、能力指標、歷屆試題、報名資訊，全部來自工業局官方平台</p>
            </div>
            <div class="syllabus-actions">
                <a href="https://ipd.nat.gov.tw/ipas/certification/AIAP" target="_blank" class="btn btn-primary">🔗
                    官方報考頁面</a>
                <a href="https://ipd.nat.gov.tw/ipas/certification/AIAP/learning-resources" target="_blank"
                    class="btn btn-outline">📄 歷屆試題下載</a>
            </div>
        </div>

        <!-- 篩選 Tab -->
        <div class="category-tabs">
            <button class="cat-tab active" onclick="filterCards('all',this)">全部資源</button>
            <button class="cat-tab" onclick="filterCards('official',this)">📋 官方文件</button>
            <button class="cat-tab" onclick="filterCards('youtube',this)">▶️ 影片教學</button>
            <button class="cat-tab" onclick="filterCards('article',this)">📝 文章 / 部落格</button>
            <button class="cat-tab" onclick="filterCards('concept',this)">💡 知識點整理</button>
        </div>

        <!-- 依科目輸出 -->
        <?php foreach (['sci1', 'sci2', 'general'] as $subj):
            if (empty($grouped[$subj]))
                continue;
            $info = $subjectLabel[$subj];
            ?>
            <div class="section-header">
                <h2><?= $info['title'] ?></h2>
                <span><?= h($info['sub']) ?></span>
            </div>
            <div class="resource-grid">
                <?php foreach ($grouped[$subj] as $r):
                    $t = $typeMap[$r['type']] ?? $typeMap['article'];
                    ?>
                    <a href="<?= h($r['url']) ?>" target="_blank" class="resource-card <?= $t['card'] ?>"
                        data-type="<?= h($r['type']) ?>">
                        <div class="card-top">
                            <div class="card-icon <?= $t['icon_bg'] ?>"><?= h($r['icon']) ?></div>
                            <div class="card-badges">
                                <span class="badge <?= $t['badge'] ?>"><?= $t['label'] ?></span>
                            </div>
                        </div>
                        <div>
                            <div class="card-title"><?= h($r['title']) ?></div>
                            <div class="card-desc"><?= h($r['description']) ?></div>
                        </div>
                        <div class="card-footer">
                            <span><?= h(parse_url($r['url'], PHP_URL_HOST) ?: '外部連結') ?></span>
                            <span class="card-link-hint">前往 →</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

        <?php if (array_sum(array_map('count', $grouped)) === 0): ?>
            <div style="text-align:center;padding:60px 0;color:var(--text-muted);">
                <div style="font-size:48px;margin-bottom:16px;">📭</div>
                <p>目前尚無教學資源<br>請管理員至管理頁面新增</p>
            </div>
        <?php endif; ?>

    </div>

    <!-- 管理按鈕（浮動） -->
    <a href="learning_admin.php" class="admin-btn">⚙️ 管理資源</a>

    <script>
        function filterCards(type, el) {
            document.querySelectorAll('.cat-tab').forEach(t => t.classList.remove('active'));
            el.classList.add('active');
            document.querySelectorAll('.resource-card').forEach(card => {
                card.classList.toggle('hidden', type !== 'all' && card.dataset.type !== type);
            });
        }
    </script>
</body>

</html>