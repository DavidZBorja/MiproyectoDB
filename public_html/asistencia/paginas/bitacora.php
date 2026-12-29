<?php
$pag = max(1, (int) texto($_GET, 'n', 6));
$bs = consulta('SELECT * FROM bitacora WHERE empresa_id = ? ORDER BY id DESC LIMIT 101 OFFSET ' . (($pag - 1) * 100), [$EMP['id']])->fetchAll();
?>
<p class="nota">Cada cambio queda registrado. Nadie puede editar ni borrar la bitácora desde el sistema.</p>
<div class="tabla"><table><thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Motivo</th></tr></thead><tbody><?php foreach (array_slice($bs, 0, 100) as $b): ?><tr><td><?= e(local($b['momento'], $EMP['zona'], 'd/m/Y H:i:s')) ?></td><td><?= e($b['usuario']) ?></td><td><?= e($b['accion']) ?></td><td><?= e($b['motivo']) ?></td></tr><?php endforeach; ?></tbody></table></div>
<p><?php if ($pag > 1): ?><a href="/?p=bitacora&amp;n=<?= $pag - 1 ?>">Más recientes</a> <?php endif; ?><?php if (count($bs) > 100): ?><a href="/?p=bitacora&amp;n=<?= $pag + 1 ?>">Anteriores</a><?php endif; ?></p>
