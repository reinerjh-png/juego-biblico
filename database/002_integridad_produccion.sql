-- ══════════════════════════════════════════════════════════════
-- 002_integridad_produccion.sql — Integridad y restricciones pre-despliegue
-- Sistema: ¿Cuánto Sabes de la Biblia?
-- ══════════════════════════════════════════════════════════════
--
-- INSTRUCCIONES:
--   Ejecuta este script manualmente en phpMyAdmin antes de probar
--   el módulo en producción/local si ya habías importado trivia_biblica.sql.
--
-- CAMBIOS:
--   1. Normaliza posibles preguntas en estado inválido ('inactiva' -> 'pendiente').
--   2. Agrega restricción UNIQUE por partida en `castigos_asignados` para evitar
--      asignaciones duplicadas por condiciones de carrera.
-- ══════════════════════════════════════════════════════════════

UPDATE `preguntas`
SET `estado` = 'pendiente'
WHERE `estado` NOT IN ('pendiente', 'activa', 'cerrada');

ALTER TABLE `castigos_asignados`
    ADD UNIQUE KEY `uk_castigos_partida` (`partida_id`);
