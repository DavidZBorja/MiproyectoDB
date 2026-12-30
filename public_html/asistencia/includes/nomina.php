<?php
/** Prenómina: importes del periodo antes de impuestos. Las retenciones se estiman en impuestos.php. */
declare(strict_types=1);

const PERIODOS = ['semanal' => 'Semanal', 'catorcenal' => 'Catorcenal', 'quincenal' => 'Quincenal', 'mensual' => 'Mensual'];
// Días que se pagan en un periodo completo, sin importar cuántos tenga el mes
const DIAS_PAGO = ['semanal' => 7, 'catorcenal' => 14, 'quincenal' => 15, 'mensual' => 30];
const REGLAS_NOMINA = ['septimo' => 0, 'justificadas' => 1, 'extra_min' => 0, 'prima_vac' => 25, 'impuestos' => 1, 'riesgo' => 0.54355, 'frontera' => 0];
const AJUSTES = ['percepcion' => 'Percepción', 'exenta' => 'Percepción sin ISR', 'descuento' => 'Descuento'];

function reglas_nomina(array $empresa): array
{
    return array_intersect_key((array) json_decode($empresa['nomina'] ?: '[]', true), REGLAS_NOMINA) + REGLAS_NOMINA;
}

/** Último día del periodo, o null si no puede empezar ese día. */
function fin_prenomina(string $tipo, string $desde): ?string
{
    $d = (int) substr($desde, 8);
    return match ($tipo) {
        'semanal' => sumar_dias($desde, 6),
        'catorcenal' => sumar_dias($desde, 13),
        'quincenal' => $d === 1 ? substr($desde, 0, 8) . '15' : ($d === 16 ? date('Y-m-t', strtotime($desde)) : null),
        'mensual' => $d === 1 ? date('Y-m-t', strtotime($desde)) : null,
        default => null,
    };
}

/** Días que se pagan antes de faltas: los del periodo, o los que estuvo contratado si entró o salió a la mitad. */
function dias_base(array $p, string $ini, string $fin): int
{
    if ($ini > $fin) {
        return 0;
    }
    $n = (int) (new DateTime($ini))->diff(new DateTime($fin))->days + 1;
    return $ini === $p['desde'] && $fin === $p['hasta'] ? DIAS_PAGO[$p['tipo']] : min(DIAS_PAGO[$p['tipo']], $n);
}

