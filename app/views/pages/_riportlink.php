<?php
/**
 * A havi riport titkos linkje a Havi cikkek oldalon, a két felső kártya alatt: megnyitás, linkmásolás,
 * küldés e-mailben és új link (a régi megszűnik). A riport maga külön oldal (index.php?p=riport&t=…).
 *
 * @var \Xperion\Auth\Access $access @var callable $e @var callable $ic @var callable $tip @var array|null $rlink @var string $month @var string $monthLabel
 */
$canManage = $access->can('decide');
?>
<section class="panel report-link" aria-labelledby="h-rlink" id="rptCard">
  <div class="panel-head">
    <div><span class="kicker"><?= \Xperion\Monthly\Period::isWeek($month) ? 'HETI' : 'HAVI' ?> RIPORT · TITKOS LINK</span><h2 id="h-rlink"><?= $e($monthLabel) ?> interaktív riportja külön összefoglaló oldalon</h2><p>Belépés nélkül nyílik, mindig a friss adatokat mutatja; aki megkapja, megnézheti.</p></div>
    <span class="icon-tile violet" aria-hidden="true"><?= $ic('chart', 'icon') ?></span>
  </div>
  <div class="report-body">
    <?php if ($rlink && $rlink['url'] !== ''): ?>
    <div class="copy-row"><span id="rl-l">A riport címe</span><code id="rptUrl" title="<?= $e($rlink['url']) ?>"><?= $e($rlink['url']) ?></code><button class="btn btn-ghost sm" type="button" data-copy="<?= $e($rlink['url']) ?>" aria-describedby="rl-l"><?= $ic('copy') ?>Link másolása</button></div>
    <div class="acts-row">
      <a class="btn btn-primary" href="<?= $e($rlink['url']) ?>" target="_blank" rel="noopener"><?= $ic('external') ?>Megnyitás új lapon</a>
      <?php if ($canManage): ?>
      <button class="btn btn-secondary" type="button" id="rptSend" data-month="<?= $e($month) ?>"><?= $ic('send') ?>Küldés e-mailben</button>
      <button class="btn btn-ghost" type="button" id="rptRenew" data-month="<?= $e($month) ?>"><?= $ic('refresh') ?>Új link</button>
      <?= $tip('t-rptrenew', 'új link', 'Új titkos linket készít, a mostani azonnal megszűnik: aki a régit kapta, már nem nyithatja meg. Akkor használja, ha a link rossz kézbe került.') ?>
      <?php endif; ?>
      <span class="meta report-stat"><?= $ic('eye', 'icon') ?><?= $rlink['open_count'] > 0 ? 'Megnyitva ' . (int) $rlink['open_count'] . ' alkalommal, utoljára ' . $e(\Xperion\Web\View::dateHu($rlink['last_opened_at'])) : 'Még senki nem nyitotta meg' ?></span>
    </div>
    <?php else: ?>
    <div class="banner bn-warning" role="note"><?= $ic('alert', 'icon') ?><div class="b-body"><b>Az alkalmazás webcíme nem ismert</b><span>A linkhez a config.php „app_url” beállítása kell (pl. https://sajtofigyeles.ceg.hu/). Szóljon az üzemeltetőnek.</span></div></div>
    <?php endif; ?>
  </div>
</section>
