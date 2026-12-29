<?php
/** Arranque común: configuración, base de datos, sesión, CSRF, límites de intentos y bitácora. */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
mb_internal_encoding('UTF-8');
date_default_timezone_set('UTC');

const ZONAS = [
    'America/Mexico_City' => 'Centro (Ciudad de México)',
    'America/Cancun' => 'Sureste (Quintana Roo)',
    'America/Hermosillo' => 'Pacífico (Sonora)',
    'America/Mazatlan' => 'Pacífico (Sinaloa, Nayarit, Baja California Sur)',
    'America/Chihuahua' => 'Chihuahua',
    'America/Ciudad_Juarez' => 'Ciudad Juárez',
    'America/Matamoros' => 'Frontera noreste',
    'America/Tijuana' => 'Noroeste (Baja California)',
];
const ORIGENES = ['kiosco' => 'Kiosco', 'teletrabajo' => 'Teletrabajo', 'personal' => 'Equipo propio', 'correccion' => 'Corrección'];
const TIPOS = ['entrada' => 'Entrada', 'descanso_inicio' => 'Salida a comer', 'descanso_fin' => 'Regreso de comer', 'salida' => 'Salida'];
// En los botones, para no confundir la salida del día con la de comida
const BOTONES = ['salida' => 'Salida, fin de jornada'] + TIPOS;
const INCIDENCIAS = ['retardo' => 'Llegué tarde', 'aviso_retardo' => 'Voy a llegar tarde', 'comida' => 'Me retrasé al regresar de comer', 'salida' => 'Salida antes de tiempo', 'falta' => 'No pude o no podré asistir', 'equipo' => 'Falla de mi equipo o de internet', 'otro' => 'Otro motivo'];
const MODALIDADES = ['presencial' => 'Presencial', 'teletrabajo' => 'Teletrabajo', 'mixta' => 'Mixta'];
const ROLES = ['general' => 'Administrador general', 'admin' => 'Administrador', 'rh' => 'Responsable de RH y Nómina'];

require_once __DIR__ . '/jornada.php';
require_once __DIR__ . '/horario.php';

function cfg(string $clave): mixed
{
    static $c = null;
    $c ??= require dirname(__DIR__) . '/config.php';
    return $c[$clave] ?? null;
}

function bd(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . cfg('bd_host') . ';dbname=' . cfg('bd_nombre') . ';charset=utf8mb4',
            (string) cfg('bd_usuario'),
            (string) cfg('bd_clave'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function consulta(string $sql, array $valores = []): PDOStatement
{
    $s = bd()->prepare($sql);
    $s->execute($valores);
    return $s;
}

/** Ejecuta varias órdenes juntas: o se guardan todas o ninguna. */
function transaccion(callable $f): mixed
{
    bd()->beginTransaction();
    try {
        $r = $f();
        bd()->commit();
        return $r;
    } catch (Throwable $t) {
        if (bd()->inTransaction()) {
            bd()->rollBack();
        }
        throw $t;
    }
}

function e(string|int|null $t): string
{
    return htmlspecialchars((string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Texto recortado de un campo recibido; ignora lo que no sea texto o número. */
function texto(array $d, string $campo, int $max): string
{
    $v = $d[$campo] ?? '';
    if (!is_scalar($v)) {
        return '';
    }
    $v = mb_scrub((string) $v);
    return mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v)), 0, $max);
}

function ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function bitacora(?int $empresa, string $usuario, string $accion, string $motivo = ''): void
{
    consulta(
        'INSERT INTO bitacora (empresa_id, usuario, accion, motivo, ip, momento) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())',
        [$empresa, $usuario, mb_substr($accion, 0, 255), mb_substr($motivo, 0, 255), ip()]
    );
}

/* ---------- Límite de intentos ---------- */
const VENTANA_INTENTOS = 900;

function bloqueado(string $clave, int $max): bool
{
    return (int) consulta('SELECT COUNT(*) FROM intentos WHERE clave = ? AND momento > ?', [hash('sha256', $clave), time() - VENTANA_INTENTOS])->fetchColumn() >= $max;
}

function anotar_intento(string $clave): void
{
    consulta('INSERT INTO intentos (clave, momento) VALUES (?, ?)', [hash('sha256', $clave), time()]);
    if (random_int(1, 50) === 1) {
        consulta('DELETE FROM intentos WHERE momento < ?', [time() - VENTANA_INTENTOS]);
    }
}

function limpiar_intentos(string $clave): void
{
    consulta('DELETE FROM intentos WHERE clave = ?', [hash('sha256', $clave)]);
}

/** Se compara siempre contra un hash, para no revelar por el tiempo si la cuenta existe. */
const HASH_FALSO = '$2y$10$di8kYBiR6ayOz12h4IAm8uSD8.zjNXc2o6f3WmKauacmmPSx7oYqS';

/* ---------- Sesión ---------- */
function conexion_local(): bool
{
    return in_array(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0], ['localhost', '127.0.0.1'], true);
}

function iniciar_sesion(string $nombre = 'asistencia', int $inactividad = 4 * 3600): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) (4 * 3600));
    session_name($nombre);
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !conexion_local(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (isset($_SESSION['visto']) && time() - $_SESSION['visto'] > $inactividad) {
        $_SESSION = [];
    }
    $_SESSION['visto'] = time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_valido(?string $token): bool
{
    return is_string($token) && $token !== '' && hash_equals($_SESSION['csrf'] ?? '', $token);
}

function cerrar_sesion(): void
{
    $_SESSION = [];
    session_destroy();
    $c = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => 1, 'path' => $c['path'], 'secure' => $c['secure'], 'httponly' => true, 'samesite' => 'Lax']);
}