/** Calcula a una persona. $todos: sus turnos desde el lunes de la primera semana hasta el fin del periodo. $tabla: para estimar retenciones. */
function calcular_persona(array $emp, array $todos, array $p, array $r, array $reg, array $incidencias, array $ajustes, string $zona, ?array $tabla = null, float $primaYa = 0): array
{
    $id = (int) $emp['id'];
    [$desde, $hasta] = [$p['desde'], $p['hasta']];
    ['turnos' => $ts, 'faltas' => $faltas] = evaluar($emp, $todos, $r, $zona, $desde, $hasta);
    $salario = (float) $emp['salario_diario'];
    $avisos = $salario > 0 ? [] : ['Falta su salario diario'];
    $ini = max($desde, $emp['ingreso'] ?? '');
    $fin = $hasta;
    $seFue = false;
    if (!$emp['activo'] && $emp['baja']) {
        $baja = local($emp['baja'], $zona, 'Y-m-d');
        $fin = min($hasta, $baja);
        $seFue = $baja <= $hasta;
        $avisos[] = 'Baja el ' . date('d/m/Y', strtotime($baja)) . ': revisa sus días y su finiquito';
    }
    if (empty($emp['ingreso']) && local($emp['creado'], $zona, 'Y-m-d') > $desde) {
        $avisos[] = 'Sin fecha de ingreso: se pagó el periodo completo';
    }
    $base = dias_base($p, $ini, $fin);

    // Faltas: un día cada una y, si la empresa lo decide, la parte del descanso semanal
    $sin = $just = 0;
    $menos = 0.0;
    foreach ($faltas as $f) {
        $j = justificada($incidencias[$f] ?? [], 'falta');
        $just += (int) $j;
        $sin += (int) !$j;
        if (!$j || !$reg['justificadas']) {
            $menos += $reg['septimo'] ? 7 / max(1, count(horario_de($r, $id, $f)['dias'])) : 1;
        }
    }
    $dias = round(max(0, $base - $menos), 2);

    // Descansos y festivos trabajados: salario doble por el día, aparte del que ya se paga
    $descanso = $domingos = $festivos = [];
    $retardos = $incompletos = $vacTrab = $hay = 0;
    foreach ($ts as &$t) {
        $f = $t['fecha'];
        $ley = isset(descansos_ley((int) substr($f, 0, 4))[$f]) && $t['fuera'] !== 'Vacaciones';
        $especial = $ley || $t['fuera'] === 'Descanso';
        if ($f >= $desde && $f <= $hasta) {
            $hay++;
            $retardos += (int) ($t['retardo'] > 0);
            $incompletos += (int) ($t['min'] === null);
            $vacTrab += (int) ($t['fuera'] === 'Vacaciones');
            if ($t['min']) {
                if ($ley) {
                    $festivos[$f] = 1;
                } elseif ($especial) {
                    $descanso[$f] = 1;
                }
                // La prima es para quien trabaja normalmente en domingo, no para quien lo descansa
                if ((int) date('N', strtotime($f)) === 7 && $t['fuera'] !== 'Descanso') {
                    $domingos[$f] = 1;
                }
            }
        }
        // Ese día ya se paga aparte: solo cuenta en la semana lo que pasó de la jornada
        if ($especial) {
            $t['ord'] = 0;
        }
    }
    unset($t);

    // Las horas extra se pagan en el periodo donde termina la semana, así ninguna se paga dos veces;
    // a quien ya se fue se le paga también la última semana, porque no estará en el siguiente
    $doble = $triple = 0;
    $hora = $salario / ($emp['jornada_min'] / 60);
    // Lo que paga ISR solo en parte se suma por semana, porque el tope exento es semanal
    $exSemana = [];
    foreach (array_keys($descanso + $festivos) as $f) {
        $exSemana[lunes($f)] = ($exSemana[lunes($f)] ?? 0) + 2 * $salario;
    }
    foreach (semanas($ts, (int) $reg['extra_min']) as $l => $s) {
        $dom = sumar_dias($l, 6);
        if ($dom >= $desde && ($dom <= $hasta || $seFue)) {
            $doble += $s['doble'];
            $triple += $s['triple'];
            $exSemana[$l] = ($exSemana[$l] ?? 0) + $s['doble'] / 60 * $hora * 2;
        }
    }
    $vac = 0;
    foreach ($r['vac'][$id] ?? [] as $v) {
        $vac += $v['desde'] >= $desde && $v['desde'] <= $hasta ? (int) $v['dias'] : 0;
    }
    $x = [
        'id' => $id, 'numero' => (int) $emp['numero'], 'nombre' => $emp['nombre'], 'area' => $emp['area'], 'puesto' => $emp['puesto'], 'salario' => $salario,
        'base' => $base, 'faltas' => $sin, 'justificadas' => $just, 'dias' => $dias, 'sueldo' => round($dias * $salario, 2),
        'doble' => $doble, 'triple' => $triple, 'imp_doble' => round($doble / 60 * $hora * 2, 2), 'imp_triple' => round($triple / 60 * $hora * 3, 2),
        'descansos' => count($descanso), 'festivos' => count($festivos), 'imp_descansos' => round((count($descanso) + count($festivos)) * $salario * 2, 2),
        'domingos' => count($domingos), 'imp_domingos' => round(count($domingos) * $salario * 0.25, 2),
        'vacaciones' => $vac, 'imp_vacaciones' => round($vac * $salario * $reg['prima_vac'] / 100, 2),
        'retardos' => $retardos, 'percepciones' => 0.0, 'exentas' => 0.0, 'descuentos' => 0.0, 'ajustes' => [],
    ];
    foreach ($ajustes as $a) {
        $x[$a['tipo'] === 'descuento' ? 'descuentos' : 'percepciones'] += (float) $a['importe'];
        $x['exentas'] += $a['tipo'] === 'exenta' ? (float) $a['importe'] : 0;
        $x['ajustes'][] = ['id' => (int) $a['id'], 'tipo' => $a['tipo'], 'concepto' => $a['concepto'], 'importe' => (float) $a['importe']];
    }
    $x['total'] = round($x['sueldo'] + $x['imp_doble'] + $x['imp_triple'] + $x['imp_descansos'] + $x['imp_domingos'] + $x['imp_vacaciones'] + $x['percepciones'] - $x['descuentos'], 2);
    if ($base && !$hay && !$vac) {
        $avisos[] = 'No tiene registros en el periodo';
    }
    if (!horario_de($r, $id, min($hasta, max($desde, $ini)))) {
        $avisos[] = 'Sin horario: no se detectan faltas ni descansos trabajados';
    }
    if ($incompletos) {
        $avisos[] = $incompletos === 1 ? '1 registro incompleto: no suma horas' : "$incompletos registros incompletos: no suman horas";
    }
    if ($vacTrab) {
        $avisos[] = 'Registró asistencia en vacaciones';
    }
    if ($tabla) {
        $x = retenciones($emp, $x, $p, $reg, $tabla, [
            'dias' => $ini > $fin ? 0 : (int) (new DateTime($ini))->diff(new DateTime($fin))->days + 1,
            'faltas' => $sin + ($reg['justificadas'] ? 0 : $just), 'semanas' => $exSemana, 'prima_ya' => $primaYa,
        ]) + $x;
        array_push($avisos, ...$x['avisos']);
    }
    if (($x['neto'] ?? $x['total']) < 0) {
        $avisos[] = 'El resultado es negativo: revisa los descuentos';
    }
    $x['avisos'] = $avisos;
    return $x;
}

