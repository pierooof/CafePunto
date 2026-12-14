<?php
/** @var list<array<string, mixed>> $rows  @var list<array<string, mixed>> $team  @var ?int $staff  @var int $page  @var bool $hasNext */
$query = fn (array $extra) => '?' . http_build_query(array_filter($extra + ['staff' => $staff, 'page' => $page], static fn ($v) => $v !== null && $v !== '' && $v !== 1));
?>
<a class="back" href="/barista"><span class="back-arrow" aria-hidden="true">←</span> Panel</a>

<section class="card">
    <h1>Movimientos</h1>
    <form method="get" action="/barista/movements" class="search">
        <select name="staff" aria-label="Barista" class="select">
            <option value="">Todo el equipo</option>
            <?php foreach ($team as $member): ?>
                <option value="<?= e($member['id']) ?>"<?= $staff === (int) $member['id'] ? ' selected' : '' ?>><?= e($member['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-outline" type="submit">Filtrar</button>
    </form>
    <a class="btn btn-outline btn-sm" href="/barista/movements.csv<?= e($query(['page' => null])) ?>" download>Descargar CSV</a>

    <?php if ($rows === []): ?>
        <p class="muted empty">No hay movimientos.</p>
    <?php else: ?>
        <ul class="log">
            <?php foreach ($rows as $row): ?>
                <li class="log-row log-<?= e($row['type']) ?><?= $row['voided_at'] ? ' log-void' : '' ?>">
                    <span class="log-dot" aria-hidden="true"></span>
                    <div>
                        <strong>
                            <a href="/barista/customers/<?= e($row['customer_id']) ?>"><?= e($row['customer_name']) ?></a>
                            · <?= $row['type'] === 'redeem' ? 'canje' : '+' . e($row['amount']) . ($row['amount'] == 1 ? ' sello' : ' sellos') ?>
                        </strong>
                        <small><?= e(date_es($row['created_at'])) ?> · <?= e($row['staff_name'] ?? 'barista eliminado') ?><?= $row['voided_at'] ? ' · anulado' : '' ?></small>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <nav class="pager" aria-label="Paginación">
            <?php if ($page > 1): ?><a href="/barista/movements<?= e($query(['page' => $page - 1])) ?>">← Más recientes</a><?php endif; ?>
            <?php if ($hasNext): ?><a href="/barista/movements<?= e($query(['page' => $page + 1])) ?>">Más antiguos →</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
