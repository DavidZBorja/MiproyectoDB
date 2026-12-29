<?php
if ($accion !== '') {
    $id = (int) texto($_POST, 'id', 10);
    $max = min(1000, max(1, (int) texto($_POST, 'max', 4)));
    if ($accion === 'crear') {
        $codigo = mb_strtolower(texto($_POST, 'codigo', 30));
        $nombre = texto($_POST, 'nombre', 120);
        if ($nombre === '' || !preg_match('/^[a-z0-9-]{3,30}$/', $codigo)) {
            avisar('Revisa el nombre y el código: de 3 a 30 letras minúsculas, números o guiones, sin acentos.', 'mal');
        } elseif (consulta('SELECT 1 FROM empresas WHERE codigo = ?', [$codigo])->fetchColumn()) {
            avisar('Ese código ya existe.', 'mal');
        } else {
            consulta('INSERT INTO empresas (codigo, nombre, max_empleados, creada) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$codigo, $nombre, $max]);
            $id = (int) bd()->lastInsertId();
            bitacora($id, $U['usuario'], "Creó la empresa $nombre");
            $_SESSION['empresa'] = $id;
            avisar('Empresa creada. Completa la razón social y el registro patronal, y registra su contrato en Contratos.');
            if (($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $color = guardar_logo($id, $_FILES['logo']);
                if ($color === null) {
                    avisar('El logo no se guardó: usa una imagen PNG, JPG o WebP de hasta 5 MB.', 'mal');
                } else {
                    consulta('UPDATE empresas SET logo = ?, color = ? WHERE id = ?', [time(), $color === '' ? '' : color_legible($color), $id]);
                }
            }
            ir('/?p=empresa');
        }
    } elseif ($x = consulta('SELECT * FROM empresas WHERE id = ?', [$id])->fetch()) {
        if ($accion === 'abrir') {
            $_SESSION['empresa'] = $id;
            ir('/?p=hoy');
        } elseif ($accion === 'max') {
            consulta('UPDATE empresas SET max_empleados = ? WHERE id = ?', [$max, $id]);
            bitacora($id, $U['usuario'], "Cambió el máximo de empleados a $max");
            avisar('Máximo actualizado.');
        } elseif ($accion === 'eliminar') {
            if (texto($_POST, 'confirma', 30) !== $x['codigo']) {
                avisar('No se eliminó: escribe el código "' . $x['codigo'] . '" tal como aparece en la tabla.', 'mal');
                ir('/?p=empresas');
            }
            set_time_limit(120);
            $hecho = transaccion(static function () use ($id, $x, $U): bool {
                // Solo se elimina si sigue suspendida en este momento
                if (!consulta('SELECT id FROM empresas WHERE id = ? AND activa = 0 FOR UPDATE', [$id])->fetch()) {
                    return false;
                }
                $n = (int) consulta('SELECT COUNT(*) FROM empleados WHERE empresa_id = ?', [$id])->fetchColumn();
                consulta('DELETE q FROM equipos q JOIN empleados p ON p.id = q.empleado_id WHERE p.empresa_id = ?', [$id]);
                consulta('DELETE a FROM ajustes a JOIN prenominas p ON p.id = a.prenomina_id WHERE p.empresa_id = ?', [$id]);
                foreach (['prenominas', 'contratos', 'vacaciones', 'asignaciones', 'horarios', 'festivos', 'solicitudes', 'checadas', 'kioscos', 'empleados', 'usuarios', 'bitacora'] as $t) {
                    consulta("DELETE FROM $t WHERE empresa_id = ?", [$id]);
                }
                consulta('DELETE FROM empresas WHERE id = ?', [$id]);
                bitacora(null, $U['usuario'], "Eliminó la empresa {$x['nombre']} ({$x['codigo']}) con $n empleados");
                return true;
            });
            if ($hecho) {
                borrar_archivos_empresa($id);
                if ((int) ($_SESSION['empresa'] ?? 0) === $id) {
                    unset($_SESSION['empresa']);
                }
                avisar('Se eliminó la empresa ' . $x['nombre'] . ' con todos sus datos.');
            } else {
                avisar('Primero suspende la empresa y después elimínala.', 'mal');
            }
        } elseif ($accion === 'activa') {
            consulta('UPDATE empresas SET activa = 1 - activa WHERE id = ?', [$id]);
            bitacora($id, $U['usuario'], $x['activa'] ? 'Suspendió la empresa' : 'Reactivó la empresa');
            avisar($x['activa'] ? 'Empresa suspendida. Sus datos se conservan.' : 'Empresa reactivada.');
        }
    }
    ir('/?p=empresas');
}
$eliminar = consulta('SELECT e.*, (SELECT COUNT(*) FROM empleados x WHERE x.empresa_id = e.id) AS n, (SELECT COUNT(*) FROM checadas c WHERE c.empresa_id = e.id) AS c FROM empresas e WHERE e.id = ? AND e.activa = 0', [(int) texto($_GET, 'eliminar', 10)])->fetch();
$es = consulta('SELECT e.*, (SELECT COUNT(*) FROM empleados x WHERE x.empresa_id = e.id AND x.activo = 1) AS n FROM empresas e ORDER BY e.nombre')->fetchAll();
?>
<?php if ($eliminar): ?><section class="caja zona-peligro"><h2>Eliminar <?= e($eliminar['nombre']) ?></h2>
<p>Se borrarán para siempre <b><?= $eliminar['n'] ?> empleados</b>, <b><?= $eliminar['c'] ?> checadas</b>, sus fotos, incidencias, vacaciones, horarios, prenóminas, usuarios, contratos, bitácora y logo. <b>No se puede deshacer.</b></p>
<p>Antes descarga su respaldo: toca "Abrir" en la tabla y entra a Empresa. La empresa puede estar obligada a conservar sus registros de jornada.</p>
<form method="post" action="/?p=empresas" class="ficha"><?= token() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $eliminar['id'] ?>"><?= campo('confirma', 'Para confirmar, escribe: ' . $eliminar['codigo'], '', 'required maxlength="30" autocomplete="off" autocapitalize="none"') ?><button class="peligro">Eliminar para siempre</button><a class="boton suave" href="/?p=empresas">Cancelar</a></form></section><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="crear"><?= campo('nombre', 'Nombre de la empresa', '', 'required maxlength="120"') . campo('codigo', 'Código corto', '', 'required maxlength="30" pattern="[a-z0-9\-]{3,30}" autocapitalize="none" placeholder="mi-cliente"', 'Aparece en el enlace de los empleados.') . campo('max', 'Máximo de empleados', 100, 'type="number" min="1" max="1000" required') ?><label>Logo<input type="file" name="logo" accept="image/png,image/jpeg,image/webp"><small>Opcional. La app toma su color.</small></label><button>Crear empresa</button></form>
<?php if ($es): ?><div class="tabla"><table><thead><tr><th>Empresa</th><th>Código</th><th>Empleados</th><th>Máximo</th><th>Estado</th><th>Acciones</th></tr></thead><tbody><?php foreach ($es as $x): ?><tr><td><?= marca_html($x) ?></td><td><?= e($x['codigo']) ?></td><td><?= $x['n'] ?></td>
<td><form method="post" class="enlinea"><?= token() ?><input type="hidden" name="accion" value="max"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input class="corto" name="max" type="number" min="1" max="1000" value="<?= $x['max_empleados'] ?>" aria-label="Máximo de <?= e($x['nombre']) ?>"><button class="suave">Cambiar</button></form></td>
<td><?= $x['activa'] ? '<span class="et verde">Activa</span>' : '<span class="et rojo">Suspendida</span>' ?></td><td class="acciones"><?= boton('abrir', 'Abrir', ['id' => $x['id']], '', '') . boton('activa', $x['activa'] ? 'Suspender' : 'Reactivar', ['id' => $x['id']], $x['activa'] ? '¿Suspender ' . $x['nombre'] . '? Nadie podrá checar ni entrar.' : '') ?><?php if (!$x['activa']): ?><a class="rojo-txt" href="/?p=empresas&amp;eliminar=<?= $x['id'] ?>">Eliminar</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
