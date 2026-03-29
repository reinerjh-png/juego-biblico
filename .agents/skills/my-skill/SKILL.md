---
name: rdev-universal
description: Skill base para cualquier proyecto de Reiner Dev. Aplica estándares
             de desarrollo profesional de nivel empresarial en toda tarea.
---

# RDev — Universal Development Standard

## Contexto
Proyectos de software profesional destinados a producción real.
Todo lo que se construya debe ser escalable, seguro y mantenible desde el inicio.

## Principios
- Lee el proyecto antes de escribir código; adáptate al stack y convenciones existentes.
- Separa siempre presentación, lógica de negocio y acceso a datos.
- Una función, una responsabilidad. Nombres que se lean como prosa.
- Sin valores hardcodeados: colores, configuraciones y secrets van en variables.
- Diseña pensando en volumen, múltiples roles y múltiples clientes desde el inicio.

## Restricciones críticas
- Nunca ejecutes ni modifiques la base de datos directamente; genera un script
  `/database/YYYY-MM-DD_descripcion.sql` para ejecución manual.
- Nunca expongas errores técnicos al usuario final.
- Nunca rompas funcionalidad existente al refactorizar.
- Nunca introduzcas dependencias externas sin justificación explícita.
- Todo lo que entregues va a producción: sin TODOs, sin placeholders, sin demos.