# ¿Cuánto Sabes de la Biblia? — Sistema de Trivia Multijugador

Sistema de juego de trivia bíblica en tiempo real, diseñado con **PHP puro, MySQL y JavaScript vanilla**. Funciona sin frameworks ni WebSockets (usa *short polling*), siendo ideal para alojamientos gratuitos como **InfinityFree** o una instalación local con **XAMPP**.

> 📱 **Mobile-First** — La interfaz está optimizada para celulares. Los jugadores pueden responder desde su teléfono usando botones grandes, y enviar fotos directamente desde la cámara en preguntas de imagen.

---

## ✨ Características

| Categoría | Función |
|-----------|---------|
| 🎮 Juego en vivo | Partidas multijugador sincronizadas en tiempo real vía polling |
| ❓ Tipos de pregunta | Opción múltiple (4 opciones), texto libre e imagen |
| 📷 Cámara integrada | Jugadores pueden tomar fotos directamente desde el celular |
| 📖 Reseñas bíblicas | Contexto bíblico desplegable por pregunta (versículo + referencia) |
| 🏆 Sistema de puntos | Ganador declarado por el admin por cada pregunta |
| ⚡ Castigos | Votación del equipo ganador para castigar al equipo perdedor |
| 🗂️ Drag & Drop | Reordenación de preguntas por arrastre en el panel admin |
| 📱 Mobile-First | Diseñado primero para pantallas pequeñas, funciona en desktop |
| 🔒 Sin dependencias | PHP + MySQL + HTML/CSS/JS nativo — sin npm, sin composer |

---

## 🚀 Instalación en XAMPP (Local)

1. Copia la carpeta `juego-biblico` dentro de `C:/xampp/htdocs/`.
2. Abre **phpMyAdmin** → `http://localhost/phpmyadmin/`
3. Importa el archivo `database/trivia_biblica.sql` *(crea la BD con datos de demostración)*.
4. Abre el juego en `http://localhost/juego-biblico/`

---

## 🌍 Instalación en InfinityFree (Hosting Gratuito)

1. Crea una base de datos desde el panel cPanel → **MySQL Databases**.
2. Importa `database/trivia_biblica.sql` desde phpMyAdmin de tu cPanel.
3. Edita `includes/config.php` con tus credenciales:

```php
define('DB_HOST',    'sqlXXX.epizy.com');     // Host que te da InfinityFree
define('DB_NOMBRE',  'epiz_XXXX_trivia');      // Nombre de tu base de datos
define('DB_USUARIO', 'epiz_XXXX');
define('DB_CLAVE',   'TuContrasenaSegura');
define('RUTA_BASE',  '/');                     // Raíz si está en public_html
```

4. Sube todos los archivos al directorio raíz de tu hosting (`public_html` o `htdocs`).

> **Nota:** InfinityFree no soporta `.env`, por lo que las credenciales se almacenan en `config.php`. Asegúrate de que este archivo no sea accesible públicamente (el `.htaccess` incluido ya lo protege).

---

## 👨‍💻 Acceso de Administrador

URL: `http://localhost/juego-biblico/admin/login.php`

| Campo | Valor |
|-------|-------|
| Usuario | `admin` |
| Contraseña | `CASADEDIOS` |

> ⚠️ **Importante:** Cambia la contraseña antes de publicar. Genera un nuevo hash con `password_hash('TuNuevaClave', PASSWORD_DEFAULT)` y actualiza `ADMIN_CLAVE_HASH` en `config.php`.

---

## 🗂️ Estructura del Proyecto

```
juego-biblico/
├── admin/               # Panel del administrador
│   ├── dashboard.php    # Lista de partidas
│   ├── crear_grupos.php # Configurar equipos
│   ├── editar_partida.php # Configuración de equipos y gestor de preguntas (con tabs móviles)
│   ├── sala_control.php # Control en vivo durante el juego
│   └── resultados.php   # Podio final y asignación de castigo
├── api/                 # Endpoints PHP para el polling
│   ├── estado_juego.php
│   ├── enviar_respuesta.php
│   ├── siguiente_pregunta.php
│   └── seleccionar_ganador.php
├── assets/
│   ├── css/
│   │   ├── estilos.css  # Design system base (mobile-first)
│   │   ├── admin.css    # Estilos del panel de admin
│   │   └── jugador.css  # Estilos del jugador
│   └── js/
│       ├── polling.js       # Motor de sincronización
│       ├── jugador_sala.js  # Lógica del jugador (cámara, respuestas)
│       └── admin_sala.js    # Lógica del control room
├── database/
│   └── trivia_biblica.sql   # Script SQL completo con demo data
├── includes/
│   ├── config.php       # Credenciales y constantes globales
│   ├── conexion.php     # PDO singleton
│   ├── funciones.php    # Helpers del servidor
│   └── sesion.php       # Manejo de sesión PHP
├── jugador/             # Vistas del jugador
│   ├── unirse.php       # Selección de equipo (tarjetas touch-friendly)
│   ├── sala_espera.php  # Sala de espera pre-juego
│   ├── pregunta.php     # Pantalla de respuesta en vivo
│   └── resultados.php   # Resultados finales del jugador
└── index.php            # Landing page — entrada de código de sala
```

---

## ⚙️ Configuración Clave (`includes/config.php`)

```php
define('MIN_PREGUNTAS',     1);   // Mínimo de preguntas para iniciar
define('MAX_PREGUNTAS',     20);  // Límite de preguntas por partida
define('MIN_GRUPOS',        2);   // Mínimo de equipos
define('MAX_GRUPOS',        8);   // Máximo de equipos
define('MAX_JUGADORES_GRUPO', 10); // Jugadores por equipo
define('MAX_TAMANO_IMAGEN',   2 * 1024 * 1024); // 2MB máx por imagen
```

---

## 📱 Flujo del Juego

```
Admin crea partida → configura equipos → agrega preguntas → inicia el juego
                                                                     ↓
Jugadores entran con código → eligen equipo → sala de espera → responden preguntas
                                                                     ↓
Admin declara ganador por pregunta → avanza a siguiente → resultados finales
                                                                     ↓
                              El equipo ganador elige el castigo para el perdedor
```

---

## 🛠️ Stack Tecnológico

- **Backend:** PHP 8+ (sin frameworks)
- **Base de datos:** MySQL / MariaDB con PDO
- **Frontend:** HTML5, CSS3, JavaScript (ES6+) — sin npm
- **Sincronización:** Short polling con `fetch()` cada ~1.5 segundos
- **Hosting compatible:** XAMPP, InfinityFree, 000webhost, cualquier hosting PHP

---

📖 *"Lámpara es a mis pies tu palabra, y lumbrera a mi camino." — Salmos 119:105*
