<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>BenchSMS -- Login</title>
<style>
  body { margin:0; min-height:100vh; display:grid; place-items:center; background:#0f1115; color:#e6e8ee; font:14px/1.5 system-ui,sans-serif; }
  .card { background:#1a1d24; border:1px solid #2a2e38; border-radius:8px; padding:28px; width:320px; }
  h1 { margin:0 0 18px; font-size:18px; }
  input { background:#12151b; color:#e6e8ee; border:1px solid #2a2e38; border-radius:6px; padding:10px; width:100%; font:inherit; margin-bottom:12px; box-sizing:border-box; }
  button { background:#4f8cff; color:#fff; border:0; border-radius:6px; padding:10px; width:100%; font:inherit; cursor:pointer; }
  .err { background:#3a1d1d; color:#e09f9f; padding:8px 12px; border-radius:6px; margin-bottom:12px; }
</style>
</head>
<body>
<div class="card">
  <h1><img src="/assets/logo.png" alt="" width="32" height="32" style="border-radius:8px;vertical-align:-8px;margin-right:10px">BenchSMS</h1>
  <?php if ($error): ?><div class="err"><?= esc($error) ?></div><?php endif; ?>
  <form method="post" action="/login">
    <?= csrf_field() ?>
    <input type="password" name="password" placeholder="Admin password" autofocus required>
    <button type="submit">Sign in</button>
  </form>
  <?php if ($needEnv): ?>
    <p style="color:#9aa0ae;font-size:12px;margin:14px 0 0">First run: password comes from the <code>ADMIN_PASSWORD</code> env var.</p>
  <?php endif; ?>
  <p style="color:#9aa0ae;font-size:12px;margin:14px 0 0;text-align:center">
    Gateway phone app: <a href="/downloads/BenchSMS-latest.apk" style="color:#7aa5ff">download APK</a>
  </p>
</div>
</body>
</html>
