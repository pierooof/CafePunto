<?php
$count = (int) $customer['stamps'];
$missing = $goal - $count;
$action = '/barista/customers/' . (int) $customer['id'];
?>
<div class="cols">
<div class="col">
<a class="back" href="/barista"><span class="back-arrow" aria-hidden="true">←</span> Panel</a>

<section class="card ticket">
    <div class="ticket-head">
        <div>
            <p class="eyebrow"><?= e(phone_fmt($customer['phone'])) ?></p>
            <h1><?= e($customer['name']) ?></h1>
        </div>
        <span class="counter"><b><?= e($count) ?></b>/<?= e($goal) ?></span>
    </div>

    <?php require __DIR__ . '/../partials/stamps.php'; ?>

    <div class="perforation" aria-hidden="true"></div>

    <?php if ($missing <= 0): ?>
        <form method="post" action="<?= e($action) ?>/redeem" class="actions-bar" data-inplace>
            <?= csrf_field() ?>
            <input type="hidden" name="request_id" value="<?= e(bin2hex(random_bytes(16))) ?>">
            <button class="btn btn-prize btn-block btn-lg" type="submit">
                <svg width="24" height="24" aria-hidden="true"><use href="#i-cup"/></svg> Canjear bebida gratis
            </button>
        </form>
    <?php else: ?>
        <form method="post" action="<?= e($action) ?>/stamps" class="actions-bar stamp-buttons" data-inplace>
            <?= csrf_field() ?>
            <input type="hidden" name="request_id" value="<?= e(bin2hex(random_bytes(16))) ?>">
            <?php foreach ([1, 2, 3] as $n): ?>
                <button class="btn <?= $n === 1 ? 'btn-primary' : 'btn-outline' ?> btn-lg" type="submit" name="amount" value="<?= $n ?>" <?= $n > $missing ? 'disabled' : '' ?>>+<?= $n ?></button>
            <?php endforeach; ?>
        </form>
        <p class="ticket-msg">Faltan <strong><?= e($missing) ?></strong> <?= $missing === 1 ? 'sello' : 'sellos' ?> para la bebida gratis.</p>
    <?php endif; ?>

    <?php if ($undo): ?>
        <form method="post" action="<?= e($action) ?>/undo" class="undo" data-inplace>
            <?= csrf_field() ?>
            <button class="btn btn-outline btn-sm btn-block" type="submit">Deshacer <?= $undo['type'] === 'redeem' ? 'el canje' : '+' . e($undo['amount']) ?></button>
        </form>
    <?php endif; ?>
</section>
</div>

<div class="col">
<?php require __DIR__ . '/../partials/history.php'; ?>

<section class="card">
    <h2>Cuenta del cliente</h2>
    <p class="muted">¿Ha olvidado la contraseña? Genera una temporal y díctasela: tendrá que cambiarla al entrar.</p>
    <form method="post" action="<?= e($action) ?>/password" data-confirm="¿Generar una contraseña temporal para <?= e($customer['name']) ?>? La actual dejará de valer.">
        <?= csrf_field() ?>
        <button class="btn btn-outline btn-sm" type="submit">Restablecer contraseña</button>
    </form>
</section>
</div>
</div>
