<?php
/** Reglas de la jornada: qué se puede checar, cómo se arman los turnos y cuántas horas suman. */
declare(strict_types=1);

/** Un turno abierto por más de este tiempo se toma como salida olvidada. */
const TURNO_MAX = 16 * 3600;

function utc(string $momento): int
{
    return (int) strtotime($momento . ' UTC');
}

/** Hora UTC de la base convertida a la zona de la empresa. */
function local(string|int $momento, string $zona, string $formato = 'd/m/Y H:i'): string
{
    $d = new DateTime('@' . (is_int($momento) ? $momento : utc($momento)));
    return $d->setTimezone(new DateTimeZone($zona))->format($formato);
}

/** Fecha y hora escritas en la zona de la empresa convertidas a UTC; null si no son válidas. */
function a_utc(string $local, string $zona): ?string
{
    foreach (['!Y-m-d\TH:i', '!Y-m-d\TH:i:s', '!Y-m-d H:i:s'] as $f) {
        $d = DateTime::createFromFormat($f, $local, new DateTimeZone($zona));
        $err = DateTime::getLastErrors();
        if ($d && (!$err || $err['warning_count'] + $err['error_count'] === 0)) {
            return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
    }
    return null;
}

function fecha_valida(string $f): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $f);
    return $d && $d->format('Y-m-d') === $f;
}

function sumar_dias(string $fecha, int $dias): string
{
    return (new DateTime($fecha))->modify(($dias >= 0 ? '+' : '') . $dias . ' days')->format('Y-m-d');
}

/** Qué puede checar alguien según su última checada vigente. */
function siguientes(?array $ultima, int $ahora): array
{
    if (!$ultima || $ultima['tipo'] === 'salida' || $ahora - utc($ultima['momento']) > TURNO_MAX) {
        return ['entrada'];
    }
    return $ultima['tipo'] === 'descanso_inicio' ? ['descanso_fin', 'salida'] : ['descanso_inicio', 'salida'];
}

function ultima_checada(int $empleado): ?array
{
    return consulta('SELECT tipo, momento FROM checadas WHERE empleado_id = ? AND anulada IS NULL ORDER BY momento DESC, id DESC LIMIT 1', [$empleado])->fetch() ?: null;
}

/** Registra una checada con la hora del servidor. Devuelve el momento o null si ya no corresponde. */
function checar(array $emp, string $tipo, string $origen, ?int $kiosco = null, array $extra = [], ?callable $despues = null): ?string
{
    return transaccion(function () use ($emp, $tipo, $origen, $kiosco, $extra, $despues): ?string {
        // Bloquea al empleado: dos toques seguidos no crean dos checadas
        consulta('SELECT id FROM empleados WHERE id = ? FOR UPDATE', [$emp['id']]);
        $ahora = time();
        if (!in_array($tipo, siguientes(ultima_checada((int) $emp['id']), $ahora), true)) {
            return null;
        }
        $momento = gmdate('Y-m-d H:i:s', $ahora);
        consulta(
            'INSERT INTO checadas (empresa_id, empleado_id, tipo, momento, origen, kiosco_id, equipo_id, foto, lat, lng, precision_m, falla, ip, registrada) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$emp['empresa_id'], $emp['id'], $tipo, $momento, $origen, $kiosco, $extra['equipo'] ?? null, (int) ($extra['foto'] ?? 0), $extra['lat'] ?? null, $extra['lng'] ?? null, $extra['precision'] ?? null, $extra['falla'] ?? '', ip(), $momento]
        );
        // Si la foto no se puede guardar, tampoco queda la checada
        if ($despues) {
            $despues((int) bd()->lastInsertId(), $momento);
        }
        return $momento;
    });
}

/**
 * Arma los turnos de una persona a partir de sus checadas vigentes en orden.
 * El turno pertenece al día en que empezó, aunque termine después de medianoche.
 */
