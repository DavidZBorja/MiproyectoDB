<?php
// Orden de las columnas y nombres que se aceptan en el encabezado
const COLUMNAS_EMPLEADOS = [
    'numero' => ['numero', 'no', 'num', 'numero de empleado', 'no de empleado', 'num empleado', 'clave'],
    'nombre' => ['nombre', 'nombre completo', 'empleado'],
    'curp' => ['curp'],
    'puesto' => ['puesto', 'cargo'],
    'area' => ['area', 'departamento'],
    'modalidad' => ['modalidad'],
    'jornada' => ['jornada', 'jornada diaria', 'jornada horas', 'jornada diaria horas', 'jornada min', 'horas'],
    'correo' => ['correo', 'correo institucional', 'correo electronico', 'email', 'e mail'],
    'ingreso' => ['ingreso', 'fecha de ingreso', 'fecha ingreso', 'antiguedad'],
    'horario' => ['horario', 'turno'],
    'salario' => ['salario', 'salario diario', 'sueldo diario'],
];
$activos = static fn (): int => (int) consulta('SELECT COUNT(*) FROM empleados WHERE empresa_id = ? AND activo = 1', [$EMP['id']])->fetchColumn();
// Excel guarda las fechas como días desde 1900
$fecha = static function (string $f): ?string {
    if ($f === '') {
        return null;
    }
    if (preg_match('/^\d{5}(\.\d+)?$/', $f)) {
        return sumar_dias('1899-12-30', (int) $f);
    }
    $f = preg_match('~^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$~', $f, $m) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : $f;
    return fecha_valida($f) ? $f : 'mal';
};
$leer = static function (array $d) use ($fecha): array|string {
    $x = ['numero' => (int) texto($d, 'numero', 9), 'nombre' => texto($d, 'nombre', 160), 'curp' => mb_strtoupper(texto($d, 'curp', 18)), 'puesto' => texto($d, 'puesto', 100), 'area' => texto($d, 'area', 80),
        'modalidad' => mb_strtolower(texto($d, 'modalidad', 15)) ?: 'presencial', 'jornada_min' => (int) round(60 * (float) str_replace(',', '.', texto($d, 'jornada', 5) ?: '8')), 'correo' => mb_strtolower(texto($d, 'correo', 190)), 'ingreso' => $fecha(texto($d, 'ingreso', 20)), 'salario_diario' => is_float($s = leer_importe(texto($d, 'salario', 15))) ? number_format($s, 2, '.', '') : $s];
    return match (true) {
        $x['numero'] < 1 => 'el número debe ser mayor que cero',
        mb_strlen($x['nombre']) < 3 => 'falta el nombre',
        $x['curp'] !== '' && !preg_match('/^[A-Z]{4}\d{6}[HMX][A-Z]{5}[A-Z0-9]\d$/', $x['curp']) => 'la CURP no es válida',
        !isset(MODALIDADES[$x['modalidad']]) => 'la modalidad debe ser presencial, teletrabajo o mixta',
        $x['jornada_min'] < 60 || $x['jornada_min'] > 720 => 'la jornada debe ser de 1 a 12 horas',
        $x['correo'] !== '' && !filter_var($x['correo'], FILTER_VALIDATE_EMAIL) => 'el correo no es válido',
        $x['ingreso'] !== null && ($x['ingreso'] === 'mal' || $x['ingreso'] < '1950-01-01' || $x['ingreso'] > sumar_dias(gmdate('Y-m-d'), 90)) => 'la fecha de ingreso no es válida, escríbela como 15/03/2024',
        $x['salario_diario'] === false => 'el salario diario debe ser un importe, como 450.50',
        default => $x,
    };
};
$hoy = local(time(), $EMP['zona'], 'Y-m-d');
$horarios = consulta('SELECT id, nombre FROM horarios WHERE empresa_id = ? AND activo = 1 ORDER BY nombre', [$EMP['id']])->fetchAll(PDO::FETCH_KEY_PAIR);
$insertar = static function (array $x, int $horario = 0) use ($EMP, $hoy): void {
    $pin = nuevo_pin();
    consulta('INSERT INTO empleados (empresa_id, numero, nombre, curp, puesto, area, modalidad, jornada_min, correo, ingreso, salario_diario, pin_hash, creado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())', [$EMP['id'], ...array_values($x), password_hash($pin, PASSWORD_BCRYPT, ['cost' => 10])]);
    if ($horario) {
        asignar_horario((int) $EMP['id'], (int) bd()->lastInsertId(), $horario, $hoy);
    }
    $_SESSION['pines'][] = [$x['numero'], $x['nombre'], $pin];
};
$existe = static fn (int $numero, int $menos = 0): bool => (bool) consulta('SELECT 1 FROM empleados WHERE empresa_id = ? AND numero = ? AND id <> ?', [$EMP['id'], $numero, $menos])->fetchColumn();
$editar = (int) texto($_GET, 'id', 10);
if ($accion !== '') {
    $volver = '/?p=empleados';
    $id = (int) texto($_POST, 'id', 10);
    $lleno = $activos() >= $EMP['max_empleados'];
    if ($accion === 'guardar') {
        $x = $leer($_POST);
        $h = (int) texto($_POST, 'horario', 10);
        $h = isset($horarios[$h]) ? $h : 0;
        if (is_string($x)) {
            avisar('No se guardó: ' . $x . '.', 'mal');
            $volver .= $id ? "&id=$id" : '';
        } elseif ($existe($x['numero'], $id)) {
            avisar('Ya hay un empleado con el número ' . $x['numero'] . '.', 'mal');
        } elseif ($id) {
            $a = empleado($id);
            $cambios = array_keys(array_diff_assoc(array_map('strval', $x), array_map('strval', array_intersect_key($a, $x))));
            consulta('UPDATE empleados SET numero = ?, nombre = ?, curp = ?, puesto = ?, area = ?, modalidad = ?, jornada_min = ?, correo = ?, ingreso = ?, salario_diario = ? WHERE id = ?', [...array_values($x), $id]);
            $antes = (int) (horario_de(reglas($EMP, $id), $id, $hoy)['id'] ?? 0);
            if ($h !== $antes) {
                asignar_horario((int) $EMP['id'], $id, $h ?: null, $hoy);
                $cambios[] = 'horario';
            }
            if ($cambios) {
                anotar('Editó a ' . $x['nombre'] . ': ' . str_replace(['jornada_min', 'salario_diario'], ['jornada', 'salario'], implode(', ', $cambios)));
            }
            avisar('Datos guardados.');
        } elseif ($lleno) {
            avisar('Llegaste al máximo de ' . $EMP['max_empleados'] . ' empleados activos.', 'mal');
        } else {
            $insertar($x, $h);
            anotar('Dio de alta a ' . $x['nombre']);
            avisar('Empleado agregado.');
        }
    } elseif ($accion === 'pin') {
        $a = empleado($id);
        $pin = nuevo_pin();
        consulta('UPDATE empleados SET pin_hash = ? WHERE id = ?', [password_hash($pin, PASSWORD_BCRYPT, ['cost' => 10]), $id]);
        foreach (['kiosco', 'portal'] as $c) {
            limpiar_intentos("pin:$c:{$EMP['id']}:{$a['numero']}");
        }
        consulta('UPDATE equipos SET activo = 0 WHERE empleado_id = ?', [$id]);
        $_SESSION['pines'][] = [$a['numero'], $a['nombre'], $pin];
        anotar('Generó un PIN nuevo para ' . $a['nombre']);
    } elseif ($accion === 'baja' || $accion === 'reactivar') {
        $a = empleado($id);
        if ($accion === 'reactivar' && $lleno) {
            avisar('Llegaste al máximo de ' . $EMP['max_empleados'] . ' empleados activos.', 'mal');
        } else {
            consulta('UPDATE empleados SET activo = ?, baja = IF(? = 1, NULL, UTC_TIMESTAMP()) WHERE id = ?', [$n = (int) ($accion === 'reactivar'), $n, $id]);
            anotar(($n ? 'Reactivó a ' : 'Dio de baja a ') . $a['nombre']);
            avisar($n ? 'Empleado reactivado.' : 'Empleado dado de baja. Sus registros se conservan.');
        }
    } elseif ($accion === 'importar') {
        require __DIR__ . '/../includes/leer_tabla.php';
        $filas = isset($_FILES['archivo']) ? leer_tabla($_FILES['archivo']) : filas_de_texto(texto($_POST, 'lista', 60000));
        $buenos = $errores = $vistos = [];
        if (is_string($filas)) {
            avisar('No se importó nadie: ' . $filas . '.', 'mal');
            ir($volver);
        }
        foreach (acomodar($filas, COLUMNAS_EMPLEADOS) as $i => $c) {
            $x = $leer($c);
            $h = $c['horario'] === '' ? 0 : array_search(mb_strtolower(trim($c['horario'])), array_map('mb_strtolower', $horarios), true);
            $x = is_array($x) && $h === false ? 'no existe el horario "' . mb_substr($c['horario'], 0, 40) . '"; créalo primero en Horarios' : $x;
            $x = is_array($x) && (isset($vistos[$x['numero']]) || $existe($x['numero'])) ? 'el número ' . $x['numero'] . ' está repetido' : $x;
            if (is_string($x)) {
                $errores[] = 'Fila ' . $i . ': ' . $x;
            } else {
                $vistos[$x['numero']] = true;
                $buenos[] = [$x, $h];
            }
        }
        if ($errores) {
            avisar('No se importó nadie. ' . implode('. ', array_slice($errores, 0, 8)) . '.' . (count($errores) > 8 ? ' Y ' . (count($errores) - 8) . ' filas más con errores.' : ''), 'mal');
        } elseif (!$buenos) {
            avisar('La lista está vacía.', 'mal');
        } elseif ($activos() + count($buenos) > $EMP['max_empleados']) {
            avisar('La lista supera el máximo de ' . $EMP['max_empleados'] . ' empleados activos.', 'mal');
        } else {
            set_time_limit(120);
            transaccion(static function () use ($buenos, $insertar): void {
                array_walk($buenos, static fn (array $x) => $insertar(...$x));
                anotar('Importó ' . count($buenos) . ' empleados');
            });
            avisar(count($buenos) . ' empleados agregados.');
        }
    }
    ir($volver);
}
$pines = $_SESSION['pines'] ?? [];
unset($_SESSION['pines']);
$todos = empleados(false);
$a = $editar ? empleado($editar) : ['id' => 0, 'numero' => $todos ? max(array_column($todos, 'numero')) + 1 : 1, 'nombre' => '', 'curp' => '', 'puesto' => '', 'area' => '', 'modalidad' => 'presencial', 'jornada_min' => 480, 'correo' => '', 'ingreso' => '', 'salario_diario' => ''];
$suHorario = $editar ? (int) (horario_de(reglas($EMP, $editar), $editar, $hoy)['id'] ?? 0) : 0;
$enlace = (conexion_local() ? 'http://' : 'https://') . $_SERVER['HTTP_HOST'] . '/mi.php?e=' . $EMP['codigo'];
/** Abre el programa de correo de quien administra, con el mensaje escrito. Nunca incluye el PIN. */
$invitar = static function (string $para, array $ocultos = [], string $nombre = '', string|int $numero = '') use ($EMP, $enlace): string {
    $dir = static fn (string $c): string => str_replace('%40', '@', rawurlencode($c));
    $cuerpo = ($nombre !== '' ? "Hola, $nombre:" : 'Hola:') . "\r\n\r\nYa puedes registrar tu asistencia de {$EMP['nombre']} desde tu celular o computadora.\r\n\r\n1. Abre este enlace: $enlace\r\n2. Entra con tu número de empleado" . ($numero !== '' ? " ($numero)" : '') . " y tu PIN de 6 dígitos. El PIN se te entrega por separado.\r\n3. Permite el uso de la cámara y de tu ubicación.\r\n\r\nPara instalarla: en Android o PC toca \"Instalar\"; en iPhone abre el enlace en Safari, toca Compartir y elige \"Agregar a inicio\".";
    return 'mailto:' . $dir($para) . '?' . ($ocultos ? 'bcc=' . implode(',', array_map($dir, $ocultos)) . '&' : '') . 'subject=' . rawurlencode('Registra tu asistencia en ' . $EMP['nombre']) . '&body=' . rawurlencode($cuerpo);
};
$correos = array_values(array_unique(array_filter(array_map(static fn (array $x): string => $x['activo'] ? $x['correo'] : '', $todos))));
// Los programas de correo recortan enlaces largos: con muchas personas, los correos se copian y pegan
$cabenTodos = strlen($invitar('', $correos)) <= 1900;
?>
<?php if ($pines): ?><section class="caja pines"><h2>PIN de acceso</h2><p><b>Anótalos o imprímelos ahora: no se vuelven a mostrar.</b> Entrega a cada persona solo el suyo.</p>
<div class="tabla"><table><thead><tr><th>No.</th><th>Empleado</th><th>PIN</th></tr></thead><tbody><?php foreach ($pines as [$n, $nom, $pin]): ?><tr><td><?= e($n) ?></td><td><?= e($nom) ?></td><td class="pin"><?= e($pin) ?></td></tr><?php endforeach; ?></tbody></table></div><button type="button" data-imprimir>Imprimir</button></section><?php endif; ?>
<p class="nota"><?= $activos() ?> de <?= e($EMP['max_empleados']) ?> empleados activos. </p>
<section class="caja"><h2>App para empleados</h2><p>Comparte este enlace. Cada persona lo abre en su celular o computadora, entra con su número y PIN, y puede instalarlo como aplicación.</p><p><b><?= e($enlace) ?></b></p><a class="boton suave" target="_blank" rel="noopener noreferrer" href="https://wa.me/?text=<?= e(rawurlencode('Registra tu asistencia de ' . $EMP['nombre'] . ' aquí: ' . $enlace . "\nEntra con tu número de empleado y tu PIN.")) ?>">Compartir por WhatsApp</a> <a class="boton suave" href="<?= e($invitar('', $cabenTodos ? $correos : [])) ?>">Compartir por correo</a> <button type="button" class="suave" data-copiar="<?= e($enlace) ?>">Copiar enlace</button><?php if ($correos): ?> <button type="button" class="suave" data-copiar="<?= e(implode('; ', $correos)) ?>">Copiar correos (<?= count($correos) ?>)</button><?php endif; ?>
<p class="nota"><?= !$correos ? 'Agrega el correo institucional en la ficha de cada empleado para invitarlo con un clic.' : ($cabenTodos ? 'El mensaje se abre en tu programa de correo, con quienes tienen correo registrado en copia oculta.' : 'Son muchos correos para abrirlos juntos: usa "Copiar correos" y pégalos en copia oculta (CCO).') ?> Entrega el PIN por separado.</p></section>
<details class="caja"<?= $editar || !$todos ? ' open' : '' ?>><summary><?= $editar ? 'Editar a ' . e($a['nombre']) : 'Agregar empleado' ?></summary>
<form method="post" action="/?p=empleados" class="ficha"><?= token() ?><input type="hidden" name="accion" value="guardar"><input type="hidden" name="id" value="<?= $a['id'] ?>">
<?= campo('numero', 'Número', $a['numero'], 'type="number" min="1" max="999999999" required') . campo('nombre', 'Nombre completo', $a['nombre'], 'required maxlength="160"') . campo('curp', 'CURP', $a['curp'], 'maxlength="18" autocapitalize="characters"') . campo('correo', 'Correo institucional', $a['correo'], 'type="email" maxlength="190"') . campo('puesto', 'Puesto', $a['puesto'], 'maxlength="100"') . campo('area', 'Área', $a['area'], 'maxlength="80"', 'Sirve para asignar a un responsable solo su área.') . lista('modalidad', 'Modalidad', MODALIDADES, $a['modalidad']) . campo('jornada', 'Jornada diaria (horas)', rtrim(rtrim(number_format($a['jornada_min'] / 60, 2, '.', ''), '0'), '.'), 'type="number" min="1" max="12" step="0.25" required') . lista('horario', 'Horario', [0 => $horarios ? 'Sin horario' : 'Sin horario (créalo en Horarios)'] + $horarios, $suHorario) . campo('ingreso', 'Fecha de ingreso', $a['ingreso'] ?? '', 'type="date"', 'Para calcular sus vacaciones.') . campo('salario', 'Salario diario', $a['salario_diario'] ?? '', 'type="number" min="0.01" max="100000" step="0.01"', 'Antes de impuestos. Para la prenómina.') ?>
<button>Guardar</button><?php if ($editar): ?><a class="boton suave" href="/?p=empleados">Cancelar</a><?php endif; ?></form></details>
<?php if (!$editar): ?><details class="caja"><summary>Importar desde Excel</summary>
<p>1. <a href="/exportar.php?tipo=plantilla">Descarga la plantilla</a>, llénala y guárdala. 2. Súbela aquí.</p>
<form method="post" enctype="multipart/form-data"><?= token() ?><input type="hidden" name="accion" value="importar">
<label>Archivo de Excel (.xlsx) o CSV<input type="file" name="archivo" required accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"></label><button>Subir archivo</button></form>
<p class="nota">También sirve tu propio Excel. Se lee la primera hoja, con las columnas en este orden o con estos encabezados: <b>número, nombre, CURP, puesto, área, modalidad, jornada, correo, ingreso, horario, salario</b>. Solo el número y el nombre son obligatorios. Si una fila tiene un error, no se importa nadie y te decimos cuál corregir.</p>
<h3>O copia y pega</h3><form method="post"><?= token() ?><input type="hidden" name="accion" value="importar">
<label>Lista<textarea name="lista" rows="8" required maxlength="60000" placeholder="101, María López,, Cajera, Ventas"></textarea></label><button>Importar</button></form></details><?php endif; ?>
<?php if ($todos): ?><div class="tabla"><table><thead><tr><th>No.</th><th>Nombre</th><th>CURP</th><th>Puesto</th><th>Área</th><th>Modalidad</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($todos as $x): ?><tr<?= $x['activo'] ? '' : ' class="anulada"' ?>><td><?= e($x['numero']) ?></td><td><?= e($x['nombre']) ?><?php if ($x['correo'] !== ''): ?><br><span class="nota"><?= e($x['correo']) ?></span><?php endif; ?></td><td><?= $x['curp'] ? e($x['curp']) : '<span class="et ambar">Falta</span>' ?></td><td><?= e($x['puesto']) ?></td><td><?= e($x['area']) ?></td><td><?= e(MODALIDADES[$x['modalidad']]) ?></td>
<td class="acciones"><a href="/?p=empleados&amp;id=<?= $x['id'] ?>">Editar</a><?php if ($x['activo']): ?><?php if ($x['correo'] !== ''): ?><a href="<?= e($invitar($x['correo'], [], $x['nombre'], $x['numero'])) ?>">Invitar por correo</a><?php endif; ?><?= boton('pin', 'PIN nuevo', ['id' => $x['id']], '¿Generar un PIN nuevo? El anterior dejará de funcionar y tendrá que volver a entrar en su celular o computadora.') . boton('baja', 'Dar de baja', ['id' => $x['id']], '¿Dar de baja a ' . $x['nombre'] . '? Ya no podrá checar; sus registros se conservan.') ?><?php else: ?><?= boton('reactivar', 'Reactivar', ['id' => $x['id']]) ?><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
