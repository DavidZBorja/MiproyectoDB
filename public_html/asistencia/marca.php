<?php
/** Logo, iconos y color de una empresa. Es público: se ve en la entrada de los empleados. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/marca.php';
$x = consulta('SELECT id, codigo, nombre, color, logo FROM empresas WHERE codigo = ?', [mb_strtolower(texto($_GET, 'e', 30))])->fetch();
$q = texto($_GET, 'q', 10);
header('X-Content-Type-Options: nosniff');
if ($x && $q === 'css') {
    header('Content-Type: text/css; charset=utf-8');
    header('Cache-Control: public, max-age=31536000');
    echo ':root { --azul: ' . ($x['color'] === '' ? COLOR_BASE : color_legible($x['color'])) . '; }';
    exit;
}
$tam = ['logo' => 0, '180' => 180, '192' => 192, '512' => 512][$q] ?? null;
$f = $x && $x['logo'] && $tam !== null ? ruta_logo((int) $x['id'], $tam) : '';
if ($f === '' || !is_file($f)) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/png');
header('Content-Length: ' . filesize($f));
header('Cache-Control: public, max-age=31536000');
readfile($f);
