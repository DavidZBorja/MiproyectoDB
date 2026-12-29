<?php
if ($accion === 'guardar') {
    $x = [texto($_POST, 'nombre', 120), texto($_POST, 'razon_social', 200), mb_strtoupper(texto($_POST, 'registro_patronal', 20)), texto($_POST, 'zona', 40)];
    if ($x[0] === '' || !isset(ZONAS[$x[3]])) {
        avisar('Revisa el nombre y la zona horaria.', 'mal');
    } else {
        consulta('UPDATE empresas SET nombre = ?, razon_social = ?, registro_patronal = ?, zona = ? WHERE id = ?', [...$x, $EMP['id']]);
        anotar('Editó los datos de la empresa');
        avisar('Datos guardados.');
    }
    ir('/?p=empresa');
}
?>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="guardar"><?= campo('nombre', 'Nombre comercial', $EMP['nombre'], 'required maxlength="120"') . campo('razon_social', 'Razón social', $EMP['razon_social'], 'maxlength="200"') . campo('registro_patronal', 'Registro patronal (IMSS)', $EMP['registro_patronal'], 'maxlength="20"') . lista('zona', 'Zona horaria', ZONAS, $EMP['zona']) ?><button>Guardar</button></form>
<section class="caja"><h2>Respaldo</h2><p>Descarga empleados, todas las checadas (también las anuladas) y la bitácora en un solo Excel. Contiene datos personales: guárdalo en un lugar seguro.</p><a class="boton" href="/exportar.php?tipo=respaldo">Descargar respaldo</a></section>
