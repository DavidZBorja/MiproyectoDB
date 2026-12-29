<?php
if ($accion === 'clave') {
    $error = bloqueado('cuenta:' . $U['id'], 6) ? 'Demasiados intentos. Espera 15 minutos.' : '';
    if ($error === '' && !password_verify(is_string($_POST['actual'] ?? null) ? $_POST['actual'] : '', $U['clave_hash'])) {
        anotar_intento('cuenta:' . $U['id']);
        $error = 'La contraseña actual no es correcta.';
    }
    $error = $error ?: clave_invalida($_POST);
    if ($error === '' && password_verify($_POST['clave'], $U['clave_hash'])) {
        $error = 'La contraseña nueva debe ser distinta.';
    }
    if ($error !== '') {
        avisar($error, 'mal');
        ir('/?p=cuenta');
    }
    consulta('UPDATE usuarios SET clave_hash = ?, cambiar_clave = 0, version = version + 1 WHERE id = ?', [password_hash($_POST['clave'], PASSWORD_DEFAULT), $U['id']]);
    $_SESSION['version'] = (int) $U['version'] + 1;
    session_regenerate_id(true);
    anotar('Cambió su contraseña');
    avisar('Contraseña cambiada. Se cerraron tus otras sesiones.');
    ir('/');
}
if ($U['cambiar_clave']): ?><p class="aviso ambar">Antes de continuar, cambia tu contraseña temporal.</p><?php endif; ?>
<p>Usuario <b><?= e($U['usuario']) ?></b> · <?= e(ROLES[$U['rol']]) ?></p>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="clave"><?= campo('actual', 'Contraseña actual', '', 'type="password" autocomplete="current-password" required') . campo('clave', 'Contraseña nueva', '', 'type="password" autocomplete="new-password" minlength="10" maxlength="72" required', 'Mínimo 10 caracteres.') . campo('clave2', 'Repite la contraseña nueva', '', 'type="password" autocomplete="new-password" required') ?><button>Cambiar contraseña</button></form>
