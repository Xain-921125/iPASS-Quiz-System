<?php
/**
 * login.php — 登入 / 註冊頁面
 */
require_once dirname(__DIR__) . '/config.php';

// 已登入直接跳首頁
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$mode = $_GET['mode'] ?? 'login'; // login | register

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $mode = $_POST['mode'] ?? 'login';

    if (!$username || !$password) {
        $error = '請填寫帳號與密碼。';
    } elseif ($mode === 'register') {
        // ── 註冊 ──
        $display = trim($_POST['display_name'] ?? '') ?: $username;
        $db = getDB();
        $exist = $db->prepare('SELECT id FROM users WHERE username = ?');
        $exist->execute([$username]);
        if ($exist->fetch()) {
            $error = '此帳號已被使用，請換一個。';
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $ins = $db->prepare('INSERT INTO users (username, display_name, password_hash) VALUES (?,?,?)');
            $ins->execute([$username, $display, $hash]);
            $_SESSION['user_id'] = $db->lastInsertId();
            $_SESSION['display_name'] = $display;
            header('Location: index.php');
            exit;
        }
    } else {
        // ── 登入 ──
        $db = getDB();
        $stmt = $db->prepare('SELECT id, display_name, password_hash FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['display_name'] = $user['display_name'];
            $db->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
            header('Location: index.php');
            exit;
        } else {
            $error = '帳號或密碼錯誤，請再試一次。';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <title>登入 — iPASS AI 應用規劃師練習系統</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@400;500;700;900&family=JetBrains+Mono:wght@500&display=swap">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .auth-wrap {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: var(--bg);
        }

        .auth-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 40px;
            width: 100%;
            max-width: 420px;
            animation: fadeUp .4s ease;
        }

        .auth-logo {
            text-align: center;
            margin-bottom: 28px;
        }

        .auth-logo .badge {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            background: linear-gradient(135deg, var(--accent-dim), #1a1040);
            border: 1px solid var(--accent);
            border-radius: 14px;
            padding: 12px 22px;
        }

        .auth-logo .badge-icon-wrap {
            position: relative;
            width: 42px;
            height: 42px;
        }

        .auth-logo .badge-icon {
            width: 42px;
            height: 42px;
            background: linear-gradient(135deg, var(--accent) 0%, #a371f7 100%);
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
            font-weight: 700;
            font-family: var(--font-mono);
            color: #fff;
            letter-spacing: -.5px;
            box-shadow: 0 2px 16px rgba(79, 158, 255, .4);
        }

        .auth-logo .badge-dot {
            position: absolute;
            width: 11px;
            height: 11px;
            background: var(--green);
            border-radius: 50%;
            bottom: -1px;
            right: -1px;
            border: 2px solid var(--bg);
        }

        .auth-logo .badge-text {
            font-size: 13px;
            color: var(--text-muted);
            line-height: 1.4;
        }

        .auth-logo .badge-text strong {
            display: block;
            font-size: 15px;
            color: var(--text);
        }

        h2.auth-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 24px;
            text-align: center;
        }

        .tab-row {
            display: flex;
            gap: 0;
            border: 1px solid var(--border);
            border-radius: 10px;
            overflow: hidden;
            margin-bottom: 24px;
        }

        .tab-btn {
            flex: 1;
            padding: 10px;
            background: none;
            border: none;
            color: var(--text-muted);
            font-family: var(--font);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all .15s;
        }

        .tab-btn.active {
            background: var(--accent);
            color: #0d1117;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 6px;
            font-weight: 500;
        }

        .form-group input {
            width: 100%;
            background: var(--surface2);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 11px 14px;
            color: var(--text);
            font-family: var(--font);
            font-size: 15px;
            transition: border-color .15s;
        }

        .form-group input:focus {
            outline: none;
            border-color: var(--accent);
        }

        .error-msg {
            background: var(--red-dim);
            border: 1px solid var(--red);
            color: var(--red);
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            margin-bottom: 16px;
        }

        .btn-full {
            width: 100%;
            padding: 13px;
            background: var(--accent);
            color: #0d1117;
            border: none;
            border-radius: 10px;
            font-family: var(--font);
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: all .2s;
        }

        .btn-full:hover {
            background: #79b8ff;
            transform: translateY(-1px);
        }

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>

<body>
    <div class="auth-wrap">
        <div class="auth-card">
            <div class="auth-logo">
                <div class="badge">
                    <div class="badge-icon-wrap">
                        <div class="badge-icon">iP</div>
                        <div class="badge-dot"></div>
                    </div>
                    <div class="badge-text">
                        <strong>iPASS 練習系統</strong>
                        AI 應用規劃師初級
                    </div>
                </div>
            </div>

            <div class="tab-row">
                <button class="tab-btn <?= $mode === 'login' ? 'active' : '' ?>" onclick="setMode('login')">登入</button>
                <button class="tab-btn <?= $mode === 'register' ? 'active' : '' ?>"
                    onclick="setMode('register')">註冊帳號</button>
            </div>

            <?php if ($error): ?>
                <div class="error-msg">⚠️ <?= h($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php" id="authForm">
                <input type="hidden" name="mode" id="modeInput" value="<?= h($mode) ?>">

                <div class="form-group" id="displayGroup" style="<?= $mode === 'login' ? 'display:none' : '' ?>">
                    <label>顯示名稱</label>
                    <input type="text" name="display_name" placeholder="你的名字（可空白）">
                </div>
                <div class="form-group">
                    <label>帳號</label>
                    <input type="text" name="username" placeholder="輸入帳號" required autocomplete="username">
                </div>
                <div class="form-group">
                    <label>密碼</label>
                    <input type="password" name="password" placeholder="輸入密碼" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn-full" id="submitBtn">
                    <?= $mode === 'login' ? '登入' : '建立帳號' ?>
                </button>
            </form>
        </div>
    </div>
    <script>
        function setMode(m) {
            document.getElementById('modeInput').value = m;
            document.getElementById('displayGroup').style.display = m === 'register' ? '' : 'none';
            document.getElementById('submitBtn').textContent = m === 'register' ? '建立帳號' : '登入';
            document.querySelectorAll('.tab-btn').forEach((btn, i) => {
                btn.classList.toggle('active', (i === 0 && m === 'login') || (i === 1 && m === 'register'));
            });
        }
    </script>
</body>

</html>