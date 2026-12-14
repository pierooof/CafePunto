<?php if (!empty($deleted)): ?>
    <div class="flash flash-success" role="status">Tu cuenta y todos tus datos se han borrado.</div>
<?php endif; ?>

<div class="home">
    <section class="hero">
        <p class="eyebrow">Tarjeta de fidelización digital</p>
        <h1>Diez cafés, <em>uno</em> invita la casa.</h1>
        <p class="lead">Olvida la tarjeta de cartón arrugada. Enseña tu QR en la barra, suma un sello por visita y canjea tu bebida gratis al llegar a diez.</p>
        <div class="actions">
            <a class="btn btn-primary btn-lg" href="/register">Crear mi tarjeta</a>
            <a class="btn btn-outline btn-lg" href="/login">Ya tengo cuenta</a>
        </div>
    </section>

    <div class="hero-art" aria-hidden="true">
        <div class="card ticket hero-ticket">
            <div class="ticket-head">
                <div>
                    <p class="eyebrow">Tarjeta de</p>
                    <p class="ticket-name">Tú</p>
                </div>
                <span class="counter"><b>7</b>/10</span>
            </div>
            <?php $count = 7; $goal = 10; $dates = []; require __DIR__ . '/partials/stamps.php'; ?>
            <div class="perforation"></div>
            <div class="stub">
                <img class="qr" src="<?= e($qr) ?>" width="150" height="150" alt="">
                <p class="muted small">Escanéalo para crear la tuya</p>
            </div>
        </div>
    </div>
</div>

<section class="how">
    <h2>Así funciona</h2>
    <ol class="how-steps">
        <li>
            <span class="stamp how-glyph"><span class="stamp-ink"><svg width="26" height="26" aria-hidden="true"><use href="#i-bean"/></svg><span class="stamp-n">1</span></span></span>
            <div>
                <h3>Regístrate</h3>
                <p class="muted">Solo con tu nombre y teléfono. Tu tarjeta y tu QR personal se crean al instante.</p>
            </div>
        </li>
        <li>
            <span class="stamp is-on how-glyph"><span class="stamp-ink"><svg width="26" height="26" aria-hidden="true"><use href="#i-bean"/></svg><span class="stamp-n">2</span></span></span>
            <div>
                <h3>Suma sellos</h3>
                <p class="muted">El barista escanea tu QR o te busca por teléfono y te sella en un toque.</p>
            </div>
        </li>
        <li>
            <span class="stamp is-on is-prize how-glyph"><span class="stamp-ink"><svg width="26" height="26" aria-hidden="true"><use href="#i-cup"/></svg><span class="stamp-n">Gratis</span></span></span>
            <div>
                <h3>Canjea</h3>
                <p class="muted">Con diez sellos, tu próxima bebida va por la casa. Todo queda en tu historial.</p>
            </div>
        </li>
    </ol>
</section>
