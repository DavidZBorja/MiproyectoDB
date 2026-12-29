<?php
/** Pantalla de checado. El dispositivo se activa una vez con el código que da el panel. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/plantilla.php';
require __DIR__ . '/includes/kiosco.php';

$k = kiosco_actual();
if (!$k) {
    iniciar_sesion('activar');
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $codigo = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', texto($_POST, 'codigo', 20)));
        $fila = null;
        if (!csrf_valido($_POST['csrf'] ?? null)) {
            $error = 'La página caducó. Intenta de nuevo.';
        } elseif (bloqueado('activar:' . ip(), 10)) {
            $error = 'Demasiados intentos. Espera 15 minutos.';
        } elseif (!($fila = consulta('SELECT k.id, k.empresa_id, k.nombre FROM kioscos k JOIN empresas e ON e.id = k.empresa_id WHERE k.codigo_hash = ? AND k.codigo_vence > UTC_TIMESTAMP() AND k.activo = 1 AND e.kiosco = 1', [hash('sha256', $codigo)])->fetch())) {
            anotar_intento('activar:' . ip());
            $error = 'El código no es válido o ya venció.';
        }
        if ($fila && $error === '') {
            $t = bin2hex(random_bytes(32));
            // El código sirve una sola vez, aunque dos dispositivos lo envíen juntos
            $n = consulta('UPDATE kioscos SET token_hash = ?, codigo_hash = NULL, codigo_vence = NULL WHERE id = ? AND codigo_hash = ?', [hash('sha256', $t), $fila['id'], hash('sha256', $codigo)])->rowCount();
            if ($n === 1) {
                bitacora((int) $fila['empresa_id'], 'kiosco', 'Se activó un dispositivo para ' . $fila['nombre']);
                setcookie('kiosco', $t, ['expires' => time() + 390 * 86400, 'path' => '/', 'secure' => !conexion_local(), 'httponly' => true, 'samesite' => 'Strict']);
                ir('/kiosco.php');
            }
            $error = 'El código ya se usó.';
        }
    }
    pantalla_acceso('Activar kiosco', $error, [['codigo', 'Código de activación', 'autocomplete="off" autocapitalize="characters" maxlength="12"']], 'Activar este dispositivo', 'El administrador obtiene el código en el panel, en la sección Kioscos. Si eres empleado, usa el enlace que te dio tu empresa.');
}
// Renueva la cookie para que el dispositivo no se desactive solo
setcookie('kiosco', $_COOKIE['kiosco'], ['expires' => time() + 390 * 86400, 'path' => '/', 'secure' => !conexion_local(), 'httponly' => true, 'samesite' => 'Strict']);
cabeza('Kiosco', 'kiosco'); ?>
<main id="kiosco" data-zona="<?= e($k['zona']) ?>" data-ahora="<?= time() ?>">
  <header><?= marca_html(['nombre' => $k['empresa']] + $k) ?><p class="reloj" id="reloj" aria-hidden="true"></p><p id="fecha"></p></header>
  <section id="paso-datos">
    <h1 id="pregunta">Escribe tu número</h1>
    <output id="pantalla" aria-live="polite"></output>
    <div class="teclas" role="group" aria-label="Teclado"><?php foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 'Borrar', 0, 'Seguir'] as $t): ?><button type="button" data-tecla="<?= $t ?>"<?= is_int($t) ? '' : ' class="' . ($t === 'Seguir' ? 'sigue' : 'suave') . '"' ?>><?= $t ?></button><?php endforeach; ?></div>
    <button type="button" class="suave ancho" id="cancelar" hidden>Empezar de nuevo</button>
  </section>
  <section id="paso-accion" hidden><h1 id="saludo"></h1><p id="ultima"></p><div id="acciones"></div><button type="button" class="suave ancho" id="salir">Cancelar</button></section>
  <section id="paso-listo" hidden role="status"><p class="listo" id="listo-tipo"></p><p class="listo-hora" id="listo-hora"></p><p id="listo-nombre"></p></section>
  <p id="error" class="aviso mal" role="alert" hidden></p>
  <footer><?= e($k['nombre']) ?> · Registro de jornada de <?= e($k['razon_social'] ?: $k['empresa']) ?></footer>
</main>
<?php pie('kiosco');
