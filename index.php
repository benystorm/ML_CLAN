
<?php
session_start();

$title = "ML CLAN";
$error = "";
$success = "";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function db() {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $url = getenv('DATABASE_URL');
    if (!$url) throw new Exception("DATABASE_URL تنظیم نشده است.");

    $db = parse_url($url);
    if (!$db || empty($db['host']) || empty($db['path'])) {
        throw new Exception("آدرس دیتابیس معتبر نیست.");
    }

    $dsn = "mysql:host=".$db['host'].
           ";port=".($db['port'] ?? 3306).
           ";dbname=".ltrim($db['path'], '/').
           ";charset=utf8mb4";

    $pdo = new PDO($dsn, rawurldecode($db['user'] ?? ''),
        rawurldecode($db['pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);

    $pdo->exec("CREATE TABLE IF NOT EXISTS applications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        real_name VARCHAR(100) NOT NULL,
        family_name VARCHAR(100) DEFAULT '',
        experience VARCHAR(150) NOT NULL,
        play_hours VARCHAR(100) NOT NULL,
        rubika_id VARCHAR(100) NOT NULL,
        age VARCHAR(30) NOT NULL,
        game_username VARCHAR(100) NOT NULL,
        city VARCHAR(150) NOT NULL,
        reason TEXT NOT NULL,
        pvp_score VARCHAR(30) NOT NULL,
        field_type VARCHAR(50) NOT NULL,
        status VARCHAR(20) DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Keep existing applications and add the optional phone field safely.
    $phoneColumn = $pdo->query("SHOW COLUMNS FROM applications LIKE 'phone'")->fetch();
    if (!$phoneColumn) {
        $pdo->exec("ALTER TABLE applications ADD phone VARCHAR(30) NULL AFTER family_name");
    }
    $pdo->exec("ALTER TABLE applications MODIFY experience TEXT NOT NULL");

    $pdo->exec("CREATE TABLE IF NOT EXISTS support_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        player_name VARCHAR(100) NOT NULL,
        rubika_id VARCHAR(100) NOT NULL,
        topic VARCHAR(150) NOT NULL,
        message TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    return $pdo;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

try {
    $pdo = db();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
            throw new Exception("درخواست نامعتبر است. صفحه را دوباره باز کنید.");
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'apply') {
            $required = ['real_name', 'experience', 'play_hours', 'rubika_id', 'age', 'game_username', 'city', 'reason', 'pvp_score', 'field_type'];
            foreach ($required as $field) {
                if (trim($_POST[$field] ?? '') === '') {
                    throw new Exception("لطفاً همه سؤال‌های ضروری را پر کنید.");
                }
            }

            $age = (int)($_POST['age'] ?? 0);
            $pvp = (int)($_POST['pvp_score'] ?? 0);
            if ($age < 1 || $age > 120) throw new Exception("سن باید بین ۱ تا ۱۲۰ باشد.");
            if ($pvp < 1 || $pvp > 10) throw new Exception("امتیاز PVP باید بین ۱ تا ۱۰ باشد.");

            $stmt = $pdo->prepare("INSERT INTO applications
                (real_name, family_name, phone, experience, play_hours,
                rubika_id, age, game_username, city, reason,
                pvp_score, field_type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                trim($_POST['real_name'] ?? ''),
                trim($_POST['family_name'] ?? ''),
                trim($_POST['phone'] ?? '') ?: null,
                trim($_POST['experience'] ?? ''),
                trim($_POST['play_hours'] ?? ''),
                trim($_POST['rubika_id'] ?? ''),
                (string)$age,
                trim($_POST['game_username'] ?? ''),
                trim($_POST['city'] ?? ''),
                trim($_POST['reason'] ?? ''),
                (string)$pvp,
                trim($_POST['field_type'] ?? '')
            ]);
            $success = "درخواست عضویت شما با موفقیت ثبت شد!";
        }

        if ($action === 'support') {
            $stmt = $pdo->prepare("INSERT INTO support_messages
                (player_name, rubika_id, topic, message)
                VALUES (?, ?, ?, ?)");

            $stmt->execute([
                trim($_POST['player_name'] ?? ''),
                trim($_POST['rubika_id'] ?? ''),
                trim($_POST['topic'] ?? ''),
                trim($_POST['message'] ?? '')
            ]);

            $success = "پیام شما برای مدیریت ارسال شد.";
        }

        if ($action === 'login') {
            $adminPassword = getenv('ADMIN_PASSWORD');

            if (!$adminPassword) {
                throw new Exception("رمز مدیریت در تنظیمات سرور تعریف نشده است.");
            }

            if (hash_equals($adminPassword, $_POST['password'] ?? '')) {
                session_regenerate_id(true);
                $_SESSION['admin'] = true;
                header("Location: ?admin");
                exit;
            } else {
                $error = "رمز مدیریت اشتباه است.";
            }
        }

        if ($action === 'logout') {
            unset($_SESSION['admin']);
            session_regenerate_id(true);
            header("Location: /");
            exit;
        }

        if (!empty($_SESSION['admin'])) {
            $id = (int)($_POST['id'] ?? 0);

            if ($action === 'approve' || $action === 'reject') {
                $status = $action === 'approve' ? 'approved' : 'rejected';
                $stmt = $pdo->prepare("UPDATE applications SET status=? WHERE id=?");
                $stmt->execute([$status, $id]);
            }

            if ($action === 'delete') {
                $stmt = $pdo->prepare("DELETE FROM applications WHERE id=?");
                $stmt->execute([$id]);
            }

            if ($action === 'delete_message') {
                $stmt = $pdo->prepare("DELETE FROM support_messages WHERE id=?");
                $stmt->execute([$id]);
            }

            if (in_array($action, ['approve','reject','delete','delete_message'])) {
                header("Location: ?admin");
                exit;
            }
        }
    }

    $applications = [];
    $messages = [];
    $members = [];

    if (!empty($_SESSION['admin'])) {
        $applications = $pdo->query("SELECT * FROM applications ORDER BY id DESC")->fetchAll();
        $messages = $pdo->query("SELECT * FROM support_messages ORDER BY id DESC")->fetchAll();
    }

    $members = $pdo->query("SELECT real_name, game_username
        FROM applications WHERE status='approved' ORDER BY id DESC")->fetchAll();

} catch (Throwable $ex) {
    $error = $ex->getMessage();
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ML CLAN | درخواست عضویت</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--gold:#d9a52b;--bg:#090909;--panel:#141414;--line:#303030;--muted:#aaa}
*{box-sizing:border-box}body{margin:0;background:radial-gradient(ellipse at top,#242014 0,#090909 52%);color:#f5f5f5;font-family:Vazirmatn,Tahoma,sans-serif;min-height:100vh}
header{text-align:center;background:#111;padding:25px 12px;border-bottom:2px solid #d6ad45}.logo{font-size:38px;font-weight:800;letter-spacing:4px;color:var(--gold);text-shadow:0 0 24px #d9a52b55}header p{color:#ccc}
nav{display:flex;justify-content:center;flex-wrap:wrap;gap:10px;padding:18px}nav a,.btn{background:linear-gradient(100deg,#a97814,#f0c45a);color:#15110a;padding:12px 17px;border-radius:10px;text-decoration:none;font-weight:800;border:0;cursor:pointer}
main{max-width:850px;margin:25px auto;padding:12px}.hero{text-align:center;padding:25px 10px}.hero h1,h1,h2{color:#e7bd53}
.card{background:linear-gradient(145deg,#171717,#101010);border:1px solid #3b321d;border-radius:20px;padding:24px;margin:20px 0;box-shadow:0 18px 60px #0006}p{line-height:2;color:#ddd}
label{display:block;color:#e7bd53;font-weight:700;margin:18px 0 8px}input,textarea,select{width:100%;background:#0b0b0b;border:1px solid #393939;color:#fff;border-radius:11px;padding:13px;font:inherit;outline:none;margin:7px 0 14px}input:focus,textarea:focus,select:focus{border-color:var(--gold)}textarea{min-height:90px;resize:vertical}button{font-family:Vazirmatn,Tahoma,sans-serif}.btn{display:inline-block;margin:4px}.join-btn{width:100%;margin-top:24px;padding:14px;font-size:16px}
.pill{display:inline-block;border:1px solid #4b3b19;color:var(--gold);border-radius:30px;padding:4px 13px;font-size:12px}.shield{width:100%;height:145px;border:1px solid #5a451d;border-radius:16px;background:linear-gradient(135deg,#171717,#29200e);display:grid;place-items:center;margin:15px 0;color:var(--gold);font-size:64px;font-weight:800;letter-spacing:5px}.sub{color:var(--muted);font-size:13px;margin:0}.hint{font-size:12px;color:#aaa;margin:0 0 8px}.radios{display:flex;flex-wrap:wrap;gap:10px}.choice{display:flex;align-items:center;gap:8px;background:#0b0b0b;border:1px solid #333;border-radius:10px;padding:10px 12px;font-size:14px;margin:0}.choice input{width:auto;margin:0;accent-color:var(--gold)}input[type=range]{accent-color:var(--gold);padding:0}.score{color:var(--gold);font-size:25px;font-weight:800}.success{background:#12351d;padding:12px;border-radius:8px;color:#a8f0b5}.error{background:#421919;padding:12px;border-radius:8px;color:#ffaaaa}.item{background:#0d0d0d;border:1px solid #393939;padding:15px;margin:12px 0;border-radius:13px;overflow-wrap:anywhere}.small{color:#aaa;font-size:13px}footer{text-align:center;color:#999;padding:30px}.toprow{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}hr{border-color:#44351c}
@media(max-width:520px){.card{padding:17px}.logo{font-size:32px}}
</style>
</head>
<body>

<header>
<div class="logo">ML CLAN</div>
<p>قدرت، اتحاد و افتخار؛ کنار هم قوی‌تریم!</p>
</header>

<nav>
<a href="#join">عضویت</a>
<a href="#support">ارتباط با مدیریت</a>
<a href="#members">اعضای کلن</a>
<a href="#guide">آموزش</a>
<a href="?admin">مدیریت</a>
</nav>

<main>
<?php if ($success): ?>
<div class="success"><?=e($success)?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="error"><?=e($error)?></div>
<?php endif; ?>

<?php if (isset($_GET['admin']) && empty($_SESSION['admin'])): ?>
<section class="card">
<h2>ورود مدیریت</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
<input type="hidden" name="action" value="login">
<label>رمز مدیریت</label>
<input type="password" name="password" required>
<button class="btn">ورود</button>
</form>
</section>

<?php elseif (!empty($_SESSION['admin'])): ?>
<section class="card">
<h2>پنل مدیریت ML CLAN</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
<input type="hidden" name="action" value="logout">
<button class="btn">خروج از پنل</button>
</form>

<h2>درخواست‌های عضویت</h2>
<?php foreach ($applications as $a): ?>
<div class="item">
<strong>درخواست شماره <?=e($a['id'])?></strong>
<p class="small">تاریخ: <?=e($a['created_at'])?> | وضعیت: <?=e($a['status'])?></p>
<?php
$labels = [
'real_name'=>'نام واقعی','family_name'=>'فامیل','phone'=>'شماره موبایل',
'experience'=>'سابقه ماینکرفت بدراک','play_hours'=>'ساعات بازی روزانه',
'rubika_id'=>'آیدی روبیکا','age'=>'سن',
'game_username'=>'یوزرنیم بازی','city'=>'استان و شهر',
'reason'=>'دلیل عضویت','pvp_score'=>'امتیاز PVP',
'field_type'=>'زمینه عضویت'
];
foreach ($labels as $key=>$label):
?>
<p><strong><?=e($label)?>:</strong> <?=nl2br(e($a[$key]))?></p>
<?php endforeach; ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
<input type="hidden" name="id" value="<?=e($a['id'])?>">
<button class="btn" name="action" value="approve">تأیید</button>
<button class="btn" name="action" value="reject">رد</button>
<button class="btn" name="action" value="delete" onclick="return confirm('درخواست حذف شود؟')">حذف</button>
</form>
</div>
<?php endforeach; ?>

<h2>پیام‌های کاربران</h2>
<?php foreach ($messages as $m): ?>
<div class="item">
<p>نام: <?=e($m['player_name'])?></p>
<p>آیدی روبیکا: <?=e($m['rubika_id'])?></p>
<p>موضوع: <?=e($m['topic'])?></p>
<p>پیام: <?=nl2br(e($m['message']))?></p>
<p class="small"><?=e($m['created_at'])?></p>
<form method="post">
<input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
<input type="hidden" name="id" value="<?=e($m['id'])?>">
<button class="btn" name="action" value="delete_message">حذف پیام</button>
</form>
</div>
<?php endforeach; ?>
</section>

<?php else: ?>

<section class="hero">
<h1>به ML CLAN خوش آمدید</h1>
<p>برای پیوستن به خانواده ML CLAN فرم عضویت را تکمیل کن.</p>
</section>

<section class="card" id="join">
<header style="background:transparent;border:0;padding:0;margin-bottom:24px">
<div class="logo">ML CLAN</div><span class="pill">فرم رسمی عضویت</span>
<div class="shield">ML</div><h1>فرم ورود به کلن ML</h1>
<p class="sub">لطفاً اطلاعات خود را دقیق و صادقانه وارد کنید.</p>
</header>
<form method="post">
<input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
<input type="hidden" name="action" value="apply">
<label>۱. نام واقعی *</label><input name="real_name" required maxlength="80" placeholder="نام واقعی شما">
<label>۲. فامیل (اختیاری)</label><input name="family_name" maxlength="80" placeholder="نام خانوادگی">
<label>۳. شماره موبایل (اختیاری)</label><p class="hint">شماره موبایل فقط جهت اعتماد است. اگر مشکلی دارید که جدی است، این قسمت را خالی بگذارید. شماره فقط برای مدیران مجاز قابل مشاهده خواهد بود.</p><input name="phone" type="tel" maxlength="30" placeholder="شماره موبایل">
<label>۴. سابقه بازی در ماینکرفت بدراک *</label><textarea name="experience" required maxlength="1000" placeholder="مثلاً ۲ سال سابقه بازی دارم..."></textarea>
<label>۵. چند ساعت در روز می‌توانید پلی بدهید؟ *</label><div class="radios">
<label class="choice"><input type="radio" name="play_hours" value="کمتر از ۱ ساعت" required> کمتر از ۱ ساعت</label>
<label class="choice"><input type="radio" name="play_hours" value="۱ تا ۲ ساعت"> ۱ تا ۲ ساعت</label>
<label class="choice"><input type="radio" name="play_hours" value="۲ تا ۴ ساعت"> ۲ تا ۴ ساعت</label>
<label class="choice"><input type="radio" name="play_hours" value="۴ تا ۶ ساعت"> ۴ تا ۶ ساعت</label>
<label class="choice"><input type="radio" name="play_hours" value="بیشتر از ۶ ساعت"> بیشتر از ۶ ساعت</label></div>
<label>۶. آیدی روبیکا (مثال: rubika@) *</label><input name="rubika_id" required maxlength="100" placeholder="rubika@">
<label>۷. سن *</label><input name="age" type="number" min="1" max="120" required placeholder="سن شما">
<label>۸. یوزرنیم (اسم داخل بازی) *</label><input name="game_username" required maxlength="80" placeholder="Minecraft Username">
<label>۹. استان / شهر *</label><input name="city" required maxlength="120" placeholder="مثلاً کرمان / کرمان">
<label>۱۰. چرا می‌خواهید عضو کلن ML شوید؟ *</label><textarea name="reason" required maxlength="1500" placeholder="دلیل خود را بنویسید..."></textarea>
<label>۱۱. به PVP خود صادقانه نمره دهید</label><div class="score"><span id="score">5</span> از ۱۰</div><input name="pvp_score" id="pvp" type="range" min="1" max="10" value="5">
<label>۱۲. در چه زمینه‌ای عضو کلن می‌شوید؟ *</label><div class="radios">
<label class="choice"><input type="radio" name="field_type" value="BUILD" required> BUILD 🏗️</label>
<label class="choice"><input type="radio" name="field_type" value="PVP"> PVP ⚔️</label>
<label class="choice"><input type="radio" name="field_type" value="هر دو"> هر دو</label></div>
<button class="btn join-btn">ارسال درخواست عضویت</button>
</form>
</section>
<section class="card" id="support">
<h2>ارتباط با مدیریت</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
<input type="hidden" name="action" value="support">

<label>نام شما</label>
<input name="player_name" required>

<label>آیدی روبیکا</label>
<input name="rubika_id" required>

<label>موضوع پیام</label>
<input name="topic" required>

<label>متن پیام</label>
<textarea name="message" required></textarea>

<button class="btn">ارسال پیام</button>
</form>
</section>

<section class="card" id="members">
<h2>اعضای تأییدشده ML CLAN</h2>
<?php if (!$members): ?>
<p>هنوز عضوی تأیید نشده است.</p>
<?php else: foreach ($members as $member): ?>
<div class="item">
<?=e($member['game_username'])?> — <?=e($member['real_name'])?>
</div>
<?php endforeach; endif; ?>
</section>

<section class="card" id="guide">
<h2>آموزش‌ها</h2>
<p>آموزش‌های ML CLAN به‌زودی در این قسمت قرار می‌گیرند.</p>
</section>

<?php endif; ?>
</main>

<footer>© ML CLAN - تمامی حقوق محفوظ است</footer>
<script>const pvp=document.getElementById("pvp");if(pvp){pvp.addEventListener("input",()=>{document.getElementById("score").textContent=pvp.value;});}</script>
</body>
</html>
