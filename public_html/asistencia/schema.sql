-- Control de asistencia · estructura (MySQL 5.7+ / MariaDB 10.4+). La crea instalar.php.
-- Todas las horas se guardan en UTC y se muestran en la zona horaria de cada empresa.

CREATE TABLE IF NOT EXISTS empresas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(30) NOT NULL UNIQUE,
  nombre VARCHAR(120) NOT NULL,
  razon_social VARCHAR(200) NOT NULL DEFAULT '',
  registro_patronal VARCHAR(20) NOT NULL DEFAULT '',
  zona VARCHAR(40) NOT NULL DEFAULT 'America/Mexico_City',
  max_empleados SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  activa TINYINT(1) NOT NULL DEFAULT 1,
  -- 1: todos pueden checar desde su propio equipo; 0: solo teletrabajo y modalidad mixta
  personal TINYINT(1) NOT NULL DEFAULT 1,
  -- 1: además hay equipos compartidos (kioscos)
  kiosco TINYINT(1) NOT NULL DEFAULT 0,
  -- Días que se conservan las fotos
  fotos_dias SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  color VARCHAR(7) NOT NULL DEFAULT '',
  -- Versión del logo; 0 si no tiene
  logo INT UNSIGNED NOT NULL DEFAULT 0,
  -- A quién se avisa para renovar
  contacto VARCHAR(120) NOT NULL DEFAULT '',
  contacto_tel VARCHAR(20) NOT NULL DEFAULT '',
  contacto_correo VARCHAR(190) NOT NULL DEFAULT '',
  -- Reglas de la prenómina en JSON
  nomina VARCHAR(200) NOT NULL DEFAULT '',
  creada DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- empresa_id NULL: administrador general (BoranOS.py)
CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NULL,
  usuario VARCHAR(60) NOT NULL UNIQUE,
  nombre VARCHAR(120) NOT NULL,
  clave_hash VARCHAR(255) NOT NULL,
  rol ENUM('general','admin','rh') NOT NULL,
  area VARCHAR(80) NOT NULL DEFAULT '',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  cambiar_clave TINYINT(1) NOT NULL DEFAULT 0,
  -- Cambia con la contraseña: cierra las demás sesiones abiertas
  version INT UNSIGNED NOT NULL DEFAULT 1,
  FOREIGN KEY (empresa_id) REFERENCES empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS empleados (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  numero INT UNSIGNED NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  curp VARCHAR(18) NOT NULL DEFAULT '',
  puesto VARCHAR(100) NOT NULL DEFAULT '',
  area VARCHAR(80) NOT NULL DEFAULT '',
  modalidad ENUM('presencial','teletrabajo','mixta') NOT NULL DEFAULT 'presencial',
  jornada_min SMALLINT UNSIGNED NOT NULL DEFAULT 480,
  pin_hash VARCHAR(255) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  baja DATETIME NULL,
  -- Cuándo aceptó el uso de foto y ubicación
  acepto DATETIME NULL,
  correo VARCHAR(190) NOT NULL DEFAULT '',
  -- Para la antigüedad y las vacaciones
  ingreso DATE NULL,
  -- Antes de impuestos, para la prenómina
  salario_diario DECIMAL(10,2) NULL,
  -- Salario base de cotización. Vacío: se estima
  sbc DECIMAL(10,2) NULL,
  infonavit_tipo VARCHAR(10) NOT NULL DEFAULT '',
  infonavit_valor DECIMAL(12,4) NULL,
  creado DATETIME NOT NULL,
  UNIQUE KEY numero (empresa_id, numero),
  FOREIGN KEY (empresa_id) REFERENCES empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kioscos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(80) NOT NULL,
  codigo_hash CHAR(64) NULL,
  codigo_vence DATETIME NULL,
  token_hash CHAR(64) NULL UNIQUE,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  ultimo_uso DATETIME NULL,
  KEY codigo (codigo_hash),
  FOREIGN KEY (empresa_id) REFERENCES empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una checada nunca se edita ni se borra: se anula y, si hace falta, se agrega otra
CREATE TABLE IF NOT EXISTS checadas (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  empleado_id INT UNSIGNED NOT NULL,
  tipo ENUM('entrada','descanso_inicio','descanso_fin','salida') NOT NULL,
  momento DATETIME NOT NULL,
  origen ENUM('kiosco','teletrabajo','correccion','personal') NOT NULL,
  kiosco_id INT UNSIGNED NULL,
  equipo_id INT UNSIGNED NULL,
  foto TINYINT(1) NOT NULL DEFAULT 0,
  lat DECIMAL(9,6) NULL,
  lng DECIMAL(9,6) NULL,
  -- Margen de error de la ubicación, en metros
  precision_m INT UNSIGNED NULL,
  -- Qué falló cuando se usó el PIN en lugar de foto y ubicación
  falla VARCHAR(120) NOT NULL DEFAULT '',
  usuario_id INT UNSIGNED NULL,
  motivo VARCHAR(255) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  registrada DATETIME NOT NULL,
  anulada DATETIME NULL,
  anulada_por INT UNSIGNED NULL,
  anulada_motivo VARCHAR(255) NOT NULL DEFAULT '',
  KEY empleado (empleado_id, momento),
  KEY empresa (empresa_id, momento),
  FOREIGN KEY (empresa_id) REFERENCES empresas (id),
  FOREIGN KEY (empleado_id) REFERENCES empleados (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Celulares y computadoras vinculados por cada empleado
CREATE TABLE IF NOT EXISTS equipos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empleado_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  nombre VARCHAR(60) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado DATETIME NOT NULL,
  ultimo_uso DATETIME NOT NULL,
  KEY empleado (empleado_id, activo),
  FOREIGN KEY (empleado_id) REFERENCES empleados (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS solicitudes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  empleado_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(20) NOT NULL DEFAULT 'correccion',
  fecha DATE NOT NULL,
  detalle VARCHAR(500) NOT NULL,
  estado ENUM('pendiente','aceptada','rechazada') NOT NULL DEFAULT 'pendiente',
  respuesta VARCHAR(500) NOT NULL DEFAULT '',
  creada DATETIME NOT NULL,
  resuelta DATETIME NULL,
  resuelta_por INT UNSIGNED NULL,
  KEY empresa (empresa_id, estado),
  FOREIGN KEY (empresa_id) REFERENCES empresas (id),
  FOREIGN KEY (empleado_id) REFERENCES empleados (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Al cambiar las horas se crea otra versión, así los días pasados conservan su horario
CREATE TABLE IF NOT EXISTS horarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(60) NOT NULL,
  -- {"1":["09:00","18:00"]}, 1 es lunes
  dias VARCHAR(400) NOT NULL,
  tolerancia SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  comida SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (empresa_id) REFERENCES empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- horario_id NULL: sin horario desde esa fecha
CREATE TABLE IF NOT EXISTS asignaciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  empleado_id INT UNSIGNED NOT NULL,
  horario_id INT UNSIGNED NULL,
  desde DATE NOT NULL,
  UNIQUE KEY empleado (empleado_id, desde),
  FOREIGN KEY (empresa_id) REFERENCES empresas (id),
  FOREIGN KEY (empleado_id) REFERENCES empleados (id),
  FOREIGN KEY (horario_id) REFERENCES horarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS festivos (
  empresa_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  nombre VARCHAR(80) NOT NULL,
  PRIMARY KEY (empresa_id, fecha),
  FOREIGN KEY (empresa_id) REFERENCES empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacaciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  empleado_id INT UNSIGNED NOT NULL,
  desde DATE NOT NULL,
  hasta DATE NOT NULL,
  dias SMALLINT UNSIGNED NOT NULL,
  nota VARCHAR(300) NOT NULL DEFAULT '',
  estado ENUM('pendiente','aprobada','rechazada','cancelada') NOT NULL DEFAULT 'pendiente',
  respuesta VARCHAR(300) NOT NULL DEFAULT '',
  creada DATETIME NOT NULL,
  resuelta DATETIME NULL,
  resuelta_por INT UNSIGNED NULL,
  KEY empresa (empresa_id, estado),
  KEY empleado (empleado_id, desde),
  FOREIGN KEY (empresa_id) REFERENCES empresas (id),
  FOREIGN KEY (empleado_id) REFERENCES empleados (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- datos: copia de los importes al cerrar, para que ya no cambien
CREATE TABLE IF NOT EXISTS prenominas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  tipo ENUM('semanal','catorcenal','quincenal','mensual') NOT NULL,
  desde DATE NOT NULL,
  hasta DATE NOT NULL,
  estado ENUM('abierta','cerrada') NOT NULL DEFAULT 'abierta',
  datos MEDIUMTEXT NULL,
  creada DATETIME NOT NULL,
  cerrada DATETIME NULL,
  cerrada_por INT UNSIGNED NULL,
  UNIQUE KEY empresa (empresa_id, desde),
  FOREIGN KEY (empresa_id) REFERENCES empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ajustes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  prenomina_id INT UNSIGNED NOT NULL,
  empleado_id INT UNSIGNED NOT NULL,
  tipo ENUM('percepcion','exenta','descuento') NOT NULL,
  concepto VARCHAR(80) NOT NULL,
  importe DECIMAL(10,2) NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  FOREIGN KEY (prenomina_id) REFERENCES prenominas (id),
  FOREIGN KEY (empleado_id) REFERENCES empleados (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tarifas y cuotas que cambian cada año, comunes a todas las empresas
CREATE TABLE IF NOT EXISTS tablas_fiscales (
  desde DATE PRIMARY KEY,
  datos TEXT NOT NULL,
  revisada TINYINT NOT NULL DEFAULT 0,
  actualizada DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada renovación es un renglón nuevo; importes sin IVA y su IVA
CREATE TABLE IF NOT EXISTS contratos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  plan ENUM('mensual','anual') NOT NULL,
  inicio DATE NOT NULL,
  fin DATE NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  iva DECIMAL(10,2) NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  creado DATETIME NOT NULL,
  -- 1: el cliente ya no lo renueva, queda en el historial y no avisa
  cerrado TINYINT NOT NULL DEFAULT 0,
  KEY empresa (empresa_id, fin),
  FOREIGN KEY (empresa_id) REFERENCES empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bitacora (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NULL,
  usuario VARCHAR(60) NOT NULL,
  accion VARCHAR(255) NOT NULL,
  motivo VARCHAR(255) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  momento DATETIME NOT NULL,
  KEY empresa (empresa_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intentos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clave CHAR(64) NOT NULL,
  momento INT UNSIGNED NOT NULL,
  KEY clave (clave, momento),
  KEY momento (momento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
