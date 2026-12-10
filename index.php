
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
            $fields = [
                'real_name', 'family_name', 'experience',
                'play_hours', 'rubika_id', 'age',
                'game_username', 'city', 'reason',
                'pvp_score', 'field_type'
            ];

            foreach ($fields as $field) {
                if ($field !== 'family_name' &&
                    trim($_POST[$field] ?? '') === '') {
                    throw new Exception("لطفاً همه سؤال‌های ضروری را پر کنید.");
                }
            }

            $stmt = $pdo->prepare("INSERT INTO applications
                (real_name, family_name, experience, play_hours,
                rubika_id, age, game_username, city, reason,
                pvp_score, field_type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $values = [];
            foreach ($fields as $field) {
                $values[] = trim($_POST[$field] ?? '');
            }

            $stmt->execute($values);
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
<title>ML CLAN</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#090909;color:#fff;font-family:Tahoma,Arial,sans-serif}
header{text-align:center;background:#111;padding:28px 12px;border-bottom:2px solid #d6ad45}
.logo{font-size:35px;font-weight:bold;color:#e7bd53}
header p{color:#ccc}
nav{display:flex;justify-content:center;flex-wrap:wrap;gap:10px;padding:18px}
nav a,.btn{background:#d6ad45;color:#111;padding:12px 17px;border-radius:8px;text-decoration:none;font-weight:bold;border:0;cursor:pointer}
main{max-width:850px;margin:25px auto;padding:12px}
.hero{text-align:center;padding:35px 10px}
h1,h2{color:#e7bd53}
.card{background:#151515;border:1px solid #514020;border-radius:14px;padding:22px;margin:20px 0}
p{line-height:2;color:#ddd}
input,textarea,select{width:100%;padding:13px;margin:8px 0 17px;background:#090909;border:1px solid #554321;border-radius:8px;color:white;font-family:Tahoma}
label{color:#e7bd53}
button{font-family:Tahoma}
.btn{display:inline-block;margin:4px}
.success{background:#12351d;padding:12px;border-radius:8px;color:#a8f0b5}
.error{background:#421919;padding:12px;border-radius:8px;color:#ffaaaa}
.item{background:#202020;border:1px solid #514020;padding:15px;margin:12px 0;border-radius:10px;overflow-wrap:anywhere}
.small{color:#aaa;font-size:13px}
footer{text-align:center;color:#999;padding:30px}
hr{border-color:#44351c}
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
'real_name'=>'نام واقعی','family_name'=>'فامیل',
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
<h2>فرم درخواست عضویت</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
<input type="hidden" name="action" value="apply">

<label>۱. نام واقعی</label>
<input name="real_name" required>

<label>۲. فامیل (اختیاری)</label>
<input name="family_name">

<label>۳. سابقه بازی در Minecraft Bedrock</label>
<input name="experience" placeholder="مثلاً ۲ سال" required>

<label>۴. روزانه چند ساعت بازی می‌کنی؟</label>
<input name="play_hours" required>

<label>۵. آیدی روبیکا (مثلاً rubika@)</label>
<input name="rubika_id" required>

<label>۶. سن</label>
<input name="age" required>

<label>۷. یوزرنیم داخل بازی</label>
<input name="game_username" required>

<label>۸. استان و شهر</label>
<input name="city" required>

<label>۹. دلیل عضویت در ML چیست؟</label>
<textarea name="reason" required></textarea>

<label>۱۰. امتیاز صادقانه خودت در PVP از ۱۰</label>
<input name="pvp_score" required>

<label>۱۱. زمینه فعالیت مورد علاقه</label>
<select name="field_type" required>
<option value="">انتخاب کن</option>
<option value="PVP">PVP</option>
<option value="BUILD">BUILD</option>
<option value="هر دو">هر دو</option>
</select>

<button class="btn">ثبت درخواست عضویت</button>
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
</body>
</html>
