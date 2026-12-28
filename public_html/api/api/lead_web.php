<?php
/** Recibe los contactos del sitio boranos-py.com (formularios y chat). Lo llama WordPress, con una clave compartida. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
require dirname(__DIR__) . '/includes/auditor.php';
errores_como_json();
ignore_user_abort(true);   // termina aunque WordPress deje de esperar

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    fallar('Método no permitido.', 405);
}
$clave = (string) cfg('clave_web');
if (strlen($clave) < 20 || !hash_equals($clave, (string) ($_SERVER['HTTP_X_CLAVE_WEB'] ?? ''))) {
    fallar('No autorizado.', 401);
}
$d = entrada_json();
$nombre = texto($d, 'nombre', 160);
$contacto = texto($d, 'contacto', 160);
if ($nombre === '' || $contacto === '') {
    fallar('Faltan datos.');
}
$servicio = texto($d, 'servicio', 80);
$s = sin_acentos($servicio);
$interes = str_contains($s, 'microsoft') ? 'm365' : (str_contains($s, 'reparacion') ? 'mantenimiento' : (preg_match('/web|tienda/', $s) ? 'web' : ''));
$esCorreo = (bool) filter_var($contacto, FILTER_VALIDATE_EMAIL);
$nota = date('d/m/Y H:i') . ' · Escribió desde el sitio (' . (texto($d, 'pagina', 100) ?: '/') . ")\n" . trim($servicio . ' · ' . texto($d, 'tema', 80), ' ·');
if (($t = texto($d, 'detalle', 600)) !== '') {
    $nota .= "\n" . $t;
}
if (($o = texto($d, 'origen', 200)) !== '') {
    $nota .= "\nLlegó desde: $o";
}
[$id, $nuevo] = insertar_lead([
    'nombre' => $nombre, 'telefono' => $esCorreo ? '' : $contacto, 'correo' => $esCorreo ? $contacto : '', 'giro' => $servicio,
    'origen' => 'web', 'interes' => $interes, 'notas' => $nota,
    'unico' => $esCorreo ? $contacto : (string) preg_replace('/\D/', '', $contacto),   // dos personas pueden llamarse igual
]);
if (!$nuevo) {
    // Volvió a escribir: se agrega el mensaje y regresa a Pendiente
    consulta("UPDATE leads SET notas = LEFT(CONCAT(?, '\n\n', notas), 10000), estado = 'Pendiente', interes = IF(? <> '', ?, interes) WHERE id = ?", [$nota, $interes, $interes, $id]);
}
guardar_auditoria($id, auditar_lead(consulta('SELECT * FROM leads WHERE id = ?', [$id])->fetch()));
responder(['ok' => true]);
