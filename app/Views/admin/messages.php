<?= $this->extend("layout") ?>
<?= $this->section("content") ?>

<div class="card">
  <h2>Messages
    <span class="muted" style="font-weight:400">
      -- <a href="/messages">all</a> · <a href="/messages?direction=in">inbound</a> · <a href="/messages?direction=out">outbound</a>
    </span>
  </h2>
  <table>
    <tr><th>ID</th><th>Dir</th><th>From</th><th>To</th><th>Body</th><th>Media</th><th>Type</th><th>Status</th><th>Error</th><th>Created</th></tr>
    <?php foreach ($messages as $m): ?>
      <tr>
        <td class="muted"><?= $m["id"] ?></td>
        <td><?= $m["direction"] === "in" ? "&#8592;" : "&#8594;" ?></td>
        <td><?= esc($m["from_addr"]) ?></td>
        <td><?= esc($m["to_addr"]) ?></td>
        <td style="max-width:300px;word-break:break-word"><?= esc(mb_strimwidth((string) $m["body"], 0, 120, "…")) ?></td>
        <td>
          <?php foreach ($m["attachments"] as $a):
            $isImg = str_starts_with(strtolower((string) $a["mime"]), "image/"); ?>
            <a href="/media/<?= $a["id"] ?>" target="_blank">
              <?php if ($isImg): ?>
                <img src="/media/<?= $a["id"] ?>" alt="<?= esc($a["filename"]) ?>"
                     loading="lazy" style="max-width:120px;max-height:90px;display:block;margin:2px 0;border:1px solid #ddd">
              <?php endif; ?>
              <?= esc($a["filename"]) ?> (<?= round($a["size"] / 1024) ?>KB)
            </a>
            <button type="button" class="small sharebtn" data-url="<?= esc($a["share_url"] ?? "", "attr") ?>" title="Copy shareable link">copy link</button><br>
          <?php endforeach; ?>
        </td>
        <td><?= esc($m["type"]) ?></td>
        <td><span class="pill <?= $m["status"] === "failed" ? "bad" : "ok" ?>"><?= esc($m["status"]) ?></span></td>
        <td class="muted"><?= esc($m["error"]) ?></td>
        <td class="muted"><?= esc($m["created_at"]) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$messages): ?><tr><td colspan="10" class="muted">No messages.</td></tr><?php endif; ?>
  </table>
</div>

<?= $this->endSection() ?>