function ir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function avisar(string $mensaje, string $clase = 'ok'): void
{
    $_SESSION['avisos'][] = [$clase, $mensaje];
}

function encabezados_html(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('Permissions-Policy: camera=(self), geolocation=(self), microphone=()');
    header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
}

function responder(array $datos, int $estado = 200): never
{
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function fallar(string $mensaje, int $estado = 400): never
{
    responder(['ok' => false, 'error' => $mensaje], $estado);
}

/** Los errores internos se registran; en pantalla solo aparece un mensaje general. */
set_exception_handler(function (Throwable $t): void {
    error_log('[asistencia] ' . $t);
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        fallar('Ocurrió un error interno. Intenta de nuevo.', 500);
    }
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es"><meta charset="utf-8"><title>Error</title><p>Ocurrió un error interno. Regresa e intenta de nuevo.</p></html>';
});

/** Revisa la contraseña nueva y su repetición. Devuelve el error o ''. */
function clave_invalida(array $d): string
{
    $c = $d['clave'] ?? null;
    if (!is_string($c) || strlen($c) < 10 || strlen($c) > 72) {
        return 'La contraseña debe tener entre 10 y 72 caracteres.';
    }
    return $c === ($d['clave2'] ?? '') ? '' : 'Las contraseñas no coinciden.';
}

/* ---------- PIN ---------- */
function nuevo_pin(): string
{
    do {
        $p = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    } while (count(array_unique(str_split($p))) < 3);
    return $p;
}

/**
 * Busca al empleado por número y PIN. $canal separa los bloqueos: fallar desde
 * internet no impide checar en el kiosco. Devuelve la fila o un mensaje de error.
 */
function identificar(int $empresa, int $numero, string $pin, string $canal): array|string
{
    $cuenta = "pin:$canal:$empresa:$numero";
    $origen = "pin-origen:$canal:$empresa:" . ip();
    if (bloqueado($cuenta, 5) || bloqueado($origen, 60)) {
        return 'Demasiados intentos. Espera 15 minutos o avisa a Recursos Humanos.';
    }
    $emp = consulta('SELECT * FROM empleados WHERE empresa_id = ? AND numero = ? AND activo = 1', [$empresa, $numero])->fetch();
    $ok = password_verify($pin, $emp['pin_hash'] ?? HASH_FALSO);
    if (!$emp || !$ok) {
        anotar_intento($cuenta);
        anotar_intento($origen);
        return 'Número o PIN incorrecto.';
    }
    limpiar_intentos($cuenta);
    return $emp;
}
