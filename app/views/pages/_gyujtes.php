<?php
/**
 * Cikkgyűjtés kártya (Áttekintés): az időzítés (havonta vagy hetente, melyik napon), a következő futás,
 * az utolsó feldolgozott időszak, kézi lekérés („Új időszak lekérése most”) és az időzítés módosítása.
 * A levél a futás után a szabály szerint jóváhagyásra vár a Vezérlőpulton.
 *
 * @var \Xperion\Auth\Access $access @var callable $e @var callable $ic @var callable $tip @var array $sch
 */
$canRun = $access->can('decide');
?>
<section class="panel collect-card" aria-labelledby="h-gy" id="collectCard" data-type="<?= $e($sch['type']) ?>" data-day="<?= (int) $sch['day'] ?>">
  <div class="panel-head">
    <div><span class="kicker">CIKKGYŰJTÉS</span><h2 id="h-gy">Új cikkek gyűjtése és értékelése</h2><p id="gyText"><?= $e($sch['text']) ?></p></div>
    <span class="icon-tile blue" aria-hidden="true"><?= $ic('calendar', 'icon') ?></span>
  </div>
  <div class="collect-body">
    <?php if (!$sch['active']): ?>
    <div class="banner bn-warning" role="note"><?= $ic('alert', 'icon') ?><div class="b-body"><b>Az időzített gyűjtés nem fut</b><span>Az ügyfél „Beállítás alatt” állapotú. Az üzemeltető az Ügyfelek oldalon állíthatja Aktívra; kézzel addig is lekérhető.</span></div></div>
    <?php endif; ?>
    <dl class="kv collect-kv">
      <div><dt>Utolsó feldolgozott időszak</dt><dd><?= $sch['last_label'] !== '' ? $e($sch['last_label']) : '<span class="meta">még nincs</span>' ?></dd></div>
      <?php if ($sch['pending'] !== null): ?>
      <div><dt>Feldolgozásra vár</dt><dd><span class="badge b-warning"><?= $ic('alert', 'icon') ?><?= $e($sch['pending_label']) ?></span></dd></div>
      <div><dt>Időzített futás</dt><dd><?= $sch['overdue'] ? 'esedékes, a következő óránkénti futáskor indul' : $e($sch['next_hu']) ?></dd></div>
      <?php else: ?>
      <div><dt>Következő időzített futás</dt><dd><?= $e($sch['next_hu']) ?> <span class="meta">(<?= $e($sch['next_period_label']) ?>)</span></dd></div>
      <?php endif; ?>
    </dl>
    <?php if ($canRun): ?>
    <div class="acts-row">
      <button class="btn btn-primary" type="button" id="gyRun"<?= $sch['pending'] === null ? ' disabled title="Nincs feldolgozatlan lezárt időszak"' : '' ?> data-label="<?= $e($sch['pending_label']) ?>"><?= $ic('play') ?>Új időszak lekérése most</button>
      <button class="btn btn-secondary" type="button" id="gySet"><?= $ic('calendar') ?>Időzítés</button>
      <?= $tip('t-gyujtes', 'cikkgyűjtés', 'A lekérés a legutóbbi lezárt időszak (hónap vagy hét) cikkeit gyűjti be a figyelt forrásokból, a Claude értékeli őket, és elkészül a vezetői összefoglaló, a riport és a levél. A levél jóváhagyásra vár, az ügyfél csak utána kapja meg. 2–10 perc; a Claude-költség kb. 0,5–2 USD.') ?>
    </div>
    <?php if ($sch['pending'] === null): ?><p class="help collect-note">A legutóbbi lezárt időszak már elkészült. Új lekérés a következő időszak lezárulta után lehetséges.</p><?php endif; ?>
    <?php endif; ?>
  </div>
</section>
