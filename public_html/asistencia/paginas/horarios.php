<?php
/** Horarios de trabajo, a quién se asignan y días festivos de la empresa. */
$hoy = local(time(), $EMP['zona'], 'Y-m-d');
$aqui = '/?p=horarios';
$H = static fn (int $id): ?array => consulta('SELECT * FROM horarios WHERE id = ? AND empresa_id = ? AND activo = 1', [$id, $EMP['id']])->fetch() ?: null;
/** Empleados activos y el horario que tienen hoy. */
$actuales = static function () use ($EMP, $hoy): array {
    $r = reglas($EMP);
    return array_map(static fn (array $x): array => $x + ['horario' => (int) (horario_de($r, (int) $x['id'], $hoy)['id'] ?? 0)], empleados());
};
if ($accion !== '') {
    $id = (int) texto($_POST, 'id', 10);
    $viejo = $id ? $H($id) : null;
    if ($accion === 'guardar') {
        $nombre = texto($_POST, 'nombre', 60);
        $tol = (int) texto($_POST, 'tolerancia', 3);
        $com = (int) texto($_POST, 'comida', 3);
        $dias = [];
        $mal = $nombre === '' || $tol < 0 || $tol > 60 || $com < 0 || $com > 180;
        foreach (DIAS as $n => $_) {
            [$a, $b] = [texto($_POST, "e$n", 5), texto($_POST, "s$n", 5)];
            if ($a === '' && $b === '') {
                continue;
            }
            $hora = '/^([01]\d|2[0-3]):[0-5]\d$/';
            $mal = $mal || !preg_match($hora, $a) || !preg_match($hora, $b) || $a === $b;
            $dias[$n] = [$a, $b];
        }
        if ($mal || !$dias) {
            avisar('No se guardó: escribe el nombre y, en cada día laborable, la hora de entrada y la de salida.', 'mal');
        } else {
            transaccion(static function () use ($EMP, $id, $viejo, $nombre, $tol, $com, $dias, $actuales, $hoy): void {
                $json = json_encode($dias);
                // Si solo cambia el nombre se edita; si cambian las reglas se crea otra versión, para no alterar los días pasados
                if ($viejo && json_decode($viejo['dias'], true) == $dias && (int) $viejo['tolerancia'] === $tol && (int) $viejo['comida'] === $com) {
                    consulta('UPDATE horarios SET nombre = ? WHERE id = ?', [$nombre, $id]);
                    return;
                }
                consulta('INSERT INTO horarios (empresa_id, nombre, dias, tolerancia, comida) VALUES (?, ?, ?, ?, ?)', [$EMP['id'], $nombre, $json, $tol, $com]);
                $nuevo = (int) bd()->lastInsertId();
                if ($viejo) {
                    foreach ($actuales() as $x) {
                        if ($x['horario'] === $id) {
                            asignar_horario((int) $EMP['id'], (int) $x['id'], $nuevo, $hoy);
                        }
                    }
                    consulta('UPDATE horarios SET activo = 0 WHERE id = ?', [$id]);
                }
            });
            anotar(($viejo ? 'Cambió' : 'Creó') . " el horario $nombre: " . resumen_horario($dias) . ", tolerancia $tol min, comida $com min");
            avisar($viejo ? 'Horario guardado. Aplica desde hoy; los días anteriores no cambian.' : 'Horario creado. Ahora asígnalo a tus empleados.');
        }
    } elseif ($accion === 'asignar') {
        $desde = texto($_POST, 'desde', 10);
        $quien = texto($_POST, 'quien', 90);
        if (($id && !$viejo) || !fecha_valida($desde) || $desde > $hoy || $desde < sumar_dias($hoy, -60)) {
            avisar('Revisa el horario y la fecha: hoy o hasta 60 días atrás.', 'mal');
        } else {
            $n = 0;
            transaccion(static function () use ($EMP, $actuales, $id, $desde, $quien, &$n): void {
                foreach ($actuales() as $x) {
                    if ($quien === 'todos' || ($quien === 'sin' && !$x['horario']) || $quien === 'a:' . $x['area']) {
                        asignar_horario((int) $EMP['id'], (int) $x['id'], $id ?: null, $desde);
                        $n++;
                    }
                }
            });
            anotar("Asignó el horario {$viejo['nombre']} a $n empleados desde el " . date('d/m/Y', strtotime($desde)));
            avisar($n ? "Horario asignado a $n empleados." : 'No había empleados en esa opción.', $n ? 'ok' : 'mal');
        }
    } elseif ($accion === 'quitar' && $viejo) {
        if (in_array($id, array_column($actuales(), 'horario'), true)) {
            avisar('Hay empleados con ese horario. Primero asígnales otro.', 'mal');
        } else {
            consulta('UPDATE horarios SET activo = 0 WHERE id = ?', [$id]);
            anotar('Quitó el horario ' . $viejo['nombre']);
            avisar('Horario quitado.');
        }
    } elseif ($accion === 'festivo') {
        $f = texto($_POST, 'fecha', 10);
        $nombre = texto($_POST, 'nombre', 80);
        if (!fecha_valida($f) || $nombre === '') {
            avisar('Escribe la fecha y el nombre del día.', 'mal');
        } else {
            consulta('REPLACE INTO festivos (empresa_id, fecha, nombre) VALUES (?, ?, ?)', [$EMP['id'], $f, $nombre]);
            anotar('Agregó el día no laborable ' . date('d/m/Y', strtotime($f)) . ": $nombre");
            avisar('Día agregado.');
        }
    } elseif ($accion === 'borrar_festivo') {
        consulta('DELETE FROM festivos WHERE empresa_id = ? AND fecha = ?', [$EMP['id'], $f = texto($_POST, 'fecha', 10)]);
        anotar("Quitó el día no laborable $f");
        avisar('Día quitado.');
    }
    ir($aqui);
}
$hs = consulta('SELECT * FROM horarios WHERE empresa_id = ? AND activo = 1 ORDER BY nombre', [$EMP['id']])->fetchAll();
$gente = $actuales();
$cuantos = array_count_values(array_column($gente, 'horario'));
$ed = $H((int) texto($_GET, 'id', 10));
$dias = $ed ? json_decode($ed['dias'], true) : array_fill(1, 5, ['09:00', '18:00']);
$areas = array_values(array_unique(array_filter(array_column($gente, 'area'))));
sort($areas);
$grupos = ['sin' => 'Quienes no tienen horario (' . ($cuantos[0] ?? 0) . ')', 'todos' => 'Todos (' . count($gente) . ')'];
foreach ($areas as $a) {
    $grupos["a:$a"] = "Área: $a";
}
$ano = (int) substr($hoy, 0, 4);
$fs = [];
foreach (descansos_ley($ano) + descansos_ley($ano + 1) as $f => $n) {
    $fs[$f] = [$n, false];
}
foreach (consulta('SELECT * FROM festivos WHERE empresa_id = ?', [$EMP['id']]) as $f) {
    $fs[$f['fecha']] = [$f['nombre'], true];
}
$fs = array_filter($fs, static fn (string $f): bool => $f >= $hoy, ARRAY_FILTER_USE_KEY);
ksort($fs);
?>
<p class="nota">Con un horario asignado, el sistema marca retardos, salidas antes de tiempo, comidas largas y faltas. Quien no tiene horario sigue registrando igual, sin esas marcas.</p>
<?php if ($hs): ?><div class="tabla"><table><thead><tr><th>Horario</th><th>Días y horas</th><th>Tolerancia</th><th>Comida</th><th>Empleados</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($hs as $x): ?><tr><td><b><?= e($x['nombre']) ?></b></td><td><?= e(resumen_horario(json_decode($x['dias'], true))) ?></td><td><?= $x['tolerancia'] ?> min</td><td><?= $x['comida'] ? $x['comida'] . ' min' : 'No se revisa' ?></td><td><?= $cuantos[$x['id']] ?? 0 ?></td><td class="acciones"><a href="<?= $aqui ?>&amp;id=<?= $x['id'] ?>">Editar</a><?= boton('quitar', 'Quitar', ['id' => $x['id']], '¿Quitar el horario ' . $x['nombre'] . '?') ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php if (!$ed): ?><h2>Asignar horario</h2>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="asignar"><?= lista('id', 'Horario', array_column($hs, 'nombre', 'id') + [0 => 'Sin horario']) . lista('quien', 'A quién', $grupos) . campo('desde', 'Desde', $hoy, 'type="date" required max="' . $hoy . '" min="' . sumar_dias($hoy, -60) . '"', 'Los días anteriores no cambian.') ?><button>Asignar</button></form>
<p class="nota">Para una sola persona, elige su horario en Empleados → Editar.</p><?php endif; endif; ?>
<h2><?= $ed ? 'Editar ' . e($ed['nombre']) : 'Crear horario' ?></h2>
<form method="post" action="<?= $aqui ?>" class="caja"><?= token() ?><input type="hidden" name="accion" value="guardar"><input type="hidden" name="id" value="<?= $ed['id'] ?? 0 ?>">
<div class="ficha"><?= campo('nombre', 'Nombre', $ed['nombre'] ?? '', 'required maxlength="60" placeholder="Oficina"') . campo('tolerancia', 'Tolerancia (minutos)', $ed['tolerancia'] ?? 10, 'type="number" min="0" max="60" required', 'Después de esto cuenta como retardo.') . campo('comida', 'Tiempo de comida (minutos)', $ed['comida'] ?? 60, 'type="number" min="0" max="180" required', '0: no se revisa.') ?></div>
<div class="tabla"><table class="semana"><thead><tr><th>Día</th><th>Entrada</th><th>Salida</th></tr></thead><tbody><?php foreach (['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'] as $i => $d): $n = $i + 1; ?><tr><td><?= $d ?></td><td><input type="time" name="e<?= $n ?>" aria-label="Entrada <?= $d ?>" value="<?= e($dias[$n][0] ?? '') ?>"></td><td><input type="time" name="s<?= $n ?>" aria-label="Salida <?= $d ?>" value="<?= e($dias[$n][1] ?? '') ?>"></td></tr><?php endforeach; ?></tbody></table></div>
<p class="nota">Deja vacío el día de descanso. Si la salida es menor que la entrada, el turno termina al día siguiente.</p><button><?= $ed ? 'Guardar cambios' : 'Crear horario' ?></button><?php if ($ed): ?> <a class="boton suave" href="<?= $aqui ?>">Cancelar</a><?php endif; ?></form>
<?php if (!$ed): ?><h2>Días no laborables</h2>
<p class="nota">Los descansos obligatorios de ley ya están incluidos. Agrega los que da tu empresa, como Viernes Santo.</p>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="festivo"><?= campo('fecha', 'Fecha', '', 'type="date" required') . campo('nombre', 'Nombre', '', 'required maxlength="80"') ?><button>Agregar día</button></form>
<div class="tabla"><table><thead><tr><th>Fecha</th><th>Día</th><th></th></tr></thead><tbody><?php foreach ($fs as $f => [$n, $propio]): ?><tr><td><?= e(DIAS[(int) date('N', strtotime($f))] . ' ' . date('d/m/Y', strtotime($f))) ?></td><td><?= e($n) ?></td><td><?= $propio ? boton('borrar_festivo', 'Quitar', ['fecha' => $f]) : '<span class="et gris">De ley</span>' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
