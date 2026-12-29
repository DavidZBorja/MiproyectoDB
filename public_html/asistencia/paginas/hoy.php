<?php
$hoy = local(time(), $EMP['zona'], 'Y-m-d');
$filas = [];
$incidencias = incidencias(sumar_dias($hoy, -1), $hoy);
$reglas = reglas($EMP);
$n = ['Trabajando' => 0, 'En comida' => 0, 'Salió' => 0, 'Sin checar' => 0, 'Retardos' => 0, 'No les toca hoy' => 0, 'Por revisar' => 0];
foreach (asistencia($EMP, empleados(), sumar_dias($hoy, -1), $hoy, $reglas) as $emp => $a) {
    $ts = $a['turnos'];
    $u = $ts ? end($ts) : null;
    $activo = $u && in_array($u['estado'], ['Trabajando', 'En comida'], true);
    // Un turno de noche que empezó ayer sigue contando hoy
    if (!$activo && $u && $u['fecha'] !== $hoy) {
        if (in_array($u['estado'], ['Falta salida', 'Falta entrada'], true)) {
            $n['Por revisar']++;
        }
        $previo = $u;
        $u = null;
    }
    $estado = $u ? ($activo ? $u['estado'] : ($u['estado'] === 'Completa' ? 'Salió' : $u['estado'])) : 'Sin checar';
    $extra = '';
    if (!$u) {
        $porque = descansa($reglas, (int) $emp['id'], $hoy);
        if ($porque) {
            $estado = $porque;
        } elseif ($porque === '') {
            $h = horario_de($reglas, (int) $emp['id'], $hoy);
            $atraso = intdiv(time() - programado($h, $hoy, $EMP['zona'])[0], 60);
            $extra = in_array($hoy, $a['faltas'], true) ? ' <span class="et rojo">Falta</span>' : ($atraso > $h['tolerancia'] ? ' <span class="et ambar">No ha llegado</span>' : ' <span class="nota">Entra a las ' . e($h['dias'][(int) date('N', strtotime($hoy))][0]) . '</span>');
        }
    }
    $n['Retardos'] += (int) ($u && $u['fecha'] === $hoy && $u['retardo'] > 0);
    if (in_array($estado, ['Vacaciones', 'Festivo', 'Descanso'], true)) {
        $n['No les toca hoy']++;
    } elseif (isset($n[$estado])) {
        $n[$estado]++;
    } else {
        $n['Por revisar']++;
    }
    $filas[] = [$emp, $u, $estado, $extra];
}
?>
<p class="nota">Actualizado a las <?= e(local(time(), $EMP['zona'], 'H:i')) ?> del <?= e(local(time(), $EMP['zona'], 'd/m/Y')) ?>. La pantalla se actualiza cada minuto.</p>
<div class="cifras" data-refrescar="60"><?php foreach ($n as $k => $v): ?><div><span><?= e($k) ?></span><b><?= $v ?></b></div><?php endforeach; ?></div>
<?php if ($n['Por revisar']): ?><p class="aviso ambar">Hay registros de ayer u hoy incompletos. <a href="/?p=registros&amp;estado=revisar">Ver registros por revisar</a></p><?php endif; ?>
<?php if (!$filas): ?><p class="vacio">Todavía no hay empleados. <?php if ($ADMIN): ?><a href="/?p=empleados">Agrega al primero</a> y compártele su enlace para que empiece a registrar.<?php endif; ?></p><?php else: ?>
<div class="tabla"><table><thead><tr><th>No.</th><th>Empleado</th><th>Área</th><th>Estado</th><th>Entrada</th><th>Comida</th><th>Salida</th><th>Horas</th></tr></thead><tbody>
<?php foreach ($filas as [$emp, $t, $estado, $extra]): $in = $incidencias[$emp['id']][$t['fecha'] ?? $hoy] ?? []; ?>
<tr><td><?= e($emp['numero']) ?></td><td><a href="/?p=dia&amp;id=<?= $emp['id'] ?>&amp;fecha=<?= e($t['fecha'] ?? $hoy) ?>"><?= e($emp['nombre']) ?></a></td><td><?= e($emp['area']) ?></td><td><?= etiqueta_estado($estado) . $extra . ($t ? chips_horario($t, $in) : '') . chips_incidencias($in) ?></td>
<td><?= $t && $t['entrada'] ? e(local($t['entrada'], $EMP['zona'], 'H:i')) : '—' ?></td><td class="junto"><?= $t ? e(comidas($t, $EMP['zona'])) : '—' ?></td><td><?= $t && $t['salida'] ? e(local($t['salida'], $EMP['zona'], 'H:i')) : '—' ?></td><td><?= $t ? hm($t['min']) : '—' ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
