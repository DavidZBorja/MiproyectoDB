<?php
/** Checada desde el equipo del empleado: foto y ubicación; si algo falla, su PIN. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
require dirname(__DIR__) . '/includes/persona.php';
require dirname(__DIR__) . '/includes/fotos.php';

// La cabecera propia impide que otro sitio envíe checadas a nombre del empleado
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_X_APP'] ?? '') !== '1') {
    fallar('Método no permitido.', 405);
}
iniciar_sesion('mi_jornada');
$EMP = empresa_por_codigo(mb_strtolower(texto($_POST, 'e', 30)));
$yo = $EMP ? persona_actual($EMP) : null;
session_write_close();
if (!$yo) {
    fallar('Vuelve a entrar con tu número y PIN.', 401);
}
if (!puede_checar($yo, $EMP)) {
    fallar('Tu empresa pide que registres en el kiosco.', 403);
}
if (!$yo['acepto']) {
    fallar('Primero acepta el uso de tu foto y ubicación.', 403);
}
$tipo = texto($_POST, 'tipo', 20);
if (!isset(TIPOS[$tipo])) {
    fallar('Elige qué quieres registrar.');
}
$foto = leer_foto($_FILES['foto'] ?? null);
$num = static function (string $campo, float $min, float $max): ?float {
    $v = filter_var(texto($_POST, $campo, 30), FILTER_VALIDATE_FLOAT);
    return $v === false || $v < $min || $v > $max ? null : $v;
};
$lat = $num('lat', -90, 90);
$lng = $num('lng', -180, 180);
$pre = $num('precision', 0, 1e7);
$hayUbicacion = $lat !== null && $lng !== null && $pre !== null;
$falla = implode(' y ', array_filter([$foto === null ? 'sin foto' : '', $hayUbicacion ? '' : 'sin ubicación']));
if ($falla !== '') {
    $pin = texto($_POST, 'pin', 6);
    if ($pin === '') {
        fallar('Escribe tu PIN para registrar ' . $falla . '.', 422);
    }
    $r = identificar((int) $EMP['id'], (int) $yo['numero'], $pin, 'portal');
    if (is_string($r)) {
        fallar(str_replace('Número o PIN', 'PIN', $r), 422);
    }
    $detalle = texto($_POST, 'detalle', 60);
    $falla .= $detalle !== '' ? ' (' . $detalle . ')' : '';
}
$m = checar($yo, $tipo, 'personal', null, ['equipo' => $yo['equipo_id'], 'foto' => $foto !== null, 'lat' => $hayUbicacion ? round($lat, 6) : null, 'lng' => $hayUbicacion ? round($lng, 6) : null, 'precision' => $hayUbicacion ? (int) ceil($pre) : null, 'falla' => mb_substr($falla, 0, 120)],
    $foto === null ? null : static fn (int $id, string $momento) => guardar_foto((int) $EMP['id'], $id, $momento, $foto));
if ($m === null) {
    fallar('Esa checada ya no corresponde. Revisa tu último registro.', 409);
}
if (random_int(1, 40) === 1) {
    borrar_fotos_viejas($EMP);
}
responder(['ok' => true, 'texto' => TIPOS[$tipo], 'hora' => local($m, $EMP['zona'], 'H:i:s'), 'falla' => $falla]);
