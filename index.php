
<?php
$title = "ML CLAN";
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($title) ?></title>
<style>
*{box-sizing:border-box}
body{
 margin:0;
 background:#090909;
 color:#fff;
 font-family:Tahoma,Arial,sans-serif;
}
header{
 padding:25px 15px;
 text-align:center;
 background:#111;
 border-bottom:1px solid #c49a32;
}
.logo{color:#e7bd53;font-size:32px;font-weight:bold}
nav{display:flex;justify-content:center;flex-wrap:wrap;gap:10px;padding:18px}
nav a,.btn{
 color:#111;background:#d6ad45;
 padding:12px 18px;border-radius:9px;
 text-decoration:none;font-weight:bold;
}
main{max-width:850px;margin:35px auto;padding:15px}
.hero{text-align:center;padding:35px 10px}
h1{color:#e7bd53;font-size:32px}
h2{color:#e7bd53}
.card{
 background:#151515;border:1px solid #393022;
 border-radius:14px;padding:22px;margin:18px 0;
}
p{line-height:2;color:#ddd}
button{border:0;cursor:pointer;font-size:15px}
footer{text-align:center;padding:25px;color:#999}
</style>
</head>
<body>
<header>
 <div class="logo">ML CLAN</div>
 <p>به خانواده ما خوش آمدید</p>
</header>

<nav>
 <a href="#join">عضویت</a>
 <a href="#support">ارتباط با مدیریت</a>
 <a href="#guide">آموزش</a>
</nav>

<main>
 <section class="hero">
  <h1>به ML CLAN خوش آمدید</h1>
  <p>قدرت، اتحاد و افتخار؛ کنار هم قوی‌تریم!</p>
 </section>

 <section class="card" id="join">
  <h2>عضویت در کلن</h2>
  <p>برای درخواست عضویت در ML CLAN آماده شو.</p>
  <p>فرم عضویت در مرحله بعد به این بخش اضافه می‌شود.</p>
 </section>

 <section class="card" id="support">
  <h2>ارتباط با مدیریت</h2>
  <p>بخش ارسال پیام و پیگیری درخواست‌ها به‌زودی فعال می‌شود.</p>
 </section>

 <section class="card" id="guide">
  <h2>آموزش‌ها</h2>
  <p>آموزش‌های مربوط به کلن در این بخش قرار می‌گیرند.</p>
 </section>
</main>

<footer>© ML CLAN</footer>
</body>
</html>
