<?php
/**
 * Havi riport: a hónap interaktív riportjának titkos linkje (megnyitás, másolás, küldés e-mailben, új link) és rövid kivonata.
 *
 * @var \Xperion\Auth\Access $access @var array $data @var callable $e @var callable $ic @var callable $tip
 */
$months = $data['months'] ?? [];
$month = $data['month'] ?? '';
$link = $data['link'] ?? null;
$rd = $data['report'] ?? null;
$canManage = $access->can('decide');
$label = static fn (string $m): string => \Xperion\Monthly\ReportLinks::label($m);
$sub = 'A hónap cikkei, döntései és összefoglalója egy látványos, görgethető oldalon. A link belépés nélkül nyílik, mindig a friss adatokat mutatja, és bárkinek továbbküldhető.';
$actions = $months ? '<label class="sr-only" for="rptMonth">Hónap</label><select class="select month-select" id="rptMonth">' . implode('', array_map(static fn ($m) => '<option value="' . $e($m['month']) . '"' . ($m['month'] === $month ? ' selected' : '') . '>' . $e($label($m['month'])) . '</option>', $months)) . '</select>' : '';
require __DIR__ . '/_head.php';
?>
<?php if (!$months): ?>
<section class="panel"><div class="empty-state"><b>Még nincs havi riport</b><span>Az első havi futás után itt jelenik meg a hónap riportja és a linkje.</span></div></section>
<?php else: ?>
<div class="report-grid">
  <section class="panel report-link" aria-labelledby="h-rlink">
    <div class="panel-head">
      <div><span class="kicker">TITKOS LINK</span><h2 id="h-rlink"><?= $e($label($month)) ?> riportja</h2><p>Belépés nélkül nyílik; aki megkapja, megnézheti.</p></div>
      <span class="icon-tile violet" aria-hidden="true"><?= $ic('chart', 'icon') ?></span>
    </div>
    <div class="report-body">
      <?php if ($link && $link['url'] !== ''): ?>
      <div class="copy-row"><span id="rl-l">A riport címe</span><code id="rptUrl" title="<?= $e($link['url']) ?>"><?= $e($link['url']) ?></code><button class="btn btn-ghost sm" type="button" data-copy="<?= $e($link['url']) ?>" aria-describedby="rl-l"><?= $ic('copy') ?>Link másolása</button></div>
      <div class="acts-row">
        <a class="btn btn-primary" href="<?= $e($link['url']) ?>" target="_blank" rel="noopener"><?= $ic('external') ?>Megnyitás új lapon</a>
        <?php if ($canManage): ?>
        <button class="btn btn-secondary" type="button" id="rptSend" data-month="<?= $e($month) ?>"><?= $ic('send') ?>Küldés e-mailben</button>
        <button class="btn btn-ghost" type="button" id="rptRenew" data-month="<?= $e($month) ?>"><?= $ic('refresh') ?>Új link</button>
        <?= $tip('t-rptrenew', 'új link', 'Új titkos linket készít, a mostani azonnal megszűnik: aki a régit kapta, már nem nyithatja meg. Akkor használja, ha a link rossz kézbe került.') ?>
        <?php endif; ?>
      </div>
      <p class="meta report-stat"><?= $ic('eye', 'icon') ?><?= $link['open_count'] > 0 ? 'Megnyitva ' . (int) $link['open_count'] . ' alkalommal, utoljára ' . $e(\Xperion\Web\View::dateHu($link['last_opened_at'])) . '.' : 'Ezt a linket még senki nem nyitotta meg.' ?> A link készült: <?= $e(\Xperion\Web\View::dateHu($link['created_at'])) ?>.</p>
      <?php else: ?>
      <div class="banner bn-warning" role="note"><?= $ic('alert', 'icon') ?><div class="b-body"><b>Az alkalmazás webcíme nem ismert</b><span>A linkhez a config.php „app_url” beállítása kell (pl. https://sajtofigyeles.ceg.hu/). Szóljon az üzemeltetőnek.</span></div></div>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($rd): $k = $rd['kpi']; $wait = count(array_filter($rd['cikkek'], static fn ($c) => $c['dontes'] === 'nincs')); $postWait = count(array_filter($rd['posztok'], static fn ($p) => $p['allapot'] === 'Jóváhagyásra vár')); ?>
  <section class="panel report-sum" aria-labelledby="h-rsum">
    <div class="panel-head"><div><span class="kicker">A RIPORTBAN</span><h2 id="h-rsum">Mit lát, aki megnyitja</h2><p>A riport ugyanezekből az adatokból készül, megnyitáskor.</p></div></div>
    <dl class="kv report-kv">
      <div><dt>Cikkek</dt><dd><?= (int) $k['cikk'] ?> db <span class="meta">(előző hónap: <?= (int) $k['cikkElozo'] ?>)</span></dd></div>
      <div><dt>Erősen javasolt</dt><dd><?= (int) $k['eros'] ?> db</dd></div>
      <div><dt>Döntésre vár</dt><dd><span class="badge <?= $wait ? 'b-warning' : 'b-success' ?>"><?= $ic($wait ? 'alert' : 'check', 'icon') ?><?= $wait ? $wait . ' cikk' : 'nincs' ?></span></dd></div>
      <div><dt>Mehet / LinkedIn-poszt</dt><dd><?= (int) $k['mehet'] ?> / <?= (int) $k['li'] ?></dd></div>
      <div><dt>Poszt jóváhagyásra vár</dt><dd><?= $postWait ?> db</dd></div>
      <div><dt>Fő téma</dt><dd><?= $rd['foTema'] !== '' ? $e($rd['foTema']) : '<span class="meta">A következő összefoglalótól</span>' ?></dd></div>
    </dl>
    <p class="help report-note">A riportban az „Erősen javasolt” és a „Javasolt” cikkek, valamint a Mehet vagy LinkedIn-poszt döntésű cikkek szerepelnek; a „Nem javasolt” cikkek kimaradnak.</p>
  </section>
  <?php endif; ?>
</div>
<?php endif; ?>
