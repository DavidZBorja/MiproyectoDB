<?php
/** Ajustes del panel: API Key de Google, firma de los mensajes y contraseña. La llave nunca se devuelve completa. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
iniciar_api($_SERVER['REQUEST_METHOD'] === 'GET' ? 'GET' : 'POST');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $k = ajuste('google_api_key') ?: (string) cfg('google_api_key');
    responder(['ok' => true, 'llave' => $k === '' ? '' : '…' . substr($k, -4), 'firma' => ajuste('firma'),
        'usadas' => (int) ajuste('places_' . date('Y-m')), 'tope' => (int) cfg('places_limite_mes')]);
}
$d = entrada_json();
if (($nueva = is_string($d['clave_nueva'] ?? null) ? $d['clave_nueva'] : '') !== '') {
    $hash = (string) consulta('SELECT clave_hash FROM usuarios WHERE id = ?', [$_SESSION['uid']])->fetchColumn();
    if (!password_verify((string) (is_string($d['clave_actual'] ?? null) ? $d['clave_actual'] : ''), $hash)) {
        fallar('La contraseña actual no es correcta.');
    }
    if (strlen($nueva) < 10 || strlen($nueva) > 72) {
        fallar('La contraseña nueva debe tener entre 10 y 72 caracteres.');
    }
    consulta('UPDATE usuarios SET clave_hash = ? WHERE id = ?', [password_hash($nueva, PASSWORD_DEFAULT), $_SESSION['uid']]);
}
if (($k = texto($d, 'google_api_key', 200)) !== '') {
    if (!preg_match('/^[A-Za-z0-9_-]{20,}$/', $k)) {
        fallar('Esa API Key no parece válida.');
    }
    guardar_ajuste('google_api_key', $k);
}
if (isset($d['firma'])) {
    guardar_ajuste('firma', texto($d, 'firma', 80));
}
responder(['ok' => true]);
