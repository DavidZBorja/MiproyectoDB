<?php
/** Vencimientos en formato .ics para Outlook, Google o el celular. Solo para el administrador general. */
declare(strict_types=1);
require __DIR__ . '/includes/panel.php';
if ($U['rol'] !== 'general' || $U['cambiar_clave']) {
    ir('/');
}
$id = (int) texto($_GET, 'empresa', 10);
$t = static fn (string $s): string => str_replace(["\\", ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $s);
$l = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//BoranOS.py//Asistencia//ES', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
foreach (empresas_con_contrato() as $x) {
    $c = $x['contrato'];
    if (!$c || !$x['activa'] || ($id && $id !== (int) $x['id'])) {
        continue;
    }
    array_push($l, 'BEGIN:VEVENT', 'UID:contrato-' . $c['id'] . '@asistencia.boranos-py.com', 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART;VALUE=DATE:' . str_replace('-', '', $c['fin']), 'DTEND;VALUE=DATE:' . str_replace('-', '', sumar_dias($c['fin'], 1)),
        'SUMMARY:' . $t('Vence ' . mb_strtolower(PLANES[$c['plan']]) . ': ' . $x['nombre']),
        'DESCRIPTION:' . $t(PLANES[$c['plan']] . '. Renovación: ' . dinero($c['subtotal']) . ' + IVA ' . dinero($c['iva']) . ' = ' . dinero($c['subtotal'] + $c['iva']) . ($x['contacto'] !== '' ? "\nContacto: {$x['contacto']} {$x['contacto_tel']}" : '')), 'TRANSP:TRANSPARENT');
    // A las 9:00 de la mañana, con los días de anticipación del plan, y un día antes
    foreach ([AVISO_DIAS[$c['plan']], 1] as $d) {
        array_push($l, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . $t('Por vencer: ' . $x['nombre']), 'TRIGGER:-P' . ($d - 1) . 'DT15H', 'END:VALARM');
    }
    $l[] = 'END:VEVENT';
}
$l[] = 'END:VCALENDAR';
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="vencimientos.ics"');
header('Cache-Control: no-store');
foreach ($l as $r) {
    // El formato pide renglones de 75 bytes como máximo
    while (strlen($r) > 74) {
        $p = mb_strcut($r, 0, 74);
        echo $p, "\r\n";
        $r = ' ' . substr($r, strlen($p));
    }
    echo $r, "\r\n";
}
