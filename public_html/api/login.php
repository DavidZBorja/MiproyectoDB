<?php
/** Entrada al panel, con límite de intentos por conexión. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
iniciar_sesion();
if (!empty($_SESSION['uid'])) {
    header('Location: index.php');
    exit;
}
// Primer uso: todavía no hay tablas o usuarios
try {
    $listo = (bool) consulta('SELECT 1 FROM usuarios LIMIT 1')->fetchColumn();
} catch (PDOException $x) {
    if ($x->getCode() !== '42S02') {
        throw $x;
    }
    $listo = false;
}
if (!$listo) {
    header('Location: instalar.php');
    exit;
}
const MAX_INTENTOS = 8;
const VENTANA = 900;

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . cfg('clave_web'));
    consulta('DELETE FROM intentos_login WHERE momento < ?', [time() - VENTANA]);
    $n = (int) consulta('SELECT COUNT(*) FROM intentos_login WHERE ip_hash = ?', [$ip])->fetchColumn();
    if (!csrf_valido($_POST['csrf'] ?? null)) {
        $error = 'La página caducó. Intenta de nuevo.';
    } elseif ($n >= MAX_INTENTOS) {
        http_response_code(429);
        $error = 'Demasiados intentos. Espera 15 minutos.';
    } else {
        $u = consulta('SELECT id, clave_hash FROM usuarios WHERE usuario = ?', [texto($_POST, 'usuario', 60)])->fetch();
        $clave = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';
        // Siempre se verifica un hash, para no revelar por el tiempo si el usuario existe
        $ok = password_verify($clave, $u['clave_hash'] ?? '$2y$10$di8kYBiR6ayOz12h4IAm8uSD8.zjNXc2o6f3WmKauacmmPSx7oYqS');
        if ($u && $ok) {
            consulta('DELETE FROM intentos_login WHERE ip_hash = ?', [$ip]);
            session_regenerate_id(true);
            $_SESSION['uid'] = (int) $u['id'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            header('Location: index.php');
            exit;
        }
        consulta('INSERT INTO intentos_login (ip_hash, momento) VALUES (?, ?)', [$ip, time()]);
        $error = 'Usuario o contraseña incorrectos.';
    }
}
$titulo = 'Entrar a Prospector TI';
$boton = 'Entrar';
$campos = [['usuario', 'Usuario', 'text', 'username'], ['clave', 'Contraseña', 'password', 'current-password']];
require __DIR__ . '/includes/acceso.php';
