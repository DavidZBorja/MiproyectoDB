<?php
/** Solo para el administrador general: contratos, calendario de vencimientos y renovaciones. */
$id = (int) texto($_REQUEST, 'empresa', 10);
$x = $id ? consulta('SELECT * FROM empresas WHERE id = ?', [$id])->fetch() : null;
if ($accion !== '' && $x) {
    $ultimo = contrato_de($id);
    if ($accion === 'contacto') {
        $tel = (string) preg_replace('/\D/', '', texto($_POST, 'tel', 20));
        $correo = mb_strtolower(texto($_POST, 'correo', 190));
        if (($tel !== '' && (strlen($tel) < 10 || strlen($tel) > 13)) || ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL))) {
            avisar('Revisa el teléfono (10 dígitos) y el correo.', 'mal');
        } else {
            consulta('UPDATE empresas SET contacto = ?, contacto_tel = ?, contacto_correo = ? WHERE id = ?', [texto($_POST, 'contacto', 120), $tel, $correo, $id]);
            avisar('Contacto guardado.');
        }
    } elseif ($accion === 'renovar') {
        $plan = texto($_POST, 'plan', 10);
        $inicio = texto($_POST, 'inicio', 10);
        $sub = round((float) str_replace([',', '$', ' '], '', texto($_POST, 'subtotal', 15)), 2);
        if (!isset(PLANES[$plan]) || !fecha_valida($inicio) || $inicio < '2020-01-01' || $inicio > sumar_dias(hoy_mx(), 800) || $sub < 1 || $sub > 9999999) {
            avisar('Revisa el plan, la fecha de inicio y el costo.', 'mal');
        } elseif ($ultimo && $inicio <= $ultimo['fin']) {
            avisar('El periodo nuevo debe empezar después del ' . fecha_mx($ultimo['fin']) . ', cuando termina el actual.', 'mal');
        } else {
            $fin = fin_periodo($inicio, $plan);
            consulta('INSERT INTO contratos (empresa_id, plan, inicio, fin, subtotal, iva, usuario_id, creado) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())', [$id, $plan, $inicio, $fin, $sub, round($sub * IVA, 2), $U['id']]);
            // Sin empresa: el cliente no ve importes ni contratos en su bitácora
            bitacora(null, $U['usuario'], "Contrato $plan de {$x['nombre']}: " . fecha_mx($inicio) . ' al ' . fecha_mx($fin) . ', ' . dinero($sub) . ' más IVA');
            avisar('Contrato guardado: vigente hasta el ' . fecha_mx($fin) . '.');
        }
    } elseif ($accion === 'borrar' && $ultimo && (int) texto($_POST, 'id', 10) === (int) $ultimo['id']) {
        consulta('DELETE FROM contratos WHERE id = ?', [$ultimo['id']]);
        bitacora(null, $U['usuario'], "Borró el contrato de {$x['nombre']} del " . fecha_mx($ultimo['inicio']) . ' al ' . fecha_mx($ultimo['fin']));
        avisar('Se borró ese periodo.');
    }
    ir('/?p=contratos&empresa=' . $id);
}
$todas = empresas_con_contrato();
$activas = array_filter($todas, static fn (array $e): bool => (bool) $e['activa']);
$n = array_merge(['Por vencer' => 0, 'Vencido' => 0, 'Vigente' => 0, 'Sin contrato' => 0], array_count_values(array_column($activas, 'situacion')));
$chip = static fn (string $s): string => '<span class="et ' . ['Vigente' => 'verde', 'Por vencer' => 'ambar', 'Vencido' => 'rojo', 'Sin contrato' => 'gris'][$s] . '">' . $s . '</span>';
if ($x):
    $c = contrato_de($id);
    [$s, $dias] = situacion_contrato($c);
    $historia = consulta('SELECT * FROM contratos WHERE empresa_id = ? ORDER BY fin DESC', [$id])->fetchAll();
    $hola = 'Hola' . ($x['contacto'] !== '' ? ' ' . $x['contacto'] : '');
    $msj = !$c ? '' : "$hola, te escribo de BoranOS.py. El contrato " . mb_strtolower(PLANES[$c['plan']]) . " del control de asistencia de {$x['nombre']} " . ($dias < 0 ? 'venció' : 'vence') . ' el ' . fecha_mx($c['fin']) . '. La renovación es de ' . dinero($c['subtotal']) . ' más IVA (' . dinero($c['iva']) . '), total ' . dinero($c['subtotal'] + $c['iva']) . '. ¿Lo renovamos?';
    $tel = strlen($x['contacto_tel']) === 10 ? '52' . $x['contacto_tel'] : $x['contacto_tel']; ?>
