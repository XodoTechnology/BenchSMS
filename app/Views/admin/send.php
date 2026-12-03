<?= $this->extend('layout') ?>
<?= $this->section('content') ?>

<div class="card">
  <h2>Send a test message</h2>
  <?php if ($result): ?><div class="flash"><?= esc($result) ?></div><?php endif; ?>
  <form method="post" action="/send">
    <?= csrf_field() ?>
    <div class="row"><input name="to" placeholder="To (+614…)" required></div>
    <div class="row"><textarea name="body" rows="4" placeholder="Message body -- emoji fine 🎉"></textarea></div>
    <div class="row"><input name="media_url" placeholder="Media URL (optional -- sends as MMS)"></div>
    <button type="submit">Queue message</button>
  </form>
  <p class="muted">The phone picks this up on its next poll and sends it from the SIM.</p>
</div>

<?= $this->endSection() ?>
