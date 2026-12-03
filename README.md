# FamilyLock v1.4.9 (CAM #48 Tonalpouhqui)

Sistema institucional de control de acceso escolar, credenciales QR, agenda de eventos, expedientes privados y seguimiento de asistencia para el Centro de Atención Múltiple #48.

## Stack técnico

- **Backend:** PHP 8.5, Laravel 13, Inertia.js v3, MariaDB 12 (InnoDB)
- **Frontend:** Vue 3, Tailwind CSS v4, Vite 8, Chart.js, `html5-qrcode`, `qrcode`, `exceljs` (carga diferida bajo demanda)
- **Calidad y pruebas:** Laravel Pint, Larastan (nivel 5), PHPUnit 12 (`45` pruebas, `949` aserciones) y prueba de concurrencia multi-proceso en MariaDB

## Módulos principales

1. **Acceso y perfiles institucionales:** separación estricta entre `Director`, `Secretaria` y `Operador`, con recuperación de contraseña y control de sesiones.
2. **Padrón escolar y vínculos familiares:** gestión de alumnos, tutores y personal con preservación exacta de ceros iniciales en matrículas, fotografía en almacenamiento privado y baja lógica coherente.
3. **Credenciales institucionales QR:** diseño vertical CR80 doble cara con giro 3D, impresión individual y masiva en A4, descarga PNG y compatibilidad criptográfica con credenciales emitidas en `v1.4.8`.
4. **Agenda y Calendario Escolar:** gestión de juntas, eventos y convocatorias con calendario mensual interactivo en `/eventos` y panel lateral acoplable en `/dashboard`.
5. **Pase de Lista y Kiosco:** modo terminal dedicada para `Operador` (solo lectura QR con bloqueo ECC en servidor), resolución automática de asistencia a juntas convocadas al escanear QR de tutores, enfriamiento de 5 minutos y pase rápido administrativo exclusivo para `Director`.
6. **Historial, estadísticas y exportaciones:** bitácora filtrable con CSV, gráficas por jornada y rol, ranking Top 20 de tutores, PDF y exportación Excel diferida.
7. **Expedientes privados:** gestión documental exclusiva de Dirección almacenada fuera de `public/` con cabeceras `no-store`.
8. **Notificaciones (outbox):** bandeja de avisos con reintento seguro, revisión humana ante estados inciertos, guardia SSRF y modo simulado por defecto (`NOTIFICACIONES_ENVIAR_REAL=false`).

## Arranque en desarrollo local

1. Copiar `.env.example` a `.env`, generar la clave de aplicación y configurar MariaDB:

   ```bash
   composer install
   npm install
   php artisan key:generate
   ```

2. Levantar el entorno aislado de desarrollo (opcional, usa MariaDB en el puerto `3310`):

   ```powershell
   powershell -NoProfile -ExecutionPolicy Bypass -File scripts/mariadb-dev.ps1
   php artisan migrate --seed
   npm run build
   powershell -NoProfile -ExecutionPolicy Bypass -File scripts/serve-dev.ps1
   ```

3. Cuentas de prueba en entorno `local` (`DatabaseSeeder` bloquea su ejecución en `production`):
   - **Director:** `director@cam48.local` / `Director#2026`
   - **Secretaria:** `secretaria@cam48.local` / `Secretaria#2026`
   - **Operador:** `operador@cam48.local` / `Operador#2026`

## Verificación automática

Ejecutar la puerta completa (`Pint`, `Larastan`, `Vite` + verificación lazy de `exceljs`, suite `PHPUnit` completa y prueba de concurrencia en MariaDB `3310`):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/verify-all.ps1
```

## Consideraciones para producción

- Definir `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` con HTTPS y credenciales reales de MariaDB (`3306`).
- No incluir `storage/mariadb-dev` en despliegues.
- Aplicar las reglas de bloqueo a almacenamiento privado descritas en [docs/operations/server-private-storage-deny.conf](docs/operations/server-private-storage-deny.conf).
- Configurar SMTP para recuperación de contraseña y activar `NOTIFICACIONES_ENVIAR_REAL=true` únicamente con credenciales válidas de Telegram o WhatsApp.
