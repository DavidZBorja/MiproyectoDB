<?php
/** Panel: elige la pantalla según el permiso de cada usuario. */
declare(strict_types=1);
require __DIR__ . '/includes/panel.php';

$menu = ['hoy' => 'Hoy', 'registros' => 'Registros', 'fotos' => 'Fotos', 'solicitudes' => 'Incidencias'];
if ($ADMIN) {
    $menu += ['empleados' => 'Empleados'] + ($EMP && $EMP['kiosco'] ? ['kioscos' => 'Kioscos'] : []) + ['usuarios' => 'Usuarios', 'empresa' => 'Empresa', 'bitacora' => 'Bitácora'];
}
$menu = $EMP ? $menu : [];
if ($U['rol'] === 'general') {
    $menu += ['empresas' => 'Configuración/Empresa'];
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
$pendientes = $EMP ? (int) consulta("SELECT COUNT(*) FROM solicitudes s JOIN empleados e ON e.id = s.empleado_id WHERE s.empresa_id = ? AND s.estado = 'pendiente'" . ($ADMIN ? '' : ' AND e.area = ?'), $ADMIN ? [$EMP['id']] : [$EMP['id'], $U['area']])->fetchColumn() : 0;
cabeza($titulo, '', '', $EMP); ?>
<header class="barra">
  <?= marca_html($EMP) ?>
  <nav aria-label="Secciones"><?php foreach ($menu as $k => $t): ?><a href="/?p=<?= $k ?>"<?= $k === $p ? ' aria-current="page"' : '' ?>><?= e($t) ?><?= $k === 'solicitudes' && $pendientes ? ' <b class="num">' . $pendientes . '</b>' : '' ?></a><?php endforeach; ?></nav>
  <div class="yo"><a href="/?p=cuenta"><?= e($U['nombre'] ?: $U['usuario']) ?></a>
  <form method="post" action="/logout.php" class="enlinea"><?= token() ?><button class="suave">Salir</button></form></div>
</header>
<main class="panel"><h1><?= e($titulo) ?></h1><?php avisos(); ?><?= $contenido ?></main>
<p class="firma">Sistema de BoranOS.py</p>
<?php pie();
