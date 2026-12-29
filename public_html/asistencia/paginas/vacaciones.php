<?php
/** Solicitudes de vacaciones, saldos y registro directo por Recursos Humanos. */
$hoy = local(time(), $EMP['zona'], 'Y-m-d');
if ($accion !== '') {
    $resp = texto($_POST, 'respuesta', 300);
    $dias = (int) texto($_POST, 'dias', 3);
    if ($accion === 'registrar') {
        $emp = empleado((int) texto($_POST, 'empleado', 10));
        [$d, $h] = [texto($_POST, 'desde', 10), texto($_POST, 'hasta', 10)];
        $error = guardar_vacaciones($EMP, $emp, $d, $h, $resp, 'aprobada', (int) $U['id'], max(0, min(60, $dias)));
        if ($error === '') {
            anotar("Registró vacaciones de {$emp['nombre']} del " . date('d/m/Y', strtotime($d)) . ' al ' . date('d/m/Y', strtotime($h)), $resp);
        }
        avisar($error ?: 'Vacaciones registradas.', $error ? 'mal' : 'ok');
    } else {
        $v = consulta('SELECT * FROM vacaciones WHERE id = ? AND empresa_id = ?', [(int) texto($_POST, 'id', 10), $EMP['id']])->fetch();
        $emp = $v ? empleado((int) $v['empleado_id']) : null;
        $estado = $accion === 'cancelar' ? 'cancelada' : texto($_POST, 'estado', 10);
        $antes = $accion === 'cancelar' ? 'aprobada' : 'pendiente';
        if (!$v || !in_array($estado, ['aprobada', 'rechazada', 'cancelada'], true) || ($estado === 'cancelada') !== ($accion === 'cancelar')) {
            avisar('Esa solicitud ya no está disponible.', 'mal');
        } elseif ($estado !== 'aprobada' && mb_strlen($resp) < 5) {
            avisar('Explica al empleado el motivo.', 'mal');
        } elseif ($estado === 'aprobada' && ($dias < 1 || $dias > 60)) {
            avisar('Revisa cuántos días se descuentan.', 'mal');
        } else {
            $n = consulta('UPDATE vacaciones SET estado = ?, dias = ?, respuesta = ?, resuelta = UTC_TIMESTAMP(), resuelta_por = ? WHERE id = ? AND estado = ?', [$estado, $estado === 'aprobada' ? $dias : $v['dias'], $resp, $U['id'], $v['id'], $antes])->rowCount();
            if ($n) {
                anotar("Vacaciones de {$emp['nombre']}: $estado, " . periodo(['dias' => $estado === 'aprobada' ? $dias : $v['dias']] + $v), $resp);
            }
            avisar($n ? 'Respuesta guardada.' : 'Esa solicitud ya no está disponible.', $n ? 'ok' : 'mal');
        }
    }
    ir('/?p=vacaciones');
}
$gente = empleados();
$saldos = [];
foreach ($gente as $x) {
    $saldos[$x['id']] = saldo_vacaciones($x, $hoy);
}
$val = $AREA === '' ? [$EMP['id']] : [$EMP['id'], $AREA];
$vs = consulta('SELECT v.*, e.nombre, e.numero, u.nombre AS quien FROM vacaciones v JOIN empleados e ON e.id = v.empleado_id LEFT JOIN usuarios u ON u.id = v.resuelta_por WHERE v.empresa_id = ?' . ($AREA === '' ? '' : ' AND e.area = ?') . " ORDER BY v.estado = 'pendiente' DESC, v.desde DESC LIMIT 200", $val)->fetchAll();
$pend = array_filter($vs, static fn (array $v): bool => $v['estado'] === 'pendiente');
$sinFecha = count(array_filter($saldos, static fn (?array $s): bool => $s === null));
$opciones = [];
foreach ($gente as $x) {
    $opciones[$x['id']] = $x['numero'] . ' · ' . $x['nombre'];
}
?>
<p class="nota">Los días se calculan con la tabla de la Ley Federal del Trabajo según los años cumplidos. Si tu empresa da más días, tómalo en cuenta al aprobar.</p>
<?php if ($sinFecha): ?><p class="aviso ambar"><?= $sinFecha === 1 ? 'Falta la fecha de ingreso de 1 empleado' : "Falta la fecha de ingreso de $sinFecha empleados" ?>: sin ella no se calcula su saldo.<?php if ($ADMIN): ?> <a href="/?p=empleados">Agregarla en Empleados</a><?php endif; ?></p><?php endif; ?>
<?php if ($pend): ?><h2>Por responder</h2><?php endif; ?>
<?php foreach ($pend as $v): $s = $saldos[$v['empleado_id']] ?? null; ?><article class="caja"><p><?= chip_vacaciones('pendiente') ?> <b><?= e($v['nombre']) ?></b> · <?= e(periodo($v)) ?></p>
<?php if ($v['nota'] !== ''): ?><p><?= e($v['nota']) ?></p><?php endif; ?>
<p><?= $s ? 'Tiene ' . $s['saldo'] . ' días disponibles.' : 'No hay fecha de ingreso para calcular su saldo.' ?><?php if ($s && $v['dias'] > $s['saldo']): ?> <span class="et rojo">Pide más de los que tiene</span><?php endif; ?></p>
<form method="post" class="ficha"><?= token() ?><input type="hidden" name="accion" value="resolver"><input type="hidden" name="id" value="<?= $v['id'] ?>"><?= campo('dias', 'Días que se descuentan', $v['dias'], 'type="number" min="1" max="60" required') . campo('respuesta', 'Respuesta para el empleado', '', 'maxlength="300"') ?><button name="estado" value="aprobada">Aprobar</button><button class="suave" name="estado" value="rechazada">Rechazar</button></form></article><?php endforeach; ?>
<details class="caja"><summary>Registrar vacaciones</summary><p class="nota">Úsalo para vacaciones ya acordadas o que se tomaron antes de usar el sistema. Quedan aprobadas.</p>
<form method="post" class="ficha"><?= token() ?><input type="hidden" name="accion" value="registrar"><?= lista('empleado', 'Empleado', $opciones) . campo('desde', 'Primer día', '', 'type="date" required') . campo('hasta', 'Último día', '', 'type="date" required') . campo('dias', 'Días que se descuentan', '', 'type="number" min="1" max="60"', 'Vacío: se calculan con su horario o, si no tiene, de lunes a sábado.') . campo('respuesta', 'Nota', '', 'maxlength="300"') ?><button>Registrar</button></form></details>
<h2>Saldos</h2>
<?php if (!$gente): ?><p class="vacio">Todavía no hay empleados.</p><?php else: ?><div class="tabla"><table><thead><tr><th>No.</th><th>Empleado</th><th>Ingreso</th><th>Años</th><th>Le tocan</th><th>Tomadas</th><th>Disponibles</th><th>Usar antes de</th></tr></thead><tbody>
<?php foreach ($gente as $x): $s = $saldos[$x['id']]; ?><tr><td><?= e($x['numero']) ?></td><td><?= e($x['nombre']) ?></td><?php if (!$s): ?><td><?= empty($x['ingreso']) ? '<span class="et ambar">Sin fecha</span>' : e(date('d/m/Y', strtotime($x['ingreso']))) ?></td><td>—</td><td>—</td><td>—</td><td>—</td><td>—</td><?php else: ?><td><?= e(date('d/m/Y', strtotime($x['ingreso']))) ?></td><td><?= $s['anos'] ?></td><td><?= $s['derecho'] ?></td><td><?= $s['tomadas'] ?></td><td><b><?= $s['saldo'] ?></b></td><td><?= $s['anos'] ? e(date('d/m/Y', strtotime($s['limite']))) . ($s['saldo'] > 0 && $s['limite'] < $hoy ? ' <span class="et rojo">Pasó el plazo</span>' : '') : 'Le tocan ' . $s['siguiente'] . ' el ' . e(date('d/m/Y', strtotime($s['proximo']))) ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div>
<p class="nota">El saldo es del último año cumplido. Los días pendientes de años anteriores no se suman solos.</p><?php endif; ?>
<?php $otras = array_filter($vs, static fn (array $v): bool => $v['estado'] !== 'pendiente'); if ($otras): ?><h2>Historial</h2><div class="tabla"><table><thead><tr><th>Empleado</th><th>Periodo</th><th>Estado</th><th>Nota y respuesta</th><th></th></tr></thead><tbody>
<?php foreach ($otras as $v): ?><tr><td><?= e($v['nombre']) ?></td><td><?= e(periodo($v)) ?></td><td><?= chip_vacaciones($v['estado']) ?></td><td><?= e(implode(' · ', array_filter([$v['nota'], $v['respuesta'], $v['quien'] ? 'Por ' . $v['quien'] : '']))) ?></td><td><?php if ($v['estado'] === 'aprobada'): ?><details><summary>Cancelar</summary><form method="post"><?= token() ?><input type="hidden" name="accion" value="cancelar"><input type="hidden" name="id" value="<?= $v['id'] ?>"><?= campo('respuesta', 'Motivo', '', 'required minlength="5" maxlength="300"') ?><button class="peligro">Cancelar vacaciones</button></form></details><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
