<?php
/** Kiosco: sin tipo, identifica a la persona y dice qué puede checar; con tipo, lo registra. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
require dirname(__DIR__) . '/includes/kiosco.php';

// La cabecera propia y la cookie Strict impiden que otro sitio envíe checadas
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_X_KIOSCO'] ?? '') !== '1') {
    fallar('Método no permitido.', 405);
}
$k = kiosco_actual();
if (!$k) {
    fallar('Este dispositivo ya no está activado.', 401);
}
$d = json_decode((string) file_get_contents('php://input', false, null, 0, 2048), true);
$d = is_array($d) ? $d : [];
$emp = identificar((int) $k['empresa_id'], (int) texto($d, 'numero', 9), texto($d, 'pin', 6), 'kiosco');
if (is_string($emp)) {
    fallar($emp, 403);
}
if ($emp['modalidad'] === 'teletrabajo') {
    fallar('Tu registro es por teletrabajo. Usa el enlace para empleados.', 403);
}
$tipo = texto($d, 'tipo', 20);
if ($tipo === '') {
    $u = ultima_checada((int) $emp['id']);
    responder(['ok' => true, 'nombre' => $emp['nombre'],
        'acciones' => array_map(static fn (string $t): array => ['tipo' => $t, 'texto' => BOTONES[$t]], siguientes($u, time())),
        'ultima' => $u ? TIPOS[$u['tipo']] . ', ' . local($u['momento'], $k['zona'], 'd/m/Y H:i') : '']);
}
$m = checar($emp, $tipo, 'kiosco', (int) $k['id']);
if ($m === null) {
    fallar('Esa checada ya no corresponde. Vuelve a empezar para ver tu estado.', 409);
}
consulta('UPDATE kioscos SET ultimo_uso = ? WHERE id = ?', [$m, $k['id']]);
responder(['ok' => true, 'nombre' => $emp['nombre'], 'texto' => TIPOS[$tipo], 'hora' => local($m, $k['zona'], 'H:i:s')]);
