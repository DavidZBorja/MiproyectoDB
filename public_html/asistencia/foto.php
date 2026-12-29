<?php
/** Entrega una foto solo a quien puede ver a ese empleado. */
declare(strict_types=1);
require __DIR__ . '/includes/panel.php';
session_write_close();
$c = $EMP && !$U['cambiar_clave'] ? consulta('SELECT id, empresa_id, empleado_id, momento, foto FROM checadas WHERE id = ? AND empresa_id = ?', [(int) texto($_GET, 'id', 20), $EMP['id']])->fetch() : false;
$f = $c && empleados(false, (int) $c['empleado_id']) ? ruta_foto($c) : null;
if (!$f) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($f));
header('Cache-Control: private, max-age=3600');
header('Content-Disposition: inline; filename="checada-' . $c['id'] . '.jpg"');
readfile($f);
