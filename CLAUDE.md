# FamilyLock CAM #48: Guía de Ingeniería para Agentes y Desarrolladores

Monolito modular **Laravel 13 + Inertia.js v3 + Vue 3 + Tailwind CSS v4 + MariaDB 12** para control de acceso escolar QR, credenciales, agenda de juntas, expedientes privados y notificaciones del CAM #48 Tonalpouhqui.

## Principios arquitectónicos (no negociables)

- **Estructura plana y estándar de Laravel:** mantener controladores en `app/Http/Controllers/`, modelos en `app/Models/`, servicios de dominio en `app/Services/` y componentes Vue en `resources/js/Components/`. No introducir `app/Domains/`, `app-modules/` ni `resources/js/Modules/`.
- **Cero Redis:** sesiones, caché y cola operan en MariaDB (`database`) para mantener despliegue simple en un plantel escolar.
- **Modo estricto en desarrollo/pruebas:** `Model::shouldBeStrict(! app()->isProduction())` está activo en `AppServiceProvider`. Prohibido introducir consultas N+1, cargas perezosas sin `with()` o asignaciones masivas silenciosas.
- **CSP estricta sin CDNs externos:** `default-src 'self'`, `script-src 'self'`, `font-src 'self'`, `img-src 'self' data:`, `worker-src 'self'`. Nunca enlazar fuentes, iconos ni scripts externos.
- **Compatibilidad `v1.4.8` preservada:**
  - `FirmaQr` debe validar credenciales QR históricas de `v1.4.8` (incluyendo ceros iniciales en `utf8mb4_nopad_bin` y rol legado `Docente`).
  - `User::canonicalRole()` debe seguir aceptando `Directivo` y `Secretario` como alias de `Director` y `Secretaria`.
  - Mantener `conciliacion_pendientes` y las claves de contrato en `EstadisticasController` (`porcentajeHoy`, `puedeVerPersonal`).
- **Aislamiento estricto por rol:**
  - `Secretaria` jamás recibe datos ni fotos de `Personal`.
  - `Operador` jamás recibe catálogo nominal ni endpoints de asistencia manual; solo opera la terminal QR (`KioscoTerminalPuerta.vue`).
  - `Expedientes` es exclusivo de `Director`.

## Comandos clave

```powershell
# Levantar MariaDB dev aislada (puerto 3310) y servidor local (http://127.0.0.1:8090)
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/mariadb-dev.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/serve-dev.ps1

# Puerta completa obligatoria antes de dar un cambio por terminado
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/verify-all.ps1

# Comandos individuales
php vendor/bin/pint --test
php vendor/bin/phpstan analyse --memory-limit=1G --no-progress
php vendor/bin/phpunit --testdox
npm run build
php artisan notificaciones:procesar-outbox --limite=50
```

## Mapa rápido de puntos de entrada

- **Rutas HTTP y consola:** `routes/web.php`, `routes/console.php`
- **Autorización y middleware:** `app/Providers/AppServiceProvider.php`, `bootstrap/app.php`, `app/Http/Middleware/`
- **Servicios de dominio:** `app/Services/` (`RegistroAsistencias`, `FirmaQr`, `FamiliaService`, `FotoPrivadaService`, `BandejaNotificaciones`, `KioscoLockService`, `PersonasService`, `AuditoriaAcceso`)
- **Frontend Inertia + Vite:** `resources/js/app.js` (code-splitting por página + recuperación `vite:preloadError`), `resources/css/app.css`, `resources/js/Pages/`, `resources/js/Components/`

## Documentación de referencia

- [docs/ARQUITECTURA.md](docs/ARQUITECTURA.md): Stack, esquema, diagramas de flujo y ADRs
- [docs/SEGURIDAD_Y_ROLES.md](docs/SEGURIDAD_Y_ROLES.md): Matriz RBAC, CSP, HMAC QR, privacidad de fotos y bloqueo ECC
- [docs/OPERACION.md](docs/OPERACION.md): `php.ini`, despliegue HTTPS, cron del Outbox y respaldos
- [docs/MANUAL_USUARIO.md](docs/MANUAL_USUARIO.md): Guía por perfil para personal escolar
- [docs/MAPA_MODULOS.md](docs/MAPA_MODULOS.md): Registro técnico de módulos verificados y pendientes de campo
