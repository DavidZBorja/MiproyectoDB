<?php
/** Entrada de administradores y responsables de RH. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/plantilla.php';
iniciar_sesion();
if (!empty($_SESSION['uid'])) {
    ir('/');
}
try {
    $listo = (bool) consulta('SELECT 1 FROM usuarios LIMIT 1')->fetchColumn();
} catch (PDOException $x) {
    if ($x->getCode() !== '42S02') {
        throw $x;
    }
    $listo = false;
}
if (!$listo) {
    ir('/instalar.php');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = mb_strtolower(texto($_POST, 'usuario', 60));
    $porIp = 'login-ip:' . ip();
    $porCuenta = 'login:' . $usuario . ':' . ip();
    if (!csrf_valido($_POST['csrf'] ?? null)) {
        $error = 'La página caducó. Intenta de nuevo.';
    } elseif (bloqueado($porCuenta, 6) || bloqueado($porIp, 30) || bloqueado('login:' . $usuario, 50)) {
        http_response_code(429);
        $error = 'Demasiados intentos. Espera 15 minutos.';
    } else {
        $u = consulta('SELECT u.*, e.activa FROM usuarios u LEFT JOIN empresas e ON e.id = u.empresa_id WHERE u.usuario = ?', [$usuario])->fetch();
        $clave = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';
        $ok = password_verify($clave, $u['clave_hash'] ?? HASH_FALSO);
        if ($u && $ok && $u['activo'] && ($u['empresa_id'] === null || $u['activa'])) {
            limpiar_intentos($porCuenta);
            session_regenerate_id(true);
            $_SESSION = ['visto' => time(), 'csrf' => bin2hex(random_bytes(32)), 'uid' => (int) $u['id'], 'version' => (int) $u['version']];
            bitacora($u['empresa_id'], $usuario, 'Entró al panel');
            ir('/');
        }
        foreach ([$porCuenta, $porIp, 'login:' . $usuario] as $k) {
            anotar_intento($k);
        }
        $error = 'Usuario o contraseña incorrectos.';
    }
}
pantalla_acceso('Entrar al panel', $error, [
    ['usuario', 'Usuario', 'autocomplete="username" maxlength="60" autocapitalize="none"'],
    ['clave', 'Contraseña', 'type="password" autocomplete="current-password" maxlength="72"'],
], 'Entrar', '¿Eres empleado? Pide a tu empresa el enlace para consultar tus registros.');
