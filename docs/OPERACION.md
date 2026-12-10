# Guía de Operación y Despliegue

Este documento describe el entorno de desarrollo, la configuración recomendada de PHP, la matriz de verificación automática y los pasos obligatorios para operar FamilyLock en producción.

## 1. Requisitos del entorno

| Componente | Recomendado | Notas |
| --- | --- | --- |
| PHP | `8.5.x` (último parche `8.5.13+`) | Extensiones requeridas: `pdo_mysql`, `mbstring`, `openssl`, `gd`. Recomendadas: `intl`, `zip`, `exif`. |
| MariaDB | `12.3.x LTS` (InnoDB) | Puerto `3310` en entorno dev aislado; `3306` en producción. |
| Node.js | `24.x LTS` o `26.x LTS` | Solo necesario para compilar assets (`npm run build`). |
| Composer | `2.9+` | Instalado en `PATH` global o ejecutado vía `composer.phar`. |

### Ajustes obligatorios de `php.ini`

Los valores predeterminados de PHP (`upload_max_filesize = 2M`) rechazan expedientes PDF escaneados y fotografías modernas antes de llegar a Laravel. Configurar:

```ini
upload_max_filesize = 20M
post_max_size = 25M
memory_limit = 256M
max_execution_time = 60
date.timezone = America/Mexico_City
```

## 2. Arranque en desarrollo local (Windows / PowerShell)

1. Preparar variables de entorno y dependencias:

   ```powershell
   Copy-Item .env.example .env
   php composer.phar install
   npm install
   php artisan key:generate
   ```

2. Iniciar MariaDB aislada en el puerto `3310` y poblar datos de prueba:

   ```powershell
   powershell -NoProfile -ExecutionPolicy Bypass -File scripts/mariadb-dev.ps1
   php artisan migrate --seed
   npm run build
   ```

3. Levantar el servidor local (`http://127.0.0.1:8090`):

   ```powershell
   powershell -NoProfile -ExecutionPolicy Bypass -File scripts/serve-dev.ps1
   ```

4. Cuentas sintéticas locales (`DatabaseSeeder` se bloquea automáticamente si `APP_ENV=production`):
   - **Director:** `director@cam48.local` / `Director#2026`
   - **Secretaria:** `secretaria@cam48.local` / `Secretaria#2026`
   - **Operador:** `operador@cam48.local` / `Operador#2026`

## 3. Verificación automática fail-fast

Antes de publicar una versión o desplegar, ejecutar la matriz íntegra:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/verify-all.ps1
```

Etapas verificadas (se detiene con código distinto de cero ante el primer error):

1. `Pint --test` (estilo PSR-12 / Laravel).
2. `Larastan` (análisis estático nivel 5, 0 errores).
3. `npm run build` + auditoría automática de `public/build/manifest.json` (confirma code-splitting por página en `resources/js/app.js` y que `exceljs`, `pdfjs-dist` y `html5-qrcode` jamás entran en el bundle inicial).
4. `PHPUnit` sobre MariaDB `3310` (`familylock_v149_test`) con `Model::shouldBeStrict(true)`.
5. Prueba de concurrencia multi-proceso en MariaDB (`scripts/verify-asistencia-concurrency.php`: escaneo QR simultáneo con pase manual debe insertar exactamente 1 fila).

## 4. Despliegue a producción

### A. Variables de entorno críticas (`.env`)

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://familylock.cam48.edu.mx

# Si opera detrás de Nginx, Caddy o Cloudflare Tunnel (IP del proxy o '*' si está estrictamente detrás de un único proxy interno)
TRUSTED_PROXIES=127.0.0.1

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=familylock_prod
DB_USERNAME=familylock_app
DB_PASSWORD=<secreto_fuerte>

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

# Correo real para restablecimiento de contraseña
MAIL_MAILER=smtp
MAIL_HOST=<servidor_smtp>
MAIL_PORT=587

# Activar en true solo tras validar credenciales reales de Telegram/WhatsApp
NOTIFICACIONES_ENVIAR_REAL=false
```

### B. Servidor web y HTTPS

- La cámara web de `/kiosco` en celulares Android/iOS requiere **HTTPS real** (`window.isSecureContext === true`).
- Servir `public/` como `DocumentRoot` mediante **Nginx + PHP-FPM** o **Caddy + PHP-FPM** (no usar `php -S` en producción).
- Incluir las reglas de [docs/operations/server-private-storage-deny.conf](operations/server-private-storage-deny.conf) para impedir acceso directo a `storage/`, `.env` y archivos sensibles.
- No copiar la carpeta `storage/mariadb-dev/` ni respaldos locales al servidor de producción.

### C. Programador del Outbox de notificaciones (cada minuto)

El archivo `routes/console.php` registra el comando `notificaciones:procesar-outbox --limite=50` cada minuto (`withoutOverlapping(5)`). Este comando:

1. Recupera automáticamente canales atascados en `enviando` cuya reserva temporal (`reservado_hasta_utc`) venció por caída de un worker.
2. Procesa canales `pendiente` cuyo tiempo de backoff (`proximo_intento_utc`) ya venció.
3. Nunca modifica registros en `incierto_revision` (requieren revisión humana en `/notificaciones`).

Configurar el planificador del sistema operativo:

- **Linux (cron):**
  ```cron
  * * * * * cd /var/www/familylock && php artisan schedule:run >> /dev/null 2>&1
  ```
- **Windows (Programador de tareas):** ejecutar cada 1 minuto `php.exe artisan schedule:run` con directorio de inicio en la raíz del proyecto.
- Si se usa despacho asíncrono inmediato en cola (`QUEUE_CONNECTION=database`), mantener también un worker bajo Supervisor o servicio Windows:
  ```sh
  php artisan queue:work --sleep=3 --tries=3 --max-time=3600
  ```

### D. Optimización post-despliegue

```sh
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## 5. Respaldos y recuperación ante incidentes

Respaldar diariamente en almacenamiento cifrado externo al servidor:

1. **Base de datos MariaDB:**
   ```sh
   mysqldump --single-transaction --routines --triggers -u familylock_app -p familylock_prod > backup_cam48_YYYYMMDD.sql
   ```
2. **Bóveda privada de archivos:** carpeta completa `storage/app/private/` (contiene `fotos/` y `expedientes/`).
3. **Secreto de firmas QR:** resguardar `APP_KEY` (y `QR_SECRET` si se configuró por separado) en un gestor de secretos offline; perder la llave invalida las credenciales QR impresas.

### Procedimiento ante incidencias comunes

- **Notificaciones marcadas como `incierto_revision`:** no reiniciar ni forzar reenvío masivo. Revisar en `/notificaciones?estado=incierto_revision` si el padre ya recibió el mensaje y elegir la resolución humana (`confirmado_enviado`, `reintentar_manual` o `marcar_fallido`).
- **Kiosco bloqueado por olvido de clave del Operador:** cualquier cuenta con rol `Director` puede desbloquear la terminal ingresando su correo y contraseña en el modal **Desbloquear con contraseña**.
- **Migración desde `v1.4.8`:** no ejecutar `respaldo.sql` directamente en producción; realizar la migración primero en entorno aislado y revisar manualmente cualquier fila generada en `conciliacion_pendientes`.
