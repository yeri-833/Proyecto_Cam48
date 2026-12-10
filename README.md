# FamilyLock CAM #48 Tonalpouhqui

Sistema institucional de control de acceso escolar, credenciales QR, agenda de juntas, expedientes privados y seguimiento de asistencia para el Centro de Atención Múltiple #48.

## Stack técnico

- **Backend:** PHP 8.5 (`ext-gd`), Laravel 13, Inertia.js v3, MariaDB 12 (InnoDB)
- **Frontend:** Vue 3, Tailwind CSS v4, Vite 8 (code-splitting por página), Chart.js, `qrcode`, carga diferida para `html5-qrcode`, `pdfjs-dist` y `exceljs`
- **Calidad y pruebas:** Laravel Pint, Larastan (nivel 5), PHPUnit 12 con `Model::shouldBeStrict()` y prueba de concurrencia multi-proceso en MariaDB

## Documentación

- [Arquitectura y diagramas de flujo](docs/ARQUITECTURA.md)
- [Seguridad, privacidad y matriz de roles](docs/SEGURIDAD_Y_ROLES.md)
- [Operación, `php.ini`, cron y despliegue](docs/OPERACION.md)
- [Manual de usuario por perfil](docs/MANUAL_USUARIO.md)
- [Mapa de módulos y estado de verificación](docs/MAPA_MODULOS.md)

## Módulos principales

1. **Acceso y perfiles institucionales:** separación estricta entre `Director`, `Secretaria` y `Operador`, con recuperación de contraseña y control de sesiones.
2. **Padrón escolar y vínculos familiares:** gestión de alumnos, tutores y personal con preservación exacta de ceros iniciales (`utf8mb4_nopad_bin`), saneamiento GD de fotografías sin EXIF/GPS en disco privado y baja lógica coherente.
3. **Credenciales institucionales QR:** tarjetas CR80 doble cara con giro 3D, impresión individual y masiva en A4, descarga PNG y compatibilidad criptográfica con `v1.4.8`.
4. **Agenda y Calendario Escolar:** gestión de juntas, eventos y convocatorias con calendario interactivo en `/eventos` y panel lateral en `/dashboard`.
5. **Pase de Lista y Kiosco:** terminal oscura dedicada para `Operador` (solo QR con bloqueo ECC en servidor), detección automática de juntas convocadas, enfriamiento de 5 minutos y panel administrativo de pase rápido exclusivo para `Director`.
6. **Historial, estadísticas y exportaciones:** bitácora filtrable con CSV, gráficas por jornada y rol, asistencia a juntas por familias únicas (`FamiliaService`), ranking Top 20, PDF y exportación Excel diferida.
7. **Expedientes privados:** bóveda documental exclusiva de Dirección fuera de `public/` con visor integrado de PDF/imágenes sin salir de la aplicación y cabeceras `no-store`.
8. **Notificaciones (outbox):** bandeja de avisos con idempotencia, recuperación automática de reservas vencidas mediante scheduler (`notificaciones:procesar-outbox`), revisión humana para estados inciertos y guardia SSRF.

## Arranque rápido en desarrollo local

1. Preparar entorno y dependencias:

   ```powershell
   Copy-Item .env.example .env
   php composer.phar install
   npm install
   php artisan key:generate
   ```

2. Iniciar MariaDB aislada (`127.0.0.1:3310`), migrar y compilar frontend:

   ```powershell
   powershell -NoProfile -ExecutionPolicy Bypass -File scripts/mariadb-dev.ps1
   php artisan migrate --seed
   npm run build
   powershell -NoProfile -ExecutionPolicy Bypass -File scripts/serve-dev.ps1
   ```

3. Cuentas sintéticas locales (`DatabaseSeeder` bloquea su ejecución en `production`):
   - **Director:** `director@cam48.local` / `Director#2026`
   - **Secretaria:** `secretaria@cam48.local` / `Secretaria#2026`
   - **Operador:** `operador@cam48.local` / `Operador#2026`

## Verificación automática

Ejecutar la puerta completa (`Pint`, `Larastan`, `Vite` + auditoría lazy del manifiesto, suite `PHPUnit` completa y concurrencia en MariaDB `3310`):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/verify-all.ps1
```
