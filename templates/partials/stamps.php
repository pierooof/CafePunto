<?php
/**
 * Los sellos de la tarjeta, como marcas de tinta sobre papel.
 *
 * @var int          $count sellos actuales
 * @var int          $goal  sellos para la bebida gratis
 * @var list<string> $dates día de cada sello ya puesto (opcional; sin él se muestra el número)
 */
$dates = $dates ?? [];
?>
<ol class="stamps" aria-label="<?= e($count) ?> de <?= e($goal) ?> sellos">
    <?php for ($i = 1; $i <= $goal; $i++): ?>
        <?php $on = $i <= $count; $prize = $i === $goal; ?>
        <li class="stamp<?= $on ? ' is-on' : '' ?><?= $prize ? ' is-prize' : '' ?>">
            <span class="stamp-ink">
                <svg width="26" height="26" aria-hidden="true"><use href="#<?= $prize ? 'i-cup' : 'i-bean' ?>"/></svg>
                <span class="stamp-n"><?= $prize ? 'Gratis' : ($on && isset($dates[$i - 1]) ? e(date_short($dates[$i - 1])) : $i) ?></span>
            </span>
        </li>
    <?php endfor; ?>
</ol>
