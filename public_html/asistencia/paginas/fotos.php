<?php
$hoy = local(time(), $EMP['zona'], 'Y-m-d');
$fecha = fecha_valida(texto($_GET, 'fecha', 10)) ? $_GET['fecha'] : $hoy;
$soloPin = texto($_GET, 'ver', 5) === 'pin';
$v = [$EMP['id'], a_utc($fecha . ' 00:00:00', $EMP['zona']), a_utc(sumar_dias($fecha, 1) . ' 00:00:00', $EMP['zona'])];
if ($AREA !== '') {
    $v[] = $AREA;
}
$cs = consulta("SELECT c.*, e.nombre, e.numero FROM checadas c JOIN empleados e ON e.id = c.empleado_id WHERE c.empresa_id = ? AND c.momento >= ? AND c.momento < ? AND c.origen = 'personal' AND c.anulada IS NULL" . ($AREA === '' ? '' : ' AND e.area = ?') . ($soloPin ? " AND c.falla <> ''" : '') . ' ORDER BY c.momento DESC, c.id DESC LIMIT 400', $v)->fetchAll();
?>
<p class="nota">Checadas hechas desde el celular o la computadora de cada empleado. El sistema no reconoce rostros: revisa aquí que la persona de la foto corresponda. Las fotos se borran a los <?= e($EMP['fotos_dias']) ?> días.</p>
<form class="filtros"><input type="hidden" name="p" value="fotos"><?= campo('fecha', 'Fecha', $fecha, 'type="date"') . lista('ver', 'Mostrar', ['' => 'Todas', 'pin' => 'Solo las hechas con PIN'], $soloPin ? 'pin' : '') ?><button>Ver</button></form>
<?php if (!$cs): ?><p class="vacio">No hay checadas de este tipo en esa fecha.</p><?php endif; ?>
<div class="galeria"><?php foreach ($cs as $c): ?><article class="caja">
<?php if (ruta_foto($c)): ?><a href="/foto.php?id=<?= $c['id'] ?>" target="_blank"><img loading="lazy" src="/foto.php?id=<?= $c['id'] ?>" alt="Foto de <?= e($c['nombre']) ?>"></a><?php else: ?><div class="sin-foto"><?= $c['foto'] ? 'Foto borrada' : 'Sin foto' ?></div><?php endif; ?>
<p><a href="/?p=dia&amp;id=<?= $c['empleado_id'] ?>&amp;fecha=<?= e($fecha) ?>"><?= e($c['nombre']) ?></a><br><?= e(TIPOS[$c['tipo']]) ?>, <?= e(local($c['momento'], $EMP['zona'], 'H:i')) ?></p>
<p><?php $sinFoto = ['foto' => 0] + $c; echo evidencia($sinFoto, $EMP); ?></p></article><?php endforeach; ?></div>
