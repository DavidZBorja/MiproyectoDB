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
$cuenta = static function (array $emp, array $a) use ($incidencias): array {
    $in = $incidencias[$emp['id']] ?? [];
    $ret = array_filter($a['turnos'], static fn (array $t): bool => $t['retardo'] > 0);
    return [count($ret), count(array_filter($ret, static fn (array $t): bool => justificada($in[$t['fecha']] ?? [], 'retardo', 'aviso_retardo'))),
        count($a['faltas']), count(array_filter($a['faltas'], static fn (string $f): bool => justificada($in[$f] ?? [], 'falta')))];
};
$con = static fn (int $n, int $j): string => $n ? '<span class="et ' . ($n === $j ? 'verde' : 'rojo') . '">' . $n . '</span>' . ($j ? ' <span class="nota">' . $j . ' justif.</span>' : '') : '0';
$faltas = [];
foreach (asistencia($EMP, $lista, $desde, $hasta) as $emp => $a) {
    $ts = $a['turnos'];
    if (!$ts && !$a['faltas']) {
        continue;
    }
    foreach ($a['faltas'] as $f) {
        $faltas[] = [$f, $emp];
    }
    $resumen[] = [$emp, count(array_unique(array_column($ts, 'fecha'))), array_sum(array_column($ts, 'ord')), array_sum(array_column($ts, 'extra')), count(array_filter($ts, static fn (array $t): bool => in_array($t['estado'], $malos, true))), $cuenta($emp, $a)];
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
<?php if (!$resumen || ($revisar && !$filas)): ?><p class="vacio">No hay registros en este periodo.</p><?php else: ?>
<h2>Resumen</h2>
<div class="tabla"><table><thead><tr><th>No.</th><th>Empleado</th><th>Días</th><th>Ordinarias</th><th>Extra</th><th>Retardos</th><th>Faltas</th><th>Por revisar</th></tr></thead><tbody>
<?php foreach ($resumen as [$emp, $dias, $ord, $extra, $rev, [$r1, $r2, $f1, $f2]]): ?><tr><td><?= e($emp['numero']) ?></td><td><?= e($emp['nombre']) ?></td><td><?= $dias ?></td><td><?= hm($ord) ?></td><td><?= hm($extra) ?></td><td><?= $con($r1, $r2) ?></td><td><?= $con($f1, $f2) ?></td><td><?= $rev ? '<span class="et rojo">' . $rev . '</span>' : '0' ?></td></tr><?php endforeach; ?></tbody></table></div>
<p class="nota">"Extra" es el tiempo que pasa de la jornada diaria de cada empleado. El tope semanal está en <a href="/?p=extra">Horas extra</a>. Los retardos y las faltas solo se cuentan a quien tiene un horario asignado.</p>
<?php if ($faltas): sort($faltas); ?><details class="caja"><summary>Ver faltas (<?= count($faltas) ?>)</summary><div class="tabla"><table><thead><tr><th>Fecha</th><th>Empleado</th><th>Estado</th><th></th></tr></thead><tbody><?php foreach (array_slice($faltas, 0, 500) as [$f, $emp]): $in = $incidencias[$emp['id']][$f] ?? []; ?><tr><td><?= e(DIAS[(int) date('N', strtotime($f))] . ' ' . date('d/m/Y', strtotime($f))) ?></td><td><?= e($emp['nombre']) ?></td><td><?= justificada($in, 'falta') ? '<span class="et verde">Falta justificada</span>' : '<span class="et rojo">Falta</span>' ?><?= chips_incidencias($in) ?></td><td><a href="/?p=dia&amp;id=<?= $emp['id'] ?>&amp;fecha=<?= e($f) ?>">Revisar</a></td></tr><?php endforeach; ?></tbody></table></div></details><?php endif; ?>
<h2>Detalle</h2>
<?php if (count($filas) > 500): ?><p class="aviso ambar">Se muestran 500 registros. Descarga el Excel para verlos todos.</p><?php endif; ?>
<div class="tabla"><table><thead><tr><th>Fecha</th><th>Empleado</th><th>Entrada</th><th>Salida</th><th>Comida</th><th>Horas</th><th>Extra</th><th>Estado</th><th></th></tr></thead><tbody>
<?php foreach (array_slice($filas, 0, 500) as [$emp, $t]): ?>
<tr><td><?= e(date('d/m/Y', strtotime($t['fecha']))) ?></td><td><?= e($emp['nombre']) ?></td><td><?= $t['entrada'] ? e(local($t['entrada'], $EMP['zona'], 'H:i')) : '—' ?></td><td><?= $t['salida'] ? e(local($t['salida'], $EMP['zona'], 'H:i')) : '—' ?></td>
<td class="junto"><?= e(comidas($t, $EMP['zona'])) ?></td><td><?= hm($t['min']) ?></td><td><?= hm($t['extra']) ?></td><td><?= etiqueta_estado($t['estado']) ?><?= $t['corregida'] ? ' <span class="et gris">Corregida</span>' : '' ?><?= chips_horario($t, $incidencias[$emp['id']][$t['fecha']] ?? []) ?><?= chips_incidencias($incidencias[$emp['id']][$t['fecha']] ?? []) ?></td><td><a href="/?p=dia&amp;id=<?= $emp['id'] ?>&amp;fecha=<?= e($t['fecha']) ?>">Revisar</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
