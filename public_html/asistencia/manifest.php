<?php
/** Datos para instalar la app en el celular o la computadora, con la empresa ya elegida. */
declare(strict_types=1);
$e = $_GET['e'] ?? '';
$e = is_string($e) && preg_match('/^[a-z0-9-]{3,30}$/', $e) ? $e : '';
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo json_encode([
    'id' => '/mi.php?e=' . $e, 'start_url' => '/mi.php?e=' . $e, 'scope' => '/', 'lang' => 'es-MX', 'display' => 'standalone',
    'name' => 'Asistencia BoranOS.py', 'short_name' => 'Asistencia', 'description' => 'Registra tu entrada, comida y salida.',
    'background_color' => '#0f172a', 'theme_color' => '#0f172a',
    'icons' => [
        ['src' => '/assets/icono-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => '/assets/icono-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => '/assets/icono-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
