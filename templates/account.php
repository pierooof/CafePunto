<?php
/** @var array<string, mixed> $user  @var array<string, string> $errors  @var bool $mustChange */
?>
<section class="card">
    <h1>Mi cuenta</h1>
    <p class="muted"><?= e($user['name']) ?> · <?= e(phone_fmt($user['phone'])) ?></p>
    <?php if ($mustChange): ?>
        <div class="flash flash-info" role="status">Has entrado con una contraseña temporal. Elige una nueva para continuar.</div>
    <?php endif; ?>

    <h2>Cambiar contraseña</h2>
    <form method="post" action="/account/password" class="form" novalidate>
        <?= csrf_field() ?>
        <?php
        $id = 'current'; $name = 'current'; $label = 'Contraseña actual'; $autocomplete = 'current-password';
        $fieldError = $errors['current'] ?? null; $hint = null;
        require __DIR__ . '/partials/password_field.php';

        $id = 'new-password'; $name = 'password'; $label = 'Nueva contraseña'; $autocomplete = 'new-password';
        $fieldError = $errors['password'] ?? null; $hint = 'Mínimo 8 caracteres.';
        require __DIR__ . '/partials/password_field.php';
        ?>
        <button class="btn btn-primary btn-block" type="submit">Guardar contraseña</button>
    </form>
</section>

<?php if ($user['role'] === 'customer'): ?>
    <section class="card">
        <h2>Tus datos</h2>
        <p class="muted">Descarga todo lo que guardamos de ti (cuenta e historial) en un fichero. Más detalles en la <a href="/privacidad">política de privacidad</a>.</p>
        <a class="btn btn-outline btn-block" href="/account/export" download>Descargar mis datos</a>
        <form method="post" action="/account/qr" class="form" data-confirm="¿Renovar tu QR? El código anterior dejará de funcionar.">
            <?= csrf_field() ?>
            <p class="muted">Si alguien ha fotografiado tu QR, genera uno nuevo.</p>
            <button class="btn btn-outline btn-block" type="submit">Renovar mi QR</button>
        </form>
    </section>

    <section class="card">
        <h2>Borrar mi cuenta</h2>
        <p class="muted">Se eliminan tu tarjeta, tus sellos y tu historial. No se puede deshacer.</p>
        <form method="post" action="/account/delete" class="form" novalidate data-confirm="¿Borrar tu cuenta y todos tus datos para siempre?">
            <?= csrf_field() ?>
            <?php
            $id = 'delete-password'; $name = 'password'; $label = 'Tu contraseña'; $autocomplete = 'current-password';
            $fieldError = $errors['delete'] ?? null; $hint = null;
            require __DIR__ . '/partials/password_field.php';
            ?>
            <button class="btn btn-danger btn-block" type="submit">Borrar mi cuenta</button>
        </form>
    </section>
<?php endif; ?>
