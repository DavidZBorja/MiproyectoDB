<?php
// Servidor MCP público de solo lectura (Streamable HTTP, sin sesión).
// Todo el contenido sale de /llms.txt: al editar ese archivo se actualiza también aquí.
declare(strict_types=1);

const VERSIONES = ['2025-11-25', '2025-06-18'];
const TARJETA = __DIR__ . '/../.well-known/mcp/server-card.json';
const FUENTE = __DIR__ . '/../llms.txt';
const SECCIONES = [
    'listar_servicios' => 'Servicios',
    'listar_proyectos' => 'Proyectos y demos',
    'obtener_contacto' => 'Contacto y legal',
];

function responder(int $estado, ?array $cuerpo = null): never
{
    http_response_code($estado);
    if ($cuerpo !== null) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

function fallar(int $estado, mixed $id, int $codigo, string $mensaje): never
{
    responder($estado, ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $codigo, 'message' => $mensaje]]);
}

function leer_seccion(string $herramienta): ?string
{
    $texto = @file_get_contents(FUENTE);
    if ($texto === false) {
        return null;
    }
    $partes = preg_split('/^## +/m', str_replace("\r\n", "\n", $texto));
    $intro = array_shift($partes);
    foreach ($partes as $parte) {
        [$titulo, $contenido] = array_pad(explode("\n", $parte, 2), 2, '');
        if (trim($titulo) === SECCIONES[$herramienta]) {
            // El horario, el teléfono y el correo están en la introducción
            return trim(($herramienta === 'obtener_contacto' ? $intro : '') . $contenido);
        }
    }
    return null;
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization, MCP-Protocol-Version, Mcp-Session-Id');
header('Cache-Control: no-store');

$metodoHttp = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodoHttp === 'OPTIONS') {
    responder(204);
}
if ($metodoHttp !== 'POST') {
    header('Allow: POST, OPTIONS');
    fallar(405, null, -32000, 'Usa POST con un mensaje JSON-RPC 2.0');
}

$crudo = (string) file_get_contents('php://input', false, null, 0, 65537);
if (strlen($crudo) > 65536) {
    fallar(413, null, -32600, 'Mensaje demasiado grande');
}
$msg = json_decode($crudo);
if (json_last_error() !== JSON_ERROR_NONE) {
    fallar(400, null, -32700, 'JSON no válido');
}
if (!is_object($msg) || ($msg->jsonrpc ?? null) !== '2.0') {
    fallar(400, null, -32600, 'Se espera un solo mensaje JSON-RPC 2.0');
}

$metodo = $msg->method ?? null;
$version = $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? null;
if ($metodo !== 'initialize' && $version !== null && !in_array($version, VERSIONES, true)) {
    fallar(400, $msg->id ?? null, -32600, 'Versión de protocolo no admitida');
}
if (!property_exists($msg, 'id')) {
    is_string($metodo) ? responder(202) : fallar(400, null, -32600, 'Falta method');
}
$id = $msg->id;
if (!is_string($id) && !is_int($id)) {
    fallar(400, null, -32600, 'id no válido');
}
if (!is_string($metodo)) {
    // Respuesta de un cliente: no hay nada que contestar
    property_exists($msg, 'result') || property_exists($msg, 'error')
        ? responder(202)
        : fallar(400, $id, -32600, 'Falta method');
}

$params = $msg->params ?? new stdClass();
if (!is_object($params)) {
    fallar(200, $id, -32602, 'params debe ser un objeto');
}

$tarjeta = json_decode((string) @file_get_contents(TARJETA), true);
if (!is_array($tarjeta)) {
    fallar(500, $id, -32603, 'Configuración no disponible');
}

switch ($metodo) {
    case 'initialize':
        $pedida = $params->protocolVersion ?? null;
        $resultado = [
            'protocolVersion' => in_array($pedida, VERSIONES, true) ? $pedida : VERSIONES[0],
            'capabilities' => ['tools' => new stdClass()],
            'serverInfo' => $tarjeta['serverInfo'],
            'instructions' => $tarjeta['instructions'],
        ];
        break;
    case 'ping':
        $resultado = new stdClass();
        break;
    case 'tools/list':
        // Se vuelve a leer como objetos para conservar los {} vacíos del esquema
        $resultado = ['tools' => json_decode((string) file_get_contents(TARJETA))->tools];
        break;
    case 'tools/call':
        $nombre = $params->name ?? null;
        if (!is_string($nombre) || !isset(SECCIONES[$nombre])) {
            fallar(200, $id, -32602, 'Herramienta desconocida');
        }
        $texto = leer_seccion($nombre);
        $resultado = [
            'content' => [['type' => 'text', 'text' => $texto ?? 'Información no disponible por ahora. Consulta https://boranos-py.com/']],
            'isError' => $texto === null,
        ];
        break;
    default:
        fallar(200, $id, -32601, 'Método no encontrado');
}

responder(200, ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultado]);
