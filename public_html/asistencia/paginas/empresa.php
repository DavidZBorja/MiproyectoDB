<?php
$modos = ['personal' => 'Cada quien en su celular o computadora', 'ambos' => 'En su equipo y también en un equipo compartido (kiosco)', 'kiosco' => 'Solo en kiosco, salvo teletrabajo y mixta'];
$plazos = [15 => '15 días', 30 => '30 días', 60 => '60 días', 90 => '90 días'];
if ($accion === 'guardar') {
    $modo = texto($_POST, 'modo', 10);
    $x = [texto($_POST, 'nombre', 120), texto($_POST, 'razon_social', 200), mb_strtoupper(texto($_POST, 'registro_patronal', 20)), texto($_POST, 'zona', 40), (int) ($modo !== 'kiosco'), (int) ($modo !== 'personal'), (int) texto($_POST, 'fotos_dias', 3)];
    if ($x[0] === '' || !isset(ZONAS[$x[3]]) || !isset($plazos[$x[6]]) || !isset($modos[$modo])) {
        avisar('Revisa el nombre y la zona horaria.', 'mal');
    } else {
        consulta('UPDATE empresas SET nombre = ?, razon_social = ?, registro_patronal = ?, zona = ?, personal = ?, kiosco = ?, fotos_dias = ? WHERE id = ?', [...$x, $EMP['id']]);
        anotar('Editó los datos de la empresa');
        avisar('Datos guardados.');
    }
    ir('/?p=empresa');
}
if ($accion === 'marca' || $accion === 'quitar_logo') {
    $color = texto($_POST, 'color', 7);
    $auto = texto($_POST, 'auto', 1) === '1';
    $sube = ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $delLogo = $sube && $accion === 'marca' ? guardar_logo((int) $EMP['id'], $_FILES['logo']) : null;
    if ($accion === 'quitar_logo') {
        consulta("UPDATE empresas SET logo = 0, color = '' WHERE id = ?", [$EMP['id']]);
        foreach ([0, 180, 192, 512] as $n) {
            @unlink(ruta_logo((int) $EMP['id'], $n));
        }
        anotar('Quitó el logo');
        avisar('Se quitó el logo.');
    } elseif ($sube && $delLogo === null) {
        avisar('Ese archivo no sirve como logo. Usa una imagen PNG, JPG o WebP de hasta 5 MB.', 'mal');
    } elseif (!preg_match('/^#[0-9a-f]{6}$/i', $color)) {
        avisar('Elige un color.', 'mal');
    } else {
        $color = $sube && $auto ? ($delLogo === '' ? '' : color_legible($delLogo)) : color_legible($color);
        consulta('UPDATE empresas SET color = ?, logo = ? WHERE id = ?', [$color, $sube ? time() : $EMP['logo'], $EMP['id']]);
        anotar($sube ? 'Cambió el logo y el color' : 'Cambió el color');
        avisar('Imagen guardada. Así la verán tus empleados.');
    }
    ir('/?p=empresa');
}
?>
<?= $U['rol'] === 'admin' ? aviso_vigencia($EMP, true) : '' ?>
<form method="post" enctype="multipart/form-data" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="marca"><div class="muestra"><?php if ($EMP['logo']): ?><img src="<?= e(url_marca($EMP, 'logo')) ?>" alt="Logo actual"><?php else: ?><span class="nota">Todavía no hay logo</span><?php endif; ?></div>
<label>Logo de la empresa<input type="file" name="logo" accept="image/png,image/jpeg,image/webp"><small>PNG, JPG o WebP. De preferencia, PNG con fondo transparente.</small></label>
<div><?= campo('color', 'Color de los botones', $EMP['color'] ?: COLOR_BASE, 'type="color"', 'Si es muy claro, se oscurece para que se lea.') ?><label class="marcar"><input type="checkbox" name="auto" value="1" checked> Al subir un logo, tomar su color</label></div>
<button>Guardar imagen</button></form>
<?php if ($EMP['logo']): ?><p><?= boton('quitar_logo', 'Quitar logo', [], '¿Quitar el logo y volver al color original?') ?></p><?php endif; ?>
<h2>Datos y reglas</h2>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="guardar"><?= campo('nombre', 'Nombre comercial', $EMP['nombre'], 'required maxlength="120"') . campo('razon_social', 'Razón social', $EMP['razon_social'], 'maxlength="200"') . campo('registro_patronal', 'Registro patronal (IMSS)', $EMP['registro_patronal'], 'maxlength="20"') . lista('zona', 'Zona horaria', ZONAS, $EMP['zona']) . lista('modo', 'Dónde registran su asistencia', $modos, !$EMP['kiosco'] ? 'personal' : ($EMP['personal'] ? 'ambos' : 'kiosco')) . lista('fotos_dias', 'Conservar las fotos', $plazos, $EMP['fotos_dias']) ?><button>Guardar</button></form>
<section class="caja"><h2>Respaldo</h2><p>Descarga empleados, todas las checadas (también las anuladas) y la bitácora en un solo Excel. No incluye las fotos. Contiene datos personales: guárdalo en un lugar seguro.</p><a class="boton" href="/exportar.php?tipo=respaldo">Descargar respaldo</a></section>