function turnos(array $checadas, string $zona, int $ahora): array
{
    $r = [];
    $t = null;
    $nuevo = static fn (int $m): array => ['fecha' => local($m, $zona, 'Y-m-d'), 'entrada' => null, 'salida' => null, 'descansos' => [], 'pausa' => null,
        'ultima' => $m, 'corregida' => false, 'revisar' => false, 'estado' => '', 'min' => null, 'descanso_min' => 0];
    $cerrar = static function () use (&$r, &$t): void {
        if ($t) {
            $r[] = $t;
            $t = null;
        }
    };
    foreach ($checadas as $c) {
        $m = utc($c['momento']);
        if ($t && $m - $t['ultima'] > TURNO_MAX) {
            $cerrar();
        }
        if ($c['tipo'] === 'entrada') {
            $cerrar();
            $t = $nuevo($m);
            $t['entrada'] = $m;
        }
        $t ??= $nuevo($m);
        $t['ultima'] = $m;
        $t['corregida'] = $t['corregida'] || $c['origen'] === 'correccion';
        if ($c['tipo'] === 'descanso_inicio') {
            $t['revisar'] = $t['revisar'] || $t['pausa'] !== null;
            $t['pausa'] ??= $m;
        } elseif ($c['tipo'] === 'descanso_fin') {
            if ($t['pausa'] === null) {
                $t['revisar'] = true;
            } else {
                $t['descansos'][] = [$t['pausa'], $m];
                $t['pausa'] = null;
            }
        } elseif ($c['tipo'] === 'salida') {
            if ($t['pausa'] !== null) {
                $t['descansos'][] = [$t['pausa'], $m];
                $t['pausa'] = null;
            }
            $t['salida'] = $m;
            $cerrar();
        }
    }
    $cerrar();
    foreach ($r as $i => &$x) {
        $seg = 0;
        foreach ($x['descansos'] as [$a, $b]) {
            $seg += $b - $a;
        }
        $x['descanso_min'] = intdiv($seg, 60);
        if ($x['entrada'] !== null && $x['salida'] !== null) {
            $x['min'] = max(0, intdiv($x['salida'] - $x['entrada'] - $seg, 60));
            $x['estado'] = $x['revisar'] ? 'Revisar comida' : 'Completa';
        } elseif ($x['entrada'] === null) {
            $x['estado'] = 'Falta entrada';
        } elseif ($ahora - $x['ultima'] > TURNO_MAX || $i < count($r) - 1) {
            $x['estado'] = 'Falta salida';
        } else {
            $x['estado'] = $x['pausa'] !== null ? 'En comida' : 'Trabajando';
        }
    }
    return $r;
}

/** Reparte los minutos del día: hasta la jornada pactada son ordinarios; el resto, extraordinarios. */
function repartir(array $turnos, int $jornada): array
{
    $dia = [];
    foreach ($turnos as &$t) {
        $antes = $dia[$t['fecha']] ?? 0;
        $min = $t['min'] ?? 0;
        $dia[$t['fecha']] = $antes + $min;
        $t['ord'] = max(0, min($min, $jornada - $antes));
        $t['extra'] = $min - $t['ord'];
    }
    return $turnos;
}

/** Empleados con sus turnos entre dos fechas (inclusive). Va de uno en uno para gastar poca memoria. */
function jornadas(array $empresa, array $empleados, string $desde, string $hasta): Generator
{
    $z = $empresa['zona'];
    // Un día antes y uno después, para no cortar los turnos que cruzan la medianoche
    $ini = a_utc(sumar_dias($desde, -1) . ' 00:00:00', $z);
    $fin = a_utc(sumar_dias($hasta, 2) . ' 00:00:00', $z);
    $s = bd()->prepare('SELECT tipo, momento, origen FROM checadas WHERE empleado_id = ? AND momento >= ? AND momento < ? AND anulada IS NULL ORDER BY momento, id');
    foreach ($empleados as $emp) {
        $s->execute([$emp['id'], $ini, $fin]);
        $t = array_values(array_filter(turnos($s->fetchAll(), $z, time()), static fn (array $x): bool => $x['fecha'] >= $desde && $x['fecha'] <= $hasta));
        yield $emp => repartir($t, (int) $emp['jornada_min']);
    }
}

/** Horas de salida y regreso de comida de un turno: "14:02 a 15:01". */
function comidas(array $t, string $zona): string
{
    $r = array_map(static fn (array $d): string => local($d[0], $zona, 'H:i') . ' a ' . local($d[1], $zona, 'H:i'), $t['descansos']);
    if ($t['pausa'] !== null) {
        $r[] = local($t['pausa'], $zona, 'H:i') . ' a …';
    }
    return $r ? implode(', ', $r) : '—';
}

function hm(?int $min): string
{
    return $min === null ? '—' : sprintf('%d:%02d', intdiv($min, 60), $min % 60);
}
