<?php
/** Prenómina: salarios, reglas, periodos, ajustes y cierre. Solo administración y RH de toda la empresa. */
const COLUMNAS_SUELDOS = [
    'numero' => ['numero', 'no', 'num', 'numero de empleado', 'no de empleado', 'num empleado', 'clave'],
    'nombre' => ['nombre', 'nombre completo', 'empleado'],
    'salario' => ['salario', 'salario diario', 'sueldo diario'],
    'mensual' => ['salario mensual', 'sueldo mensual'],
    'sbc' => ['sbc', 'salario base', 'salario base de cotizacion', 'sdi', 'salario diario integrado'],
    'tipo' => ['infonavit', 'tipo infonavit', 'tipo de infonavit'],
    'valor' => ['valor infonavit', 'valor de infonavit', 'descuento infonavit'],
];
$hoy = local(time(), $EMP['zona'], 'Y-m-d');
$id = (int) texto($_REQUEST, 'id', 10);
$pn = $id ? consulta('SELECT p.*, u.nombre AS quien FROM prenominas p LEFT JOIN usuarios u ON u.id = p.cerrada_por WHERE p.id = ? AND p.empresa_id = ?', [$id, $EMP['id']])->fetch() : null;
$nombre = static fn (array $p): string => PERIODOS[$p['tipo']] . ' del ' . date('d/m/Y', strtotime($p['desde'])) . ' al ' . date('d/m/Y', strtotime($p['hasta']));
$reg = reglas_nomina($EMP);
if ($id && !$pn) {
    avisar('Esa prenómina ya no existe.', 'mal');
    ir('/?p=prenomina');
}
if ($accion !== '') {
    $volver = '/?p=prenomina' . ($pn ? "&id=$id" : '');
    $abierta = $pn && $pn['estado'] === 'abierta';
    if ($accion === 'salarios') {
        // Con muchos empleados PHP puede cortar el formulario; sin la marca final no se guarda nada
        if (!isset($_POST['fin'])) {
            avisar('Son demasiados empleados para guardarlos en pantalla. Usa el Excel de sueldos.', 'mal');
            ir($volver);
        }
        [$s, $b, $t, $v] = array_map(static fn (string $k): array => is_array($_POST[$k] ?? null) ? $_POST[$k] : [], ['s', 'b', 't', 'v']);
        $n = 0;
        $malos = [];
        transaccion(static function () use ($s, $b, $t, $v, &$n, &$malos): void {
            foreach (empleados() as $x) {
                if (!isset($s[$x['id']])) {
                    continue;
                }
                $k = $x['id'];
                $r = leer_sueldo(['salario' => $s[$k], 'sbc' => $b[$k] ?? '', 'tipo' => $t[$k] ?? '', 'valor' => $v[$k] ?? ''], $x, 'borrar');
                if (is_string($r)) {
                    $malos[] = $x['nombre'] . " ($r)";
                } else {
                    $n += (int) guardar_sueldo($x, $r);
                }
            }
        });
        avisar($n === 1 ? 'Se actualizó 1 empleado.' : "Se actualizaron $n empleados.");
        if ($malos) {
            avisar('No se guardó a: ' . implode(', ', array_slice($malos, 0, 8)) . '.', 'mal');
        }
    } elseif ($accion === 'importar_sueldos') {
        require __DIR__ . '/../includes/leer_tabla.php';
        $filas = leer_tabla($_FILES['archivo'] ?? null);
        if (is_string($filas)) {
            avisar('No se cambió nada: ' . $filas . '.', 'mal');
            ir($volver);
        }
        $filas = acomodar($filas, COLUMNAS_SUELDOS, true);
        $gente = array_column(empleados(), null, 'numero');
        $buenos = $errores = $vistos = [];
        foreach ($filas as $i => $c) {
            $num = preg_match('/^\d{1,9}(\.0+)?$/', $c['numero']) ? (int) $c['numero'] : 0;
            $r = match (true) {
                !isset($gente[$num]) => 'no hay un empleado activo con el número "' . mb_substr($c['numero'], 0, 20) . '"',
                isset($vistos[$num]) => "el número $num está repetido",
                default => leer_sueldo($c, $gente[$num], 'conservar'),
            };
            $vistos[$num] = true;
            if (is_string($r)) {
                $errores[] = "Fila $i: $r";
            } else {
                $buenos[] = [$gente[$num], $r];
            }
        }
        if (!$filas) {
            avisar('No se cambió nada: la primera fila debe tener los encabezados "Número" y "Salario diario". Descarga el Excel de sueldos y llénalo.', 'mal');
        } elseif ($errores) {
            avisar('No se cambió nada. ' . implode('. ', array_slice($errores, 0, 8)) . '.' . (count($errores) > 8 ? ' Y ' . (count($errores) - 8) . ' filas más con errores.' : ''), 'mal');
        } else {
            $n = transaccion(static fn (): int => count(array_filter($buenos, static fn (array $x): bool => guardar_sueldo(...$x))));
            avisar($n ? ($n === 1 ? 'Se actualizó 1 empleado.' : "Se actualizaron $n empleados.") : 'El archivo no traía cambios.');
        }
    } elseif ($accion === 'reglas') {
        $x = ['septimo' => (int) (texto($_POST, 'septimo', 1) === '1'), 'justificadas' => (int) (texto($_POST, 'justificadas', 1) === '1'), 'extra_min' => (int) texto($_POST, 'extra_min', 3), 'prima_vac' => (int) texto($_POST, 'prima_vac', 3),
            'impuestos' => (int) (texto($_POST, 'impuestos', 1) === '1'), 'riesgo' => round((float) str_replace(',', '.', texto($_POST, 'riesgo', 9)), 5), 'frontera' => (int) (texto($_POST, 'frontera', 1) === '1')];
        if ($x['extra_min'] < 0 || $x['extra_min'] > 60 || $x['prima_vac'] < 0 || $x['prima_vac'] > 200) {
            avisar('Revisa los minutos (0 a 60) y la prima (0 a 200 %).', 'mal');
        } elseif ($x['riesgo'] < 0.5 || $x['riesgo'] > 15) {
            avisar('La prima de riesgo de trabajo va de 0.5 a 15 %. Está en la determinación que tu empresa presentó al IMSS.', 'mal');
        } else {
            consulta('UPDATE empresas SET nomina = ? WHERE id = ?', [json_encode($x), $EMP['id']]);
            anotar('Cambió las reglas de la prenómina');
            avisar('Reglas guardadas. Aplican a las prenóminas abiertas.');
        }
    } elseif ($accion === 'crear') {
        $tipo = texto($_POST, 'tipo', 12);
        $d = texto($_POST, 'desde', 10);
        $h = fecha_valida($d) ? fin_prenomina($tipo, $d) : null;
        if (!$h || $d < '2020-01-01' || $d > sumar_dias($hoy, 31)) {
            avisar('Revisa la fecha: la quincena empieza el día 1 o 16, y el mes, el día 1.', 'mal');
        } elseif ($otra = consulta('SELECT * FROM prenominas WHERE empresa_id = ? AND desde <= ? AND hasta >= ? LIMIT 1', [$EMP['id'], $h, $d])->fetch()) {
            avisar('Esas fechas se enciman con otra prenómina: ' . $nombre($otra) . '.', 'mal');
        } else {
            consulta('INSERT INTO prenominas (empresa_id, tipo, desde, hasta, creada) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())', [$EMP['id'], $tipo, $d, $h]);
            $volver .= '&id=' . bd()->lastInsertId();
            anotar('Creó la prenómina ' . $nombre(['tipo' => $tipo, 'desde' => $d, 'hasta' => $h]));
        }
    } elseif ($accion === 'ajuste' && $abierta) {
        $emp = empleado((int) texto($_POST, 'empleado', 10));
        $tipo = texto($_POST, 'tipo', 12);
        $concepto = texto($_POST, 'concepto', 80);
        $v = leer_importe(texto($_POST, 'importe', 15), 1000000);
        if (!isset(AJUSTES[$tipo]) || $concepto === '' || !$v) {
            avisar('Escribe el concepto y un importe mayor que cero.', 'mal');
        } else {
            consulta('INSERT INTO ajustes (prenomina_id, empleado_id, tipo, concepto, importe, usuario_id) VALUES (?, ?, ?, ?, ?, ?)', [$id, $emp['id'], $tipo, $concepto, $v, $U['id']]);
            anotar('Agregó ' . mb_strtolower(AJUSTES[$tipo]) . " \"$concepto\" a {$emp['nombre']} en la prenómina " . $nombre($pn));
            avisar(AJUSTES[$tipo] . ' de ' . dinero($v) . ' para ' . $emp['nombre'] . '.');
        }
    } elseif ($accion === 'quitar_ajuste' && $abierta) {
        $a = consulta('SELECT a.*, e.nombre FROM ajustes a JOIN empleados e ON e.id = a.empleado_id WHERE a.id = ? AND a.prenomina_id = ?', [(int) texto($_POST, 'ajuste', 10), $id])->fetch();
        if ($a) {
            consulta('DELETE FROM ajustes WHERE id = ?', [$a['id']]);
            anotar("Quitó \"{$a['concepto']}\" de {$a['nombre']} en la prenómina " . $nombre($pn));
            avisar('Ajuste quitado.');
        }
    } elseif ($accion === 'cerrar' && $abierta) {
        if ($pn['hasta'] > $hoy) {
            avisar('El periodo termina el ' . date('d/m/Y', strtotime($pn['hasta'])) . '. Podrás cerrarla ese día.', 'mal');
        } else {
            $datos = json_encode(['reglas' => $reg, 'tabla' => tabla_vigente($pn['hasta']), 'renglones' => renglones_prenomina($EMP, $pn)], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
            $n = consulta("UPDATE prenominas SET estado = 'cerrada', datos = ?, cerrada = UTC_TIMESTAMP(), cerrada_por = ? WHERE id = ? AND estado = 'abierta'", [$datos, $U['id'], $id])->rowCount();
            if ($n) {
                anotar('Cerró la prenómina ' . $nombre($pn));
                avisar('Prenómina cerrada. Los importes ya no cambian aunque se corrijan registros.');
            }
        }
    } elseif ($accion === 'reabrir' && $pn && !$abierta && $ADMIN) {
        $motivo = texto($_POST, 'motivo', 255);
        if (mb_strlen($motivo) < 5) {
            avisar('Escribe el motivo para reabrirla.', 'mal');
        } else {
            consulta("UPDATE prenominas SET estado = 'abierta', datos = NULL, cerrada = NULL, cerrada_por = NULL WHERE id = ?", [$id]);
            anotar('Reabrió la prenómina ' . $nombre($pn), $motivo);
            avisar('Prenómina abierta. Los importes se vuelven a calcular con los datos actuales.');
        }
    } elseif ($accion === 'borrar' && $abierta) {
        transaccion(static function () use ($id): void {
            consulta('DELETE FROM ajustes WHERE prenomina_id = ?', [$id]);
            consulta('DELETE FROM prenominas WHERE id = ?', [$id]);
        });
        anotar('Borró la prenómina abierta ' . $nombre($pn));
        avisar('Prenómina borrada.');
        $volver = '/?p=prenomina';
    }
    ir($volver);
}
if ($pn):
    $rs = renglones_prenomina($EMP, $pn);
    $abierta = $pn['estado'] === 'abierta';
    $suma = static fn (string ...$k): float => array_sum(array_map(static fn (string $c): float => array_sum(array_column($rs, $c)), $k));
    $con = count(array_filter($rs, static fn (array $x): bool => (bool) $x['avisos']));
    $cong = $abierta ? null : json_decode($pn['datos'], true);
    // Las que se cerraron antes de calcular retenciones no las tienen
    $fis = $rs && isset($rs[0]['neto']);
    $tabla = $fis ? ($abierta ? tabla_vigente($pn['hasta']) : $cong['tabla']) : null;
    $opciones = array_column(array_map(static fn (array $x): array => ['id' => $x['id'], 't' => $x['numero'] . ' · ' . $x['nombre']], $rs), 't', 'id');
    $pesos = static fn (float|int $n): string => $n ? dinero($n) : '—'; ?>
<p><a href="/?p=prenomina">← Todas las prenóminas</a></p>
<h2><?= e($nombre($pn)) ?> <?= $abierta ? '<span class="et ambar">Abierta</span>' : '<span class="et verde">Cerrada</span>' ?></h2>
<p class="nota"><?= $abierta ? 'Se calcula con los registros de este momento' . ($pn['hasta'] >= $hoy ? '. El periodo todavía no termina: las cifras van a cambiar' : '') . '.' : 'La cerró ' . e($pn['quien']) . ' el ' . e(local($pn['cerrada'], $EMP['zona'])) . '.' ?><?php if (!$fis): ?> <b>Importes antes de impuestos</b>: falta calcular ISR, IMSS y otras retenciones.<?php else: ?> <b>ISR, IMSS, Infonavit y neto son estimados</b>: tu contador debe validarlos antes de pagar o timbrar.<?php endif; ?></p>
<?php if ($fis && ($av = aviso_tabla($tabla, $pn['hasta'])) !== ''): ?><p class="aviso ambar"><?= e($av) ?></p><?php endif; ?>
<div class="cifras"><div><span>Total antes de impuestos</span><b><?= dinero($suma('total')) ?></b></div><?php if ($fis): ?><div><span>Retenciones</span><b><?= dinero($suma('isr', 'imss', 'infonavit')) ?></b></div><div><span>Neto estimado</span><b><?= dinero($suma('neto')) ?></b></div><div><span>IMSS e Infonavit de la empresa</span><b><?= dinero($suma('imss_patron', 'vivienda')) ?></b></div><?php else: ?><div><span>Sueldos</span><b><?= dinero($suma('sueldo')) ?></b></div><div><span>Horas extra</span><b><?= dinero($suma('imp_doble', 'imp_triple')) ?></b></div><?php endif; ?><div><span>Con avisos</span><b><?= $con ?></b></div></div>
<p><a class="boton suave" href="/exportar.php?tipo=prenomina&amp;id=<?= $id ?>">Descargar Excel para el contador</a></p>
<?php if (!$rs): ?><p class="vacio">No hay empleados en este periodo.</p><?php else: ?>
<div class="tabla"><table class="nomina"><thead><tr><th>Empleado</th><th>Días</th><th>Sueldo</th><th>Horas extra</th><th>Descansos</th><th>Primas</th><th>Ajustes</th><th>Total</th><?= $fis ? '<th>Retenciones</th><th>Neto</th>' : '' ?></tr></thead><tbody>
<?php foreach ($rs as $x): ?><tr><td><?= e($x['numero']) ?> · <a href="/?p=registros&amp;id=<?= $x['id'] ?>&amp;desde=<?= $pn['desde'] ?>&amp;hasta=<?= $pn['hasta'] ?>"><?= e($x['nombre']) ?></a><small><?= $x['salario'] ? dinero($x['salario']) . ' al día' : '' ?></small><div><?php foreach ($x['avisos'] as $a): ?><span class="et ambar"><?= e($a) ?></span> <?php endforeach; ?><?= $x['retardos'] ? '<span class="et gris">' . $x['retardos'] . ($x['retardos'] === 1 ? ' retardo' : ' retardos') . '</span>' : '' ?></div></td>
<td><?= $x['dias'] + 0 ?><?php if ($x['faltas'] || $x['justificadas']): ?><small><?= $x['faltas'] ? $x['faltas'] . ($x['faltas'] === 1 ? ' falta' : ' faltas') : '' ?><?= $x['faltas'] && $x['justificadas'] ? ', ' : '' ?><?= $x['justificadas'] ? $x['justificadas'] . ' justif.' : '' ?></small><?php endif; ?></td><td><?= $pesos($x['sueldo']) ?></td>
<td><?= $pesos($x['imp_doble'] + $x['imp_triple']) ?><?php if ($x['doble']): ?><small><?= hm($x['doble']) ?> dobles<?= $x['triple'] ? ', ' . hm($x['triple']) . ' triples' : '' ?></small><?php endif; ?></td>
<td><?= $pesos($x['imp_descansos']) ?><?php if ($x['descansos'] || $x['festivos']): ?><small><?= e(implode(', ', array_filter([$x['descansos'] ? $x['descansos'] . ' descanso' : '', $x['festivos'] ? $x['festivos'] . ' festivo' : '']))) ?></small><?php endif; ?></td>
<td><?= $pesos($x['imp_domingos'] + $x['imp_vacaciones']) ?><?php if ($x['domingos'] || $x['imp_vacaciones']): ?><small><?= e(implode(', ', array_filter([$x['domingos'] ? $x['domingos'] . ' dom.' : '', $x['imp_vacaciones'] ? $x['vacaciones'] . ' vac.' : '']))) ?></small><?php endif; ?></td>
<td><?= $x['ajustes'] ? '' : '—' ?><?php foreach ($x['ajustes'] as $a): ?><div class="junto"><?= ($a['tipo'] === 'descuento' ? '−' : '+') . dinero($a['importe']) ?> <small><?= e($a['concepto']) ?></small><?= $abierta ? boton('quitar_ajuste', 'Quitar', ['id' => $id, 'ajuste' => $a['id']]) : '' ?></div><?php endforeach; ?></td>
<td><b><?= dinero($x['total']) ?></b></td><?php if ($fis): ?><td><?php foreach (['isr' => 'ISR', 'imss' => 'IMSS', 'infonavit' => 'Infonavit'] as $k => $t): ?><?= $x[$k] || $k !== 'infonavit' ? "<small>$t " . dinero($x[$k]) . '</small>' : '' ?><?php endforeach; ?></td><td><b><?= dinero($x['neto']) ?></b></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php if ($abierta): ?><?php if ($rs): ?><h2>Agregar percepción o descuento</h2>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="ajuste"><input type="hidden" name="id" value="<?= $id ?>"><?= lista('empleado', 'Empleado', $opciones) . lista('tipo', 'Tipo', AJUSTES) . campo('concepto', 'Concepto', '', 'required maxlength="80" placeholder="Bono, préstamo, comisión"') . campo('importe', 'Importe', '', 'type="number" min="0.01" max="1000000" step="0.01" required') ?><button>Agregar</button></form><?php endif; ?>
<section class="caja"><h2>Cerrar prenómina</h2><p>Al cerrarla, los importes quedan fijos aunque después se corrijan registros o salarios. Antes, resuelve las incidencias pendientes y revisa los avisos.</p><?= boton('cerrar', 'Cerrar prenómina', ['id' => $id], '¿Cerrar esta prenómina?' . ($con ? " Hay $con empleados con avisos." : ''), '') ?> <?= boton('borrar', 'Borrar', ['id' => $id], '¿Borrar esta prenómina abierta y sus ajustes? Los registros de asistencia no cambian.') ?></section>
<?php elseif ($ADMIN): ?><details class="caja"><summary>Reabrir</summary><p>Los importes se volverán a calcular con los datos actuales y pueden cambiar.</p><form method="post"><?= token() ?><input type="hidden" name="accion" value="reabrir"><input type="hidden" name="id" value="<?= $id ?>"><?= campo('motivo', 'Motivo', '', 'required minlength="5" maxlength="255"') ?><button class="peligro">Reabrir prenómina</button></form></details><?php endif; ?>
<?php else:
    $gente = empleados();
    $faltan = count(array_filter($gente, static fn (array $x): bool => $x['salario_diario'] === null));
    $ps = consulta('SELECT p.*, u.nombre AS quien FROM prenominas p LEFT JOIN usuarios u ON u.id = p.cerrada_por WHERE p.empresa_id = ? ORDER BY p.desde DESC LIMIT 60', [$EMP['id']])->fetchAll();
    $tipo = $ps[0]['tipo'] ?? 'quincenal';
    $sig = $ps ? sumar_dias($ps[0]['hasta'], 1) : ((int) substr($hoy, 8) < 16 ? substr($hoy, 0, 8) . '01' : substr($hoy, 0, 8) . '16'); ?>
<p class="nota">Calcula lo que ganó cada persona en el periodo y <b>estima</b> el ISR, el IMSS, el Infonavit y el neto, para entregárselo a tu contador. No timbra recibos ni presenta pagos al SAT o al IMSS.</p>
<?php if ($faltan): ?><p class="aviso ambar"><?= $faltan === 1 ? 'Falta el salario diario de 1 empleado.' : "Falta el salario diario de $faltan empleados." ?> Escríbelo abajo, en Salarios.</p><?php endif; ?>
<h2>Nueva prenómina</h2>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="crear"><?= lista('tipo', 'Periodo', PERIODOS, $tipo) . campo('desde', 'Empieza', $sig, 'type="date" required', 'La quincena empieza el 1 o el 16; el mes, el día 1.') ?><button>Crear prenómina</button></form>
<?php if ($ps): ?><div class="tabla"><table><thead><tr><th>Periodo</th><th>Estado</th><th>Total</th><th></th></tr></thead><tbody><?php foreach ($ps as $x): ?><tr><td><?= e($nombre($x)) ?></td><td><?= $x['estado'] === 'abierta' ? '<span class="et ambar">Abierta</span>' : '<span class="et verde">Cerrada</span> <span class="nota">' . e(local($x['cerrada'], $EMP['zona'], 'd/m/Y')) . '</span>' ?></td><td><?= $x['estado'] === 'cerrada' ? dinero(array_sum(array_column(json_decode($x['datos'], true)['renglones'], 'total'))) : 'En proceso' ?></td><td><a href="/?p=prenomina&amp;id=<?= $x['id'] ?>">Abrir</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<details class="caja"<?= $faltan ? ' open' : '' ?>><summary>Salarios</summary><p class="nota">Salario diario antes de impuestos. Si pagas por mes, divide el sueldo mensual entre 30. Un cambio aplica a todas las prenóminas abiertas, desde su primer día.</p>
<?php if ($gente): ?><h3>Cargar desde Excel</h3><p>1. <a href="/exportar.php?tipo=sueldos">Descarga el Excel de sueldos</a> con tus empleados. 2. Llénalo y guárdalo. 3. Súbelo aquí.</p>
<form method="post" enctype="multipart/form-data"><?= token() ?><input type="hidden" name="accion" value="importar_sueldos"><label>Archivo de Excel (.xlsx) o CSV<input type="file" name="archivo" required accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"></label><button>Subir sueldos</button></form>
<p class="nota">También sirve tu propio Excel si la primera fila tiene <b>Número</b> y <b>Salario diario</b> o <b>Salario mensual</b>. Lo que dejes vacío no cambia. Si una fila tiene un error, no se cambia nada.</p>
<h3>O escríbelos aquí</h3><p class="nota"><b>SBC:</b> el salario base con el que está dado de alta en el IMSS; vacío, se estima. <b>Infonavit:</b> copia el tipo y el valor del aviso de retención.</p><?php endif; ?>
<?php if (!$gente): ?><p class="vacio">Todavía no hay empleados.</p><?php else: ?><form method="post"><?= token() ?><input type="hidden" name="accion" value="salarios"><div class="tabla"><table class="semana sueldos"><thead><tr><th>No.</th><th>Empleado</th><th>Salario diario</th><th>SBC</th><th>Infonavit</th><th>Valor</th></tr></thead><tbody><?php foreach ($gente as $x): ?><tr><td><?= e($x['numero']) ?></td><td><?= e($x['nombre']) ?></td><td><input type="text" inputmode="decimal" name="s[<?= $x['id'] ?>]" aria-label="Salario diario de <?= e($x['nombre']) ?>" value="<?= e($x['salario_diario']) ?>" maxlength="15"></td><td><input type="text" inputmode="decimal" name="b[<?= $x['id'] ?>]" aria-label="SBC de <?= e($x['nombre']) ?>" value="<?= e($x['sbc']) ?>" maxlength="15" placeholder="Se estima"></td><td><select name="t[<?= $x['id'] ?>]" aria-label="Infonavit de <?= e($x['nombre']) ?>"><?php foreach (INFONAVIT as $k => $t): ?><option value="<?= $k ?>"<?= $k === $x['infonavit_tipo'] ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></td><td><input type="text" inputmode="decimal" name="v[<?= $x['id'] ?>]" aria-label="Valor de Infonavit de <?= e($x['nombre']) ?>" value="<?= $x['infonavit_valor'] === null ? '' : (float) $x['infonavit_valor'] ?>" maxlength="15"></td></tr><?php endforeach; ?></tbody></table></div><input type="hidden" name="fin" value="1"><button>Guardar salarios</button></form><?php endif; ?></details>
<details class="caja"><summary>Reglas de cálculo</summary>
<form method="post" class="ficha"><?= token() ?><input type="hidden" name="accion" value="reglas"><?= lista('justificadas', 'Faltas justificadas', [1 => 'Se pagan', 0 => 'Se descuentan'], $reg['justificadas']) . lista('septimo', 'Cada falta descuenta', [0 => 'Solo el día', 1 => 'El día y la parte del descanso semanal'], $reg['septimo']) . campo('extra_min', 'Ignorar extra de menos de (minutos al día)', $reg['extra_min'], 'type="number" min="0" max="60" required', '0: se paga todo.') . campo('prima_vac', 'Prima vacacional (%)', $reg['prima_vac'], 'type="number" min="0" max="200" required', 'La ley pide 25 % como mínimo. 0: la pagas aparte.') . lista('impuestos', 'ISR, IMSS e Infonavit', [1 => 'Estimar', 0 => 'No calcular'], $reg['impuestos']) . campo('riesgo', 'Prima de riesgo de trabajo (%)', (string) $reg['riesgo'], 'type="number" min="0.5" max="15" step="0.00001" required', 'La de tu empresa ante el IMSS. 0.54355 es la inicial de la clase I.') . lista('frontera', 'Salario mínimo', [0 => 'General', 1 => 'Zona Libre de la Frontera Norte'], $reg['frontera']) ?><button>Guardar reglas</button></form>
<ul class="nota"><li><b>Horas extra:</b> dobles hasta el tope semanal de ley y triples después. Se pagan en el periodo donde termina la semana (domingo).</li><li><b>Descanso o festivo de ley trabajado:</b> dos salarios diarios más, además del día normal.</li><li><b>Domingo:</b> 25 % más si es su día normal de trabajo.</li><li><b>Prima vacacional:</b> se paga en el periodo donde empiezan las vacaciones.</li><li><b>Retardos:</b> solo se muestran; no se descuentan solos.</li><li><b>ISR:</b> tarifa mensual proporcional a los días del periodo, menos el subsidio para el empleo. No hace el ajuste anual.</li><li><b>IMSS:</b> sobre el SBC. No considera incapacidades.</li><li><b>Infonavit:</b> no baja por faltas; incluye el seguro de daños.</li></ul></details>
<?php endif; ?>
