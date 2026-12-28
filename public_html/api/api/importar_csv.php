<?php
/** Carga masiva: CSV con columnas nombre,telefono,url,giro,zona (con o sin encabezado, separado por coma o punto y coma). */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
iniciar_api();
const MAX_FILAS = 1000;

$a = $_FILES['archivo'] ?? null;
if (!$a || is_array($a['error']) || $a['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($a['tmp_name'])) {
    fallar('No se recibió el archivo.');
}
if ($a['size'] > 2 * 1024 * 1024) {
    fallar('El archivo pasa de 2 MB.');
}
$t = (string) file_get_contents($a['tmp_name']);
if (str_starts_with($t, "\xEF\xBB\xBF")) {
    $t = substr($t, 3);
}
// Excel en Windows suele guardar en Windows-1252
if (!mb_check_encoding($t, 'UTF-8')) {
    $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
}
if (str_contains($t, "\0")) {
    fallar('Eso no parece un CSV. En Excel usa "Guardar como" y elige CSV.');
}
$primera = strtok($t, "\r\n") ?: '';
$sep = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : ',';

$f = fopen('php://temp', 'r+');
fwrite($f, str_replace("\r", "\n", str_replace("\r\n", "\n", $t)));
rewind($f);
$columnas = ['nombre', 'telefono', 'url', 'giro', 'zona'];
$ids = [];
$duplicados = $omitidas = $n = 0;
while (($fila = fgetcsv($f, null, $sep, '"', '')) !== false) {
    if ($fila === [null]) {
        continue;
    }
    if ($n === 0) {
        $enc = array_map(static fn ($c) => sin_acentos(trim((string) $c)), $fila);
        if (in_array('nombre', $enc, true)) {
            $columnas = $enc;   // respeta el orden del encabezado
            $n = -1;
        }
    }
    if (++$n === 0) {
        $n = 1;
        continue;
    }
    if (count($ids) + $duplicados + $omitidas >= MAX_FILAS) {
        break;
    }
    $d = [];
    foreach ($columnas as $i => $c) {
        $d[$c] = $fila[$i] ?? '';
    }
    $nombre = texto($d, 'nombre', 160);
    if (mb_strlen($nombre) < 2) {
        $omitidas++;
        continue;
    }
    [$id, $nuevo] = insertar_lead([
        'nombre' => $nombre, 'telefono' => texto($d, 'telefono', 40), 'url' => normalizar_url(texto($d, 'url', 500)),
        'giro' => texto($d, 'giro', 100), 'zona' => texto($d, 'zona', 120), 'origen' => 'csv',
    ]);
    $nuevo ? $ids[] = $id : $duplicados++;
}
responder(['ok' => true, 'ids' => $ids, 'duplicados' => $duplicados, 'omitidas' => $omitidas]);
