USE `trivia_biblica`;

-- Agregar opción para habilitar castigos en partidas existentes
ALTER TABLE `partidas` ADD COLUMN `con_castigo` TINYINT(1) DEFAULT 0 AFTER `total_preguntas`;

-- Tablas requeridas para que los jugadores del equipo ganador puedan votar y elegir el castigo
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
