<?php
/**
 * Formázó szerkesztő (levélsablon, levél): félkövér, dőlt, felsorolás, számozott lista, link, elválasztóvonal,
 * és ha $rtePh igaz, helyőrző beszúrása. A tartalmat a szerver tisztítja mentéskor (Mail\MailHtml).
 *
 * @var callable $e @var string $rteId @var string $rteLabelId @var string $rteHtml @var bool $rtePh
 */
?>
<div class="rte" data-rte>
  <div class="rte-bar" role="toolbar" aria-label="Formázás" aria-controls="<?= $e($rteId) ?>">
    <button type="button" class="rte-btn" data-cmd="bold" aria-label="Félkövér" title="Félkövér" aria-pressed="false"><b>B</b></button>
    <button type="button" class="rte-btn" data-cmd="italic" aria-label="Dőlt" title="Dőlt" aria-pressed="false"><i>I</i></button>
    <button type="button" class="rte-btn" data-cmd="insertUnorderedList" aria-label="Felsorolás" title="Felsorolás">• Lista</button>
    <button type="button" class="rte-btn" data-cmd="insertOrderedList" aria-label="Számozott lista" title="Számozott lista">1. Lista</button>
    <button type="button" class="rte-btn" data-cmd="createLink" aria-label="Link" title="Link a kijelölt szövegre">Link</button>
    <button type="button" class="rte-btn" data-cmd="insertHorizontalRule" aria-label="Elválasztóvonal" title="Elválasztóvonal">― Vonal</button>
    <?php if (!empty($rtePh)): ?>
    <label class="sr-only" for="<?= $e($rteId) ?>-ph">Helyőrző beszúrása</label>
    <select class="select rte-ph" id="<?= $e($rteId) ?>-ph" data-ph>
      <option value="">Helyőrző beszúrása…</option>
      <?php foreach (\Xperion\Monthly\EmailService::PLACEHOLDERS as $phK => $phD): ?><option value="<?= $e($phK) ?>"><?= $e($phK) ?> – <?= $e($phD) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
  </div>
  <div class="rte-area" id="<?= $e($rteId) ?>" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="<?= $e($rteLabelId) ?>"><?= $rteHtml ?></div>
</div>
