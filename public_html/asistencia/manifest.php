<?php
/** Datos para instalar la app en el celular o la computadora, con la empresa ya elegida. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/marca.php';
$e = $_GET['e'] ?? '';
$e = is_string($e) && preg_match('/^[a-z0-9-]{3,30}$/', $e) ? $e : '';
$x = $e === '' ? false : consulta('SELECT codigo, nombre, color, logo FROM empresas WHERE codigo = ? AND activa = 1', [$e])->fetch();
$icono = static fn (int $n): string => $x && $x['logo'] ? url_marca($x, (string) $n) : "/assets/icono-$n.png";
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=300');
echo json_encode([
    'id' => '/mi.php?e=' . $e, 'start_url' => '/mi.php?e=' . $e, 'scope' => '/', 'lang' => 'es-MX', 'display' => 'standalone',
    'name' => $x ? 'Asistencia ' . $x['nombre'] : 'Asistencia BoranOS.py', 'short_name' => $x ? $x['nombre'] : 'Asistencia', 'description' => 'Registra tu entrada, comida y salida.',
    'background_color' => '#0f172a', 'theme_color' => '#0f172a',
    'icons' => [
        ['src' => $icono(192), 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => $icono(512), 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => $icono(512), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
