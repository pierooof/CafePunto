<?php
/**
 * Sellos de los últimos 7 días, en barras (SVG sin librerías).
 *
 * @var list<array{date: string, n: int}> $perDay
 */
$letters = ['', 'L', 'M', 'X', 'J', 'V', 'S', 'D'];
$max = max(1, ...array_column($perDay, 'n'));
$summary = implode(', ', array_map(static fn (array $d): string => $letters[(int) date('N', strtotime($d['date']))] . ' ' . $d['n'], $perDay));
$barW = 30; $gap = 14; $headroom = 18; $chart = 70; $w = count($perDay) * ($barW + $gap) - $gap;
?>
<svg class="spark" viewBox="0 0 <?= $w ?> <?= $headroom + $chart + 18 ?>" role="img" aria-label="Sellos por día en la última semana: <?= e($summary) ?>">
    <?php foreach ($perDay as $i => $d): ?>
        <?php
        $h = $d['n'] === 0 ? 2 : max(4, round($d['n'] / $max * $chart));
        $x = $i * ($barW + $gap);
        $today = $i === count($perDay) - 1;
        ?>
        <rect class="spark-bar<?= $today ? ' is-today' : '' ?>" x="<?= $x ?>" y="<?= $headroom + $chart - $h ?>" width="<?= $barW ?>" height="<?= $h ?>" rx="5"/>
        <?php if ($d['n'] > 0): ?>
            <text class="spark-n" x="<?= $x + $barW / 2 ?>" y="<?= $headroom + $chart - $h - 5 ?>" text-anchor="middle"><?= $d['n'] ?></text>
        <?php endif; ?>
        <text class="spark-day" x="<?= $x + $barW / 2 ?>" y="<?= $headroom + $chart + 14 ?>" text-anchor="middle"><?= $letters[(int) date('N', strtotime($d['date']))] ?></text>
    <?php endforeach; ?>
</svg>
