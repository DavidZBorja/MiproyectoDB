<?php
/** Portal del empleado: consulta sus registros, pide correcciones y checa si hace teletrabajo. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/plantilla.php';
iniciar_sesion('mi_jornada', 600);
$codigo = mb_strtolower(texto($_GET, 'e', 30));
$aqui = '/mi.php?e=' . rawurlencode($codigo);
$EMP = consulta('SELECT * FROM empresas WHERE codigo = ? AND activa = 1', [$codigo])->fetch();
if (!$EMP) {
    http_response_code(404);
    cabeza('Enlace incompleto', 'acceso');
    echo '<main class="tarjeta"><h1>Enlace incompleto</h1><p>Pide a tu empresa el enlace para consultar tus registros.</p></main>';
    pie();
    exit;
}
$yo = empty($_SESSION['emp']) ? false : consulta('SELECT * FROM empleados WHERE id = ? AND empresa_id = ? AND activo = 1', [$_SESSION['emp'], $EMP['id']])->fetch();
if ($yo && !hash_equals($_SESSION['marca'] ?? '', hash('sha256', $yo['pin_hash']))) {
    $yo = false; // el PIN cambió
}
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$valido = $post && csrf_valido($_POST['csrf'] ?? null);
if (!$yo) {
    $error = '';
    if ($post) {
        $r = $valido ? identificar((int) $EMP['id'], (int) texto($_POST, 'numero', 9), texto($_POST, 'pin', 6), 'portal') : 'La página caducó. Intenta de nuevo.';
        if (is_array($r)) {
            session_regenerate_id(true);
            $_SESSION = ['visto' => time(), 'csrf' => bin2hex(random_bytes(32)), 'emp' => (int) $r['id'], 'marca' => hash('sha256', $r['pin_hash'])];
            ir($aqui);
        }
        $error = $r;
    }
    pantalla_acceso($EMP['nombre'], $error, [
        ['numero', 'Tu número de empleado', 'inputmode="numeric" autocomplete="username" maxlength="9" pattern="[0-9]+"'],
        ['pin', 'Tu PIN', 'type="password" inputmode="numeric" autocomplete="current-password" maxlength="6" pattern="[0-9]{6}"'],
    ], 'Entrar', 'Consulta aquí tus registros de jornada.');
}
$z = $EMP['zona'];
$hoy = local(time(), $z, 'Y-m-d');
$remoto = $yo['modalidad'] !== 'presencial';
if ($post) {
    $accion = texto($_POST, 'accion', 20);
    if (!$valido) {
        avisar('La página caducó. Intenta de nuevo.', 'mal');
    } elseif ($accion === 'salir') {
        cerrar_sesion();
    } elseif ($accion === 'checar' && $remoto) {
        $tipo = texto($_POST, 'tipo', 20);
        $m = checar($yo, $tipo, 'teletrabajo');
        avisar($m ? 'Se registró: ' . TIPOS[$tipo] . ', ' . local($m, $z, 'H:i:s') . '.' : 'Esa checada ya no corresponde.', $m ? 'ok' : 'mal');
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
cabeza('Mis registros'); ?>
<header class="barra"><p class="marca"><?= e($EMP['nombre']) ?></p><div class="yo"><?= e($yo['nombre']) ?><?= boton('salir', 'Salir') ?></div></header>
<main class="panel angosto"><h1>Mis registros</h1><?php avisos(); ?>
<?php if ($remoto): $u = ultima_checada((int) $yo['id']); ?><section class="caja"><h2>Checar en teletrabajo</h2><p><?= $u ? 'Último registro: ' . e(TIPOS[$u['tipo']] . ', ' . local($u['momento'], $z)) : 'Todavía no tienes registros.' ?></p><div class="acciones"><?php foreach (siguientes($u, time()) as $t) {
    echo boton('checar', BOTONES[$t], ['tipo' => $t], '', 'grande');
} ?></div></section><?php endif; ?>
<form class="filtros"><input type="hidden" name="e" value="<?= e($codigo) ?>"><?= campo('mes', 'Mes', $mes, 'type="month"') ?><button>Ver</button></form>
<?php if (!$ts): ?><p class="vacio">No hay registros en este mes.</p><?php else: ?>
<p>Total: <b><?= hm(array_sum(array_column($ts, 'min'))) ?></b> horas, <?= hm(array_sum(array_column($ts, 'extra'))) ?> sobre tu jornada diaria.</p>
<div class="tabla"><table><thead><tr><th>Fecha</th><th>Entrada</th><th>Salida</th><th>Comida</th><th>Horas</th><th>Estado</th></tr></thead><tbody><?php foreach ($ts as $t): ?><tr><td><?= e(date('d/m/Y', strtotime($t['fecha']))) ?></td><td><?= $t['entrada'] ? e(local($t['entrada'], $z, 'H:i')) : '—' ?></td><td><?= $t['salida'] ? e(local($t['salida'], $z, 'H:i')) : '—' ?></td><td><?= hm($t['descanso_min']) ?></td><td><?= hm($t['min']) ?></td><td><?= etiqueta_estado($t['estado']) ?><?= $t['corregida'] ? ' <span class="et gris">Corregida</span>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<h2>Pedir una corrección</h2>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="pedir"><?= campo('fecha', 'Día por corregir', $hoy, 'type="date" required max="' . $hoy . '" min="' . sumar_dias($hoy, -60) . '"') ?><label>¿Qué hay que corregir?<textarea name="detalle" rows="3" required minlength="10" maxlength="500" placeholder="Olvidé checar mi salida, fue a las 18:05"></textarea></label><button>Enviar solicitud</button></form>
<?php foreach ($ss as $s): ?><article class="caja"><p><?= etiqueta_estado($s['estado']) ?> <?= e(date('d/m/Y', strtotime($s['fecha']))) ?></p><p><?= nl2br(e($s['detalle'])) ?></p><?= $s['respuesta'] !== '' ? '<p class="nota">Respuesta: ' . e($s['respuesta']) . '</p>' : '' ?></article><?php endforeach; ?>
</main>
<?php pie();
