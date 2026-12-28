<?php
/** Cierra la sesión. Solo por POST, para que ningún enlace externo pueda cerrarla. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
iniciar_sesion();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valido($_POST['csrf'] ?? null)) {
    $_SESSION = [];
    session_destroy();
    $c = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => 1, 'path' => $c['path'], 'secure' => $c['secure'], 'httponly' => true, 'samesite' => 'Lax']);
}
header('Location: login.php');
