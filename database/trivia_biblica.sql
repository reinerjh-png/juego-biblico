-- ══════════════════════════════════════════════════════════════
-- trivia_biblica.sql — Esquema completo de la base de datos
-- Sistema: ¿Cuánto Sabes de la Biblia?
-- Compatible con MySQL 5.7+ / MariaDB 10.3+
-- ══════════════════════════════════════════════════════════════

-- En hostings compartidos como InfinityFree, no tienes permiso para crear la base de datos
-- con SQL. Debes crearla desde el Panel de Control y luego seleccionar esa BD antes de importar.
-- CREATE DATABASE IF NOT EXISTS `trivia_biblica`
--     CHARACTER SET utf8mb4
--     COLLATE utf8mb4_unicode_ci;

-- USE `trivia_biblica`;

-- ──────────────────────────────────────────────────────────────
-- TABLA: partidas (sesiones de juego)
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `partidas` (
    `id`               INT          NOT NULL AUTO_INCREMENT,
    `codigo_sala`      VARCHAR(8)   NOT NULL,
    `estado`           ENUM('esperando','en_juego','finalizada','cancelada') DEFAULT 'esperando',
    `total_preguntas`  INT          DEFAULT 5,
    `con_castigo`      TINYINT(1)   DEFAULT 0,
    `pregunta_actual`  INT          DEFAULT 0,
    `created_at`       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_codigo_sala` (`codigo_sala`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ──────────────────────────────────────────────────────────────
-- TABLA: grupos (equipos de la partida)
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `grupos` (
    `id`                INT         NOT NULL AUTO_INCREMENT,
    `partida_id`        INT         NOT NULL,
    `nombre`            VARCHAR(50) NOT NULL,
    `color_hex`         VARCHAR(7)  NOT NULL DEFAULT '#888888',
    `maximo_jugadores`  INT         DEFAULT 4,
    PRIMARY KEY (`id`),
    KEY `idx_grupos_partida` (`partida_id`),
    CONSTRAINT `fk_grupos_partida` FOREIGN KEY (`partida_id`)
        REFERENCES `partidas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ──────────────────────────────────────────────────────────────
-- TABLA: jugadores
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `jugadores` (
    `id`          INT          NOT NULL AUTO_INCREMENT,
    `partida_id`  INT          NOT NULL,
    `grupo_id`    INT          NOT NULL,
    `nickname`    VARCHAR(50)  NOT NULL,
    `sesion_id`   VARCHAR(100) DEFAULT NULL,
    `activo`      TINYINT(1)   DEFAULT 1,
    `joined_at`   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_jugadores_partida` (`partida_id`),
    KEY `idx_jugadores_grupo`   (`grupo_id`),
    CONSTRAINT `fk_jugadores_partida` FOREIGN KEY (`partida_id`)
        REFERENCES `partidas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_jugadores_grupo` FOREIGN KEY (`grupo_id`)
        REFERENCES `grupos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ──────────────────────────────────────────────────────────────
-- TABLA: preguntas de la ronda
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `preguntas` (
    `id`                  INT          NOT NULL AUTO_INCREMENT,
    `partida_id`          INT          NOT NULL,
    `orden`               INT          NOT NULL DEFAULT 1,
    `tipo`                ENUM('opcion_multiple','texto_libre','imagen') NOT NULL,
    `enunciado`           TEXT         NOT NULL,
    `resena_biblica`      TEXT         DEFAULT NULL,
    `imagen_url`          VARCHAR(255) DEFAULT NULL,
    `respuesta_correcta`  TEXT         DEFAULT NULL,
    `estado`              ENUM('pendiente','activa','cerrada') DEFAULT 'pendiente',
    PRIMARY KEY (`id`),
    KEY `idx_preguntas_partida` (`partida_id`),
    CONSTRAINT `fk_preguntas_partida` FOREIGN KEY (`partida_id`)
        REFERENCES `partidas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ──────────────────────────────────────────────────────────────
-- TABLA: opciones (para preguntas de opción múltiple)
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `opciones` (
    `id`           INT          NOT NULL AUTO_INCREMENT,
    `pregunta_id`  INT          NOT NULL,
    `texto`        VARCHAR(255) NOT NULL,
    `es_correcta`  TINYINT(1)   DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_opciones_pregunta` (`pregunta_id`),
    CONSTRAINT `fk_opciones_pregunta` FOREIGN KEY (`pregunta_id`)
        REFERENCES `preguntas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ──────────────────────────────────────────────────────────────
-- TABLA: respuestas enviadas por jugadores
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `respuestas` (
    `id`           INT          NOT NULL AUTO_INCREMENT,
    `pregunta_id`  INT          NOT NULL,
    `jugador_id`   INT          NOT NULL,
    `grupo_id`     INT          NOT NULL,
    `contenido`    MEDIUMTEXT   DEFAULT NULL,
    `hora_envio`   DATETIME(3)  DEFAULT NULL,
    `es_ganadora`  TINYINT(1)   DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_respuesta` (`pregunta_id`, `jugador_id`),
    KEY `idx_respuestas_pregunta` (`pregunta_id`),
    KEY `idx_respuestas_jugador`  (`jugador_id`),
    CONSTRAINT `fk_respuestas_pregunta` FOREIGN KEY (`pregunta_id`)
        REFERENCES `preguntas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_respuestas_jugador` FOREIGN KEY (`jugador_id`)
        REFERENCES `jugadores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ──────────────────────────────────────────────────────────────
-- TABLA: puntuación acumulada por grupo
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `puntuacion` (
    `id`           INT NOT NULL AUTO_INCREMENT,
    `partida_id`   INT NOT NULL,
    `grupo_id`     INT NOT NULL,
    `pregunta_id`  INT NOT NULL,
    `puntos`       INT DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_puntuacion_partida` (`partida_id`),
    KEY `idx_puntuacion_grupo`   (`grupo_id`),
    CONSTRAINT `fk_puntuacion_partida`  FOREIGN KEY (`partida_id`)
        REFERENCES `partidas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_puntuacion_grupo`    FOREIGN KEY (`grupo_id`)
        REFERENCES `grupos` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_puntuacion_pregunta` FOREIGN KEY (`pregunta_id`)
        REFERENCES `preguntas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ──────────────────────────────────────────────────────────────
-- TABLA: catálogo de castigos
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `castigos` (
    `id`           INT          NOT NULL AUTO_INCREMENT,
    `descripcion`  VARCHAR(255) NOT NULL,
    `activo`       TINYINT(1)   DEFAULT 1,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ──────────────────────────────────────────────────────────────
-- TABLA: castigos asignados al finalizar
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `castigos_asignados` (
    `id`                INT NOT NULL AUTO_INCREMENT,
    `partida_id`        INT NOT NULL,
    `grupo_ganador_id`  INT DEFAULT NULL,
    `grupo_perdedor_id` INT DEFAULT NULL,
    `castigo_id`        INT NOT NULL,
    `aceptado`          TINYINT(1) DEFAULT 0,
    `created_at`        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_castigos_partida` (`partida_id`),
    CONSTRAINT `fk_ca_partida`  FOREIGN KEY (`partida_id`)
        REFERENCES `partidas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ca_castigo`  FOREIGN KEY (`castigo_id`)
        REFERENCES `castigos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ──────────────────────────────────────────────────────────────
-- TABLA: votos de castigo del equipo ganador
-- ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `votos_castigo` (
    `id`         INT NOT NULL AUTO_INCREMENT,
    `partida_id` INT NOT NULL,
    `jugador_id` INT NOT NULL,
    `voto`       TINYINT(1) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_votos` (`partida_id`, `jugador_id`),
    CONSTRAINT `fk_vc_partida` FOREIGN KEY (`partida_id`) REFERENCES `partidas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_vc_jugador` FOREIGN KEY (`jugador_id`) REFERENCES `jugadores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ══════════════════════════════════════════════════════════════
-- DATOS DE EJEMPLO
-- ══════════════════════════════════════════════════════════════

-- Castigos pre-cargados
INSERT INTO `castigos` (`descripcion`, `activo`) VALUES
('Cantar un versículo bíblico en voz alta frente a todos', 1),
('Hacer 10 sentadillas mientras cita el Salmo 23', 1),
('Contar un chiste cristiano que haga reír a todos', 1),
('Imitar a un personaje bíblico durante 1 minuto', 1),
('Recitar de memoria las 10 Bienaventuranzas', 1),
('Bailar al ritmo de un himno de alabanza', 1),
('Responder 3 preguntas adicionales de trivia sin ayuda', 1);

-- ══════════════════════════════════════════════════════════════
-- PARTIDA DE EJEMPLO (para pruebas)
-- ══════════════════════════════════════════════════════════════

INSERT INTO `partidas` (`codigo_sala`, `estado`, `total_preguntas`, `con_castigo`, `pregunta_actual`)
VALUES ('BIB-DEMO', 'esperando', 5, 1, 0);

-- Grupos de ejemplo
INSERT INTO `grupos` (`partida_id`, `nombre`, `color_hex`, `maximo_jugadores`) VALUES
(1, 'Rojo',  '#E63946', 4),
(1, 'Azul',  '#457B9D', 4),
(1, 'Verde', '#2D6A4F', 4);

-- Preguntas de ejemplo
INSERT INTO `preguntas` (`partida_id`, `orden`, `tipo`, `enunciado`, `resena_biblica`, `respuesta_correcta`, `estado`) VALUES
(1, 1, 'opcion_multiple',
 '¿Cuántos años vivió Matusalén, el hombre más longevo de la Biblia?',
 'Génesis 5:27 — "Así fueron todos los días de Matusalén novecientos sesenta y nueve años; y murió." Matusalén es conocido como el hombre que más años vivió según las Escrituras.',
 '969',
 'pendiente'),
(1, 2, 'opcion_multiple',
 '¿Cuántos días estuvo Jonás en el vientre del gran pez?',
 'Jonás 1:17 — "Y preparó Jehová un gran pez que tragase a Jonás; y estuvo Jonás en el vientre del pez tres días y tres noches." Este episodio es citado por Jesús en Mateo 12:40.',
 '3',
 'pendiente'),
(1, 3, 'texto_libre',
 '¿Cuál fue el nombre del ángel que se le apareció a María para anunciarle que concebiría al hijo de Dios?',
 'Lucas 1:26-27 — "Al sexto mes el ángel Gabriel fue enviado por Dios a una ciudad de Galilea, llamada Nazaret, a una virgen desposada con un varón que se llamaba José, de la casa de David; y el nombre de la virgen era María."',
 'Gabriel',
 'pendiente'),
(1, 4, 'opcion_multiple',
 '¿Con cuántos panes y peces alimentó Jesús a más de 5,000 personas?',
 'Juan 6:9-11 — "Aquí está un muchacho, que tiene cinco panes de cebada y dos pececillos; mas ¿qué es esto para tantos?" Jesús tomó los panes y los peces, dio gracias, y distribuyó entre los que estaban recostados.',
 '5 panes y 2 peces',
 'pendiente'),
(1, 5, 'texto_libre',
 '¿Cuántos años tardó Salomón en construir el Templo de Jerusalén?',
 '1 Reyes 6:38 — "Y en el año undécimo, en el mes de Bul, que es el mes octavo, fue acabada la casa con todas sus dependencias, y con todo lo necesario. La edificó, pues, en siete años."',
 '7 años',
 'pendiente');

-- Opciones para pregunta 1 (Matusalén)
INSERT INTO `opciones` (`pregunta_id`, `texto`, `es_correcta`) VALUES
(1, '777 años',  0),
(1, '850 años',  0),
(1, '930 años',  0),
(1, '969 años',  1);

-- Opciones para pregunta 2 (Jonás)
INSERT INTO `opciones` (`pregunta_id`, `texto`, `es_correcta`) VALUES
(2, '1 día',    0),
(2, '3 días',   1),
(2, '7 días',   0),
(2, '40 días',  0);

-- Opciones para pregunta 4 (milagro panes y peces)
INSERT INTO `opciones` (`pregunta_id`, `texto`, `es_correcta`) VALUES
(4, '7 panes y 3 peces',  0),
(4, '5 panes y 2 peces',  1),
(4, '10 panes y 5 peces', 0),
(4, '2 panes y 1 pez',    0);
