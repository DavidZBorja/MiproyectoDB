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
    pantalla_acceso($EMP['nombre'], $error, [
        ['numero', 'Tu número de empleado', 'inputmode="numeric" autocomplete="username" maxlength="9" pattern="[0-9]+"'],
        ['pin', 'Tu PIN de 6 dígitos', 'type="password" inputmode="numeric" autocomplete="current-password" maxlength="6" pattern="[0-9]{6}"'],
    ], 'Entrar', 'Aquí registras tu asistencia y consultas tus horas.', $codigo, '<label class="marcar"><input type="checkbox" name="recordar" value="1" checked> Este equipo es mío: no pedir el PIN cada vez</label>');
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
    } elseif ($accion === 'pedir') {
        $f = texto($_POST, 'fecha', 10);
        $det = texto($_POST, 'detalle', 500);
        $n = (int) consulta("SELECT COUNT(*) FROM solicitudes WHERE empleado_id = ? AND estado = 'pendiente'", [$yo['id']])->fetchColumn();
        if (!fecha_valida($f) || $f > $hoy || $f < sumar_dias($hoy, -60) || mb_strlen($det) < 10) {
            avisar('Elige una fecha de los últimos 60 días y explica qué hay que corregir.', 'mal');
        } elseif ($n >= 10) {
            avisar('Ya tienes 10 solicitudes pendientes. Espera a que las respondan.', 'mal');
        } else {
            consulta('INSERT INTO solicitudes (empresa_id, empleado_id, fecha, detalle, creada) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())', [$EMP['id'], $yo['id'], $f, $det]);
            avisar('Solicitud enviada.');
        }
    }
    ir($aqui);
}
$mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', texto($_GET, 'mes', 7)) ? $_GET['mes'] : substr($hoy, 0, 7);
$ts = [];
foreach (jornadas($EMP, [$yo], $mes . '-01', date('Y-m-t', strtotime($mes . '-01'))) as $x) {
    $ts = array_reverse($x);
}
$ss = consulta('SELECT * FROM solicitudes WHERE empleado_id = ? ORDER BY id DESC LIMIT 20', [$yo['id']])->fetchAll();
$u = ultima_checada((int) $yo['id']);
cabeza('Mi asistencia', 'app', $codigo); ?>
<header class="barra"><p class="marca"><?= e($EMP['nombre']) ?></p><div class="yo"><?= e($yo['nombre']) ?><?= boton('salir', 'Salir') ?></div></header>
<main class="panel angosto"><h1>Mi asistencia</h1><?php avisos(); ?>
<section class="caja" id="instalar" hidden><h2>Instala la app</h2><p id="instalar-texto">Ábrela directo desde tu pantalla de inicio, sin buscar el enlace.</p><button type="button" id="instalar-boton" hidden>Instalar</button></section>
<?php if ($puede && !$yo['acepto']): ?><section class="caja"><h2>Antes de empezar</h2>
<p>Al registrar tu asistencia, <b><?= e($EMP['razon_social'] ?: $EMP['nombre']) ?></b> guardará:</p>
<ul><li><b>Una foto tuya</b>, solo en ese momento. No se usa reconocimiento facial y se borra a los <?= e($EMP['fotos_dias']) ?> días.</li><li><b>Tu ubicación</b>, solo en ese momento. No se te sigue durante el día.</li><li><b>La fecha y la hora</b> de cada registro.</li></ul>
<p>La ven tu supervisor y los administradores de tu empresa. Pídele a tu empresa su aviso de privacidad completo.</p><?= boton('aceptar', 'Entiendo y acepto', [], '', 'grande') ?></section>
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
<div id="c-listo" hidden role="status"><p class="listo" id="c-listo-tipo"></p><p class="listo-hora" id="c-listo-hora"></p><p id="c-listo-nota"></p><a class="boton" href="<?= e($aqui) ?>">Aceptar</a></div>
<p id="c-error" class="aviso mal" role="alert" hidden></p></section>
<?php else: ?><p class="aviso ambar">Tu empresa pide que registres tu entrada y salida en el kiosco. Aquí puedes consultar tus horas.</p><?php endif; ?>
<h2>Mis registros</h2>
<form class="filtros"><input type="hidden" name="e" value="<?= e($codigo) ?>"><?= campo('mes', 'Mes', $mes, 'type="month"') ?><button>Ver</button></form>
<?php if (!$ts): ?><p class="vacio">No hay registros en este mes.</p><?php else: ?>
<p>Total: <b><?= hm(array_sum(array_column($ts, 'min'))) ?></b> horas, <?= hm(array_sum(array_column($ts, 'extra'))) ?> sobre tu jornada diaria.</p>
<div class="tabla"><table><thead><tr><th>Fecha</th><th>Entrada</th><th>Salida</th><th>Comida</th><th>Horas</th><th>Estado</th></tr></thead><tbody><?php foreach ($ts as $t): ?><tr><td><?= e(date('d/m/Y', strtotime($t['fecha']))) ?></td><td><?= $t['entrada'] ? e(local($t['entrada'], $z, 'H:i')) : '—' ?></td><td><?= $t['salida'] ? e(local($t['salida'], $z, 'H:i')) : '—' ?></td><td><?= hm($t['descanso_min']) ?></td><td><?= hm($t['min']) ?></td><td><?= etiqueta_estado($t['estado']) ?><?= $t['corregida'] ? ' <span class="et gris">Corregida</span>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<h2>Pedir una corrección</h2>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="pedir"><?= campo('fecha', 'Día por corregir', $hoy, 'type="date" required max="' . $hoy . '" min="' . sumar_dias($hoy, -60) . '"') ?><label>¿Qué hay que corregir?<textarea name="detalle" rows="3" required minlength="10" maxlength="500" placeholder="Olvidé checar mi salida, fue a las 18:05"></textarea></label><button>Enviar solicitud</button></form>
<?php foreach ($ss as $s): ?><article class="caja"><p><?= etiqueta_estado($s['estado']) ?> <?= e(date('d/m/Y', strtotime($s['fecha']))) ?></p><p><?= nl2br(e($s['detalle'])) ?></p><?= $s['respuesta'] !== '' ? '<p class="nota">Respuesta: ' . e($s['respuesta']) . '</p>' : '' ?></article><?php endforeach; ?>
</main>
<?php pie('empleado');
