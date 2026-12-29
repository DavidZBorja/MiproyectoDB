<?php
if ($accion === 'resolver') {
    $s = consulta("SELECT * FROM solicitudes WHERE id = ? AND empresa_id = ? AND estado = 'pendiente'", [(int) texto($_POST, 'id', 10), $EMP['id']])->fetch();
    $estado = texto($_POST, 'estado', 10);
    $resp = texto($_POST, 'respuesta', 500);
    if ($s && in_array($estado, ['aceptada', 'rechazada'], true)) {
        $emp = empleado((int) $s['empleado_id']);
        if ($estado === 'rechazada' && mb_strlen($resp) < 5) {
            avisar('Explica al empleado el motivo.', 'mal');
        } else {
            consulta('UPDATE solicitudes SET estado = ?, respuesta = ?, resuelta = UTC_TIMESTAMP(), resuelta_por = ? WHERE id = ?', [$estado, $resp, $U['id'], $s['id']]);
            anotar(($s['tipo'] === 'correccion' ? "Solicitud $estado" : 'Incidencia ' . ($estado === 'aceptada' ? 'justificada' : 'no justificada')) . " de {$emp['nombre']} por el " . date('d/m/Y', strtotime($s['fecha'])), $resp);
            avisar('Respuesta guardada.' . ($estado === 'aceptada' && $s['tipo'] === 'correccion' ? ' Revisa que las checadas de ese día ya estén corregidas.' : ''));
        }
    }
    ir('/?p=solicitudes');
}
$v = [$EMP['id']];
if ($AREA !== '') {
    $v[] = $AREA;
}
$ss = consulta('SELECT s.*, e.nombre, e.numero, u.nombre AS quien FROM solicitudes s JOIN empleados e ON e.id = s.empleado_id LEFT JOIN usuarios u ON u.id = s.resuelta_por WHERE s.empresa_id = ?' . ($AREA === '' ? '' : ' AND e.area = ?') . " ORDER BY s.estado = 'pendiente' DESC, s.id DESC LIMIT 200", $v)->fetchAll();
?>
<p class="nota">Aquí llegan los retardos y otras incidencias que avisan los empleados, y las correcciones que piden. Si es una corrección, primero corrige el día y después responde. Justificar una incidencia no cambia las horas registradas.</p>
<?php if (!$ss): ?><p class="vacio">No hay incidencias ni solicitudes.</p><?php endif; ?>
<?php foreach ($ss as $s): ?><article class="caja"><p><?= estado_solicitud($s) ?> <b><?= e($s['nombre']) ?></b> · <b><?= e(tipo_solicitud($s)) ?></b> · <?= e(date('d/m/Y', strtotime($s['fecha']))) ?> · enviada el <?= e(local($s['creada'], $EMP['zona'])) ?></p><p><?= nl2br(e($s['detalle'])) ?></p>
<?php if ($s['estado'] === 'pendiente'): ?><p><a href="/?p=dia&amp;id=<?= $s['empleado_id'] ?>&amp;fecha=<?= e($s['fecha']) ?>">Revisar las checadas de ese día</a></p>
<form method="post" class="ficha"><?= token() ?><input type="hidden" name="accion" value="resolver"><input type="hidden" name="id" value="<?= $s['id'] ?>"><?= campo('respuesta', 'Respuesta para el empleado', '', 'maxlength="500"') ?><button name="estado" value="aceptada"><?= $s['tipo'] === 'correccion' ? 'Aceptar' : 'Justificar' ?></button><button class="suave" name="estado" value="rechazada"><?= $s['tipo'] === 'correccion' ? 'Rechazar' : 'No justificar' ?></button></form>
<?php else: ?><p class="nota">Respondió <?= e($s['quien']) ?>: <?= e($s['respuesta'] ?: 'sin comentario') ?></p><?php endif; ?></article><?php endforeach; ?>