/** Renglones de la prenómina: los guardados si está cerrada; si no, calculados en este momento. */
function renglones_prenomina(array $empresa, array $p): array
{
    if ($p['estado'] === 'cerrada') {
        return json_decode($p['datos'], true)['renglones'];
    }
    $z = $empresa['zona'];
    $lista = consulta('SELECT * FROM empleados WHERE empresa_id = ? AND (activo = 1 OR baja >= ?) AND (ingreso IS NULL OR ingreso <= ?) ORDER BY numero', [$empresa['id'], a_utc($p['desde'] . ' 00:00:00', $z), $p['hasta']])->fetchAll();
    $aj = $in = $r = [];
    foreach (consulta('SELECT * FROM ajustes WHERE prenomina_id = ? ORDER BY id', [$p['id']]) as $a) {
        $aj[$a['empleado_id']][] = $a;
    }
    foreach (consulta("SELECT * FROM solicitudes WHERE empresa_id = ? AND tipo = 'falta' AND fecha >= ? AND fecha <= ?", [$empresa['id'], $p['desde'], $p['hasta']]) as $s) {
        $in[$s['empleado_id']][$s['fecha']][] = $s;
    }
    $reglas = reglas($empresa);
    $reg = reglas_nomina($empresa);
    $tabla = $reg['impuestos'] ? tabla_vigente($p['hasta']) : null;
    // Prima vacacional que ya se exentó este año en prenóminas cerradas
    $prima = [];
    if ($tabla) {
        foreach (consulta("SELECT datos FROM prenominas WHERE empresa_id = ? AND estado = 'cerrada' AND id <> ? AND YEAR(hasta) = ?", [$empresa['id'], $p['id'], (int) substr($p['hasta'], 0, 4)]) as $c) {
            foreach (json_decode($c['datos'], true)['renglones'] as $x) {
                $prima[$x['id']] = ($prima[$x['id']] ?? 0) + ($x['prima_exenta'] ?? 0);
            }
        }
    }
    foreach (jornadas($empresa, $lista, lunes($p['desde']), $p['hasta']) as $emp => $ts) {
        $r[] = calcular_persona($emp, $ts, $p, $reglas, $reg, $in[$emp['id']] ?? [], $aj[$emp['id']] ?? [], $z, $tabla, (float) ($prima[$emp['id']] ?? 0));
    }
    return $r;
}

/** Salario escrito como 1,250.50; null si está vacío y false si no es válido. */
function leer_importe(string $t, float $max = 100000): float|null|false
{
    $t = str_replace(['$', ' '], '', $t);
    if ($t === '') {
        return null;
    }
    // La coma solo separa miles: "450,50" se rechaza en vez de leerse como 45,050
    if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $t)) {
        $t = str_replace(',', '', $t);
    }
    return preg_match('/^\d{1,7}(\.\d+)?$/', $t) && (float) $t > 0 && (float) $t <= $max ? round((float) $t, 2) : false;
}

/** Las horas de la base, como 2.5, para que el contador las pueda multiplicar. */
function horas(int $min): float
{
    return round($min / 60, 2);
}
