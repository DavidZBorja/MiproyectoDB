<?php
/** Panel de prospectos. Los datos se cargan con assets/app.js desde api/. */
declare(strict_types=1);
require __DIR__ . '/includes/inicio.php';
exigir_sesion();
encabezados_html();
$opciones = static function (array $o): string {
    return implode('', array_map(static fn ($v, $t) => '<option value="' . e((string) $v) . '">' . e($t) . '</option>', array_keys($o), $o));
};
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="csrf" content="<?= e($_SESSION['csrf']) ?>">
<title>Prospector TI · BoranOS.py</title>
<link rel="icon" href="assets/favicon.svg">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" integrity="sha384-CK2SzKma4jA5H/MXDUU7i1TqZlCFaD4T01vtyDFvPlD97JQyS+IsSh1nI2EFbpyk" crossorigin="anonymous">
<link rel="stylesheet" href="assets/app.css?v=1">
</head>
<body>
<nav class="navbar border-bottom sticky-top">
  <div class="container-fluid px-3 px-lg-4">
    <span class="marca">Prospector TI <small>Boran<span>OS</span>.py</small></span>
    <div class="d-flex gap-2">
      <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#m-ajustes"><i class="bi bi-gear"></i><span class="d-none d-sm-inline"> Ajustes</span></button>
      <form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><button class="btn btn-sm btn-outline-secondary" aria-label="Cerrar sesión"><i class="bi bi-box-arrow-right"></i><span class="d-none d-sm-inline"> Salir</span></button></form>
    </div>
  </div>
</nav>

<main class="container-fluid px-3 px-lg-4 py-4">
  <div class="row g-3 mb-4">
    <?php foreach ([['total', 'Total de prospectos', '{}'], ['web', 'Oportunidades web', '{"oportunidad":"web"}'], ['m365', 'Oportunidades M365', '{"oportunidad":"m365"}'],
        ['alta', 'Prioridad alta', '{"prioridad":"Alta"}'], ['seguimiento', 'Seguimientos para hoy', '{"seguimiento":"1"}']] as [$id, $t, $filtro]): ?>
    <div class="col-6 col-lg"><button class="metrica" data-filtro="<?= e($filtro) ?>"><span><?= e($t) ?></span><b id="k-<?= $id ?>">–</b></button></div>
    <?php endforeach; ?>
  </div>

  <div class="d-flex flex-wrap gap-2 mb-3">
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#m-buscar"><i class="bi bi-geo-alt"></i> Buscar negocios</button>
    <button class="btn btn-outline-light" data-bs-toggle="modal" data-bs-target="#m-nuevo"><i class="bi bi-plus-lg"></i> Nuevo</button>
    <button class="btn btn-outline-light" data-bs-toggle="modal" data-bs-target="#m-csv"><i class="bi bi-upload"></i> Importar CSV</button>
    <button class="btn btn-outline-warning" id="b-pendientes" hidden></button>
    <a class="btn btn-outline-light ms-sm-auto" id="b-exportar" href="export.php"><i class="bi bi-file-earmark-spreadsheet"></i> Exportar a Excel</a>
  </div>

  <section class="card p-3 mb-3" id="progreso" hidden aria-live="polite">
    <div class="d-flex justify-content-between align-items-center mb-2"><span id="p-texto"></span><button class="btn btn-sm btn-outline-secondary" id="p-detener">Detener</button></div>
    <div class="progress" role="progressbar" aria-label="Avance de la auditoría"><div class="progress-bar" id="p-barra"></div></div>
  </section>

  <form class="row g-2 mb-3" id="filtros">
    <div class="col-12 col-lg"><input class="form-control" type="search" name="texto" maxlength="80" placeholder="Buscar por nombre, giro, zona, teléfono o notas" aria-label="Buscar"></div>
    <div class="col-6 col-md-3 col-lg-auto"><select class="form-select" name="oportunidad" aria-label="Oportunidad"><?= $opciones(['' => 'Toda oportunidad', 'web' => 'Diseño web', 'm365' => 'Microsoft 365', 'mantenimiento' => 'Mantenimiento']) ?></select></div>
    <div class="col-6 col-md-3 col-lg-auto"><select class="form-select" name="prioridad" aria-label="Prioridad"><?= $opciones(['' => 'Toda prioridad', 'Alta' => 'Alta', 'Media' => 'Media', 'Baja' => 'Baja']) ?></select></div>
    <div class="col-6 col-md-3 col-lg-auto"><select class="form-select" name="estado" aria-label="Estado"><?= $opciones(['' => 'Todo estado'] + array_combine(ESTADOS, ESTADOS)) ?></select></div>
    <div class="col-6 col-md-3 col-lg-auto"><select class="form-select" name="origen" aria-label="Origen"><?= $opciones(['' => 'Todo origen', 'web' => 'Mi sitio web', 'places' => 'Google Maps', 'csv' => 'CSV', 'manual' => 'Manual']) ?></select></div>
    <input type="hidden" name="seguimiento" value="">
  </form>

  <div class="card">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Negocio</th><th class="d-none d-md-table-cell">Web</th><th class="d-none d-md-table-cell">Correo</th><th class="d-none d-xl-table-cell">Oportunidades</th><th>Prioridad</th><th class="d-none d-sm-table-cell">Estado</th><th><span class="visually-hidden">Acciones</span></th></tr></thead>
        <tbody id="filas"></tbody>
      </table>
    </div>
    <p class="text-center text-secondary py-5 mb-0" id="vacio" hidden></p>
  </div>
  <nav class="d-flex justify-content-between align-items-center mt-3" aria-label="Páginas"><span class="text-secondary" id="cuenta"></span>
    <div class="btn-group"><button class="btn btn-outline-secondary" id="ant">Anterior</button><button class="btn btn-outline-secondary" id="sig">Siguiente</button></div></nav>
