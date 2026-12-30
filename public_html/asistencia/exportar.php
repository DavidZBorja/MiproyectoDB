<?php
/** Descargas en Excel: registros de un periodo o respaldo completo de la empresa. */
declare(strict_types=1);
require __DIR__ . '/includes/panel.php';
require __DIR__ . '/includes/xlsx.php';
if (!$EMP || $U['cambiar_clave']) {
    ir('/');
}
set_time_limit(120);
$z = $EMP['zona'];
if (($_GET['tipo'] ?? '') === 'respaldo') {
    if (!$ADMIN) {
        ir('/');
    }
    anotar('Descargó el respaldo completo');
    session_write_close();
    $hoja = static function (array $cabeza, string $sql, callable $f) use ($EMP): Generator {
        yield $cabeza;
        foreach (consulta($sql, [$EMP['id']]) as $r) {
            yield $f($r);
        }
    };
    enviar_xlsx('respaldo-' . $EMP['codigo'] . '-' . local(time(), $z, 'Y-m-d') . '.xlsx', [
        'Empleados' => $hoja(['Número', 'Nombre', 'CURP', 'Puesto', 'Área', 'Modalidad', 'Jornada (min)', 'Activo', 'Alta', 'Baja', 'Correo', 'Ingreso', 'Salario diario'], 'SELECT * FROM empleados WHERE empresa_id = ? ORDER BY numero',
            static fn (array $r): array => [(int) $r['numero'], $r['nombre'], $r['curp'], $r['puesto'], $r['area'], MODALIDADES[$r['modalidad']], (int) $r['jornada_min'], $r['activo'] ? 'Sí' : 'No', local($r['creado'], $z), $r['baja'] ? local($r['baja'], $z) : '', $r['correo'], $r['ingreso'] ?? '', $r['salario_diario'] === null ? '' : (float) $r['salario_diario']]),
        'Checadas' => $hoja(['Folio', 'Número', 'Nombre', 'Tipo', 'Momento', 'Origen', 'Motivo', 'Registró', 'IP', 'Anulada', 'Anuló', 'Motivo de anulación', 'Latitud', 'Longitud', 'Precisión (m)', 'Con foto', 'Falla (usó PIN)'],
            'SELECT c.*, e.numero, e.nombre, u.usuario, a.usuario AS anulo FROM checadas c JOIN empleados e ON e.id = c.empleado_id LEFT JOIN usuarios u ON u.id = c.usuario_id LEFT JOIN usuarios a ON a.id = c.anulada_por WHERE c.empresa_id = ? ORDER BY c.id',
            static fn (array $r): array => [(int) $r['id'], (int) $r['numero'], $r['nombre'], TIPOS[$r['tipo']], local($r['momento'], $z, 'Y-m-d H:i:s'), ORIGENES[$r['origen']], $r['motivo'], $r['usuario'] ?? '', $r['ip'], $r['anulada'] ? local($r['anulada'], $z, 'Y-m-d H:i:s') : '', $r['anulo'] ?? '', $r['anulada_motivo'], $r['lat'] ?? '', $r['lng'] ?? '', $r['precision_m'] === null ? '' : (int) $r['precision_m'], $r['foto'] ? 'Sí' : 'No', $r['falla']]),
        'Incidencias' => $hoja(['Fecha', 'Número', 'Nombre', 'Tipo', 'Detalle', 'Estado', 'Respuesta', 'Enviada'], 'SELECT s.*, e.numero, e.nombre FROM solicitudes s JOIN empleados e ON e.id = s.empleado_id WHERE s.empresa_id = ? ORDER BY s.id',
            static fn (array $r): array => [$r['fecha'], (int) $r['numero'], $r['nombre'], tipo_solicitud($r), $r['detalle'], strip_tags(estado_solicitud($r)), $r['respuesta'], local($r['creada'], $z)]),
        'Vacaciones' => $hoja(['Número', 'Nombre', 'Desde', 'Hasta', 'Días', 'Estado', 'Nota', 'Respuesta', 'Pedida'], 'SELECT v.*, e.numero, e.nombre FROM vacaciones v JOIN empleados e ON e.id = v.empleado_id WHERE v.empresa_id = ? ORDER BY v.id',
            static fn (array $r): array => [(int) $r['numero'], $r['nombre'], $r['desde'], $r['hasta'], (int) $r['dias'], PERMISOS[$r['estado']], $r['nota'], $r['respuesta'], local($r['creada'], $z)]),
        'Bitácora' => $hoja(['Fecha', 'Usuario', 'Acción', 'Motivo', 'IP'], 'SELECT * FROM bitacora WHERE empresa_id = ? ORDER BY id',
            static fn (array $r): array => [local($r['momento'], $z, 'Y-m-d H:i:s'), $r['usuario'], $r['accion'], $r['motivo'], $r['ip']]),
    ]);
}
if (($_GET['tipo'] ?? '') === 'prenomina') {
    $pn = $NOMINA ? consulta('SELECT * FROM prenominas WHERE id = ? AND empresa_id = ?', [(int) texto($_GET, 'id', 10), $EMP['id']])->fetch() : null;
    if (!$pn) {
        ir('/');
    }
    $rs = renglones_prenomina($EMP, $pn);
    $rg = $pn['estado'] === 'cerrada' ? json_decode($pn['datos'], true)['reglas'] : reglas_nomina($EMP);
    $fis = $rs && isset($rs[0]['neto']);
    $tabla = $fis ? ($pn['estado'] === 'cerrada' ? json_decode($pn['datos'], true)['tabla'] : tabla_vigente($pn['hasta'])) : null;
    $datos = consulta('SELECT id, curp, ingreso FROM empleados WHERE empresa_id = ?', [$EMP['id']])->fetchAll(PDO::FETCH_UNIQUE);
    anotar("Descargó la prenómina del {$pn['desde']} al {$pn['hasta']}");
    session_write_close();
    $hoja = [['Número', 'Nombre', 'CURP', 'Puesto', 'Área', 'Ingreso', 'Salario diario', 'Días del periodo', 'Faltas', 'Faltas justificadas', 'Días pagados', 'Sueldo', 'Horas dobles', 'Importe dobles', 'Horas triples', 'Importe triples', 'Descansos trabajados', 'Festivos trabajados', 'Importe descansos y festivos', 'Domingos', 'Prima dominical', 'Días de vacaciones', 'Prima vacacional', 'Otras percepciones', 'Descuentos', 'Total antes de impuestos', ...($fis ? ['Parte exenta', 'Parte gravada', 'Subsidio aplicado', 'ISR estimado', 'SBC', 'Origen del SBC', 'IMSS del trabajador', 'Infonavit', 'Neto estimado', 'IMSS de la empresa', 'Infonavit de la empresa (5 %)'] : []), 'Retardos', 'Avisos']];
    $aj = [['Número', 'Nombre', 'Tipo', 'Concepto', 'Importe']];
    foreach ($rs as $x) {
        $hoja[] = [$x['numero'], $x['nombre'], $datos[$x['id']]['curp'] ?? '', $x['puesto'], $x['area'], $datos[$x['id']]['ingreso'] ?? '', $x['salario'], $x['base'], $x['faltas'], $x['justificadas'], $x['dias'], $x['sueldo'], horas($x['doble']), $x['imp_doble'], horas($x['triple']), $x['imp_triple'], $x['descansos'], $x['festivos'], $x['imp_descansos'], $x['domingos'], $x['imp_domingos'], $x['vacaciones'], $x['imp_vacaciones'], $x['percepciones'], $x['descuentos'], $x['total'], ...($fis ? [$x['exento'], $x['gravado'], $x['subsidio'], $x['isr'], $x['sbc'], $x['sbc_estimado'] ? 'Estimado' : 'Capturado', $x['imss'], $x['infonavit'], $x['neto'], $x['imss_patron'], $x['vivienda']] : []), $x['retardos'], implode('. ', $x['avisos'])];
        foreach ($x['ajustes'] as $a) {
            $aj[] = [$x['numero'], $x['nombre'], AJUSTES[$a['tipo']], $a['concepto'], $a['importe']];
        }
    }
    enviar_xlsx("prenomina-{$EMP['codigo']}-{$pn['desde']}-a-{$pn['hasta']}.xlsx", ['Prenómina' => $hoja, 'Ajustes' => $aj, 'Notas' => [
        ['Dato', 'Valor'], ['Empresa', $EMP['razon_social'] ?: $EMP['nombre']], ['Registro patronal', $EMP['registro_patronal']], ['Periodo', PERIODOS[$pn['tipo']] . " del {$pn['desde']} al {$pn['hasta']}"],
        ['Estado', $pn['estado'] === 'cerrada' ? 'Cerrada el ' . local($pn['cerrada'], $z) : 'ABIERTA: las cifras pueden cambiar'], ['Importes', $fis ? 'ISR, IMSS, Infonavit y neto son ESTIMADOS. Valídalos antes de pagar o timbrar.' : 'Antes de impuestos. Faltan ISR, IMSS, Infonavit y otras retenciones.'],
        ...($fis ? [['Tablas fiscales', 'Vigentes desde ' . $tabla['desde'] . ($tabla['revisada'] ? ', confirmadas' : ', POR CONFIRMAR') . ". UMA {$tabla['uma']}, salario mínimo " . $tabla[$rg['frontera'] ? 'smf' : 'sm'] . ", subsidio mensual {$tabla['sub']}"], ['Prima de riesgo de trabajo', $rg['riesgo'] . ' %'], ['ISR', 'Tarifa mensual proporcional a los días del periodo (mes de 30.4). Sin ajuste anual.'], ['Parte exenta', 'Extra doble y descansos: 50 % con tope de 5 UMA por semana. Prima dominical: 1 UMA por domingo. Prima vacacional: 15 UMA al año.'], ['SBC estimado', 'Salario más 15 días de aguinaldo y prima vacacional. No incluye variables.'], ['No considera', 'Incapacidades, impuesto estatal sobre nómina ni aguinaldo.']] : []),
        ['Faltas justificadas', $rg['justificadas'] ? 'Se pagan' : 'Se descuentan'], ['Cada falta descuenta', $rg['septimo'] ? 'El día y la parte proporcional del descanso semanal' : 'Solo el día'], ['Extra ignorada', $rg['extra_min'] ? "Días con menos de {$rg['extra_min']} minutos" : 'Ninguna'], ['Prima vacacional', $rg['prima_vac'] . ' %'],
        ['Horas extra', 'Hora ordinaria por 2 o por 3. Se pagan en el periodo donde termina la semana, de lunes a domingo.'], ['Descanso o festivo trabajado', 'Dos salarios diarios más, además del día normal.'], ['Prima dominical', '25 % del salario diario cuando el domingo es día normal de trabajo.'], ['Retardos', 'Informativos: no se descuentan.'],
    ]]);
}
if (($_GET['tipo'] ?? '') === 'sueldos') {
    if (!$NOMINA) {
        ir('/');
    }
    anotar('Descargó los sueldos');
    $filas = [['Número', 'Nombre', 'Salario diario', 'SBC', 'Tipo Infonavit', 'Valor Infonavit']];
    foreach (empleados() as $x) {
        $filas[] = [(int) $x['numero'], $x['nombre'], $x['salario_diario'] === null ? '' : (float) $x['salario_diario'], $x['sbc'] === null ? '' : (float) $x['sbc'], $x['infonavit_tipo'], $x['infonavit_valor'] === null ? '' : (float) $x['infonavit_valor']];
    }
    enviar_xlsx("sueldos-{$EMP['codigo']}.xlsx", ['Sueldos' => $filas, 'Instrucciones' => [['Columna', 'Qué escribir'], ['Número', 'No lo cambies: con él se reconoce a cada empleado.'], ['Nombre', 'Solo para guiarte; no se modifica.'], ['Salario diario', 'Antes de impuestos. Si pagas por mes, divide entre 30.'], ['SBC', 'Opcional. Salario base de cotización ante el IMSS. Vacío: se estima.'], ['Tipo Infonavit', 'Opcional: porcentaje, cuota, factor o ninguno.'], ['Valor Infonavit', 'El del aviso de retención: 20 (porcentaje), 1850.50 (cuota al mes) o 26.679 (factor).'], ['Celdas vacías', 'No cambian lo que ya está guardado.']]]);
}
if (($_GET['tipo'] ?? '') === 'plantilla') {
    if (!$ADMIN) {
        ir('/');
    }
    $cabeza = ['Número', 'Nombre', 'CURP', 'Puesto', 'Área', 'Modalidad', 'Jornada', 'Correo', 'Ingreso', 'Horario', 'Salario'];
    enviar_xlsx('plantilla-empleados.xlsx', [
        'Empleados' => [$cabeza],
        'Ejemplo' => [$cabeza, [101, 'María Ejemplo Pérez', 'XEXX010101MNEXXXA4', 'Cajera', 'Ventas', 'presencial', 8, 'maria@tuempresa.com', '15/03/2024', '', 450.5], [102, 'Juan Ejemplo Ruiz', '', 'Analista', 'Sistemas', 'teletrabajo', 7.5, '', '', '', '']],
        'Instrucciones' => [['Columna', 'Qué escribir'], ['Número', 'Obligatorio. Número de empleado, sin repetir.'], ['Nombre', 'Obligatorio. Nombre completo.'], ['CURP', 'Opcional. 18 caracteres.'], ['Puesto', 'Opcional.'], ['Área', 'Opcional. Escríbela siempre igual: sirve para asignar a un responsable solo su área.'], ['Modalidad', 'presencial, teletrabajo o mixta. Vacío: presencial.'], ['Jornada', 'Horas por día, de 1 a 12. Vacío: 8.'], ['Correo', 'Opcional. Correo institucional.'], ['Ingreso', 'Opcional. Fecha de ingreso, como 15/03/2024. Sirve para las vacaciones.'], ['Horario', 'Opcional. Nombre de un horario que ya creaste en Horarios.'], ['Salario', 'Opcional. Salario diario antes de impuestos.'], ['', 'Llena solo la hoja Empleados: es la única que se importa.']],
    ]);
}
[$desde, $hasta] = rango();
unset($_SESSION['avisos']);
$id = (int) texto($_GET, 'id', 10);
$lista = $id ? [empleado($id)] : empleados(false);
anotar("Descargó registros del $desde al $hasta");
session_write_close();
$resumen = [['Número', 'Nombre', 'Días con registro', 'Horas ordinarias', 'Horas extraordinarias', 'Registros por revisar', 'Retardos', 'Retardos justificados', 'Minutos de retardo', 'Faltas', 'Faltas justificadas']];
$semanal = [['Semana del', 'Número', 'Nombre', 'Horas trabajadas', 'Ordinarias', 'Extra al doble', 'Extra al triple', 'Avisos']];
$faltas = [['Fecha', 'Número', 'Nombre', 'Justificada']];
$inc = incidencias($desde, $hasta);
// Las horas extra se cuentan por semana completa, de lunes a domingo
[$ini, $fin] = [lunes($desde), sumar_dias(lunes($hasta), 6)];
$detalle = (static function () use ($EMP, $AREA, $z, $lista, $desde, $hasta, $ini, $fin, $inc, &$resumen, &$semanal, &$faltas): Generator {
    yield ['Empresa', 'Razón social', 'Registro patronal', 'Número', 'Nombre', 'CURP', 'Puesto', 'Área', 'Modalidad', 'Fecha', 'Entrada', 'Salida', 'Salida y regreso de comida', 'Comida (min)', 'Horas trabajadas', 'Horas ordinarias', 'Horas extraordinarias', 'Estado', 'Corregida', 'Retardo (min)', 'Salió antes (min)', 'Comida de más (min)'];
    $reglas = reglas($EMP);
    foreach (jornadas($EMP, $lista, $ini, $fin) as $emp => $todos) {
        foreach (semanas($todos) as $l => $s) {
            $semanal[] = [$l, (int) $emp['numero'], $emp['nombre'], round($s['total'] / 60, 2), round($s['ord'] / 60, 2), round($s['doble'] / 60, 2), round($s['triple'] / 60, 2), implode('. ', $s['avisos'])];
        }
        ['turnos' => $ts, 'faltas' => $fs] = evaluar($emp, array_values(array_filter($todos, static fn (array $t): bool => $t['fecha'] >= $desde && $t['fecha'] <= $hasta)), $reglas, $z, $desde, $hasta);
        $mias = $inc[$emp['id']] ?? [];
        $fj = 0;
        foreach ($fs as $f) {
            $fj += (int) ($j = justificada($mias[$f] ?? [], 'falta'));
            $faltas[] = [$f, (int) $emp['numero'], $emp['nombre'], $j ? 'Sí' : 'No'];
        }
        $ord = $ext = $rev = $ret = $rj = $rm = 0;
        foreach ($ts as $t) {
            $h = static fn (?int $m): string => $m === null ? '' : local($m, $z, 'Y-m-d H:i:s');
            $ord += $t['ord'];
            $ext += $t['extra'];
            $rev += (int) in_array($t['estado'], ['Falta salida', 'Falta entrada', 'Revisar comida'], true);
            yield [$EMP['nombre'], $EMP['razon_social'], $EMP['registro_patronal'], (int) $emp['numero'], $emp['nombre'], $AREA === '' ? $emp['curp'] : '', $emp['puesto'], $emp['area'], MODALIDADES[$emp['modalidad']], $t['fecha'], $h($t['entrada']), $h($t['salida']),
                implode(', ', array_map(static fn (array $d): string => local($d[0], $z, 'H:i') . '-' . local($d[1], $z, 'H:i'), $t['descansos'])), $t['descanso_min'],
                $t['min'] === null ? '' : round($t['min'] / 60, 2), round($t['ord'] / 60, 2), round($t['extra'] / 60, 2), $t['estado'], $t['corregida'] ? 'Sí' : 'No', $t['retardo'], $t['antes'], $t['comida_de_mas']];
            if ($t['retardo']) {
                $ret++;
                $rm += $t['retardo'];
                $rj += (int) justificada($mias[$t['fecha']] ?? [], 'retardo', 'aviso_retardo');
            }
        }
        if ($ts || $fs) {
            $resumen[] = [(int) $emp['numero'], $emp['nombre'], count(array_unique(array_column($ts, 'fecha'))), round($ord / 60, 2), round($ext / 60, 2), $rev, $ret, $rj, $rm, count($fs), $fj];
        }
    }
})();
// El resumen se llena mientras se escribe el detalle
enviar_xlsx("asistencia-{$EMP['codigo']}-$desde-a-$hasta.xlsx", ['Detalle' => $detalle, 'Resumen' => (static function () use (&$resumen): Generator {
    yield from $resumen;
})(), 'Semanas' => (static function () use (&$semanal): Generator {
    yield from $semanal;
})(), 'Faltas' => (static function () use (&$faltas): Generator {
    yield from $faltas;
})(), 'Incidencias' => (static function () use ($lista, $desde, $hasta): Generator {
    yield ['Fecha', 'Número', 'Nombre', 'Incidencia', 'Detalle', 'Estado', 'Respuesta'];
    $in = incidencias($desde, $hasta);
    foreach ($lista as $x) {
        foreach (array_merge(...array_values($in[$x['id']] ?? [])) as $s) {
            yield [$s['fecha'], (int) $x['numero'], $x['nombre'], tipo_solicitud($s), $s['detalle'], strip_tags(estado_solicitud($s)), $s['respuesta']];
        }
    }
})()]);
