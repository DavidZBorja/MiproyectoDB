<?php
/** Cambia estado, notas o próximo contacto de un prospecto, o lo elimina. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
require dirname(__DIR__) . '/includes/mensajes.php';
iniciar_api();

$d = entrada_json();
$id = (int) ($d['id'] ?? 0);
if (!consulta('SELECT id FROM leads WHERE id = ?', [$id])->fetchColumn()) {
    fallar('Ese prospecto ya no existe.', 404);
}
if (($d['eliminar'] ?? false) === true) {
    consulta('DELETE FROM leads WHERE id = ?', [$id]);
    responder(['ok' => true]);
}

$cambios = [];
if (isset($d['estado'])) {
    if (!in_array($d['estado'], ESTADOS, true)) {
        fallar('Estado no válido.');
    }
    $cambios['estado'] = $d['estado'];
}
if (isset($d['notas'])) {
    $cambios['notas'] = texto($d, 'notas', 5000);
}
if (isset($d['proximo_contacto'])) {
    $f = texto($d, 'proximo_contacto', 10);
    $fecha = DateTime::createFromFormat('!Y-m-d', $f);
    if ($f !== '' && (!$fecha || $fecha->format('Y-m-d') !== $f)) {
        fallar('Fecha no válida.');
    }
    $cambios['proximo_contacto'] = $f === '' ? null : $f;
}
if (!$cambios) {
    fallar('No hay cambios que guardar.');
}
consulta('UPDATE leads SET ' . implode(', ', array_map(static fn ($c) => "$c = ?", array_keys($cambios))) . ' WHERE id = ?', [...array_values($cambios), $id]);
responder(['ok' => true, 'lead' => presentar(consulta('SELECT * FROM leads WHERE id = ?', [$id])->fetch(), ajuste('firma'))]);
