# Sistema de Trivia Bíblica Multijugador en Tiempo Real

¡Bienvenido a **¿Cuánto Sabes de la Biblia?**! Este es un sistema de juego de trivia diseñado en PHP vanilla y JS para funcionar sin dependencias de frameworks ni WebSockets (utilizando *long polling*), haciéndolo ideal para infraestructuras limitadas y alojamientos gratuitos como **InfinityFree** y **XAMPP**.

## 🎨 Tema
Dorado sobre oscuro con estilo de pergaminos bíblicos.

## 🚀 Instalación en XAMPP
1. Clona/copia la carpeta `juego-biblico` dentro de tu directorio `htdocs` en XAMPP.
2. Abre **phpMyAdmin** en XAMPP (`http://localhost/phpmyadmin/`).
3. Importa el archivo `database/trivia_biblica.sql`.
4. El archivo ya crea la base de datos `trivia_biblica` y le inserta datos de demostración, como 5 preguntas y castigos.
5. Inicia con un navegador y ve a `http://localhost/juego-biblico`.

## 🌍 Instalación en InfinityFree (Hosting Gratuito)
1. **Crea la base de datos** en el panel de control (cPanel) usando `MySQL Databases`.
2. **Importa el script SQL** `database/trivia_biblica.sql` usando phpMyAdmin en tu cPanel.
3. Edita el archivo `includes/config.php` y actualiza las credenciales:
   ```php
   define('DB_HOST',     'sqlXXX.epizy.com'); // El host que te da InfinityFree
   define('DB_NOMBRE',   'epiz_XXXX_basededatos'); // El nombre de la base
   define('DB_USUARIO',  'epiz_XXXX');
   define('DB_CLAVE',    'TuContrasena');
   define('RUTA_BASE',   '/'); // En InifityFree si lo instalas en public_html usa `/`
   ```
4. Sube todos los archivos (carpeta `juego-biblico` contentida) al directorio `htdocs` de tu Host.
   > Importante: InfinityFree no soporta `.env` así que las credenciales viven en config.php.

## 👨‍💻 Acceso de Administrador
La URL del admin es `http://localhost/juego-biblico/admin/login.php`.

**Credenciales por Defecto**:
- **Usuario**: `admin`
- **Contraseña**: `bibliasagrada2024` (hash: `$2y...` alojado en `config.php`)

> **Nota:** Por seguridad te recomiendo usar una herramienta creadora de hashes de *password_hash* en php y cambiar el hash alojado en `config.php` a tu propia clave segura!

## ✨ Características Especiales 
*   **3 Tipos de Preguntas**: Opción múltiple, texto libre e imagen.
*   **Reseñas Bíblicas**: Capacidad de incluir contexto bíblico a estudiar mientras se responde.
*   **Drag & Drop**: Reordenación de preguntas vía arrastre con UI en panel de Admin.
*   **Gestión de Castigos**: Un CRUD para mantener una base de castigos creativos que se usarán.
*   **Sincronización Total sin WebSockets**: Implementado de forma pura con *Long Polling* utilizando API PHP y funciones JS fetch por intervalo optimizado, compatible al 100% con *InfinityFree* u otros alojamientos gratis con bajo presupuesto.

---

📖 *“Lámpara es a mis pies tu palabra, Y lumbrera a mi camino.” (Salmos 119:105)*
