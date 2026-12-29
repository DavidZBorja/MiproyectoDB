<?php
/** Portal del empleado: consulta sus registros, pide correcciones y checa si hace teletrabajo. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/plantilla.php';
require __DIR__ . '/includes/persona.php';
iniciar_sesion('mi_jornada');
$codigo = mb_strtolower(texto($_GET, 'e', 30));
$aqui = '/mi.php?e=' . rawurlencode($codigo);
$EMP = empresa_por_codigo($codigo);
if (!$EMP) {
    http_response_code(404);
    cabeza('Enlace incompleto', 'acceso');
    echo '<main class="tarjeta"><h1>Enlace incompleto</h1><p>Pide a tu empresa el enlace para registrar tu asistencia.</p></main>';
    pie();
    exit;
}
$yo = persona_actual($EMP);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$valido = $post && csrf_valido($_POST['csrf'] ?? null);
if (!$yo) {
    $error = '';
    if ($post) {
        $r = $valido ? identificar((int) $EMP['id'], (int) texto($_POST, 'numero', 9), texto($_POST, 'pin', 6), 'portal') : 'La página caducó. Intenta de nuevo.';
        if (is_array($r)) {
            session_regenerate_id(true);
            $_SESSION = ['visto' => time(), 'csrf' => bin2hex(random_bytes(32)), 'emp' => (int) $r['id'], 'emp_visto' => time(), 'marca' => hash('sha256', $r['pin_hash'])];
            if (texto($_POST, 'recordar', 1) === '1') {
                vincular_equipo($r);
            }
            ir($aqui);
        }
        $error = $r;
    }
    pantalla_acceso('Registra tu asistencia', $error, [
        ['numero', 'Tu número de empleado', 'inputmode="numeric" autocomplete="username" maxlength="9" pattern="[0-9]+"'],
        ['pin', 'Tu PIN de 6 dígitos', 'type="password" inputmode="numeric" autocomplete="current-password" maxlength="6" pattern="[0-9]{6}"'],
    ], 'Entrar', 'Aquí registras tu asistencia y consultas tus horas.', $codigo, '<label class="marcar"><input type="checkbox" name="recordar" value="1" checked> Este equipo es mío: no pedir el PIN cada vez</label>', $EMP);
}
$z = $EMP['zona'];
$hoy = local(time(), $z, 'Y-m-d');
$puede = puede_checar($yo, $EMP);
if ($post) {
    $accion = texto($_POST, 'accion', 20);
    if (!$valido) {
        avisar('La página caducó. Intenta de nuevo.', 'mal');
    } elseif ($accion === 'salir') {
        if ($yo['equipo_id']) {
            consulta('UPDATE equipos SET activo = 0 WHERE id = ?', [$yo['equipo_id']]);
            cookie_equipo('');
        }
        cerrar_sesion();
    } elseif ($accion === 'aceptar') {
        consulta('UPDATE empleados SET acepto = UTC_TIMESTAMP() WHERE id = ? AND acepto IS NULL', [$yo['id']]);
        bitacora((int) $EMP['id'], 'empleado ' . $yo['numero'], 'Aceptó el uso de foto y ubicación al checar');
    } elseif ($accion === 'vacaciones') {
        $d = texto($_POST, 'desde', 10);
        $n = (int) consulta("SELECT COUNT(*) FROM vacaciones WHERE empleado_id = ? AND estado = 'pendiente'", [$yo['id']])->fetchColumn();
        $error = $d < $hoy || $d > sumar_dias($hoy, 400) ? 'Elige fechas a partir de hoy.' : ($n >= 5 ? 'Ya tienes 5 solicitudes pendientes. Espera a que las respondan.' : guardar_vacaciones($EMP, $yo, $d, texto($_POST, 'hasta', 10), texto($_POST, 'nota', 300), 'pendiente'));
        avisar($error ?: 'Vacaciones solicitadas. Aquí mismo verás la respuesta.', $error ? 'mal' : 'ok');
    } elseif ($accion === 'retirar') {
        consulta("UPDATE vacaciones SET estado = 'cancelada', resuelta = UTC_TIMESTAMP() WHERE id = ? AND empleado_id = ? AND estado = 'pendiente'", [(int) texto($_POST, 'id', 10), $yo['id']]);
        avisar('Solicitud retirada.');
    } elseif ($accion === 'pedir' || $accion === 'incidencia') {
        $tipo = $accion === 'pedir' ? 'correccion' : texto($_POST, 'tipo', 20);
        $f = texto($_POST, 'fecha', 10);
        $det = texto($_POST, 'detalle', 500);
        $n = (int) consulta("SELECT COUNT(*) FROM solicitudes WHERE empleado_id = ? AND estado = 'pendiente'", [$yo['id']])->fetchColumn();
        if (!fecha_valida($f) || $f > ($accion === 'pedir' ? $hoy : sumar_dias($hoy, 30)) || $f < sumar_dias($hoy, -60) || mb_strlen($det) < 10 || ($accion === 'incidencia' && !isset(INCIDENCIAS[$tipo]))) {
            avisar('Revisa la fecha y explica qué pasó, con al menos 10 letras.', 'mal');
        } elseif ($n >= 10) {
            avisar('Ya tienes 10 solicitudes pendientes. Espera a que las respondan.', 'mal');
        } else {
            consulta('INSERT INTO solicitudes (empresa_id, empleado_id, tipo, fecha, detalle, creada) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())', [$EMP['id'], $yo['id'], $tipo, $f, $det]);
            avisar($accion === 'pedir' ? 'Solicitud enviada.' : 'Incidencia enviada. Aquí mismo verás la respuesta.');
        }
    }
    ir($aqui);
}
$mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', texto($_GET, 'mes', 7)) ? $_GET['mes'] : substr($hoy, 0, 7);
$ts = $faltas = [];
$reglas = reglas($EMP, (int) $yo['id']);
foreach (asistencia($EMP, [$yo], $mes . '-01', date('Y-m-t', strtotime($mes . '-01')), $reglas) as $x) {
    $ts = array_reverse($x['turnos']);
    $faltas = $x['faltas'];
}
$in = [];
foreach (consulta("SELECT tipo, fecha, estado FROM solicitudes WHERE empleado_id = ? AND estado = 'aceptada'", [$yo['id']]) as $s) {
    $in[$s['fecha']][] = $s;
}
$saldo = saldo_vacaciones($yo, $hoy);
$vs = consulta('SELECT * FROM vacaciones WHERE empleado_id = ? ORDER BY id DESC LIMIT 10', [$yo['id']])->fetchAll();
$ss = consulta('SELECT * FROM solicitudes WHERE empleado_id = ? ORDER BY id DESC LIMIT 20', [$yo['id']])->fetchAll();
$u = ultima_checada((int) $yo['id']);
// Turno de hoy, o el de anoche si sigue abierto
$dia = null;
foreach (asistencia($EMP, [$yo], sumar_dias($hoy, -1), $hoy, $reglas) as $x) {
    $f = end($x['turnos']);
    $dia = $f && ($f['fecha'] === $hoy || in_array($f['estado'], ['Trabajando', 'En comida'], true)) ? $f : null;
}
$hora = static fn (?int $m): string => $m === null ? '—' : local($m, $z, 'H:i');
$pasos = [['Entrada', $hora($dia['entrada'] ?? null)]];
foreach (array_merge($dia['descansos'] ?? [], ($dia['pausa'] ?? null) !== null ? [[$dia['pausa'], null]] : []) ?: [[null, null]] as [$a, $b]) {
    array_push($pasos, ['Salida a comer', $hora($a)], ['Regreso de comer', $hora($b)]);
}
$pasos[] = ['Fin de jornada', $hora($dia['salida'] ?? null)];
$lleva = null;
if ($dia && $dia['entrada'] !== null && $dia['salida'] === null) {
    $lleva = intdiv(($dia['pausa'] ?? time()) - $dia['entrada'] - array_sum(array_map(static fn (array $d): int => $d[1] - $d[0], $dia['descansos'])), 60);
}
$situacion = match ($dia['estado'] ?? '') {
    'Trabajando' => 'Conectado desde las ' . $hora($dia['entrada']) . '. Llevas ' . hm($lleva) . ' horas trabajadas.',
    'En comida' => 'En comida desde las ' . $hora($dia['pausa']) . '. Llevas ' . hm($lleva) . ' horas trabajadas.',
    '' => 'Todavía no registras tu entrada de hoy.',
    default => $dia['min'] === null ? 'Tu registro de hoy está incompleto.' : 'Terminaste a las ' . $hora($dia['salida']) . '. Trabajaste ' . hm($dia['min']) . ' horas.',
};
$fd = $dia['fecha'] ?? $hoy;
$horario = horario_de($reglas, (int) $yo['id'], $fd);
$porque = descansa($reglas, (int) $yo['id'], $fd);
$miHorario = $porque ? ['Vacaciones' => 'Hoy estás de vacaciones.', 'Festivo' => 'Hoy es día festivo: ' . festivo($reglas, $fd) . '.', 'Descanso' => 'Hoy es tu día de descanso.'][$porque] : ($horario ? 'Tu horario: ' . implode(' a ', $horario['dias'][(int) date('N', strtotime($fd))]) . '.' : '');
cabeza('Mi asistencia', 'app', $codigo, $EMP); ?>
<header class="barra"><?= marca_html($EMP) ?><div class="yo"><?= e($yo['nombre']) ?><?= boton('salir', 'Salir') ?></div></header>
<main class="panel angosto"><h1>Mi asistencia</h1><?php avisos(); ?>
<section class="caja"><h2>Mi día · <?= e(date('d/m/Y', strtotime($dia['fecha'] ?? $hoy))) ?></h2><?php if ($miHorario !== ''): ?><p><?= e($miHorario) ?><?= $dia ? chips_horario($dia, $in[$fd] ?? []) : '' ?></p><?php endif; ?><div class="pasos"><?php foreach ($pasos as [$n, $h]): ?><div<?= $h === '—' ? '' : ' class="hecho"' ?>><span><?= e($n) ?></span><b><?= e($h) ?></b></div><?php endforeach; ?></div><p><?= e($situacion) ?></p></section>
<section class="caja" id="instalar" hidden><h2>Instala la app</h2><p id="instalar-texto">Ábrela directo desde tu pantalla de inicio, sin buscar el enlace.</p><button type="button" id="instalar-boton" hidden>Instalar</button></section>
<?php if ($puede && !$yo['acepto']): ?><section class="caja"><h2>Antes de empezar</h2>
<p>Al registrar tu asistencia, <b><?= e($EMP['razon_social'] ?: $EMP['nombre']) ?></b> guardará:</p>
<ul><li><b>Una foto tuya</b>, solo en ese momento. No se usa reconocimiento facial y se borra a los <?= e($EMP['fotos_dias']) ?> días.</li><li><b>Tu ubicación</b>, solo en ese momento. No se te sigue durante el día.</li><li><b>La fecha y la hora</b> de cada registro.</li></ul>
<p>La ven Recursos Humanos o Nómina y los administradores de tu empresa. Pídele a tu empresa su aviso de privacidad completo.</p><?= boton('aceptar', 'Entiendo y acepto', [], '', 'grande') ?></section>
<?php elseif ($puede): ?><section class="caja" id="checar" data-empresa="<?= e($codigo) ?>">
<div id="c-elegir"><h2>Registrar ahora</h2><p><?= $u ? 'Último registro: ' . e(TIPOS[$u['tipo']] . ', ' . local($u['momento'], $z)) : 'Todavía no tienes registros.' ?></p>
<div class="acciones"><?php foreach (siguientes($u, time()) as $t): ?><button type="button" class="grande" data-tipo="<?= $t ?>"><?= e(BOTONES[$t]) ?></button><?php endforeach; ?></div>
<p class="nota">Te pediremos permiso para usar la cámara y tu ubicación exacta.</p></div>
<div id="c-captura" hidden><h2 id="c-titulo"></h2>
<div class="visor"><video id="c-video" playsinline muted autoplay></video><p id="c-camara" role="status">Abriendo la cámara…</p></div>
<p id="c-ubicacion" role="status">Buscando tu ubicación…</p>
<div id="c-ayuda" class="aviso ambar" hidden></div>
<label id="c-pin-caja" hidden>Tu PIN de 6 dígitos<input id="c-pin" type="password" inputmode="numeric" maxlength="6" autocomplete="off"></label>
<div class="acciones"><button type="button" class="grande" id="c-enviar" disabled>Tomar foto y registrar</button><button type="button" class="suave" id="c-reintentar" hidden>Reintentar permisos</button><button type="button" class="suave" id="c-cancelar">Cancelar</button></div></div>
<div id="c-listo" hidden role="status"><p class="listo" id="c-listo-tipo"></p><p class="listo-hora" id="c-listo-hora"></p><p id="c-listo-nota"></p><a class="boton" href="<?= e($aqui) ?>">Aceptar</a> <a class="boton suave" href="<?= e($aqui) ?>&amp;avisar=1#incidencia">Notificar una incidencia</a></div>
<p id="c-error" class="aviso mal" role="alert" hidden></p></section>
<?php else: ?><p class="aviso ambar">Tu empresa pide que registres tu entrada y salida en el kiosco. Aquí puedes consultar tus horas.</p><?php endif; ?>
<details class="caja" id="incidencia"<?= isset($_GET['avisar']) ? ' open' : '' ?>><summary class="boton suave">Notificar una incidencia</summary>
<p>¿Llegaste tarde o tuviste un contratiempo? Explica qué pasó. Lo verán Recursos Humanos o Nómina y los administradores.</p>
<form method="post" class="ficha"><?= token() ?><input type="hidden" name="accion" value="incidencia"><?= lista('tipo', 'Qué pasó', INCIDENCIAS) . campo('fecha', 'Día', $hoy, 'type="date" required min="' . sumar_dias($hoy, -60) . '" max="' . sumar_dias($hoy, 30) . '"') ?><label>Motivo<textarea name="detalle" rows="3" required minlength="10" maxlength="500" placeholder="Hubo un accidente en Periférico y llegué 20 minutos tarde"></textarea></label><button>Enviar incidencia</button></form></details>
<h2>Mis registros</h2>
<form class="filtros"><input type="hidden" name="e" value="<?= e($codigo) ?>"><?= campo('mes', 'Mes', $mes, 'type="month"') ?><button>Ver</button></form>
<?php if (!$ts): ?><p class="vacio">No hay registros en este mes.</p><?php else: ?>
<p>Total: <b><?= hm(array_sum(array_column($ts, 'min'))) ?></b> horas, <?= hm(array_sum(array_column($ts, 'extra'))) ?> sobre tu jornada diaria.<?php if ($faltas): ?> Faltas: <b><?= count($faltas) ?></b> (<?= e(implode(', ', array_map(static fn (string $f): string => date('d/m', strtotime($f)) . (justificada($in[$f] ?? [], 'falta') ? ' justificada' : ''), $faltas))) ?>).<?php endif; ?></p>
<div class="tabla"><table><thead><tr><th>Fecha</th><th>Entrada</th><th>Salida</th><th>Comida</th><th>Horas</th><th>Estado</th></tr></thead><tbody><?php foreach ($ts as $t): ?><tr><td><?= e(date('d/m/Y', strtotime($t['fecha']))) ?></td><td><?= $t['entrada'] ? e(local($t['entrada'], $z, 'H:i')) : '—' ?></td><td><?= $t['salida'] ? e(local($t['salida'], $z, 'H:i')) : '—' ?></td><td class="junto"><?= e(comidas($t, $z)) ?></td><td><?= hm($t['min']) ?></td><td><?= etiqueta_estado($t['estado']) ?><?= $t['corregida'] ? ' <span class="et gris">Corregida</span>' : '' ?><?= chips_horario($t, $in[$t['fecha']] ?? []) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<h2>Mis vacaciones</h2>
<section class="caja"><?php if ($saldo): ?><p><?= $saldo['anos'] ? 'Te quedan <b>' . $saldo['saldo'] . '</b> de ' . $saldo['derecho'] . ' días de tu último año cumplido.' : 'El ' . date('d/m/Y', strtotime($saldo['proximo'])) . ' cumples un año y te tocan ' . $saldo['siguiente'] . ' días.' ?></p><?php endif; ?>
<?php foreach ($vs as $v): ?><p><?= chip_vacaciones($v['estado']) ?> <?= e(periodo($v)) ?><?= $v['respuesta'] !== '' ? '. ' . e($v['respuesta']) : '' ?> <?= $v['estado'] === 'pendiente' ? boton('retirar', 'Retirar', ['id' => $v['id']], '¿Retirar esta solicitud?') : '' ?></p><?php endforeach; ?>
<details><summary>Pedir vacaciones</summary><form method="post" class="ficha"><?= token() ?><input type="hidden" name="accion" value="vacaciones"><?= campo('desde', 'Primer día', '', 'type="date" required min="' . $hoy . '"') . campo('hasta', 'Último día', '', 'type="date" required min="' . $hoy . '"') . campo('nota', 'Comentario (opcional)', '', 'maxlength="300"') ?><button>Pedir vacaciones</button></form></details></section>
<h2>Pedir una corrección</h2>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="pedir"><?= campo('fecha', 'Día por corregir', $hoy, 'type="date" required max="' . $hoy . '" min="' . sumar_dias($hoy, -60) . '"') ?><label>¿Qué hay que corregir?<textarea name="detalle" rows="3" required minlength="10" maxlength="500" placeholder="Olvidé checar mi salida, fue a las 18:05"></textarea></label><button>Enviar solicitud</button></form>
<?php if ($ss): ?><h2>Mis incidencias y solicitudes</h2><?php endif; ?>
<?php foreach ($ss as $s): ?><article class="caja"><p><?= estado_solicitud($s) ?> <b><?= e(tipo_solicitud($s)) ?></b> · <?= e(date('d/m/Y', strtotime($s['fecha']))) ?></p><p><?= nl2br(e($s['detalle'])) ?></p><?= $s['respuesta'] !== '' ? '<p class="nota">Respuesta: ' . e($s['respuesta']) . '</p>' : '' ?></article><?php endforeach; ?>
</main>
<p class="firma">Sistema de BoranOS.py</p>
<?php pie('empleado');
