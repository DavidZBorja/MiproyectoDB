<?php
/** Primer uso: crea las tablas y el administrador general. Deja de funcionar en cuanto existe un usuario. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/plantilla.php';
iniciar_sesion();
// Carpeta privada para config.local.php, fuera de lo que se publica en internet
$carpeta = dirname(__DIR__, 2) . '/asistencia-data';
if (!conexion_local() && !is_dir($carpeta)) {
    mkdir($carpeta, 0700);
}
if (cfg('bd_nombre') === '') {
    exit('Falta config.local.php en la carpeta asistencia-data.');
}
require __DIR__ . '/includes/migrar.php';
if (bd()->query("SHOW TABLES LIKE 'intentos'")->fetchColumn() !== false) {
    migrar();
} else {
    $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/schema.sql'));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $orden) {
        bd()->exec($orden);
    }
}
$hay = static fn (): bool => (bool) consulta('SELECT 1 FROM usuarios LIMIT 1')->fetchColumn();
if ($hay()) {
    ir('/login.php');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codigo = (string) cfg('codigo_instalacion');
    $usuario = mb_strtolower(texto($_POST, 'usuario', 60));
    $error = !csrf_valido($_POST['csrf'] ?? null) ? 'La página caducó. Intenta de nuevo.' : (bloqueado('instalar', 10) ? 'Demasiados intentos. Espera 15 minutos.' : '');
    if ($error === '' && (strlen($codigo) < 12 || !hash_equals($codigo, texto($_POST, 'codigo', 100)))) {
        anotar_intento('instalar');
        $error = 'El código de instalación no es correcto.';
    }
    $error = $error ?: (preg_match('/^[a-z0-9._@-]{3,60}$/', $usuario) ? clave_invalida($_POST) : 'El usuario lleva de 3 a 60 letras, números, puntos o guiones, sin espacios.');
    if ($error === '') {
        if (!$hay()) {
            consulta("INSERT INTO usuarios (usuario, nombre, clave_hash, rol) VALUES (?, ?, ?, 'general')", [$usuario, texto($_POST, 'nombre', 120), password_hash($_POST['clave'], PASSWORD_DEFAULT)]);
            bitacora(null, $usuario, 'Creó el administrador general');
        }
        avisar('Usuario creado. Ya puedes entrar.');
        ir('/login.php');
    }
}
pantalla_acceso('Crear administrador general', $error, [
    ['codigo', 'Código de instalación', 'autocomplete="off" maxlength="100"'],
    ['nombre', 'Tu nombre', 'autocomplete="name" maxlength="120"'],
    ['usuario', 'Usuario', 'autocomplete="username" maxlength="60" autocapitalize="none"'],
    ['clave', 'Contraseña (mínimo 10 caracteres)', 'type="password" autocomplete="new-password" minlength="10" maxlength="72"'],
    ['clave2', 'Repite la contraseña', 'type="password" autocomplete="new-password" maxlength="72"'],
], 'Crear usuario');