<p><a href="/?p=contratos">← Todos los contratos</a></p>
<section class="caja"><h2><?= e($x['nombre']) ?></h2><p><?= $chip($s) ?><?php if ($c): ?> <?= e(PLANES[$c['plan']]) ?>, del <?= fecha_mx($c['inicio']) ?> al <b><?= fecha_mx($c['fin']) ?></b> (<?= plazo($dias) ?>)<?php endif; ?></p>
<?php if ($c): ?><p>Costo <?= dinero($c['subtotal']) ?> + IVA <?= dinero($c['iva']) ?> = <b><?= dinero($c['subtotal'] + $c['iva']) ?></b></p>
<p><?php if ($tel !== ''): ?><a class="boton suave" target="_blank" rel="noopener noreferrer" href="https://wa.me/<?= e($tel) ?>?text=<?= e(rawurlencode($msj)) ?>">Avisar por WhatsApp</a> <?php endif; ?><?php if ($x['contacto_correo'] !== ''): ?><a class="boton suave" href="mailto:<?= e(str_replace('%40', '@', rawurlencode($x['contacto_correo']))) ?>?subject=<?= e(rawurlencode('Renovación del control de asistencia de ' . $x['nombre'])) ?>&amp;body=<?= e(rawurlencode($msj)) ?>">Avisar por correo</a> <?php endif; ?><a class="boton suave" href="/calendario.php?empresa=<?= $id ?>">Agregar a mi calendario</a></p><?php endif; ?></section>
<h2><?= $c ? 'Renovar' : 'Registrar contrato' ?></h2>
<form method="post" class="ficha caja" data-iva="<?= IVA ?>"><?= token() ?><input type="hidden" name="accion" value="renovar"><input type="hidden" name="empresa" value="<?= $id ?>"><?= lista('plan', 'Plan', PLANES, $c['plan'] ?? 'anual') . campo('inicio', 'Empieza', $c ? sumar_dias($c['fin'], 1) : hoy_mx(), 'type="date" required') . campo('subtotal', 'Costo sin IVA', number_format((float) ($c['subtotal'] ?? PRECIO_BASE), 2, '.', ''), 'type="number" min="1" max="9999999" step="0.01" required') ?><p class="nota" data-total></p><button><?= $c ? 'Renovar contrato' : 'Guardar contrato' ?></button></form>
<h2>Contacto para la renovación</h2>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="contacto"><input type="hidden" name="empresa" value="<?= $id ?>"><?= campo('contacto', 'Nombre', $x['contacto'], 'maxlength="120"') . campo('tel', 'WhatsApp', $x['contacto_tel'], 'type="tel" maxlength="20" placeholder="5512345678"') . campo('correo', 'Correo', $x['contacto_correo'], 'type="email" maxlength="190"') ?><button>Guardar contacto</button></form>
<?php if ($historia): ?><h2>Historial</h2><div class="tabla"><table><thead><tr><th>Plan</th><th>Empieza</th><th>Termina</th><th>Costo</th><th>IVA</th><th>Total</th><th></th></tr></thead><tbody><?php foreach ($historia as $i => $h): ?><tr><td><?= e(PLANES[$h['plan']]) ?></td><td><?= fecha_mx($h['inicio']) ?></td><td><?= fecha_mx($h['fin']) ?></td><td><?= dinero($h['subtotal']) ?></td><td><?= dinero($h['iva']) ?></td><td><?= dinero($h['subtotal'] + $h['iva']) ?></td><td><?= $i === 0 ? boton('borrar', 'Borrar', ['id' => $h['id'], 'empresa' => $id], '¿Borrar este periodo? Úsalo solo si lo capturaste mal.') : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php else:
    $mes = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', texto($_GET, 'mes', 7)) ? $_GET['mes'] : substr(hoy_mx(), 0, 7);
    $uno = $mes . '-01';
    $vencen = [];
    foreach ($activas as $e) {
        if ($e['contrato'] && str_starts_with($e['contrato']['fin'], $mes)) {
            $vencen[$e['contrato']['fin']][] = $e;
        }
    }
    $nombres = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $dia = sumar_dias($uno, 1 - (int) date('N', strtotime($uno))); ?>
