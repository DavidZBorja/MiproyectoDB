<?php
/** Actualiza una base ya instalada sin tocar sus datos. Se puede ejecutar varias veces. */
declare(strict_types=1);

function migrar(): void
{
    $hay = static fn (string $tabla, string $col): bool => (bool) consulta('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$tabla, $col])->fetchColumn();
    // Versión 2: equipo propio, foto y ubicación
    if (!$hay('empresas', 'fotos_dias')) {
        bd()->exec('ALTER TABLE empresas ADD personal TINYINT(1) NOT NULL DEFAULT 1 AFTER activa, ADD fotos_dias SMALLINT UNSIGNED NOT NULL DEFAULT 30 AFTER personal');
    }
    if (!$hay('empleados', 'acepto')) {
        bd()->exec('ALTER TABLE empleados ADD acepto DATETIME NULL AFTER baja');
    }
    if (!$hay('empleados', 'correo')) {
        bd()->exec("ALTER TABLE empleados ADD correo VARCHAR(190) NOT NULL DEFAULT '' AFTER acepto");
    }
    if (!$hay('checadas', 'falla')) {
        bd()->exec("ALTER TABLE checadas MODIFY origen ENUM('kiosco','teletrabajo','correccion','personal') NOT NULL, ADD equipo_id INT UNSIGNED NULL AFTER kiosco_id, ADD foto TINYINT(1) NOT NULL DEFAULT 0 AFTER equipo_id,
            ADD lat DECIMAL(9,6) NULL AFTER foto, ADD lng DECIMAL(9,6) NULL AFTER lat, ADD precision_m INT UNSIGNED NULL AFTER lng, ADD falla VARCHAR(120) NOT NULL DEFAULT '' AFTER precision_m");
    }
    // Versión 3: logo y color por empresa, kiosco opcional e incidencias
    if (!$hay('empresas', 'logo')) {
        bd()->exec("ALTER TABLE empresas ADD kiosco TINYINT(1) NOT NULL DEFAULT 0 AFTER personal, ADD color VARCHAR(7) NOT NULL DEFAULT '' AFTER fotos_dias, ADD logo INT UNSIGNED NOT NULL DEFAULT 0 AFTER color");
        bd()->exec('UPDATE empresas SET kiosco = 1 WHERE personal = 0');
    }
    if (!$hay('solicitudes', 'tipo')) {
        bd()->exec("ALTER TABLE solicitudes ADD tipo VARCHAR(20) NOT NULL DEFAULT 'correccion' AFTER empleado_id");
    }
    // Versión 4: contratos y responsable de RH en lugar de supervisor
    if (!$hay('empresas', 'contacto')) {
        bd()->exec("ALTER TABLE empresas ADD contacto VARCHAR(120) NOT NULL DEFAULT '' AFTER logo, ADD contacto_tel VARCHAR(20) NOT NULL DEFAULT '' AFTER contacto, ADD contacto_correo VARCHAR(190) NOT NULL DEFAULT '' AFTER contacto_tel");
    }
    if (str_contains((string) consulta("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'usuarios' AND column_name = 'rol'")->fetchColumn(), 'supervisor')) {
        bd()->exec("ALTER TABLE usuarios MODIFY rol ENUM('general','admin','supervisor','rh') NOT NULL");
        bd()->exec("UPDATE usuarios SET rol = 'rh' WHERE rol = 'supervisor'");
        bd()->exec("ALTER TABLE usuarios MODIFY rol ENUM('general','admin','rh') NOT NULL");
    }
    // Las tablas nuevas se crean con el mismo esquema de una instalación limpia
    foreach (['equipos', 'contratos', 'horarios', 'asignaciones', 'festivos', 'vacaciones', 'prenominas', 'ajustes', 'tablas_fiscales'] as $t) {
        if (!$hay($t, 'empresa_id') && !$hay($t, 'empleado_id') && !$hay($t, 'datos') && preg_match("/CREATE TABLE IF NOT EXISTS $t .*?;/s", (string) file_get_contents(dirname(__DIR__) . '/schema.sql'), $m)) {
            bd()->exec($m[0]);
        }
    }
    // Versión 5: la licencia anual y el soporte mensual se renuevan por separado
    if (!$hay('contratos', 'cerrado')) {
        bd()->exec('ALTER TABLE contratos ADD cerrado TINYINT NOT NULL DEFAULT 0 AFTER creado');
    }
    // Versión 6: horarios, retardos y vacaciones
    if (!$hay('empleados', 'ingreso')) {
        bd()->exec('ALTER TABLE empleados ADD ingreso DATE NULL AFTER correo');
    }
    // Versión 7: prenómina
    if (!$hay('empleados', 'salario_diario')) {
        bd()->exec('ALTER TABLE empleados ADD salario_diario DECIMAL(10,2) NULL AFTER ingreso');
    }
    if (!$hay('empresas', 'nomina')) {
        bd()->exec("ALTER TABLE empresas ADD nomina VARCHAR(200) NOT NULL DEFAULT '' AFTER contacto_correo");
    }
    // Versión 8: ISR, IMSS e Infonavit
    if (!$hay('empleados', 'sbc')) {
        bd()->exec("ALTER TABLE empleados ADD sbc DECIMAL(10,2) NULL AFTER salario_diario, ADD infonavit_tipo VARCHAR(10) NOT NULL DEFAULT '' AFTER sbc, ADD infonavit_valor DECIMAL(12,4) NULL AFTER infonavit_tipo");
        bd()->exec("ALTER TABLE ajustes MODIFY tipo ENUM('percepcion','exenta','descuento') NOT NULL");
    }
}
