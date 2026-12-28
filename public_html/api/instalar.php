<?php
/** Primer uso: crea las tablas y el primer usuario. Deja de funcionar en cuanto existe un usuario. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
iniciar_sesion();

// Carpeta privada para config.local.php, fuera de lo que se publica en internet
$carpeta = dirname(__DIR__, 2) . '/prospector-data';
if (!is_dir($carpeta)) {
    mkdir($carpeta, 0700);
}
if (cfg('bd_nombre') === '') {
    exit('Falta config.local.php en la carpeta prospector-data.');
}

$hayUsuarios = static function (): bool {
    return bd()->query("SHOW TABLES LIKE 'usuarios'")->fetchColumn() !== false && (int) bd()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0;
};
if ($hayUsuarios()) {
    header('Location: login.php');
    exit;
}
// Las tablas se crean solo si no existen
$sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/schema.sql'));
foreach (array_filter(array_map('trim', explode(';', $sql))) as $orden) {
    bd()->exec($orden);
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codigo = (string) cfg('codigo_instalacion');
    $usuario = texto($_POST, 'usuario', 60);
    $clave = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';
    if (!csrf_valido($_POST['csrf'] ?? null)) {
        $error = 'La página caducó. Intenta de nuevo.';
    } elseif (strlen($codigo) < 12 || !hash_equals($codigo, texto($_POST, 'codigo', 100))) {
        sleep(1);
        $error = 'El código de instalación no es correcto.';
    } elseif (mb_strlen($usuario) < 3) {
        $error = 'El usuario debe tener al menos 3 caracteres.';
    } elseif (strlen($clave) < 10 || strlen($clave) > 72) {
        $error = 'La contraseña debe tener entre 10 y 72 caracteres.';
    } elseif ($clave !== ($_POST['clave2'] ?? '')) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        if (!$hayUsuarios()) {
            consulta('INSERT INTO usuarios (usuario, clave_hash) VALUES (?, ?)', [$usuario, password_hash($clave, PASSWORD_DEFAULT)]);
        }
        header('Location: login.php');
        exit;
    }
}
$titulo = 'Crear tu usuario';
$boton = 'Crear usuario';
$campos = [['codigo', 'Código de instalación', 'text', 'off'], ['usuario', 'Usuario', 'text', 'username'],
    ['clave', 'Contraseña (mínimo 10 caracteres)', 'password', 'new-password'], ['clave2', 'Repite la contraseña', 'password', 'new-password']];
require __DIR__ . '/includes/acceso.php';
