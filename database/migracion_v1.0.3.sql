-- ══════════════════════════════════════════════════════════════
-- migracion_v1.0.3.sql — Migración para servidor de producción
-- Sistema: ¿Cuánto Sabes de la Biblia?
-- ══════════════════════════════════════════════════════════════
--
-- INSTRUCCIONES:
--   Ejecuta este script en el panel de tu hosting (phpMyAdmin, etc.)
--   seleccionando primero tu base de datos y luego importando este archivo.
--
-- CAMBIO: El campo `contenido` de la tabla `respuestas` pasa de TEXT
--         a MEDIUMTEXT para soportar imágenes en base64 enviadas por
--         los jugadores (imágenes comprimidas de ~15-150 KB).
-- ══════════════════════════════════════════════════════════════

ALTER TABLE `respuestas`
    MODIFY `contenido` MEDIUMTEXT DEFAULT NULL;
