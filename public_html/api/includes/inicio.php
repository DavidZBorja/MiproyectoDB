<?php
/** Arranque común: configuración, base de datos, sesión, CSRF y respuestas. */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/leads.php';

function cfg(string $clave): mixed
{
    static $c = null;
    $c ??= require dirname(__DIR__) . '/config.php';
    return $c[$clave] ?? null;
}
date_default_timezone_set((string) cfg('zona_horaria'));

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
        // Misma hora en MySQL y PHP
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function consulta(string $sql, array $valores = []): PDOStatement
{
    $s = bd()->prepare($sql);
    $s->execute($valores);
    return $s;
}

/** Ajustes que se editan desde el panel (tabla configuracion). */
function ajuste(string $clave): string
{
    $v = consulta('SELECT valor FROM configuracion WHERE clave = ?', [$clave])->fetchColumn();
    return $v === false ? '' : (string) $v;
}

function guardar_ajuste(string $clave, string $valor): void
{
    consulta('INSERT INTO configuracion (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$clave, $valor]);
}

function e(?string $t): string
{
    return htmlspecialchars((string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------- Sesión ---------- */
function iniciar_sesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $local = in_array(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0], ['localhost', '127.0.0.1'], true);
    ini_set('session.use_strict_mode', '1');
    session_name('prospector');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !$local, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    // Cierra la sesión tras 4 horas sin uso
    if (isset($_SESSION['visto']) && time() - $_SESSION['visto'] > 4 * 3600) {
        $_SESSION = [];
    }
    $_SESSION['visto'] = time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_valido(?string $token): bool
{
    return is_string($token) && $token !== '' && hash_equals($_SESSION['csrf'] ?? '', $token);
}

/** Para páginas: exige sesión o manda al login. */
function exigir_sesion(): void
{
    iniciar_sesion();
    if (empty($_SESSION['uid'])) {
        header('Location: login.php');
        exit;
    }
}

function encabezados_html(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self' https://cdn.jsdelivr.net; font-src https://cdn.jsdelivr.net; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
}

/* ---------- API JSON ---------- */
function responder(array $datos, int $estado = 200): never
{
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function fallar(string $mensaje, int $estado = 400): never
{
    responder(['ok' => false, 'error' => $mensaje], $estado);
}

/** Los errores internos se registran; al navegador solo llega un mensaje general. */
function errores_como_json(): void
{
    set_exception_handler(function (Throwable $t): void {
        error_log('[prospector] ' . $t);
        fallar('Ocurrió un error interno. Intenta de nuevo.', 500);
    });
}

/** Protege un endpoint: sesión, método y CSRF. Libera la sesión para no bloquear otras peticiones. */
function iniciar_api(string $metodo = 'POST'): void
{
    errores_como_json();
    iniciar_sesion();
    if (empty($_SESSION['uid'])) {
        fallar('Tu sesión terminó. Vuelve a entrar.', 401);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $metodo) {
        header('Allow: ' . $metodo);
        fallar('Método no permitido.', 405);
    }
    if ($metodo === 'POST' && !csrf_valido($_SERVER['HTTP_X_CSRF'] ?? null)) {
        fallar('La página caducó. Recárgala.', 403);
    }
    session_write_close();
}

function entrada_json(): array
{
    $d = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);
    return is_array($d) ? $d : [];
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
