-- ============================================
-- Autopub - Esquema de base de datos MySQL
-- Hosting compartido: Hostinger
-- ============================================

-- IMPORTANTE: seleccioná tu base de datos (u947716747_autopub) antes de importar.
-- No se incluye CREATE DATABASE ni USE para evitar errores de permisos en hosting compartido.

-- -----------------------------------------------------
-- Tabla: ofertas_laborales
-- Datos extraídos de la foto (visión + revisión humana)
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `ofertas_laborales` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `titulo_puesto` VARCHAR(255) NOT NULL,
    `empresa` VARCHAR(255) DEFAULT NULL,
    `empresa_conocida` TINYINT(1) DEFAULT 0,
    `aviso_pago` TINYINT(1) DEFAULT 0,
    `localidad` VARCHAR(100) NOT NULL,
    `descripcion` TEXT DEFAULT NULL,
    `tareas` TEXT DEFAULT NULL,
    `requisitos` TEXT DEFAULT NULL,
    `info_extra` TEXT DEFAULT NULL,
    `como_postularse` TEXT DEFAULT NULL,
    `fuente` VARCHAR(500) DEFAULT NULL,
    `imagen_original` VARCHAR(500) NOT NULL,
    `recurso_portada` VARCHAR(500) DEFAULT NULL,
    `estado` ENUM('pendiente_ia','extraido','revisado','generado','publicado','error') NOT NULL DEFAULT 'pendiente_ia',
    `fecha_creacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `fecha_publicacion` TIMESTAMP NULL DEFAULT NULL,
    `horario_publicacion` TIME NULL DEFAULT NULL,
    `url_blog` VARCHAR(500) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_estado` (`estado`),
    KEY `idx_fecha_creacion` (`fecha_creacion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Tabla: publicaciones_blog
-- Rastro de lo enviado a Blogger
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `publicaciones_blog` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `oferta_id` INT UNSIGNED NOT NULL,
    `titulo` VARCHAR(255) NOT NULL,
    `resumen_seo` TEXT DEFAULT NULL,
    `etiquetas` VARCHAR(255) DEFAULT NULL,
    `contenido_html` LONGTEXT DEFAULT NULL,
    `estado_blogger` ENUM('borrador','enviado','publicado','error') NOT NULL DEFAULT 'enviado',
    `url_publicado` VARCHAR(500) DEFAULT NULL,
    `fecha_enviado` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `intento_email` INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    KEY `idx_oferta_id` (`oferta_id`),
    CONSTRAINT `fk_pub_oferta` FOREIGN KEY (`oferta_id`) REFERENCES `ofertas_laborales` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Tabla: piezas_redes_sociales
-- Una fila por plataforma: Facebook, Instagram, LinkedIn
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `piezas_redes_sociales` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `oferta_id` INT UNSIGNED NOT NULL,
    `plataforma` ENUM('facebook','instagram','linkedin','facebook_historia','instagram_historia') NOT NULL,
    `archivo_imagen` VARCHAR(500) NOT NULL,
    `texto_copia` TEXT NOT NULL,
    `estado` ENUM('generado','descargado','enviado_make','publicado') NOT NULL DEFAULT 'generado',
    `fecha_generacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_oferta_plataforma` (`oferta_id`, `plataforma`),
    CONSTRAINT `fk_pieza_oferta` FOREIGN KEY (`oferta_id`) REFERENCES `ofertas_laborales` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Tabla: log_ejecucion
-- Auditoría de acciones del sistema
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `log_ejecucion` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `accion` VARCHAR(100) NOT NULL,
    `detalle` TEXT DEFAULT NULL,
    `fecha` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_fecha` (`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Tabla: configuracion
-- Ajustes administrables: prompts de IA por canal y API Keys.
-- La aplicación también la crea automáticamente si no existe.
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `configuracion` (
    `clave` VARCHAR(100) NOT NULL,
    `valor` LONGTEXT DEFAULT NULL,
    `actualizado_en` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- Fin del esquema
-- ============================================
