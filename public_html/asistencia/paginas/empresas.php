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
            avisar('Empresa creada. Completa la razón social y el registro patronal.');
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
        } elseif ($accion === 'activa') {
            consulta('UPDATE empresas SET activa = 1 - activa WHERE id = ?', [$id]);
            bitacora($id, $U['usuario'], $x['activa'] ? 'Suspendió la empresa' : 'Reactivó la empresa');
            avisar($x['activa'] ? 'Empresa suspendida. Sus datos se conservan.' : 'Empresa reactivada.');
        }
    }
    ir('/?p=empresas');
}
$es = consulta('SELECT e.*, (SELECT COUNT(*) FROM empleados x WHERE x.empresa_id = e.id AND x.activo = 1) AS n FROM empresas e ORDER BY e.nombre')->fetchAll();
?>
<form method="post" enctype="multipart/form-data" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="crear"><?= campo('nombre', 'Nombre de la empresa', '', 'required maxlength="120"') . campo('codigo', 'Código corto', '', 'required maxlength="30" pattern="[a-z0-9\-]{3,30}" autocapitalize="none" placeholder="mi-cliente"', 'Aparece en el enlace de los empleados.') . campo('max', 'Máximo de empleados', 100, 'type="number" min="1" max="1000" required') ?><label>Logo<input type="file" name="logo" accept="image/png,image/jpeg,image/webp"><small>Opcional. La app toma su color.</small></label><button>Crear empresa</button></form>
<?php if ($es): ?><div class="tabla"><table><thead><tr><th>Empresa</th><th>Código</th><th>Empleados</th><th>Máximo</th><th>Estado</th><th>Acciones</th></tr></thead><tbody><?php foreach ($es as $x): ?><tr><td><?= marca_html($x) ?></td><td><?= e($x['codigo']) ?></td><td><?= $x['n'] ?></td>
<td><form method="post" class="enlinea"><?= token() ?><input type="hidden" name="accion" value="max"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input class="corto" name="max" type="number" min="1" max="1000" value="<?= $x['max_empleados'] ?>" aria-label="Máximo de <?= e($x['nombre']) ?>"><button class="suave">Cambiar</button></form></td>
<td><?= $x['activa'] ? '<span class="et verde">Activa</span>' : '<span class="et rojo">Suspendida</span>' ?></td><td class="acciones"><?= boton('abrir', 'Abrir', ['id' => $x['id']], '', '') . boton('activa', $x['activa'] ? 'Suspender' : 'Reactivar', ['id' => $x['id']], $x['activa'] ? '¿Suspender ' . $x['nombre'] . '? Nadie podrá checar ni entrar.' : '') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
