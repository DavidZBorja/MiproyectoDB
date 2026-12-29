<?php
if ($accion === 'resolver') {
    $s = consulta("SELECT * FROM solicitudes WHERE id = ? AND empresa_id = ? AND estado = 'pendiente'", [(int) texto($_POST, 'id', 10), $EMP['id']])->fetch();
    $estado = texto($_POST, 'estado', 10);
    $resp = texto($_POST, 'respuesta', 500);
    if ($s && in_array($estado, ['aceptada', 'rechazada'], true)) {
        $emp = empleado((int) $s['empleado_id']);
        if ($estado === 'rechazada' && mb_strlen($resp) < 5) {
            avisar('Explica al empleado por qué se rechaza.', 'mal');
        } else {
            consulta('UPDATE solicitudes SET estado = ?, respuesta = ?, resuelta = UTC_TIMESTAMP(), resuelta_por = ? WHERE id = ?', [$estado, $resp, $U['id'], $s['id']]);
            anotar("Solicitud $estado de {$emp['nombre']} por el " . date('d/m/Y', strtotime($s['fecha'])), $resp);
            avisar('Respuesta guardada.' . ($estado === 'aceptada' ? ' Revisa que las checadas de ese día ya estén corregidas.' : ''));
        }
    }
    ir('/?p=solicitudes');
}
$v = [$EMP['id']];
if (!$ADMIN) {
    $v[] = $U['area'];
}
$ss = consulta('SELECT s.*, e.nombre, e.numero, u.nombre AS quien FROM solicitudes s JOIN empleados e ON e.id = s.empleado_id LEFT JOIN usuarios u ON u.id = s.resuelta_por WHERE s.empresa_id = ?' . ($ADMIN ? '' : ' AND e.area = ?') . " ORDER BY s.estado = 'pendiente' DESC, s.id DESC LIMIT 200", $v)->fetchAll();
?>
<p class="nota">Aquí llegan las correcciones que piden los empleados desde su consulta. Primero corrige el día y después responde.</p>
<?php if (!$ss): ?><p class="vacio">No hay solicitudes.</p><?php endif; ?>
<?php foreach ($ss as $s): ?><article class="caja"><p><?= etiqueta_estado($s['estado']) ?> <b><?= e($s['nombre']) ?></b> · <?= e(date('d/m/Y', strtotime($s['fecha']))) ?> · enviada el <?= e(local($s['creada'], $EMP['zona'])) ?></p><p><?= nl2br(e($s['detalle'])) ?></p>
<?php if ($s['estado'] === 'pendiente'): ?><p><a href="/?p=dia&amp;id=<?= $s['empleado_id'] ?>&amp;fecha=<?= e($s['fecha']) ?>">Revisar las checadas de ese día</a></p>
<form method="post" class="ficha"><?= token() ?><input type="hidden" name="accion" value="resolver"><input type="hidden" name="id" value="<?= $s['id'] ?>"><?= campo('respuesta', 'Respuesta para el empleado', '', 'maxlength="500"') ?><button name="estado" value="aceptada">Aceptar</button><button class="suave" name="estado" value="rechazada">Rechazar</button></form>
<?php else: ?><p class="nota">Respondió <?= e($s['quien']) ?>: <?= e($s['respuesta'] ?: 'sin comentario') ?></p><?php endif; ?></article><?php endforeach; ?>
