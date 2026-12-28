<?php
/** Descarga los prospectos filtrados en CSV (UTF-8 con BOM) para Excel. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/mensajes.php';
exigir_sesion();
session_write_close();

[$donde, $v] = filtros($_GET);
$s = consulta("SELECT * FROM leads WHERE $donde ORDER BY " . ORDEN, $v);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="prospectos-' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store');

$f = fopen('php://output', 'w');
fwrite($f, "\xEF\xBB\xBF");
fputcsv($f, ['Nombre', 'Teléfono', 'Correo', 'Sitio web', 'Giro', 'Zona', 'Dirección', 'Calificación', 'Reseñas', 'Origen', 'Web', 'Detalle web', 'Correo empresarial',
    'Detalle correo', 'Oportunidad web', 'Oportunidad M365', 'Oportunidad mantenimiento', 'Puntaje', 'Prioridad', 'Estado', 'Próximo contacto', 'Notas', 'Alta'], ',', '"', '');
$si = static fn ($x) => $x ? 'Sí' : 'No';
while ($l = $s->fetch()) {
    $fila = [$l['nombre'], ltrim($l['telefono'], '+'), $l['correo'], $l['url'], $l['giro'], $l['zona'], $l['direccion'], $l['calificacion'], $l['resenas'], $l['origen'],
        TEXTO_WEB[$l['web_estado']] ?? '', $l['web_detalle'], TEXTO_CORREO[$l['correo_estado']] ?? '', $l['correo_detalle'], $si($l['opp_web']), $si($l['opp_m365']),
        $si($l['opp_mantenimiento']), $l['puntaje'], $l['prioridad'], $l['estado'], $l['proximo_contacto'], $l['notas'], $l['creado']];
    // Un texto que empieza con = + - @ se ejecutaría como fórmula en Excel
    fputcsv($f, array_map(static fn ($c) => preg_match('/^[=+\-@\t\r]/', (string) $c) ? "'" . $c : (string) $c, $fila), ',', '"', '');
}
