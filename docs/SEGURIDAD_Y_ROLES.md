# Seguridad, Privacidad y Matriz de Roles

FamilyLock procesa datos personales y documentos sensibles de menores de educación especial. Todas las reglas de acceso se aplican en servidor mediante middleware y `Gate` definidos en [AppServiceProvider.php](../app/Providers/AppServiceProvider.php).

## 1. Perfiles institucionales autorizados

Los roles se normalizan en `User::canonicalRole()` (`Director`, `Secretaria`, `Operador`; conserva compatibilidad de lectura con alias heredados `Directivo` y `Secretario`, y rechaza roles retirados como `Docente`). El middleware `EnsureAuthorizedProfile` invalida sesiones cuya cuenta haya sido degradada o tenga rol no autorizado.

| Capacidad / Módulo | Director | Secretaria | Operador |
| --- | :---: | :---: | :---: |
| Panel de Control (`/dashboard`) y Padrón de Alumnos | Lectura y escritura | Lectura y escritura | Denegado (403) |
| Directorio de Tutores y vínculos familiares (`/tutores`) | Lectura y escritura | Lectura y escritura | Denegado (403) |
| Directorio de Personal (`/personal`) y fotos de personal | Lectura y escritura | Denegado (403) | Denegado (403) |
| Gestión de Cuentas (`/register`) | Permitido | Denegado (403) | Denegado (403) |
| Credenciales QR (`/credenciales`) | Alumnos, Tutores, Personal | Solo Alumnos y Tutores | Denegado (403) |
| Agenda y convocatorias (`/eventos`) | Lectura y escritura | Lectura y escritura | Denegado (403) |
| Terminal Kiosco QR (`/kiosco`, `/kiosco/procesar-qr`) | Panel completo + modo kiosco | Denegado (403) | Solo terminal QR |
| Asistencia manual (`/asistencias/manual`) | Permitido | Denegado (403) | Denegado (403) |
| Historial (`/historial`) y Estadísticas (`/estadisticas`) | Completo (incluye Personal) | Sin datos de Personal | Denegado (403) |
| Expedientes privados (`/expedientes`) | Exclusivo | Denegado (403) | Denegado (403) |
| Bandeja de Notificaciones (`/notificaciones`) | Consulta, envío y resolución | Consulta, envío y resolución | Denegado (403) |

### Reglas de aislamiento estricto

- **Secretaria nunca recibe datos de `Personal`** en Dashboard (`ultimosAccesosHoy`), Historial, CSV, Estadísticas, Credenciales ni `/fotos/personal/*`.
- **Operador nunca recibe catálogo nominal ni formularios manuales** en `/kiosco`; su vista dedicada (`KioscoTerminalPuerta.vue`) solo procesa credenciales QR firmadas.
- **Asignación masiva protegida:** `User::$fillable` excluye `tipo_usuario`, `email_verified_at` y `remember_token` para impedir escalación de privilegios.

## 2. Bloqueo ECC de Terminal Kiosco

Cuando el personal de Dirección o el Operador activa el bloqueo de kiosco (`POST /kiosco/bloquear`):

1. `KioscoLockService` persiste el estado de bloqueo en sesión del servidor (nunca solo en cliente).
2. `EnforceKioscoLock` intercepta cualquier petición fuera de `/kiosco`, `/kiosco/procesar-qr` y `/kiosco/desbloquear` y redirige de vuelta al kiosco.
3. El desbloqueo exige contraseña válida de la cuenta actual o de una cuenta de `Director`, con límite de tasa de 5 intentos fallidos (`429 Too Many Requests` + `Retry-After`).

## 3. Seguridad criptográfica de credenciales QR (`FirmaQr`)

- Cada credencial QR contiene payload firmado con HMAC-SHA256 (`APP_KEY` / secreto configurado), preservando compatibilidad exacta con vectores de `v1.4.8` (incluyendo matrículas con ceros iniciales y rol legado `Docente`).
- La regeneración de credenciales registra auditoría sin almacenar secretos ni datos sensibles en logs.
- No se aceptan textos planos ni credenciales de personas marcadas como inactivas (`activo = false`).

## 4. Protección de archivos privados y fotografías de menores

- **Almacenamiento fuera de `public/`:** fotografías (`/fotos/*`) y expedientes (`/expedientes/*`) se guardan en el disco privado `local` (`storage/app/private`). Nunca son accesibles por URL pública directa.
- **Saneamiento de fotografías (`FotoPrivadaService`):**
  - Valida dimensiones máximas de entrada (`6000x6000`, máx. 25 millones de píxeles) para mitigar bombas de descompresión.
  - Re-codifica con GD en servidor para eliminar completamente metadatos EXIF/GPS y comentarios embebidos, corrige rotación EXIF cuando `exif` está activo y redimensiona a máximo `800 px` por lado.
  - Si un archivo está dañado o falla verificación de CRC, devuelve error de validación `422` controlado en lugar de guardar bytes corruptos.
- **Cabeceras de descarga y visualización:** `Cache-Control: private, no-store, max-age=0` y `X-Content-Type-Options: nosniff`.
- **Bloqueo en servidor web:** aplicar [docs/operations/server-private-storage-deny.conf](operations/server-private-storage-deny.conf) en Nginx o Apache.

## 5. Cabeceras HTTP y CSP (`SecurityHeaders`)

Todas las respuestas incluyen:

- `Content-Security-Policy`:
  `default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'; object-src 'none'; worker-src 'self'; img-src 'self' data:; font-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'`
- `X-Frame-Options: SAMEORIGIN`
- `X-Content-Type-Options: nosniff`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: camera=(self), geolocation=(), microphone=(), payment=(), usb=()`
- `Cross-Origin-Opener-Policy: same-origin`
- `Strict-Transport-Security: max-age=31536000; includeSubDomains` (activo cuando `$request->isSecure()` es `true`; configurar `TRUSTED_PROXIES` en `.env` si se despliega detrás de proxy inverso TLS).
- `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private` en respuestas autenticadas o con cookies.

Cero recursos externos (ni fuentes, ni scripts, ni CDN): las tipografías (`Onest`, `Bricolage Grotesque`, `JetBrains Mono`) y el worker de PDF (`pdf.worker.min-*.mjs`) se sirven desde el propio origen.

## 6. Política de contraseñas y protección SSRF

- Contraseñas de cuentas institucionales: mínimo 10 caracteres con mayúsculas, minúsculas, números y símbolos (`AppServiceProvider::boot`).
- `ClienteMensajeriaExterna::esUrlExternaSegura()` bloquea esquemas distintos a `https://`, credenciales embebidas en URL, hosts `localhost`, direcciones loopback (`127.0.0.1`, `::1`, `::ffff:127.0.0.1`) y rangos privados RFC 1918 antes de realizar cualquier envío real de notificaciones.
