<?php
[$desde, $hasta] = rango();
$id = (int) texto($_GET, 'id', 10);
$revisar = texto($_GET, 'estado', 10) === 'revisar';
$todos = empleados(false);
$lista = $id ? array_values(array_filter($todos, static fn (array $x): bool => (int) $x['id'] === $id)) : $todos;
$opciones = [0 => 'Todos'];
foreach ($todos as $x) {
    $opciones[$x['id']] = $x['numero'] . ' · ' . $x['nombre'] . ($x['activo'] ? '' : ' (baja)');
}
$q = http_build_query(['desde' => $desde, 'hasta' => $hasta, 'id' => $id]);
$filas = [];
$incidencias = incidencias($desde, $hasta);
$resumen = [];
$malos = ['Falta salida', 'Falta entrada', 'Revisar comida'];
foreach (jornadas($EMP, $lista, $desde, $hasta) as $emp => $ts) {
    if (!$ts) {
        continue;
    }
    $resumen[] = [$emp, count(array_unique(array_column($ts, 'fecha'))), array_sum(array_column($ts, 'ord')), array_sum(array_column($ts, 'extra')), count(array_filter($ts, static fn (array $t): bool => in_array($t['estado'], $malos, true)))];
    foreach ($ts as $t) {
        if (count($filas) <= 500 && (!$revisar || in_array($t['estado'], $malos, true))) {
            $filas[] = [$emp, $t];
        }
    }
}
usort($filas, static fn (array $a, array $b): int => [$b[1]['fecha'], $a[0]['numero']] <=> [$a[1]['fecha'], $b[0]['numero']]);
?>
<form class="filtros"><input type="hidden" name="p" value="registros">
<?= campo('desde', 'Desde', $desde, 'type="date"') . campo('hasta', 'Hasta', $hasta, 'type="date"') . lista('id', 'Empleado', $opciones, $id) . lista('estado', 'Mostrar', ['' => 'Todo', 'revisar' => 'Por revisar'], $revisar ? 'revisar' : '') ?>
<button>Ver</button><a class="boton suave" href="/exportar.php?<?= e($q) ?>">Descargar Excel</a></form>
<?php if (!$filas): ?><p class="vacio">No hay registros en este periodo.</p><?php else: ?>
<h2>Resumen</h2>
<div class="tabla"><table><thead><tr><th>No.</th><th>Empleado</th><th>Días</th><th>Ordinarias</th><th>Extra</th><th>Por revisar</th></tr></thead><tbody>
<?php foreach ($resumen as [$emp, $dias, $ord, $extra, $rev]): ?><tr><td><?= e($emp['numero']) ?></td><td><?= e($emp['nombre']) ?></td><td><?= $dias ?></td><td><?= hm($ord) ?></td><td><?= hm($extra) ?></td><td><?= $rev ? '<span class="et rojo">' . $rev . '</span>' : '0' ?></td></tr><?php endforeach; ?></tbody></table></div>
<p class="nota">"Extra" es el tiempo que pasa de la jornada diaria de cada empleado. El tope semanal y el pago se revisan aparte.</p>
<h2>Detalle</h2>
<?php if (count($filas) > 500): ?><p class="aviso ambar">Se muestran 500 registros. Descarga el Excel para verlos todos.</p><?php endif; ?>
<div class="tabla"><table><thead><tr><th>Fecha</th><th>Empleado</th><th>Entrada</th><th>Salida</th><th>Comida</th><th>Horas</th><th>Extra</th><th>Estado</th><th></th></tr></thead><tbody>
<?php foreach (array_slice($filas, 0, 500) as [$emp, $t]): ?>
<tr><td><?= e(date('d/m/Y', strtotime($t['fecha']))) ?></td><td><?= e($emp['nombre']) ?></td><td><?= $t['entrada'] ? e(local($t['entrada'], $EMP['zona'], 'H:i')) : '—' ?></td><td><?= $t['salida'] ? e(local($t['salida'], $EMP['zona'], 'H:i')) : '—' ?></td>
<td class="junto"><?= e(comidas($t, $EMP['zona'])) ?></td><td><?= hm($t['min']) ?></td><td><?= hm($t['extra']) ?></td><td><?= etiqueta_estado($t['estado']) ?><?= $t['corregida'] ? ' <span class="et gris">Corregida</span>' : '' ?><?= chips_incidencias($incidencias[$emp['id']][$t['fecha']] ?? []) ?></td><td><a href="/?p=dia&amp;id=<?= $emp['id'] ?>&amp;fecha=<?= e($t['fecha']) ?>">Revisar</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
