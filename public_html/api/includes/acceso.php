<?php
/** Plantilla de las pantallas de acceso (login e instalación). Usa $titulo, $error y $campos. */
declare(strict_types=1);
encabezados_html();
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($titulo) ?> · Prospector TI</title>
<link rel="icon" href="assets/favicon.svg">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
<link rel="stylesheet" href="assets/app.css?v=1">
</head>
<body class="acceso">
<main class="card p-4">
  <p class="marca mb-1">Boran<span>OS</span>.py</p>
  <h1 class="h4 mb-3"><?= e($titulo) ?></h1>
  <?php if ($error !== ''): ?><div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <?php foreach ($campos as [$nombre, $etiqueta, $tipo, $auto]): ?>
    <div class="mb-3">
      <label class="form-label" for="<?= e($nombre) ?>"><?= e($etiqueta) ?></label>
      <input class="form-control" id="<?= e($nombre) ?>" name="<?= e($nombre) ?>" type="<?= e($tipo) ?>" autocomplete="<?= e($auto) ?>" maxlength="100" required>
    </div>
    <?php endforeach; ?>
    <button class="btn btn-primary w-100"><?= e($boton) ?></button>
  </form>
</main>
</body>
</html>
