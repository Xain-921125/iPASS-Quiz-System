<?php
/**
 * _nav.php — 全站共用導覽列（支援手機版漢堡選單）
 */
$currentPage = $currentPage ?? '';
$navName = $_SESSION['display_name'] ?? '';
?>
<nav class="topnav" style="position:relative;">

    <!-- Logo -->
    <a class="nav-brand" href="index.php">
        <div class="nav-logo-wrap">
            <span class="nav-logo-icon">iP</span>
            <div class="nav-logo-dot"></div>
        </div>
        <div>
            <div class="nav-title">iPASS 練習系統</div>
            <div class="nav-sub">AI 應用規劃師初級</div>
        </div>
    </a>

    <!-- 桌機版按鈕（> 640px 顯示）-->
    <div class="nav-actions">
        <a href="practice.php?mode=single&p=1"
            class="btn btn-sm <?= $currentPage === 'practice' ? 'nav-btn-active' : 'btn-learning' ?>">
            🏋️ 練習
        </a>
        <a href="learning.php"
            class="btn btn-sm <?= $currentPage === 'learning' ? 'nav-btn-active' : 'btn-learning' ?>">
            📚 教學資源
        </a>
        <a href="history.php" class="btn btn-sm <?= $currentPage === 'history' ? 'nav-btn-active' : 'btn-learning' ?>">
            📊 成績記錄
        </a>
        <?php if ($navName): ?>
            <span class="nav-user">👤 <?= htmlspecialchars($navName, ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
        <a href="logout.php" class="btn btn-outline btn-sm">登出</a>
    </div>

    <!-- 漢堡按鈕（< 640px 顯示）-->
    <button class="nav-hamburger" id="navHamburger" onclick="toggleNav()" aria-label="選單">
        <span></span>
        <span></span>
        <span></span>
    </button>

</nav>

<!-- 手機版下拉選單 -->
<div class="nav-dropdown" id="navDropdown">
    <?php if ($navName): ?>
        <div class="nav-dropdown-user">👤 <?= htmlspecialchars($navName, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <a href="index.php" class="btn btn-sm <?= $currentPage === 'home' ? 'nav-btn-active' : 'btn-learning' ?>"
        onclick="closeNav()">
        🏠 首頁
    </a>
    <a href="practice.php?mode=single&p=1"
        class="btn btn-sm <?= $currentPage === 'practice' ? 'nav-btn-active' : 'btn-learning' ?>" onclick="closeNav()">
        🏋️ 練習模式
    </a>
    <a href="learning.php" class="btn btn-sm <?= $currentPage === 'learning' ? 'nav-btn-active' : 'btn-learning' ?>"
        onclick="closeNav()">
        📚 教學資源
    </a>
    <a href="history.php" class="btn btn-sm <?= $currentPage === 'history' ? 'nav-btn-active' : 'btn-learning' ?>"
        onclick="closeNav()">
        📊 成績記錄
    </a>
    <a href="logout.php" class="btn btn-outline btn-sm">登出</a>
</div>

<script>
    function toggleNav() {
        const btn = document.getElementById('navHamburger');
        const dropdown = document.getElementById('navDropdown');
        btn.classList.toggle('open');
        dropdown.classList.toggle('open');
    }
    function closeNav() {
        document.getElementById('navHamburger').classList.remove('open');
        document.getElementById('navDropdown').classList.remove('open');
    }
    // 點選單外關閉
    document.addEventListener('click', function (e) {
        const btn = document.getElementById('navHamburger');
        const menu = document.getElementById('navDropdown');
        if (btn && menu && !btn.contains(e.target) && !menu.contains(e.target)) {
            btn.classList.remove('open');
            menu.classList.remove('open');
        }
    });
</script>

<!-- ── 至頂按鈕（全站共用）── -->
<button class="scroll-top-btn" id="scrollTopBtn" onclick="window.scrollTo({top:0,behavior:'smooth'})"
    title="回到頂端">↑</button>

<script>
    (function () {
        var btn = document.getElementById('scrollTopBtn');
        if (!btn) return;
        window.addEventListener('scroll', function () {
            btn.classList.toggle('visible', window.scrollY > 300);
        }, { passive: true });
    })();
</script>