<?= $this->extend('layout') ?>
<?= $this->section('content') ?>

<div class="card">
  <h2>Devices</h2>
  <table>
    <tr><th>Name</th><th>Number</th><th>Token</th><th>State</th><th>Last seen</th><th></th></tr>
    <?php foreach ($devices as $d):
      $online = $d['last_seen_at'] && strtotime($d['last_seen_at']) > time() - 120; ?>
      <tr>
        <td><?= esc($d['name']) ?></td>
        <td><?= esc($d['phone_number']) ?></td>
        <td class="muted"><?= esc($d['token_hint']) ?>…</td>
        <td>
          <span class="pill <?= $online ? 'ok' : 'dim' ?>"><?= $online ? 'online' : 'offline' ?></span>
          <?= $d['enabled'] ? '' : '<span class="pill bad">disabled</span>' ?>
          <?= $d['battery'] !== null ? '<span class="muted">' . esc($d['battery']) . '%</span>' : '' ?>
        </td>
        <td class="muted"><?= esc($d['last_seen_at']) ?></td>
        <td>
          <form class="inline" method="post" action="/devices/<?= $d['id'] ?>/toggle"><?= csrf_field() ?><button class="small"><?= $d['enabled'] ? 'Disable' : 'Enable' ?></button></form>
          <form class="inline" method="post" action="/devices/<?= $d['id'] ?>/delete" onsubmit="return confirm('Remove this device?')"><?= csrf_field() ?><button class="small danger">Remove</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$devices): ?><tr><td colspan="6" class="muted">No devices paired.</td></tr><?php endif; ?>
  </table>
  <form method="post" action="/pairing/new" style="margin-top:12px">
    <?= csrf_field() ?>
    <button type="submit">Generate pairing code</button>
  </form>
</div>

<div class="card">
  <h2>API keys</h2>
  <p class="muted">Used by client apps (TechBench "generic" provider, scripts). Auth header: <code>Authorization: Bearer &lt;key&gt;</code></p>
  <table>
    <tr><th>Name</th><th>Key</th><th>Last used</th><th></th></tr>
    <?php foreach ($keys as $k): ?>
      <tr>
        <td><?= esc($k['name']) ?></td>
        <td class="muted"><?= esc($k['key_hint']) ?>…</td>
        <td class="muted"><?= esc($k['last_used_at']) ?></td>
        <td><form class="inline" method="post" action="/keys/<?= $k['id'] ?>/delete" onsubmit="return confirm('Delete this key? Clients using it will fail.')"><?= csrf_field() ?><button class="small danger">Delete</button></form></td>
      </tr>
    <?php endforeach; ?>
  </table>
  <form method="post" action="/keys/new" class="row" style="margin-top:12px">
    <?= csrf_field() ?>
    <input name="name" placeholder="Key name (e.g. techbench)" required>
    <button type="submit" style="flex:0">Create key</button>
  </form>
</div>

<div class="card">
  <h2>Webhooks</h2>
  <p class="muted">Inbound texts + status changes are POSTed here as form fields: <code>From, To, Body, MessageSid, NumMedia, MediaUrl0…</code>. For TechBench, paste its SMS webhook URL (<code>…/api/webhooks/sms/{token}</code>) as an <b>inbound</b> webhook.</p>
  <table>
    <tr><th>Name</th><th>URL</th><th>Events</th><th>On</th><th></th></tr>
    <?php foreach ($webhooks as $w): ?>
      <tr>
        <td><?= esc($w['name']) ?></td>
        <td style="max-width:280px;word-break:break-all"><?= esc($w['url']) ?></td>
        <td><?= esc($w['event']) ?></td>
        <td><span class="pill <?= $w['enabled'] ? 'ok' : 'dim' ?>"><?= $w['enabled'] ? 'yes' : 'no' ?></span></td>
        <td>
          <form class="inline" method="post" action="/webhooks/<?= $w['id'] ?>/toggle"><?= csrf_field() ?><button class="small"><?= $w['enabled'] ? 'Disable' : 'Enable' ?></button></form>
          <form class="inline" method="post" action="/webhooks/<?= $w['id'] ?>/test"><?= csrf_field() ?><button class="small">Test</button></form>
          <form class="inline" method="post" action="/webhooks/<?= $w['id'] ?>/delete" onsubmit="return confirm('Delete this webhook?')"><?= csrf_field() ?><button class="small danger">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
  <form method="post" action="/webhooks/new" style="margin-top:12px">
    <?= csrf_field() ?>
    <div class="row">
      <input name="name" placeholder="Name (e.g. TechBench)">
      <input name="url" placeholder="https://…/api/webhooks/sms/TOKEN" required>
      <input name="secret" placeholder="Signing secret (optional)">
      <select name="event" style="flex:0 0 140px">
        <option value="inbound">inbound</option>
        <option value="status">status</option>
        <option value="call">call</option>
        <option value="all">all</option>
      </select>
      <button type="submit" style="flex:0">Add</button>
    </div>
  </form>

  <?php if ($deliveries): ?>
    <h2 style="margin-top:18px">Recent deliveries</h2>
    <table>
      <tr><th>ID</th><th>Webhook</th><th>Msg</th><th>Event</th><th>Attempts</th><th>Last code</th><th>Status</th></tr>
      <?php foreach ($deliveries as $dl): ?>
        <tr>
          <td class="muted"><?= $dl['id'] ?></td>
          <td class="muted"><?= $dl['webhook_id'] ?></td>
          <td class="muted"><?= $dl['message_id'] ?></td>
          <td><?= esc($dl['event']) ?></td>
          <td class="muted"><?= esc($dl['attempts']) ?></td>
          <td><?= esc($dl['last_code']) ?><?= $dl['last_error'] ? ' <span class="muted">' . esc($dl['last_error']) . '</span>' : '' ?></td>
          <td><span class="pill <?= $dl['delivered_at'] ? 'ok' : 'bad' ?>"><?= $dl['delivered_at'] ? 'delivered' : (!empty($dl['dead_at']) ? 'dead' : 'pending') ?></span></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Admin password</h2>
  <form method="post" action="/password" class="row">
    <?= csrf_field() ?>
    <input type="password" name="new_password" placeholder="New password (min 8 chars)" required>
    <button type="submit" style="flex:0">Change</button>
  </form>
</div>

<?= $this->endSection() ?>