</main>

<!-- Buscar en Google Places -->
<div class="modal fade" id="m-buscar" tabindex="-1" aria-labelledby="t-buscar"><div class="modal-dialog"><form class="modal-content" id="f-buscar">
  <div class="modal-header"><h2 class="modal-title h5" id="t-buscar">Buscar negocios en Google Maps</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <label class="form-label" for="b-giro">Giro</label><input class="form-control mb-3" id="b-giro" name="giro" list="giros" maxlength="100" required placeholder="despacho contable">
    <datalist id="giros"><option>despacho contable</option><option>clínica dental</option><option>logística</option><option>notaría</option><option>inmobiliaria</option><option>escuela privada</option><option>despacho de abogados</option><option>constructora</option></datalist>
    <label class="form-label" for="b-zona">Ciudad o zona</label><input class="form-control mb-3" id="b-zona" name="zona" maxlength="120" required placeholder="Álvaro Obregón, Ciudad de México">
    <label class="form-label" for="b-paginas">Cuántos resultados</label><select class="form-select" id="b-paginas" name="paginas"><option value="1">Hasta 20 (1 búsqueda)</option><option value="2">Hasta 40 (2 búsquedas)</option><option value="3">Hasta 60 (3 búsquedas)</option></select>
    <p class="form-text mb-0" id="uso"></p>
  </div>
  <div class="modal-footer"><button class="btn btn-primary">Buscar y auditar</button></div>
</form></div></div>

<!-- Alta manual -->
<div class="modal fade" id="m-nuevo" tabindex="-1" aria-labelledby="t-nuevo"><div class="modal-dialog"><form class="modal-content" id="f-nuevo">
  <div class="modal-header"><h2 class="modal-title h5" id="t-nuevo">Nuevo prospecto</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body row g-3 m-0">
    <?php foreach ([['nombre', 'Nombre del negocio', 'text', 160, 12], ['telefono', 'Teléfono', 'tel', 40, 6], ['correo', 'Correo', 'email', 160, 6], ['url', 'Sitio web o red social', 'text', 500, 12], ['giro', 'Giro', 'text', 100, 6], ['zona', 'Zona', 'text', 120, 6]] as [$n, $t, $tipo, $max, $col]): ?>
    <div class="col-<?= $col ?>"><label class="form-label" for="n-<?= $n ?>"><?= e($t) ?></label><input class="form-control" id="n-<?= $n ?>" name="<?= $n ?>" type="<?= $tipo ?>" maxlength="<?= $max ?>"<?= $n === 'nombre' ? ' required' : '' ?>></div>
    <?php endforeach; ?>
    <div class="col-12"><label class="form-label" for="n-notas">Notas</label><textarea class="form-control" id="n-notas" name="notas" rows="2" maxlength="5000"></textarea></div>
  </div>
  <div class="modal-footer"><button class="btn btn-primary">Guardar y auditar</button></div>
