<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="/assets/logo.png">
<title>BenchSMS -- <?= esc($title ?? 'Gateway') ?></title>
<style>
  :root { --bg:#0f1115; --card:#1a1d24; --border:#2a2e38; --fg:#e6e8ee; --dim:#9aa0ae; --accent:#4f8cff; }
  * { box-sizing:border-box; }
  body { margin:0; background:var(--bg); color:var(--fg); font:14px/1.5 system-ui,sans-serif; }
  nav { background:var(--card); border-bottom:1px solid var(--border); padding:10px 20px; display:flex; gap:18px; align-items:center; }
  nav a { color:var(--dim); text-decoration:none; }
  nav a:hover { color:var(--fg); }
  nav .brand { color:var(--fg); font-weight:700; margin-right:12px; }
  main { max-width:1000px; margin:24px auto; padding:0 20px; }
  .card { background:var(--card); border:1px solid var(--border); border-radius:8px; padding:16px; margin-bottom:16px; }
  .card h2 { margin:0 0 12px; font-size:15px; }
  table { width:100%; border-collapse:collapse; }
  th, td { text-align:left; padding:7px 9px; border-bottom:1px solid var(--border); vertical-align:top; }
  th { color:var(--dim); font-weight:600; font-size:12px; text-transform:uppercase; letter-spacing:.04em; }
  input, select, textarea { background:#12151b; color:var(--fg); border:1px solid var(--border); border-radius:6px; padding:8px 10px; width:100%; font:inherit; }
  button, .btn { background:var(--accent); color:#fff; border:0; border-radius:6px; padding:8px 14px; font:inherit; cursor:pointer; text-decoration:none; display:inline-block; }
  button.small { padding:4px 10px; font-size:12px; }
  button.danger { background:#c0392b; }
  form.inline { display:inline; }
  .flash { background:#1d3325; border:1px solid #2e5d3f; color:#9fe0b6; padding:10px 14px; border-radius:6px; margin-bottom:16px; word-break:break-all; }
  .muted { color:var(--dim); }
  .pill { display:inline-block; padding:2px 8px; border-radius:99px; font-size:12px; }
  .pill.ok { background:#1d3325; color:#9fe0b6; }
  .pill.bad { background:#3a1d1d; color:#e09f9f; }
  .pill.dim { background:#23262e; color:var(--dim); }
  .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:12px; }
  .stat { font-size:24px; font-weight:700; }
  .row { display:flex; gap:10px; margin-bottom:10px; }
  .row > * { flex:1; }
</style>
</head>
<body>
<nav>
  <img src="/assets/logo.png" alt="" width="26" height="26" style="border-radius:6px;vertical-align:-6px;margin-right:8px">
  <span class="brand">BenchSMS</span>
  <a href="/">Dashboard</a>
  <a href="/messages">Messages</a>
  <a href="/send">Send</a>
  <a href="/settings">Settings</a>
  <span style="flex:1"></span>
  <a href="/logout">Logout</a>
</nav>
<main>
  <?php if ($flash = session()->getFlashdata('flash')): ?>
    <div class="flash"><?= esc($flash) ?></div>
  <?php endif; ?>
  <?= $this->renderSection('content') ?>
</main>
<script>
document.querySelectorAll(".sharebtn").forEach(function (b) {
  b.addEventListener("click", function () {
    var u = b.getAttribute("data-url");
    var done = function () {
      var t = b.textContent; b.textContent = "copied";
      setTimeout(function () { b.textContent = t; }, 1200);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(u).then(done, function () { prompt("Copy link:", u); });
    } else {
      var i = document.createElement("input"); i.value = u;
      document.body.appendChild(i); i.select(); document.execCommand("copy"); i.remove(); done();
    }
  });
});
</script>
</body>
</html>
