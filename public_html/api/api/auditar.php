<?php
/** Audita UN prospecto por llamada; el navegador va pidiendo uno tras otro. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
require dirname(__DIR__) . '/includes/auditor.php';
require dirname(__DIR__) . '/includes/mensajes.php';
iniciar_api();
@set_time_limit(45);

$id = (int) (entrada_json()['id'] ?? 0);
$l = consulta('SELECT * FROM leads WHERE id = ?', [$id])->fetch();
if (!$l) {
    fallar('Ese prospecto ya no existe.', 404);
}
guardar_auditoria($id, auditar_lead($l));
responder(['ok' => true, 'lead' => presentar(consulta('SELECT * FROM leads WHERE id = ?', [$id])->fetch(), ajuste('firma'))]);
