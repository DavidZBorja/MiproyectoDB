<?php
/** Horas extra por semana contra los topes de ley. */
$hoy = local(time(), $EMP['zona'], 'Y-m-d');
$l = lunes(fecha_valida(texto($_GET, 'semana', 10)) ? $_GET['semana'] : $hoy);
$fin = sumar_dias($l, 6);
$ano = (int) substr($l, 0, 4);
$filas = [];
foreach (jornadas($EMP, empleados(false), $l, $fin) as $emp => $ts) {
    if ($ts) {
        $filas[] = [$emp, semanas($ts)[$l]];
    }
}
$con = count(array_filter($filas, static fn (array $f): bool => $f[1]['extra'] > 0));
$tri = count(array_filter($filas, static fn (array $f): bool => $f[1]['triple'] > 0));
$ir = static fn (int $n): string => '/?p=extra&amp;semana=' . sumar_dias($l, $n);
?>
<div class="filtros"><a class="boton suave" href="<?= $ir(-7) ?>">Semana anterior</a><b class="mes ancha"><?= date('d/m/Y', strtotime($l)) ?> al <?= date('d/m/Y', strtotime($fin)) ?></b><a class="boton suave" href="<?= $ir(7) ?>">Semana siguiente</a><a class="boton suave" href="/exportar.php?desde=<?= $l ?>&amp;hasta=<?= $fin ?>">Descargar Excel</a></div>
<div class="cifras"><div><span>Jornada máxima en <?= $ano ?></span><b><?= por_ano(JORNADA_SEMANAL, $ano) ?> h</b></div><div><span>Tope de extra al doble</span><b><?= por_ano(EXTRA_DOBLE, $ano) ?> h</b></div><div><span>Con horas extra</span><b><?= $con ?></b></div><div><span>Pasan al triple</span><b><?= $tri ?></b></div></div>
<?php if (!$filas): ?><p class="vacio">No hay registros en esta semana.</p><?php else: ?>
<div class="tabla"><table><thead><tr><th>No.</th><th>Empleado</th><th>Trabajó</th><th>Ordinarias</th><th>Extra al doble</th><th>Extra al triple</th><th>Avisos</th></tr></thead><tbody>
<?php foreach ($filas as [$emp, $s]): ?><tr><td><?= e($emp['numero']) ?></td><td><a href="/?p=registros&amp;id=<?= $emp['id'] ?>&amp;desde=<?= $l ?>&amp;hasta=<?= $fin ?>"><?= e($emp['nombre']) ?></a></td><td><?= hm($s['total']) ?></td><td><?= hm($s['ord']) ?></td><td><?= hm($s['doble']) ?></td><td><?= $s['triple'] ? '<b>' . hm($s['triple']) . '</b>' : hm(0) ?></td><td><?php foreach ($s['avisos'] as $a): ?><span class="et <?= str_starts_with($a, 'Rebasa') || str_starts_with($a, 'Más de 4 horas extra en un') ? 'rojo' : 'ambar' ?>"><?= e($a) ?></span> <?php endforeach; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<p class="nota">Es extra lo que pasa de la jornada diaria de cada empleado y lo que rebasa la jornada máxima de la semana. En los avisos por día no cuentan menos de <?= EXTRA_MINIMO ?> minutos. Son horas, no importes: el pago, los turnos nocturnos o mixtos y los descansos trabajados se revisan con el contador.</p>