<p class="nota">Solo tú ves esta sección. Se avisa 30 días antes en los contratos anuales y 7 días antes en los mensuales. Cuando un contrato vence, el sistema no se apaga solo: tú decides si suspendes a la empresa.</p>
<div class="cifras"><?php foreach ($n as $k => $v): ?><div><span><?= $k ?></span><b><?= $v ?></b></div><?php endforeach; ?></div>
<?php if ($todas): ?><div class="tabla"><table><thead><tr><th>Empresa</th><th>Estado</th><th>Plan</th><th>Termina</th><th>Costo</th><th>IVA</th><th>Total</th><th></th></tr></thead><tbody>
<?php foreach ($todas as $e): $c = $e['contrato']; ?><tr<?= $e['activa'] ? '' : ' class="anulada"' ?>><td><b><?= e($e['nombre']) ?></b><?= $e['activa'] ? '' : ' <span class="et gris">Suspendida</span>' ?></td><td><?= $chip($e['situacion']) ?></td><td><?= $c ? e(PLANES[$c['plan']]) : '—' ?></td><td class="junto"><?= $c ? fecha_mx($c['fin']) . '<br><span class="nota">' . plazo($e['dias']) . '</span>' : '—' ?></td><td><?= $c ? dinero($c['subtotal']) : '—' ?></td><td><?= $c ? dinero($c['iva']) : '—' ?></td><td><?= $c ? dinero($c['subtotal'] + $c['iva']) : '—' ?></td><td><a class="junto" href="/?p=contratos&amp;empresa=<?= $e['id'] ?>"><?= $c ? 'Ver o renovar' : 'Registrar contrato' ?></a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<h2>Calendario de vencimientos</h2>
<div class="filtros"><a class="boton suave" href="/?p=contratos&amp;mes=<?= date('Y-m', strtotime($uno . ' -1 month')) ?>">Anterior</a><b class="mes"><?= $nombres[(int) substr($mes, 5) - 1] . ' ' . substr($mes, 0, 4) ?></b><a class="boton suave" href="/?p=contratos&amp;mes=<?= date('Y-m', strtotime($uno . ' +1 month')) ?>">Siguiente</a><a class="boton suave" href="/calendario.php">Llevar todo a mi calendario</a></div>
<div class="tabla"><table class="calendario"><thead><tr><?php foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $d): ?><th><?= $d ?></th><?php endforeach; ?></tr></thead><tbody>
<?php do { ?><tr><?php for ($i = 0; $i < 7; $i++, $dia = sumar_dias($dia, 1)): ?><td class="<?= str_starts_with($dia, $mes) ? '' : 'fuera' ?><?= $dia === hoy_mx() ? ' hoy' : '' ?>"><span><?= (int) substr($dia, 8) ?></span><?php foreach ($vencen[$dia] ?? [] as $e): ?><a class="et <?= ['Vigente' => 'verde', 'Por vencer' => 'ambar', 'Vencido' => 'rojo'][$e['situacion']] ?>" href="/?p=contratos&amp;empresa=<?= $e['id'] ?>"><?= e($e['nombre']) ?></a><?php endforeach; ?></td><?php endfor; ?></tr><?php } while (str_starts_with($dia, $mes)); ?></tbody></table></div>
<?php endif; ?>
