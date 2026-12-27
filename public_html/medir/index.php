<?php
// Recibe los eventos de /medir.js y los guarda en un CSV por mes, fuera de public_html
// (domains/boranos-py.com/medicion). No guarda IP ni datos personales.
declare(strict_types=1);

const EVENTOS = ['visita', 'persona', 'whatsapp', 'correo', 'chat', 'formulario'];
const MAXIMO = 5 * 1024 * 1024;

header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
http_response_code(204);

$host = parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST);
$agente = $_SERVER['HTTP_USER_AGENT'] ?? '';
$d = json_decode((string) file_get_contents('php://input', false, null, 0, 1024), true);
if ($host !== 'boranos-py.com' || $agente === '' || preg_match('/bot|crawl|spider|headless|preview|lighthouse/i', $agente)
    || !is_array($d) || !in_array($d['evento'] ?? null, EVENTOS, true)) {
    exit;
}

// Solo letras, números y . _ / - para que el CSV sea seguro al abrirlo en Excel
$limpiar = static fn (mixed $v): string => ltrim(substr((string) preg_replace('~[^a-z0-9._/-]~', '', strtolower(is_string($v) ? $v : '')), 0, 60), '-');
$ahora = new DateTime('now', new DateTimeZone('America/Mexico_City'));
$carpeta = dirname(__DIR__, 2) . '/medicion';
if (!is_dir($carpeta) && !@mkdir($carpeta, 0700) && !is_dir($carpeta)) {
    exit;
}
$archivo = $carpeta . '/' . $ahora->format('Y-m') . '.csv';
clearstatcache();
$nuevo = !is_file($archivo);
if (!$nuevo && filesize($archivo) > MAXIMO) {
    exit;
}
$linea = implode(',', [$ahora->format('Y-m-d H:i'), $d['evento'], $limpiar($d['pagina'] ?? ''), $limpiar($d['origen'] ?? ''), ($d['equipo'] ?? '') === 'celular' ? 'celular' : 'computadora']);
@file_put_contents($archivo, ($nuevo ? "fecha,evento,pagina,origen,equipo\n" : '') . $linea . "\n", FILE_APPEND | LOCK_EX);
