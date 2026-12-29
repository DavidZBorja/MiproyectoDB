<?php
$roles = array_diff_key(ROLES, ['general' => 1]);
if ($accion !== '') {
    $id = (int) texto($_POST, 'id', 10);
    $x = $id ? consulta('SELECT * FROM usuarios WHERE id = ? AND empresa_id = ?', [$id, $EMP['id']])->fetch() : null;
    $temporal = substr(strtr(base64_encode(random_bytes(12)), '+/lIO0', 'xyzabc'), 0, 12);
    if ($accion === 'crear') {
        $usuario = mb_strtolower(texto($_POST, 'usuario', 60));
        $rol = texto($_POST, 'rol', 12);
        $area = $rol === 'rh' ? texto($_POST, 'area', 80) : '';
        $nombre = texto($_POST, 'nombre', 120);
        if (!preg_match('/^[a-z0-9._@-]{3,60}$/', $usuario) || $nombre === '' || !isset($roles[$rol])) {
            avisar('Revisa el nombre y el usuario: de 3 a 60 letras, números, puntos o guiones, sin espacios.', 'mal');
        } elseif (consulta('SELECT 1 FROM usuarios WHERE usuario = ?', [$usuario])->fetchColumn()) {
            avisar('Ese usuario ya existe. Prueba con el correo de la persona.', 'mal');
        } else {
            consulta('INSERT INTO usuarios (empresa_id, usuario, nombre, clave_hash, rol, area, cambiar_clave) VALUES (?, ?, ?, ?, ?, ?, 1)', [$EMP['id'], $usuario, $nombre, password_hash($temporal, PASSWORD_DEFAULT), $rol, $area]);
            $_SESSION['clave_temporal'] = [$usuario, $temporal];
            anotar("Creó al usuario $usuario como " . mb_strtolower($roles[$rol]));
        }
    } elseif ($x && $accion === 'clave') {
        consulta('UPDATE usuarios SET clave_hash = ?, cambiar_clave = 1, version = version + 1 WHERE id = ?', [password_hash($temporal, PASSWORD_DEFAULT), $id]);
        $_SESSION['clave_temporal'] = [$x['usuario'], $temporal];
        anotar('Restableció la contraseña de ' . $x['usuario']);
    } elseif ($x && $accion === 'activo' && $id !== (int) $U['id']) {
        consulta('UPDATE usuarios SET activo = 1 - activo WHERE id = ?', [$id]);
        anotar(($x['activo'] ? 'Desactivó' : 'Reactivó') . ' al usuario ' . $x['usuario']);
        avisar('Listo.');
    }
    ir('/?p=usuarios');
}
$tmp = $_SESSION['clave_temporal'] ?? null;
unset($_SESSION['clave_temporal']);
$us = consulta('SELECT * FROM usuarios WHERE empresa_id = ? ORDER BY activo DESC, usuario', [$EMP['id']])->fetchAll();
?>
<?php if ($tmp): ?><section class="caja"><h2>Contraseña temporal</h2><p>Usuario <b><?= e($tmp[0]) ?></b>. Cópiala ahora: no se vuelve a mostrar. Al entrar, tendrá que cambiarla.</p><p class="codigo chico"><?= e($tmp[1]) ?></p></section><?php endif; ?>
<p class="nota">El <b>administrador</b> maneja todo lo de la empresa: empleados, usuarios, logo y reglas. El <b>responsable de RH y Nómina</b> valida registros, fotos e incidencias, hace correcciones y descarga el Excel; no cambia empleados ni la configuración.</p>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="crear"><?= campo('nombre', 'Nombre', '', 'required maxlength="120"') . campo('usuario', 'Usuario o correo', '', 'required maxlength="60" autocapitalize="none"') . lista('rol', 'Permiso', $roles, 'rh') . campo('area', 'Limitar a un área', '', 'maxlength="80"', 'Opcional, solo para RH y Nómina. Vacío: ve toda la empresa.') ?><button>Crear usuario</button></form>
<?php if ($us): ?><div class="tabla"><table><thead><tr><th>Usuario</th><th>Nombre</th><th>Permiso</th><th>Área</th><th>Acciones</th></tr></thead><tbody><?php foreach ($us as $x): ?><tr<?= $x['activo'] ? '' : ' class="anulada"' ?>><td><?= e($x['usuario']) ?></td><td><?= e($x['nombre']) ?></td><td><?= e(ROLES[$x['rol']]) ?></td><td><?= e($x['area'] ?: 'Toda la empresa') ?></td><td class="acciones"><?php if ($x['id'] !== $U['id']): ?><?= boton('clave', 'Restablecer contraseña', ['id' => $x['id']], '¿Restablecer la contraseña de ' . $x['usuario'] . '?') . boton('activo', $x['activo'] ? 'Desactivar' : 'Reactivar', ['id' => $x['id']]) ?><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
