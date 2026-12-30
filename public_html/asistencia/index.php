<?php
/** Panel: elige la pantalla según el permiso de cada usuario. */
declare(strict_types=1);
require __DIR__ . '/includes/panel.php';

$menu = ['hoy' => 'Hoy', 'registros' => 'Registros', 'extra' => 'Horas extra', 'vacaciones' => 'Vacaciones', 'fotos' => 'Fotos', 'solicitudes' => 'Incidencias'] + ($NOMINA ? ['prenomina' => 'Prenómina'] : []);
if ($ADMIN) {
    $menu += ['empleados' => 'Empleados', 'horarios' => 'Horarios'] + ($EMP && $EMP['kiosco'] ? ['kioscos' => 'Kioscos'] : []) + ['usuarios' => 'Usuarios', 'empresa' => 'Empresa', 'bitacora' => 'Bitácora'];
}
$menu = $EMP ? $menu : [];
if ($U['rol'] === 'general') {
    $menu += ['empresas' => 'Configuración/Empresa', 'contratos' => 'Contratos', 'tablas' => 'Tablas fiscales'];
}
$permitidas = $menu + ['cuenta' => ''] + ($EMP ? ['dia' => ''] : []);
$p = texto($_GET, 'p', 20) ?: ($EMP ? 'hoy' : 'empresas');
if (!isset($permitidas[$p])) {
    ir('/');
}
if ($U['cambiar_clave'] && $p !== 'cuenta') {
    ir('/?p=cuenta');
}
$accion = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido($_POST['csrf'] ?? null)) {
        avisar('La página caducó. Intenta de nuevo.', 'mal');
        ir('/?p=' . $p);
    }
    $accion = texto($_POST, 'accion', 30);
}
if ($EMP) {
    borrar_fotos_viejas($EMP);
}
$titulo = $permitidas[$p] ?: ['cuenta' => 'Mi cuenta', 'dia' => 'Checadas del día'][$p];
// La pantalla se arma antes de enviarla: así puede redirigir después de guardar
ob_start();
require __DIR__ . '/paginas/' . $p . '.php';
$contenido = ob_get_clean();
$pendientes = $EMP ? (int) consulta("SELECT COUNT(*) FROM solicitudes s JOIN empleados e ON e.id = s.empleado_id WHERE s.empresa_id = ? AND s.estado = 'pendiente'" . ($AREA === '' ? '' : ' AND e.area = ?'), $AREA === '' ? [$EMP['id']] : [$EMP['id'], $AREA])->fetchColumn() : 0;
$porAprobar = $EMP ? (int) consulta("SELECT COUNT(*) FROM vacaciones v JOIN empleados e ON e.id = v.empleado_id WHERE v.empresa_id = ? AND v.estado = 'pendiente'" . ($AREA === '' ? '' : ' AND e.area = ?'), $AREA === '' ? [$EMP['id']] : [$EMP['id'], $AREA])->fetchColumn() : 0;
$porConfirmar = $U['rol'] === 'general' && aviso_tabla(tabla_vigente(hoy_mx()), hoy_mx()) !== '';
$renovar = $U['rol'] === 'general' ? por_renovar() : 0;
$vigencia = '';
if (in_array($p, ['hoy', 'empresas'], true)) {
    $vigencia = $renovar ? '<p class="aviso ambar">' . ($renovar === 1 ? 'Hay 1 contrato vencido o por vencer.' : "Hay $renovar contratos vencidos o por vencer.") . ' <a href="/?p=contratos">Ver contratos</a></p>' : ($U['rol'] === 'admin' ? aviso_vigencia($EMP) : '');
}
cabeza($titulo, '', '', $EMP); ?>
<header class="barra">
  <?= marca_html($EMP) ?>
  <nav aria-label="Secciones"><?php foreach ($menu as $k => $t): ?><a href="/?p=<?= $k ?>"<?= $k === $p ? ' aria-current="page"' : '' ?>><?= e($t) ?><?= $k === 'solicitudes' && $pendientes ? ' <b class="num">' . $pendientes . '</b>' : '' ?><?= $k === 'vacaciones' && $porAprobar ? ' <b class="num">' . $porAprobar . '</b>' : '' ?><?= $k === 'tablas' && $porConfirmar ? ' <b class="num">1</b>' : '' ?><?= $k === 'contratos' && $renovar ? ' <b class="num">' . $renovar . '</b>' : '' ?></a><?php endforeach; ?></nav>
  <div class="yo"><a href="/?p=cuenta"><?= e($U['nombre'] ?: $U['usuario']) ?></a>
  <form method="post" action="/logout.php" class="enlinea"><?= token() ?><button class="suave">Salir</button></form></div>
</header>
<main class="panel"><h1><?= e($titulo) ?></h1><?php avisos(); ?><?= $vigencia . $contenido ?></main>
<p class="firma">Sistema de BoranOS.py</p>
<?php pie();
