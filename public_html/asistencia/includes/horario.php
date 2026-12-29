<?php
/** Horarios, retardos, faltas, tope semanal de horas extra y vacaciones. Avisa; no calcula pagos. */
declare(strict_types=1);

const DIAS = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];
// Reforma de 2026: jornada semanal máxima y tope de horas extra al doble, por año
const JORNADA_SEMANAL = [2026 => 48, 2027 => 46, 2028 => 44, 2029 => 42, 2030 => 40];
const EXTRA_DOBLE = [2026 => 9, 2027 => 9, 2028 => 10, 2029 => 11, 2030 => 12];
const EXTRA_TRIPLE = 4;
const EXTRA_DIA = 4;
const EXTRA_DIAS = 4;
// Unos minutos de más al salir no cuentan como día con horas extra en los avisos
const EXTRA_MINIMO = 15;
const PERMISOS = ['pendiente' => 'Pendiente', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada', 'cancelada' => 'Cancelada'];

function por_ano(array $tabla, int $ano): int
{
    return $tabla[max(2026, min(2030, $ano))];
}

/** Días de descanso obligatorio (artículo 74 de la LFT). No incluye jornadas electorales. */
function descansos_ley(int $ano): array
{
    $lunes = static fn (int $mes, int $n): string => (new DateTime("$ano-$mes-01"))->modify(['1' => 'first', '3' => 'third'][$n] . ' monday of this month')->format('Y-m-d');
    $r = ["$ano-01-01" => 'Año Nuevo', $lunes(2, 1) => 'Día de la Constitución', $lunes(3, 3) => 'Natalicio de Benito Juárez', "$ano-05-01" => 'Día del Trabajo',
        "$ano-09-16" => 'Independencia', $lunes(11, 3) => 'Revolución Mexicana', "$ano-12-25" => 'Navidad'];
    if ($ano >= 2024 && ($ano - 2024) % 6 === 0) {
        $r["$ano-10-01"] = 'Cambio de Poder Ejecutivo';
    }
    return $r;
}

/** Todo lo que hace falta para evaluar a la empresa, o solo a una persona. */
function reglas(array $empresa, int $empleado = 0): array
{
    $y = $empleado ? ' AND empleado_id = ' . $empleado : '';
    $r = ['horarios' => [], 'asig' => [], 'vac' => [], 'festivos' => []];
    foreach (consulta('SELECT * FROM horarios WHERE empresa_id = ?', [$empresa['id']]) as $h) {
        $h['dias'] = array_filter((array) json_decode($h['dias'], true));
        $r['horarios'][$h['id']] = $h;
    }
    foreach (consulta("SELECT * FROM asignaciones WHERE empresa_id = ?$y ORDER BY desde DESC", [$empresa['id']]) as $a) {
        $r['asig'][$a['empleado_id']][] = $a;
    }
    foreach (consulta("SELECT * FROM vacaciones WHERE empresa_id = ? AND estado = 'aprobada'$y", [$empresa['id']]) as $v) {
        $r['vac'][$v['empleado_id']][] = $v;
    }
    foreach (consulta('SELECT fecha, nombre FROM festivos WHERE empresa_id = ?', [$empresa['id']]) as $f) {
        $r['festivos'][$f['fecha']] = $f['nombre'];
    }
    return $r;
}

/** Horario que le tocaba a esa persona ese día; null si no tenía. */
function horario_de(array $r, int $emp, string $fecha): ?array
{
    foreach ($r['asig'][$emp] ?? [] as $a) {
        if ($a['desde'] <= $fecha) {
            return $a['horario_id'] === null ? null : ($r['horarios'][$a['horario_id']] ?? null);
        }
    }
    return null;
}

function festivo(array $r, string $fecha): ?string
{
    return $r['festivos'][$fecha] ?? descansos_ley((int) substr($fecha, 0, 4))[$fecha] ?? null;
}

function de_vacaciones(array $r, int $emp, string $fecha): bool
{
    foreach ($r['vac'][$emp] ?? [] as $v) {
        if ($v['desde'] <= $fecha && $fecha <= $v['hasta']) {
            return true;
        }
    }
    return false;
}

/** Entrada y salida programadas en UTC; la salida puede caer al día siguiente. Null si ese día no trabaja. */
function programado(?array $h, string $fecha, string $zona): ?array
{
    $d = $h['dias'][(int) date('N', strtotime($fecha))] ?? null;
    if (!$d) {
        return null;
    }
    $fin = $d[1] <= $d[0] ? sumar_dias($fecha, 1) : $fecha;
    return [utc((string) a_utc("$fecha {$d[0]}:00", $zona)), utc((string) a_utc("$fin {$d[1]}:00", $zona))];
}

/** Por qué no le toca trabajar ese día; '' si sí le toca; null si no tiene horario. */
function descansa(array $r, int $emp, string $fecha): ?string
{
    if (de_vacaciones($r, $emp, $fecha)) {
        return 'Vacaciones';
    }
    $h = horario_de($r, $emp, $fecha);
    if (!$h) {
        return null;
    }
    return festivo($r, $fecha) !== null ? 'Festivo' : (isset($h['dias'][(int) date('N', strtotime($fecha))]) ? '' : 'Descanso');
}

/** Compara los turnos con el horario: agrega retardo, salida antes y comida larga, y junta las faltas. */
function evaluar(array $emp, array $ts, array $r, string $zona, string $desde, string $hasta): array
{
    $id = (int) $emp['id'];
    $primero = $ultimo = [];
    foreach ($ts as $i => $t) {
        $primero[$t['fecha']] ??= $i;
        $ultimo[$t['fecha']] = $i;
    }
    foreach ($ts as $i => &$t) {
        $f = $t['fecha'];
        $t += ['retardo' => 0, 'antes' => 0, 'comida_de_mas' => 0, 'fuera' => ''];
        $porque = descansa($r, $id, $f);
        if ($porque !== '') {
            $t['fuera'] = (string) $porque;
            continue;
        }
        $h = horario_de($r, $id, $f);
        [$ini, $fin] = programado($h, $f, $zona);
        $tol = (int) $h['tolerancia'];
        if ($i === $primero[$f] && $t['entrada'] !== null) {
            $m = intdiv(max(0, $t['entrada'] - $ini), 60);
            $t['retardo'] = $m > $tol ? $m : 0;
        }
        if ($i === $ultimo[$f] && $t['salida'] !== null) {
            $m = intdiv(max(0, $fin - $t['salida']), 60);
            $t['antes'] = $m > $tol ? $m : 0;
        }
        $m = $t['descanso_min'] - (int) $h['comida'];
        $t['comida_de_mas'] = $h['comida'] > 0 && $m > $tol ? $m : 0;
    }
    unset($t);
    $faltas = [];
    $hoy = local(time(), $zona, 'Y-m-d');
    $baja = $emp['activo'] || !$emp['baja'] ? '9999-12-31' : local($emp['baja'], $zona, 'Y-m-d');
    for ($f = max($desde, $emp['ingreso'] ?? ''); $f <= $hasta && $f <= $hoy && $f < $baja; $f = sumar_dias($f, 1)) {
        // Es falta hasta que termina su turno, aunque sea nocturno
        if (!isset($primero[$f]) && descansa($r, $id, $f) === '' && time() > programado(horario_de($r, $id, $f), $f, $zona)[1]) {
            $faltas[] = $f;
        }
    }
    return ['turnos' => $ts, 'faltas' => $faltas];
}

/** Como jornadas(), con el horario ya aplicado: empleado => [turnos, faltas]. */
function asistencia(array $empresa, array $empleados, string $desde, string $hasta, ?array $reglas = null): Generator
{
    $reglas ??= reglas($empresa);
    foreach (jornadas($empresa, $empleados, $desde, $hasta) as $emp => $ts) {
        yield $emp => evaluar($emp, $ts, $reglas, $empresa['zona'], $desde, $hasta);
    }
}

/** Si la incidencia de ese tipo y día ya se justificó. $lista: incidencias de esa persona ese día. */
function justificada(array $lista, string ...$tipos): bool
{
    foreach ($lista as $s) {
        if ($s['estado'] === 'aceptada' && in_array($s['tipo'], $tipos, true)) {
            return true;
        }
    }
    return false;
}

/** Etiquetas de un turno: retardo, salida antes, comida larga o día de descanso trabajado. */
function chips_horario(array $t, array $lista): string
{
    $h = '';
    foreach ([['retardo', 'Retardo %d min', ['retardo', 'aviso_retardo']], ['antes', 'Salió %d min antes', ['salida']], ['comida_de_mas', 'Comida +%d min', ['comida']]] as [$k, $txt, $tipos]) {
        if ($t[$k] ?? 0) {
            $si = justificada($lista, ...$tipos);
            $h .= ' <span class="et ' . ($si ? 'verde' : 'rojo') . '">' . sprintf($txt, $t[$k]) . ($si ? ', justificado' : '') . '</span>';
        }
    }
    return $h . (($t['fuera'] ?? '') !== '' ? ' <span class="et gris">Trabajó en ' . mb_strtolower($t['fuera']) . '</span>' : '');
}

function lunes(string $fecha): string
{
    return sumar_dias($fecha, 1 - (int) date('N', strtotime($fecha)));
}

/** Suma por semana, de lunes a domingo: ordinarias, extra al doble, extra al triple y avisos. $minimo: extra al día que no se cuenta. */
function semanas(array $ts, int $minimo = 0): array
{
    $r = [];
    foreach ($ts as $t) {
        $l = lunes($t['fecha']);
        $r[$l] ??= ['total' => 0, 'ord' => 0, 'extra' => 0, 'dias' => [], 'incompletos' => 0];
        $r[$l]['total'] += $t['min'] ?? 0;
        $r[$l]['ord'] += $t['ord'];
        $r[$l]['extra'] += $t['extra'];
        $r[$l]['dias'][$t['fecha']] = ($r[$l]['dias'][$t['fecha']] ?? 0) + $t['extra'];
        $r[$l]['incompletos'] += (int) ($t['min'] === null && !in_array($t['estado'], ['Trabajando', 'En comida'], true));
    }
    foreach ($r as $l => &$s) {
        $s['extra'] -= array_sum(array_filter($s['dias'], static fn (int $m): bool => $m < $minimo));
        $ano = (int) substr($l, 0, 4);
        // Lo que pasa de la jornada semanal máxima también es tiempo extra
        $pasa = max(0, $s['ord'] - 60 * por_ano(JORNADA_SEMANAL, $ano));
        $s['ord'] -= $pasa;
        $s['extra'] += $pasa;
        $tope = por_ano(EXTRA_DOBLE, $ano);
        $s['doble'] = min($s['extra'], 60 * $tope);
        $s['triple'] = $s['extra'] - $s['doble'];
        $s['avisos'] = array_keys(array_filter([
            'Rebasa el máximo de ' . ($tope + EXTRA_TRIPLE) . ' horas extra por semana' => $s['triple'] > 60 * EXTRA_TRIPLE,
            "Más de $tope horas extra: el excedente va al triple" => $s['triple'] > 0 && $s['triple'] <= 60 * EXTRA_TRIPLE,
            'Más de ' . EXTRA_DIA . ' horas extra en un día' => max($s['dias']) > 60 * EXTRA_DIA,
            'Horas extra en más de ' . EXTRA_DIAS . ' días' => count(array_filter($s['dias'], static fn (int $m): bool => $m >= EXTRA_MINIMO)) > EXTRA_DIAS,
            'Tiene registros incompletos' => $s['incompletos'] > 0,
        ]));
    }
    unset($s);
    ksort($r);
    return $r;
}

/** "Lun a Vie 09:00 a 18:00, Sáb 09:00 a 14:00" */
function resumen_horario(array $dias): string
{
    $g = [];
    foreach (DIAS as $n => $d) {
        if (empty($dias[$n])) {
            continue;
        }
        $h = $dias[$n][0] . ' a ' . $dias[$n][1];
        $k = array_key_last($g);
        if ($k !== null && $g[$k][2] === $h && $g[$k][3] === $n - 1) {
            $g[$k][1] = $d;
            $g[$k][3] = $n;
        } else {
            $g[] = [$d, $d, $h, $n];
        }
    }
    return implode(', ', array_map(static fn (array $x): string => $x[0] . ($x[0] === $x[1] ? '' : ' a ' . $x[1]) . ' ' . $x[2], $g));
}

/** Cambia el horario desde una fecha; lo anterior conserva el que tenía. */
function asignar_horario(int $empresa, int $empleado, ?int $horario, string $desde): void
{
    consulta('DELETE FROM asignaciones WHERE empleado_id = ? AND desde >= ?', [$empleado, $desde]);
    consulta('INSERT INTO asignaciones (empresa_id, empleado_id, horario_id, desde) VALUES (?, ?, ?, ?)', [$empresa, $empleado, $horario, $desde]);
}

/** Días de vacaciones por años cumplidos (artículo 76 de la LFT). */
function derecho_vacaciones(int $anos): int
{
    return $anos < 1 ? 0 : ($anos <= 5 ? 10 + 2 * $anos : 22 + 2 * intdiv($anos - 6, 5));
}

/** Saldo del año de servicio en curso; null si no se conoce la fecha de ingreso. */
function saldo_vacaciones(array $emp, string $hoy): ?array
{
    if (empty($emp['ingreso']) || $emp['ingreso'] > $hoy) {
        return null;
    }
    $anos = (new DateTime($emp['ingreso']))->diff(new DateTime($hoy))->y;
    $aniv = static fn (int $n): string => (new DateTime($emp['ingreso']))->modify("+$n years")->format('Y-m-d');
    $s = consulta("SELECT COALESCE(SUM(IF(estado = 'aprobada', dias, 0)), 0) AS tomadas, COALESCE(SUM(IF(estado = 'pendiente', dias, 0)), 0) AS pedidas FROM vacaciones WHERE empleado_id = ? AND desde >= ? AND desde < ?", [$emp['id'], $aniv($anos), $aniv($anos + 1)])->fetch();
    $derecho = derecho_vacaciones($anos);
    return ['anos' => $anos, 'derecho' => $derecho, 'tomadas' => (int) $s['tomadas'], 'pedidas' => (int) $s['pedidas'], 'saldo' => $derecho - (int) $s['tomadas'],
        'limite' => $anos ? (new DateTime($aniv($anos)))->modify('+6 months')->format('Y-m-d') : null, 'proximo' => $aniv($anos + 1), 'siguiente' => derecho_vacaciones($anos + 1)];
}

/** Días laborables entre dos fechas según su horario; sin horario, de lunes a sábado. */
function dias_vacaciones(array $r, int $emp, string $desde, string $hasta): int
{
    $n = 0;
    for ($f = $desde; $f <= $hasta; $f = sumar_dias($f, 1)) {
        $h = horario_de($r, $emp, $f);
        $dia = (int) date('N', strtotime($f));
        $n += (int) (festivo($r, $f) === null && ($h ? isset($h['dias'][$dia]) : $dia < 7));
    }
    return $n;
}

/** Guarda vacaciones. Devuelve el motivo si no se puede. */
function guardar_vacaciones(array $empresa, array $emp, string $desde, string $hasta, string $nota, string $estado, ?int $usuario = null, int $dias = 0): string
{
    if (!fecha_valida($desde) || !fecha_valida($hasta) || $hasta < $desde || sumar_dias($desde, 60) < $hasta) {
        return 'Revisa las fechas: la última debe ser igual o posterior a la primera, con 60 días como máximo.';
    }
    $dias = $dias ?: dias_vacaciones(reglas($empresa, (int) $emp['id']), (int) $emp['id'], $desde, $hasta);
    if ($dias < 1) {
        return 'En esas fechas no hay días laborables.';
    }
    return transaccion(static function () use ($empresa, $emp, $desde, $hasta, $nota, $estado, $usuario, $dias): string {
        consulta('SELECT id FROM empleados WHERE id = ? FOR UPDATE', [$emp['id']]);
        if (consulta("SELECT 1 FROM vacaciones WHERE empleado_id = ? AND estado IN ('pendiente', 'aprobada') AND desde <= ? AND hasta >= ?", [$emp['id'], $hasta, $desde])->fetchColumn()) {
            return 'Ya hay vacaciones pedidas o aprobadas en esas fechas.';
        }
        consulta('INSERT INTO vacaciones (empresa_id, empleado_id, desde, hasta, dias, nota, estado, creada, resuelta, resuelta_por) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ' . ($usuario ? 'UTC_TIMESTAMP()' : 'NULL') . ', ?)', [$empresa['id'], $emp['id'], $desde, $hasta, $dias, $nota, $estado, $usuario]);
        return '';
    });
}

function chip_vacaciones(string $estado): string
{
    return '<span class="et ' . ['pendiente' => 'ambar', 'aprobada' => 'verde', 'rechazada' => 'rojo', 'cancelada' => 'gris'][$estado] . '">' . PERMISOS[$estado] . '</span>';
}

function periodo(array $v): string
{
    return date('d/m/Y', strtotime($v['desde'])) . ($v['hasta'] === $v['desde'] ? '' : ' al ' . date('d/m/Y', strtotime($v['hasta']))) . ' · ' . $v['dias'] . ($v['dias'] == 1 ? ' día' : ' días');
}
