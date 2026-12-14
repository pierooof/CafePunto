<?php
$count = (int) $customer['stamps'];
$missing = $goal - $count;
?>
<p class="offline" role="status">Sin conexión: te enseñamos tu última tarjeta guardada.</p>

<section class="card ticket" data-live="<?= e($version) ?>">
    <div class="ticket-head">
        <div>
            <p class="eyebrow">Tarjeta de</p>
            <h1><?= e($customer['name']) ?></h1>
        </div>
        <span class="counter"><b><?= e($count) ?></b>/<?= e($goal) ?></span>
    </div>

    <?php require __DIR__ . '/../partials/stamps.php'; ?>

    <p class="ticket-msg">
        <?php if ($missing <= 0): ?>
            <strong>¡Tarjeta completa!</strong> Enseña tu QR al barista para canjear tu bebida gratis.
        <?php else: ?>
            Te <?= $missing === 1 ? 'falta' : 'faltan' ?> <strong><?= e($missing) ?></strong> <?= $missing === 1 ? 'sello' : 'sellos' ?> para tu bebida gratis.
        <?php endif; ?>
    </p>

    <div class="perforation" aria-hidden="true"></div>

    <div class="stub">
        <h2 class="stub-title">Tu código QR</h2>
        <img class="qr" src="<?= e($qr) ?>" width="220" height="220" alt="Código QR personal de <?= e($customer['name']) ?>">
        <p class="phone"><?= e(phone_fmt($customer['phone'])) ?></p>
        <p class="muted small">Enséñalo en la barra para que el barista te sume sellos.</p>
    </div>
</section>

<?php require __DIR__ . '/../partials/history.php'; ?>
