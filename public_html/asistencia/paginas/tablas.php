<?php
/** Tablas fiscales de todas las empresas. Solo el administrador general. */
$hoy = hoy_mx();
$ts = tablas_fiscales();
if ($accion === 'guardar') {
    $d = texto($_POST, 'desde', 10);
    $num = static function (mixed $v, float $max): ?float {
        $v = is_scalar($v) ? str_replace(['$', '%', ' '], '', (string) $v) : '';
        $v = preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $v) ? str_replace(',', '', $v) : $v;
        return preg_match('/^\d{1,8}(\.\d{1,4})?$/', $v) && (float) $v <= $max ? (float) $v : null;
    };
    $x = [];
    $mal = !fecha_valida($d) || $d < '2026-01-01' || $d > sumar_dias($hoy, 400) ? 'Revisa la fecha desde la que rige.' : (isset($ts[$d], $_POST['nueva']) ? 'Ya hay una tabla con esa fecha: ábrela en "Ver y editar".' : '');
    foreach (DATOS_TABLA as $k => $t) {
        $x[$k] = $num($_POST[$k] ?? '', 1000000);
        if ($mal === '' && ($x[$k] === null || (!$x[$k] && !in_array($k, ['sub', 'limite', 'seguro'], true)))) {
            $mal = "Revisa: $t.";
        }
    }
    foreach (RANGOS_CYV as $i => $t) {
        $x['cyv'][$i] = $num($_POST['cyv'][$i] ?? '', 20);
        $mal = $mal === '' && $x['cyv'][$i] === null ? "Revisa la cuota de cesantía y vejez: $t." : $mal;
    }
    foreach (ISR_2026 as $i => $_) {
        $f = [$num($_POST['li'][$i] ?? '', 9999999), $num($_POST['cf'][$i] ?? '', 9999999), $num($_POST['pc'][$i] ?? '', 50)];
        $x['isr'][$i] = $f;
        // Cada renglón debe continuar al anterior: su cuota es el impuesto acumulado, con centavos de redondeo
        if ($mal === '' && (in_array(null, $f, true) || ($i && ($f[0] <= $x['isr'][$i - 1][0] || $f[2] <= $x['isr'][$i - 1][2]
            || abs($f[1] - $x['isr'][$i - 1][1] - ($f[0] - $x['isr'][$i - 1][0]) * $x['isr'][$i - 1][2] / 100) > 1)))) {
            $mal = 'Revisa el renglón ' . ($i + 1) . ' de la tarifa de ISR: no continúa al anterior.';
        }
    }
    if ($mal !== '') {
        avisar("No se guardó. $mal", 'mal');
        // Se muestra otra vez lo escrito, para no capturarlo de nuevo
        array_walk_recursive($x, static function (&$v): void { $v ??= 0.0; });
        $escrito = $x + ['desde' => $d, 'revisada' => texto($_POST, 'revisada', 1) === '1'];
    } else {
        $rev = (int) (texto($_POST, 'revisada', 1) === '1');
        consulta('REPLACE INTO tablas_fiscales (desde, datos, revisada, actualizada) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$d, json_encode($x), $rev]);
        bitacora(null, $U['usuario'], 'Guardó las tablas fiscales del ' . fecha_mx($d) . ($rev ? ' (confirmadas)' : ''));
        avisar('Tablas guardadas. Aplican a las prenóminas abiertas de todas las empresas.');
        ir("/?p=tablas&desde=$d");
    }
}
$nueva = isset($escrito) ? isset($_POST['nueva']) : texto($_GET, 'nueva', 1) === '1';
$sel = texto($_GET, 'desde', 10);
$t = isset($escrito) ? $escrito : ($nueva ? end($ts) : ($ts[$sel] ?? tabla_vigente($hoy)));
$av = aviso_tabla(tabla_vigente($hoy), $hoy);
$in = static fn (string $n, float|int $v, string $e): string => '<input type="text" inputmode="decimal" maxlength="14" required name="' . $n . '" aria-label="' . e($e) . '" value="' . e(rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.')) . '">'; ?>
<p class="nota">Con estas cifras se estiman el ISR, el IMSS y el Infonavit de <b>todas las empresas</b>. Las que trae el sistema se tomaron de publicaciones especializadas: pídele a un contador que las compare con el Diario Oficial y márcalas como confirmadas.</p>
<?php if ($av): ?><p class="aviso ambar"><?= e($av) ?></p><?php endif; ?>
<ul class="nota"><li><b>Enero:</b> salario mínimo, subsidio, cuotas del IMSS y, si cambia, la tarifa de ISR.</li><li><b>Febrero:</b> UMA nueva y el subsidio que resulta de ella. Revisa también la UMI del Infonavit.</li></ul>
<div class="tabla"><table><thead><tr><th>Rige desde</th><th>UMA</th><th>Salario mínimo</th><th>Estado</th><th></th></tr></thead><tbody><?php foreach (array_reverse($ts) as $d => $x): ?><tr><td><?= fecha_mx($d) ?></td><td><?= dinero($x['uma']) ?></td><td><?= dinero($x['sm']) ?></td><td><?= $x['revisada'] ? '<span class="et verde">Confirmada</span>' : '<span class="et ambar">Por confirmar</span>' ?></td><td><a href="/?p=tablas&amp;desde=<?= $d ?>">Ver y editar</a></td></tr><?php endforeach; ?></tbody></table></div>
<p><a class="boton suave" href="/?p=tablas&amp;nueva=1">Agregar tabla nueva</a></p>
<h2><?= $nueva ? 'Tabla nueva, copiada de la última' : 'Tabla del ' . fecha_mx($t['desde']) ?></h2>
<form method="post" class="caja"><?= token() ?><input type="hidden" name="accion" value="guardar">
<div class="ficha"><?= $nueva ? '<input type="hidden" name="nueva" value="1">' . campo('desde', 'Rige desde', isset($escrito) ? $t['desde'] : '', 'type="date" required') : '<input type="hidden" name="desde" value="' . e($t['desde']) . '">' ?>
<?php foreach (DATOS_TABLA as $k => $n): ?><label><?= e($n) ?><?= $in($k, $t[$k], $n) ?></label><?php endforeach; ?></div>
<h3>Tarifa mensual de ISR</h3><div class="tabla"><table class="semana"><thead><tr><th>Límite inferior</th><th>Cuota fija</th><th>% sobre excedente</th></tr></thead><tbody><?php foreach ($t['isr'] as $i => $f): ?><tr><td><?= $in("li[$i]", $f[0], 'Límite inferior ' . ($i + 1)) ?></td><td><?= $in("cf[$i]", $f[1], 'Cuota fija ' . ($i + 1)) ?></td><td><?= $in("pc[$i]", $f[2], 'Porcentaje ' . ($i + 1)) ?></td></tr><?php endforeach; ?></tbody></table></div>
<h3>Cesantía y vejez, cuota de la empresa (%)</h3><div class="ficha"><?php foreach (RANGOS_CYV as $i => $n): ?><label><?= e($n) ?><?= $in("cyv[$i]", $t['cyv'][$i], $n) ?></label><?php endforeach; ?></div>
<?= lista('revisada', 'Estado', [0 => 'Por confirmar', 1 => 'Confirmada por un contador'], (int) ($t['revisada'] && (!$nueva || isset($escrito)))) ?>
<button>Guardar tabla</button></form>
