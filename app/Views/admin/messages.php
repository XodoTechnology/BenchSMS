<?= $this->extend("layout") ?>
<?= $this->section("content") ?>

<div class="card">
  <h2>Messages
    <span class="muted" style="font-weight:400">
      -- <?= count($messages) ?> shown<?= ($q || $dir || $type) ? ' (filtered)' : '' ?>
      · click a row for the full message
    </span>
  </h2>

  <form method="get" action="/messages" class="msgfilters">
    <input type="text" name="q" value="<?= esc($q) ?>"
           placeholder="Search number, text or subject…" autocomplete="off">
    <select name="direction">
      <option value="">all dirs</option>
      <option value="in" <?= ($dir ?? '') === 'in' ? 'selected' : '' ?>>inbound</option>
      <option value="out" <?= ($dir ?? '') === 'out' ? 'selected' : '' ?>>outbound</option>
    </select>
    <select name="type">
      <option value="">all types</option>
      <?php foreach (['sms', 'mms', 'call'] as $t): ?>
        <option value="<?= $t ?>" <?= ($type ?? '') === $t ? 'selected' : '' ?>><?= $t ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" style="flex:0 0 auto">Search</button>
    <?php if (($q ?? '') !== '' || ($dir ?? '') !== '' || ($type ?? '') !== ''): ?>
      <a href="/messages" class="btn" style="flex:0 0 auto;background:#2a2e38">clear</a>
    <?php endif; ?>
  </form>

  <table>
    <tr><th></th><th>Time</th><th>Dir</th><th>Type</th><th>Peer</th><th>Preview</th><th>Status</th></tr>
    <?php foreach ($messages as $m):
      $peer = $m["direction"] === "in" ? ($m["from_addr"] ?? "") : ($m["to_addr"] ?? "");
      $preview = trim((string) ($m["body"] ?? "")) !== "" ? $m["body"]
          : (($m["type"] ?? "") === "call" ? "call attempt" : "(no body)"); ?>
      <tr class="msgrow" data-t="d<?= $m["id"] ?>">
        <td class="muted" style="width:14px">&#9656;</td>
        <td class="muted nowrap"><?= esc((string) $m["created_at"]) ?></td>
        <td><?= ($m["direction"] ?? "") === "in" ? "&#8592;" : "&#8594;" ?></td>
        <td><span class="pill t-<?= esc((string) $m["type"]) ?>"><?= esc((string) $m["type"]) ?></span></td>
        <td class="nowrap"><?= esc((string) $peer) ?></td>
        <td class="preview">
          <?= esc(mb_strimwidth((string) $preview, 0, 90, "…")) ?>
          <?php if (!empty($m["media_count"])): ?>
            <span class="muted">[<?= (int) $m["media_count"] ?> media]</span>
          <?php endif; ?>
        </td>
        <td><span class="pill <?= ($m["status"] ?? "") === "failed" ? "bad" : "ok" ?>"><?= esc((string) $m["status"]) ?></span></td>
      </tr>
      <tr class="detail" id="d<?= $m["id"] ?>" style="display:none">
        <td colspan="7">
          <pre class="msgbody"><?= esc(trim((string) ($m["body"] ?? "")) !== "" ? (string) $m["body"] : "(no body)") ?></pre>
          <div class="meta muted">
            #<?= (int) $m["id"] ?> · sid <?= esc((string) ($m["sid"] ?? "")) ?>
            · <?= esc((string) ($m["from_addr"] ?? "")) ?> &rarr; <?= esc((string) ($m["to_addr"] ?? "")) ?>
            <?php if (!empty($m["subject"])): ?> · subject: <?= esc((string) $m["subject"]) ?><?php endif; ?>
            · received <?= esc((string) ($m["received_at"] ?? "—")) ?>
            · sent <?= esc((string) ($m["sent_at"] ?? "—")) ?>
            <?php if (($m["status"] ?? "") === "failed" && !empty($m["error"])): ?>
              · <span style="color:#e09f9f">error: <?= esc((string) $m["error"]) ?></span>
            <?php endif; ?>
          </div>
          <?php foreach ($m["attachments"] as $a):
            $isImg = str_starts_with(strtolower((string) $a["mime"]), "image/"); ?>
            <a href="/media/<?= $a["id"] ?>" target="_blank" class="att">
              <?php if ($isImg): ?>
                <img src="/media/<?= $a["id"] ?>" alt="<?= esc($a["filename"]) ?>"
                     loading="lazy">
              <?php endif; ?>
              <?= esc($a["filename"]) ?> (<?= round($a["size"] / 1024) ?>KB)
            </a>
            <button type="button" class="small sharebtn" data-url="<?= esc($a["share_url"] ?? "", "attr") ?>" title="Copy shareable link">copy link</button><br>
          <?php endforeach; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$messages): ?>
      <tr><td colspan="7" class="muted">No messages<?= $q ? ' matching “' . esc($q) . '”' : '' ?>.</td></tr>
    <?php endif; ?>
  </table>
</div>

<style>
  .msgfilters { display:flex; gap:8px; margin-bottom:14px; flex-wrap:wrap; }
  .msgfilters input[type=text] { flex:2 1 220px; }
  .msgfilters select { flex:0 0 110px; }
  .msgrow { cursor:pointer; }
  .msgrow:hover td { background:#20242e; }
  .msgrow.open td:first-child { color:var(--accent); }
  .detail > td { background:#14171e; padding:10px 14px; }
  .msgbody {
    margin:0 0 8px; padding:10px 12px; background:#0f1219;
    border:1px solid var(--border); border-radius:6px;
    white-space:pre-wrap; word-break:break-word;
    font:12.5px/1.55 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
    max-height:340px; overflow:auto;
  }
  .meta { font-size:12px; }
  .preview { max-width:360px; word-break:break-word; }
  .nowrap { white-space:nowrap; }
  .att { display:inline-block; margin:4px 8px 4px 0; }
  .att img { max-width:140px; max-height:100px; display:block; margin-bottom:3px; border:1px solid var(--border); border-radius:4px; }
  .pill.t-sms  { background:#1d2f4d; color:#8fb8ff; }
  .pill.t-mms  { background:#3a2a52; color:#c4a8ff; }
  .pill.t-call { background:#1d4034; color:#7fe0b0; }
</style>
<script>
document.querySelectorAll(".msgrow").forEach(function (r) {
  r.addEventListener("click", function () {
    var d = document.getElementById(r.getAttribute("data-t"));
    var open = d.style.display !== "none";
    d.style.display = open ? "none" : "table-row";
    r.classList.toggle("open", !open);
  });
});
</script>

<?= $this->endSection() ?>
