<?php
$emp = empleado((int) texto($_GET, 'id', 10));
$fecha = fecha_valida(texto($_GET, 'fecha', 10)) ? $_GET['fecha'] : local(time(), $EMP['zona'], 'Y-m-d');
$aqui = '/?p=dia&id=' . $emp['id'] . '&fecha=' . $fecha;
if ($accion !== '') {
    $motivo = texto($_POST, 'motivo', 255);
    if (mb_strlen($motivo) < 5) {
        avisar('Escribe el motivo de la corrección.', 'mal');
    } elseif ($accion === 'agregar') {
        $tipo = texto($_POST, 'tipo', 20);
        $m = a_utc(texto($_POST, 'momento', 20), $EMP['zona']);
        if (!isset(TIPOS[$tipo]) || !$m) {
            avisar('Revisa el tipo, la fecha y la hora.', 'mal');
        } elseif (utc($m) > time()) {
            avisar('No se puede registrar una hora futura.', 'mal');
        } else {
            transaccion(static function () use ($EMP, $U, $emp, $tipo, $m, $motivo): void {
                consulta("INSERT INTO checadas (empresa_id, empleado_id, tipo, momento, origen, usuario_id, motivo, ip, registrada) VALUES (?, ?, ?, ?, 'correccion', ?, ?, ?, UTC_TIMESTAMP())", [$EMP['id'], $emp['id'], $tipo, $m, $U['id'], $motivo, ip()]);
                anotar('Agregó ' . mb_strtolower(TIPOS[$tipo]) . ' de ' . $emp['nombre'] . ' el ' . local($m, $EMP['zona']), $motivo);
            });
            avisar('Checada agregada.');
        }
    } elseif ($accion === 'anular') {
        transaccion(static function () use ($EMP, $U, $emp, $motivo): void {
            $c = consulta('SELECT * FROM checadas WHERE id = ? AND empleado_id = ? AND anulada IS NULL FOR UPDATE', [(int) texto($_POST, 'checada', 20), $emp['id']])->fetch();
            if ($c) {
                consulta('UPDATE checadas SET anulada = UTC_TIMESTAMP(), anulada_por = ?, anulada_motivo = ? WHERE id = ?', [$U['id'], $motivo, $c['id']]);
                anotar('Anuló ' . mb_strtolower(TIPOS[$c['tipo']]) . ' de ' . $emp['nombre'] . ' del ' . local($c['momento'], $EMP['zona']), $motivo);
                avisar('Checada anulada. El registro original se conserva.');
            }
        });
    }
    ir($aqui);
}
$cs = consulta('SELECT c.*, u.nombre AS quien, a.nombre AS anulo, k.nombre AS kiosco, q.nombre AS equipo FROM checadas c LEFT JOIN usuarios u ON u.id = c.usuario_id LEFT JOIN usuarios a ON a.id = c.anulada_por LEFT JOIN kioscos k ON k.id = c.kiosco_id LEFT JOIN equipos q ON q.id = c.equipo_id WHERE c.empleado_id = ? AND c.momento >= ? AND c.momento < ? ORDER BY c.momento, c.id',
    [$emp['id'], a_utc($fecha . ' 00:00:00', $EMP['zona']), a_utc(sumar_dias($fecha, 2) . ' 00:00:00', $EMP['zona'])])->fetchAll();
$ts = $faltas = [];
$reglas = reglas($EMP, (int) $emp['id']);
foreach (asistencia($EMP, [$emp], $fecha, $fecha, $reglas) as $x) {
    ['turnos' => $ts, 'faltas' => $faltas] = $x;
}
$delDia = incidencias($fecha, $fecha)[$emp['id']][$fecha] ?? [];
$horario = horario_de($reglas, (int) $emp['id'], $fecha);
$porque = descansa($reglas, (int) $emp['id'], $fecha);
?>
<p><b><?= e($emp['nombre']) ?></b> · No. <?= e($emp['numero']) ?> · <?= e($emp['puesto']) ?></p>
<form class="filtros"><input type="hidden" name="p" value="dia"><input type="hidden" name="id" value="<?= $emp['id'] ?>"><?= campo('fecha', 'Fecha', $fecha, 'type="date"') ?><button>Ver</button><a class="boton suave" href="/?p=registros&amp;id=<?= $emp['id'] ?>">Ver sus registros</a></form>
<?php if ($horario || $porque): ?><p>Horario: <b><?= e($porque ?: implode(' a ', $horario['dias'][(int) date('N', strtotime($fecha))])) ?></b><?= $horario ? ' <span class="nota">' . e($horario['nombre']) . '</span>' : '' ?></p><?php endif; ?>
<?php if ($faltas): ?><p><span class="et <?= justificada($delDia, 'falta') ? 'verde">Falta justificada' : 'rojo">Falta' ?></span></p><?php endif; ?>
<?php foreach ($ts as $t): ?><p><?= etiqueta_estado($t['estado']) . chips_horario($t, $delDia) ?><?php if ($t['min'] !== null): ?> Trabajó <b><?= hm($t['min']) ?></b>, con <?= hm($t['descanso_min']) ?> de comida y <?= hm($t['extra']) ?> extra.<?php endif; ?></p><?php endforeach; ?>
<?php foreach ($delDia as $s): ?><p class="caja"><?= estado_solicitud($s) ?> <b><?= e(tipo_solicitud($s)) ?>:</b> <?= e($s['detalle']) ?> <a href="/?p=solicitudes">Ver</a></p><?php endforeach; ?>
<h2>Checadas de este día y del siguiente</h2>
<?php if (!$cs): ?><p class="vacio">No hay checadas.</p><?php else: ?>
<div class="tabla"><table><thead><tr><th>Fecha y hora</th><th>Tipo</th><th>Origen</th><th>Detalle</th><th></th></tr></thead><tbody>
<?php foreach ($cs as $c): ?><tr<?= $c['anulada'] ? ' class="anulada"' : '' ?>><td><?= e(local($c['momento'], $EMP['zona'], 'd/m/Y H:i:s')) ?></td><td><?= e(TIPOS[$c['tipo']]) ?></td><td><?= e(ORIGENES[$c['origen']] . (['kiosco' => ' ' . $c['kiosco'], 'correccion' => ' de ' . $c['quien'], 'personal' => ': ' . $c['equipo']][$c['origen']] ?? '')) ?></td>
<td><?= evidencia($c, $EMP) ?><?= e($c['motivo']) ?><?= $c['anulada'] ? ' <span class="et rojo">Anulada</span> por ' . e($c['anulo']) . ': ' . e($c['anulada_motivo']) : '' ?></td>
<td><?php if (!$c['anulada']): ?><details><summary>Anular</summary><form method="post"><?= token() ?><input type="hidden" name="accion" value="anular"><input type="hidden" name="checada" value="<?= $c['id'] ?>"><?= campo('motivo', 'Motivo', '', 'required minlength="5" maxlength="255"') ?><button class="peligro">Anular checada</button></form></details><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<h2>Agregar una checada</h2>
<form method="post" class="ficha"><?= token() ?><input type="hidden" name="accion" value="agregar">
<?= lista('tipo', 'Tipo', TIPOS) . campo('momento', 'Fecha y hora', $fecha . 'T09:00', 'type="datetime-local" required') . campo('motivo', 'Motivo', '', 'required minlength="5" maxlength="255"', 'Queda en la bitácora con tu nombre.') ?><button>Agregar</button></form>
