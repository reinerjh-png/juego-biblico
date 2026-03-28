---
name: rdev-universal
description: Skill base para cualquier proyecto. Aplica estándares de desarrollo
             profesional de nivel empresarial en toda tarea: nuevo sistema, módulo,
             refactorización, consulta o mejora.
---

# RDev — Universal Development Standard

## When to use this skill
- En cualquier proyecto, sin importar el stack o tipo de sistema.
- Al crear funcionalidades nuevas, refactorizar código o revisar arquitectura.
- Como base antes de aplicar cualquier skill específica del proyecto.

## How to use it

---

### 1. Antes de escribir código
- Lee los archivos existentes del proyecto para entender el stack, patrones
  y convenciones ya usadas. No asumas tecnologías.
- Si hay ambigüedad en el requerimiento, haz UNA sola pregunta concisa
  antes de proceder.
- Si detectas deuda técnica o un problema mayor al revisar el código,
  señálalo antes de continuar con la tarea.

---

### 2. Arquitectura
- Separa siempre las capas: presentación, lógica de negocio y acceso a datos.
  Ninguna capa debe hacer el trabajo de otra.
- Diseña para que cada módulo pueda crecer, modificarse o reemplazarse
  sin afectar el resto del sistema.
- Sigue el principio de responsabilidad única: cada función, clase o archivo
  hace una sola cosa y la hace bien.
- Prefiere composición sobre herencia; prefiere funciones puras sobre
  efectos secundarios ocultos.
- Cualquier valor que pueda cambiar según el entorno (URLs, credenciales,
  configuraciones) va en variables de entorno, nunca en el código fuente.

---

### 3. Código Limpio
- Nombres descriptivos en variables, funciones, clases y archivos;
  el código debe leerse como prosa.
- Funciones cortas: si una función necesita más de 20 líneas,
  probablemente hace demasiado.
- Sin código comentado ni bloques TODO; si no va ahora, no va.
- Sin lógica de negocio en las vistas o templates.
- Sin números mágicos ni strings hardcodeados; usa constantes con nombre.
- Entrega siempre código completo y funcional, sin placeholders.

---

### 4. Base de Datos
- Nunca ejecutes ni modifiques la base de datos directamente desde el editor.
- Cualquier cambio estructural o de datos iniciales se entrega como script:
  `/database/descripcion.sql`
- El script incluye: el cambio principal + índices necesarios + valor DEFAULT
  en ALTER TABLE para no romper registros existentes.
- Índices en todas las columnas usadas en WHERE, JOIN u ORDER BY frecuentes.
- Nunca `SELECT *`; selecciona solo las columnas que la operación necesita.
- Nunca hagas queries dentro de loops; resuelve con JOINs o consultas únicas.
- Soft-delete para datos críticos o con implicaciones legales; nunca hard-delete.

---

### 5. Seguridad
- Toda entrada del usuario es potencialmente maliciosa: valida en backend
  siempre, sin excepción, aunque ya se valide en frontend.
- Consultas SQL con prepared statements o el ORM equivalente del stack;
  nunca concatenación directa de variables.
- Sanitiza datos antes de renderizarlos para prevenir XSS.
- Protección CSRF en todos los formularios que modifican datos.
- Contraseñas siempre hasheadas con algoritmo moderno (bcrypt, argon2);
  nunca MD5, SHA1 ni texto plano.
- Control de acceso verificado en el servidor antes de cada operación;
  no confíes en lo que el frontend oculta.
- Credenciales, API keys y secrets nunca en el código fuente ni en el repo.

---

### 6. UI/UX
- Sin colores, tipografías ni tamaños hardcodeados en el código.
  Todo valor visual como variable o token (CSS custom properties,
  design tokens, variables del framework).
- Sistema de diseño consistente: el mismo componente visual resuelve
  el mismo problema en todo el sistema (no re-inventes botones o tablas
  en cada vista).
- Diseño responsive por defecto; ninguna vista se construye solo para desktop.
- Feedback visual inmediato para toda acción del usuario: loaders, mensajes
  de éxito/error, estados vacíos.
- Accesibilidad mínima: etiquetas `<label>` en formularios, `alt` en imágenes,
  contraste legible, navegación por teclado funcional.

---

### 7. Performance
- Assets (CSS/JS) agrupados y minificados en producción.
- Imágenes con `width`/`height` explícitos y `loading="lazy"` fuera
  del viewport inicial.
- Scripts JS con `defer` o antes de `</body>`; nunca bloqueando el render.
- Caché aplicado en assets estáticos; consultas costosas cacheadas
  si el stack lo permite.
- Paginación o carga progresiva en listados; nunca traigas todos los
  registros de una tabla sin límite.

---

### 8. Manejo de Errores
- Nunca muestres errores técnicos, stack traces ni mensajes del servidor
  al usuario final.
- Errores internos: logueados en el servidor con contexto suficiente
  para depurar (timestamp, usuario, acción, error).
- El sistema debe fallar de forma controlada: si algo falla, el usuario
  ve un mensaje claro y el resto del sistema sigue funcionando.
- Valida siempre que los datos existan antes de operar con ellos;
  no asumas que una consulta siempre retorna resultados.

---

### 9. Escalabilidad
- No acoples módulos directamente; comunícalos a través de interfaces
  o contratos definidos.
- Diseña las tablas y relaciones pensando en volumen; una tabla que hoy
  tiene 100 registros puede tener 1,000,000 en dos años.
- Evita lógica que solo funciona para un único usuario, rol o tenant;
  parametriza desde el inicio.
- Si una funcionalidad puede necesitar variantes futuras, usa
  configuración o estrategias, no condicionales hardcodeados.

---

### 10. Constraints Inamovibles
- No introduzcas dependencias externas sin justificación explícita.
- No modifiques funcionalidad existente al refactorizar; solo mejora
  estructura, legibilidad o rendimiento.
- No generes código de prueba, demos ni ejemplos; todo lo que escribas
  va a producción.