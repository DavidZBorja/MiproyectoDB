-- Prospector TI · estructura de la base de datos (MySQL 5.7+ / MariaDB 10.4+)
-- Se puede importar en phpMyAdmin o dejar que instalar.php la cree.

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(60) NOT NULL UNIQUE,
  clave_hash VARCHAR(255) NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intentos_login (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_hash CHAR(64) NOT NULL,
  momento INT UNSIGNED NOT NULL,
  KEY ip_momento (ip_hash, momento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS configuracion (
  clave VARCHAR(60) NOT NULL PRIMARY KEY,
  valor TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(160) NOT NULL,
  telefono VARCHAR(40) NOT NULL DEFAULT '',
  correo VARCHAR(160) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL DEFAULT '',
  giro VARCHAR(100) NOT NULL DEFAULT '',
  zona VARCHAR(120) NOT NULL DEFAULT '',
  direccion VARCHAR(300) NOT NULL DEFAULT '',
  calificacion DECIMAL(2,1) NULL,
  resenas INT UNSIGNED NOT NULL DEFAULT 0,
  origen ENUM('places','csv','manual','web') NOT NULL DEFAULT 'manual',
  -- Servicio que pidió quien escribió desde el sitio: web, m365, mantenimiento
  interes VARCHAR(20) NOT NULL DEFAULT '',
  -- Evitan duplicados: por dominio y por nombre + zona
  dominio VARCHAR(190) NULL,
  clave_nombre CHAR(40) NOT NULL,
  -- Resultado de la auditoría
  web_estado VARCHAR(20) NOT NULL DEFAULT '',
  web_http SMALLINT UNSIGNED NULL,
  web_detalle VARCHAR(255) NOT NULL DEFAULT '',
  correo_estado VARCHAR(20) NOT NULL DEFAULT '',
  correo_detalle VARCHAR(255) NOT NULL DEFAULT '',
  opp_web TINYINT(1) NOT NULL DEFAULT 0,
  opp_m365 TINYINT(1) NOT NULL DEFAULT 0,
  opp_mantenimiento TINYINT(1) NOT NULL DEFAULT 0,
  puntaje TINYINT UNSIGNED NOT NULL DEFAULT 0,
  prioridad ENUM('Alta','Media','Baja') NOT NULL DEFAULT 'Baja',
  auditado DATETIME NULL,
  -- Seguimiento
  estado ENUM('Pendiente','Contactado','Cotizado','Cerrado','Descartado') NOT NULL DEFAULT 'Pendiente',
  notas TEXT NOT NULL,
  proximo_contacto DATE NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY dominio (dominio),
  UNIQUE KEY clave_nombre (clave_nombre),
  KEY prioridad (prioridad, puntaje),
  KEY estado (estado),
  KEY auditado (auditado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
