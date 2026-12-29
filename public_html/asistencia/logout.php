<?php
/** Cierra la sesión. Solo por POST, para que ningún enlace externo pueda cerrarla. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
iniciar_sesion();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valido($_POST['csrf'] ?? null)) {
    cerrar_sesion();
}
ir('/login.php');
