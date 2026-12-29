<?php
/** Empleado que usa la app: por su sesión o por su equipo vinculado. */
declare(strict_types=1);

function empresa_por_codigo(string $codigo): ?array
{
    return consulta('SELECT * FROM empresas WHERE codigo = ? AND activa = 1', [$codigo])->fetch() ?: null;
}

function persona_actual(array $empresa): ?array
{
    $t = $_COOKIE['equipo'] ?? '';
    if (is_string($t) && strlen($t) === 64) {
        $yo = consulta('SELECT p.*, q.id AS equipo_id, q.ultimo_uso FROM equipos q JOIN empleados p ON p.id = q.empleado_id WHERE q.token_hash = ? AND q.activo = 1 AND p.activo = 1 AND p.empresa_id = ?', [hash('sha256', $t), $empresa['id']])->fetch();
        if ($yo) {
            if (time() - utc($yo['ultimo_uso']) > 3600) {
                consulta('UPDATE equipos SET ultimo_uso = UTC_TIMESTAMP() WHERE id = ?', [$yo['equipo_id']]);
                cookie_equipo($t);
            }
            return $yo;
        }
    }
    // Sin equipo vinculado: la sesión dura 10 minutos sin uso
    if (empty($_SESSION['emp']) || time() - ($_SESSION['emp_visto'] ?? 0) > 600) {
        unset($_SESSION['emp']);
        return null;
    }
    $yo = consulta('SELECT *, NULL AS equipo_id FROM empleados WHERE id = ? AND empresa_id = ? AND activo = 1', [$_SESSION['emp'], $empresa['id']])->fetch();
    if (!$yo || !hash_equals($_SESSION['marca'] ?? '', hash('sha256', $yo['pin_hash']))) {
        return null; // el PIN cambió
    }
    $_SESSION['emp_visto'] = time();
    return $yo;
}

function cookie_equipo(string $t): void
{
    setcookie('equipo', $t, ['expires' => $t === '' ? 1 : time() + 390 * 86400, 'path' => '/', 'secure' => !conexion_local(), 'httponly' => true, 'samesite' => 'Lax']);
}

function nombre_equipo(): string
{
    $a = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return match (true) {
        str_contains($a, 'iPhone') => 'iPhone',
        str_contains($a, 'iPad') => 'iPad',
        str_contains($a, 'Android') => 'Android',
        str_contains($a, 'Windows') => 'PC con Windows',
        str_contains($a, 'Macintosh') => 'Mac o iPad',
        str_contains($a, 'CrOS') => 'Chromebook',
        str_contains($a, 'Linux') => 'PC con Linux',
        default => 'Otro equipo',
    };
}

/** Vincula este equipo. Cada persona conserva sus 4 equipos más recientes. */
function vincular_equipo(array $emp): void
{
    $t = bin2hex(random_bytes(32));
    consulta('INSERT INTO equipos (empleado_id, token_hash, nombre, creado, ultimo_uso) VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())', [$emp['id'], hash('sha256', $t), nombre_equipo()]);
    $viejos = consulta('SELECT id FROM equipos WHERE empleado_id = ? AND activo = 1 ORDER BY ultimo_uso DESC, id DESC', [$emp['id']])->fetchAll(PDO::FETCH_COLUMN);
    foreach (array_slice($viejos, 4) as $id) {
        consulta('UPDATE equipos SET activo = 0 WHERE id = ?', [$id]);
    }
    cookie_equipo($t);
    bitacora((int) $emp['empresa_id'], 'empleado ' . $emp['numero'], 'Vinculó un equipo: ' . nombre_equipo());
}

function puede_checar(array $yo, array $empresa): bool
{
    return $empresa['personal'] || $yo['modalidad'] !== 'presencial';
}
