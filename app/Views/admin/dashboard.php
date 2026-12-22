<?= $this->extend('layout') ?>
<?= $this->section('content') ?>

<div class="grid">
  <?php foreach ($devices as $d):
    $online = $d['last_seen_at'] && strtotime($d['last_seen_at']) > time() - 120; ?>
    <div class="card">
      <h2><?= esc($d['name']) ?> <?= $online ? '<span class="pill ok">online</span>' : '<span class="pill dim">offline</span>' ?></h2>
      <div class="muted">
        <?= esc($d['phone_number'] ?: 'no number reported') ?><br>
        <?= $d['battery'] !== null ? 'Battery ' . esc($d['battery']) . '%' : '' ?>
        <?= $d['signal'] ? " · {$d['signal']}" : '' ?><br>
        Last seen <?= $d['last_seen_at'] ? esc($d['last_seen_at']) : 'never' ?>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if (!$devices): ?>
    <div class="card"><h2>No device paired</h2><div class="muted">Generate a pairing code in <a href="/settings">Settings</a> and enter it in the app.</div></div>
  <?php endif; ?>
  <div class="card"><h2>Queued</h2><div class="stat"><?= $queued ?></div></div>
  <div class="card"><h2>Failed</h2><div class="stat"><?= $failed ?></div></div>
  <div class="card"><h2>Webhooks pending</h2><div class="stat"><?= $pendingWh ?></div></div>
</div>

<div class="card">
  <h2>Recent messages</h2>
  <table>
    <tr><th></th><th>Address</th><th>Body</th><th>Type</th><th>Status</th><th>When</th></tr>
    <?php foreach ($recent as $m): ?>
      <tr>
        <td><?= $m['direction'] === 'in' ? '&#8592;' : '&#8594;' ?></td>
        <td><?= esc($m['direction'] === 'in' ? $m['from_addr'] : $m['to_addr']) ?></td>
        <td><?= esc(mb_strimwidth((string) $m['body'], 0, 80, '…')) ?></td>
        <td><?= esc($m['type']) ?></td>
        <td><span class="pill <?= $m['status'] === 'failed' ? 'bad' : ($m['status'] === 'queued' || $m['status'] === 'sending' ? 'dim' : 'ok') ?>"><?= esc($m['status']) ?></span></td>
        <td class="muted"><?= esc($m['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="6" class="muted">No messages yet.</td></tr><?php endif; ?>
  </table>
</div>

<?= $this->endSection() ?>
