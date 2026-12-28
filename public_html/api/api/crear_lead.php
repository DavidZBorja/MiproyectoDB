<?php
/** Alta de un prospecto a mano. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
iniciar_api();

$d = entrada_json();
$nombre = texto($d, 'nombre', 160);
$url = texto($d, 'url', 500);
$correo = texto($d, 'correo', 160);
if (mb_strlen($nombre) < 2) {
    fallar('Escribe el nombre del negocio.');
}
if ($url !== '' && normalizar_url($url) === '') {
    fallar('Ese sitio web no parece válido. Ejemplo: empresa.com.mx');
}
if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    fallar('Ese correo no parece válido.');
}
[$id, $nuevo] = insertar_lead([
    'nombre' => $nombre, 'telefono' => texto($d, 'telefono', 40), 'correo' => $correo, 'url' => normalizar_url($url),
    'giro' => texto($d, 'giro', 100), 'zona' => texto($d, 'zona', 120), 'notas' => texto($d, 'notas', 5000), 'origen' => 'manual',
]);
if (!$nuevo) {
    fallar('Ya existe un prospecto con ese dominio, o con ese nombre y zona.', 409);
}
responder(['ok' => true, 'ids' => [$id]]);