</form></div></div>

<!-- CSV -->
<div class="modal fade" id="m-csv" tabindex="-1" aria-labelledby="t-csv"><div class="modal-dialog"><form class="modal-content" id="f-csv">
  <div class="modal-header"><h2 class="modal-title h5" id="t-csv">Importar CSV</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><p>Columnas: <code>nombre,telefono,url,giro,zona</code>. Hasta 1,000 filas.</p><input class="form-control" type="file" name="archivo" accept=".csv,text/csv" required aria-label="Archivo CSV"></div>
  <div class="modal-footer"><button class="btn btn-primary">Importar y auditar</button></div>
</form></div></div>

<!-- Detalle y seguimiento -->
<div class="modal fade" id="m-lead" tabindex="-1" aria-labelledby="t-lead"><div class="modal-dialog modal-lg modal-dialog-scrollable"><form class="modal-content" id="f-lead">
  <div class="modal-header"><h2 class="modal-title h5" id="t-lead"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <dl class="datos" id="l-datos"></dl>
    <div class="row g-3">
      <div class="col-sm-6"><label class="form-label" for="l-estado">Estado</label><select class="form-select" id="l-estado" name="estado"><?= $opciones(array_combine(ESTADOS, ESTADOS)) ?></select></div>
      <div class="col-sm-6"><label class="form-label" for="l-fecha">Próximo contacto</label><input class="form-control" id="l-fecha" name="proximo_contacto" type="date"></div>
      <div class="col-12"><label class="form-label" for="l-notas">Notas</label><textarea class="form-control" id="l-notas" name="notas" rows="6" maxlength="5000"></textarea></div>
    </div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-danger me-auto" id="l-eliminar">Eliminar</button><button type="button" class="btn btn-outline-light" id="l-auditar">Volver a auditar</button><button class="btn btn-primary">Guardar</button></div>
</form></div></div>

<!-- Ajustes -->
<div class="modal fade" id="m-ajustes" tabindex="-1" aria-labelledby="t-ajustes"><div class="modal-dialog"><form class="modal-content" id="f-ajustes" autocomplete="off">
  <div class="modal-header"><h2 class="modal-title h5" id="t-ajustes">Ajustes</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <label class="form-label" for="a-firma">Cómo te presentas en WhatsApp</label><input class="form-control mb-3" id="a-firma" name="firma" maxlength="80" placeholder="David, de BoranOS.py">
    <label class="form-label" for="a-llave">API Key de Google Places</label><input class="form-control" id="a-llave" name="google_api_key" type="password" maxlength="200" autocomplete="off"><p class="form-text mb-4" id="a-llave-t"></p>
    <h3 class="h6">Cambiar contraseña</h3>
    <label class="form-label" for="a-actual">Contraseña actual</label><input class="form-control mb-2" id="a-actual" name="clave_actual" type="password" autocomplete="current-password">
    <label class="form-label" for="a-nueva">Contraseña nueva (mínimo 10 caracteres)</label><input class="form-control" id="a-nueva" name="clave_nueva" type="password" autocomplete="new-password">
  </div>
  <div class="modal-footer"><button class="btn btn-primary">Guardar</button></div>
</form></div></div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="avisos" aria-live="polite"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous" defer></script>
<script src="assets/app.js?v=1" defer></script>
</body>
</html>
