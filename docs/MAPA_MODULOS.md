# Mapa de Módulos: FamilyLock v1.4.9 (Reconstrucción Modular)

## Referencia de origen (solo lectura)

- **Repositorio origen:** `Proyecto_Cam48` (conservado intacto durante la reconstrucción).
- **Referencia consultada:** `version-v1.4.8` (`0f1ff5b`).
- **Rama base de reconstrucción:** `feature/familylock-v1.4.9-reconstruccion`
- **HEAD base de origen:** `0f1ff5bdd3de671aaa2514c33d118b37d9b31e0d`
- **Base MariaDB aislada de desarrollo:** `127.0.0.1:3310`, `datadir` en `storage/mariadb-dev/data/`, bases `familylock_v149_dev` y `familylock_v149_test`.

## Versiones instaladas verificadas

- **Runtime:** PHP `8.5.9`, Node.js `v24.18.0`, npm `11.16.0`, MariaDB `12.3.2-MariaDB`, Composer `2.9.8` (ejecutado solo lectura desde `Proyecto_Cam48\composer.phar` sobre `--working-dir`).
- **PHP (`composer.lock`):** `laravel/framework` `v13.45.0`, `inertiajs/inertia-laravel` `v3.8.0`, `phpunit/phpunit` `12.5.45`, `larastan/larastan` `v3.15.0`, `laravel/pint` `v1.32.3`.
- **JS (`package-lock.json`):** `vue` `3.5.46`, `@inertiajs/vue3` `3.11.0`, `tailwindcss` `4.3.5`, `vite` `8.4.1`, `chart.js` `4.6.2`, `vue-chartjs` `5.3.7`, `html5-qrcode` `2.3.8`, `@formkit/auto-animate` `0.9.0`, `qrcode` `1.5.4`, `exceljs` `4.4.0` (`uuid` transitiva `8.3.2`).

## Estado comprobado por módulo

| # | Módulo | Estado | Dependencias | Cómo probarlo | Evidencia comprobada |
| --- | --- | --- | --- | --- | --- |
| 1 | **Acceso, perfiles y Login/Dashboard v1.4.8** | **VERIFICADO LOCALMENTE** | MariaDB `3310`, Laravel 13, Vue 3, Inertia v3, Tailwind v4 | `http://127.0.0.1:8090/login`, `/forgot-password`, `/dashboard`, `/register`, `/kiosco` | `PerfilUsuarioTest` (10), `Modulo1AccesoYPerfilesTest` (7), navegador escritorio/móvil claro y oscuro |
| 2 | **Personas, vínculos y Padrón de Alumnos** | **VERIFICADO LOCALMENTE** | Módulo 1 | `/dashboard` (búsqueda, filtros `activos`/`inactivos`/`todos`, ficha de consulta, vinculación de tutores, alta, edición, baja lógica, paginación, tarjetas móvil), `GET /alumnos/{matricula}`, `/tutores`, `/personal`, `/fotos/*` | `Modulo2PersonasYVinculosTest` (6 pruebas: ceros iniciales `utf8mb4_nopad_bin`, duplicados, consulta, estado activo/inactivo coherente con Estadísticas, fotos privadas en disco `local`, `conciliacion_pendientes` sin fusión, `CHECK` en `sujetos_asistencia`) |
| 3 | **Credenciales y QR** | **VERIFICADO LOCALMENTE** | Módulo 2 | `/credenciales` (tarjetas CR80 doble cara con giro 3D, impresión individual y masiva A4, descarga PNG frente+reverso y solo QR, regeneración `POST /credenciales/regenerar`) | `FirmaQrTest` (2, vector independiente `.NET HMACSHA256`), `Modulo3CredencialesQrTest` (2: firmas compatibles, aislamiento de Secretaría, regeneración auditada sin secretos ni PII, rechazo de inactivos) + decodificación bitmap ZXing exacta (`001-PRI` y `007`/`Docente`) |
| 4 | **Eventos y convocatorias** | **VERIFICADO LOCALMENTE** | Módulo 2 | `/eventos`, `/dashboard` (banner `Próxima Actividad` en zona `America/Mexico_City`) | `Modulo4EventosYConvocatoriasTest` (2, incluye coherencia horaria Agenda/Dashboard) |
| 5 | **Asistencia, Lector QR / Kiosco ECC y KPIs** | **VERIFICADO LOCALMENTE** | Módulos 1, 2, 3, 4 | `/kiosco` (terminal oscura dedicada a pantalla completa para Operador y modo bloqueado, sin sidebar ni `<select>` manual ni listado de nombres ni captura manual; resolución automática de junta al escanear QR de tutor convocado; panel administrativo de Dirección con `Lista rápida` predeterminada, filtros `Pendientes / Presentes / Todos`, tarjetas interactivas de resumen, atajo `Enter`, lector USB en segundo plano y feed vivo), `/kiosco/procesar-qr`, `/asistencias/manual` (solo Dirección) | `Modulo5AsistenciaYKioscoTest` (6: enfriamiento exacto 299s vs 300s, cambio de día escolar, persona inactiva, exclusividad manual de Dirección, estado `asistio_hoy`/`en_enfriamiento`/`resumenHoy` y aislamiento total para Operador, resolución automática de juntas para tutores convocados/abiertos sin selección manual, bloqueo ECC y límite 5 intentos) + `scripts/verify-asistencia-concurrency.php` (2 procesos simultáneos MariaDB `3310`) |
| 6 | **Historial, estadísticas y exportaciones** | **VERIFICADO LOCALMENTE** | Módulos 1, 2, 4, 5 | `/historial`, `/historial/exportar-csv`, `/estadisticas` (barras por jornada, dona por rol, juntas con familias únicas, ranking Top 20, PDF y Excel lazy) | `Modulo6HistorialEstadisticasTest` (5 pruebas: trazabilidad, inactivos, barras/dona/periodos, ranking Top 20 deduplicado, `FamiliaService` y fechas ambiguas) + `manifest.json` + carga de red de `exceljs.min-*.js` solo al hacer clic |
| 7 | **Expedientes privados** | **VERIFICADO LOCALMENTE** | Módulos 1, 2 | `/expedientes` (solo Dirección), `/expedientes/{id}/ver`, `/expedientes/{id}/descargar` | `Modulo7ExpedientesPrivadosTest` (1), `public/.htaccess`, `docs/operations/server-private-storage-deny.conf` |
| 8 | **Notificaciones (outbox simulado)** | **VERIFICADO LOCALMENTE** | Módulos 2, 4 | `/notificaciones`, `/notificaciones/procesar-pendientes` (modo simulado local seguro) | `Modulo8NotificacionesOutboxTest` (3, incluye `Http::fake()`, `incierto_revision`, `409` en canales no inciertos y guardia SSRF) |

## Defectos detectados y corregidos en la auditoría ECC + Superpowers

1. **Títulos duplicados en pestañas (`· FamilyLock CAM #48 · FamilyLock CAM #48`):** corregido en `resources/js/app.js` y en las 15 vistas Vue bajo `resources/js/Pages/`.
2. **Token CSRF obsoleto en `/kiosco/procesar-qr` tras login Inertia (riesgo `419` en SPA):** corregido en `resources/js/Pages/Acceso/Kiosco.vue` leyendo la cookie `XSRF-TOKEN` activa con `credentials: 'same-origin'`.
3. **Guardia `popstate` del kiosco no se activaba al bloquear en vivo sin recargar:** corregido con `watch(() => props.kioscoBloqueado, ..., { immediate: true })` en `resources/js/Pages/Acceso/Kiosco.vue`.
4. **Respuesta `429` JSON cruda ante formularios Inertia en `/kiosco/desbloquear`:** corregido en `app/Http/Controllers/AsistenciaController.php` manteniendo `429 + Retry-After` para peticiones JSON/API y devolviendo error de validación con `Retry-After` para formularios Inertia.
5. **Desfase horario de 6 horas en eventos entre `/eventos`, `/kiosco` y `/dashboard`:** corregido en `EventoController.php`, `AccesoPanelController.php`, `AsistenciaController.php` y `NotificacionController.php` normalizando entrada y presentación en `America/Mexico_City` con persistencia UTC.
6. **Conteo `asistenciasHoy` en `EstadisticasController` incluía alumnos dados de baja:** corregido en `app/Http/Controllers/EstadisticasController.php` filtrando `alumnos.activo = true` para coincidir exactamente con el Dashboard.
7. **Paridad móvil en Padrón de Alumnos:** añadido botón táctil (`>= 44px`) de asistencia manual / estado `Hoy` en las tarjetas móviles de `resources/js/Pages/Acceso/Dashboard.vue`.
8. **Resolución engañosa de notificaciones no inciertas y operación local de cola simulada:** `NotificacionController::resolver` ahora rechaza con `409` canales fuera de `incierto_revision`, y se añadió `POST /notificaciones/procesar-pendientes` (procesa solo `pendiente` y nunca altera `incierto_revision`).
9. **Resiliencia en exportación diferida ExcelJS:** `resources/js/Pages/Estadisticas/Index.vue` resuelve el constructor `Workbook` en múltiples formatos de módulo y muestra error claro si fallara.
10. **Guardias de aislamiento y propagación fail-fast en verificadores:** `scripts/verify-asistencia-concurrency.php` valida `@@port=3310`, `@@datadir` (`mariadb-dev`) y `DATABASE()=familylock_v149_test` antes de `migrate:fresh`, comprueba el código de salida de `Artisan::call`, y se creó `scripts/verify-all.ps1` con pruebas confirmadas de fallo deliberado (`--simulate-failure` / `-SimulateFailure`).

## Auditoría de dependencias

- **PHP (`composer audit`):** `No security vulnerability advisories found.` (`exit 0`).
- **JS (`npm audit --omit=dev`):** `0` críticas y `0` altas; `2` alertas moderadas transitivas por `exceljs@4.4.0` -> `uuid@8.3.2` (`GHSA-w5hq-g745-h8pq`: falta de validación de límites en `buf` en `v3`/`v5`/`v6`).
  - **Investigación y decisión:** `exceljs@4.4.0` es la versión estable más reciente (incluso `4.4.1-prerelease.0` depende de `uuid ^8.3.0`); `npm audit fix --force` degradaría `exceljs` a `3.4.0` (cambio incompatible). El código fuente de `exceljs@4.4.0` solo invoca `uuidv4()` sin argumento `buf` (`cf-rule-ext-xform.js`), y la librería se carga únicamente bajo demanda en el cliente (`dynamicImports`) para usuarios autenticados. **Decisión recomendada:** conservar `exceljs@4.4.0`, documentar el riesgo residual nulo en el flujo actual y actualizar cuando `exceljs` publique soporte oficial para `uuid >= 11.1.1`.

## Validación final comprobada (corrida única íntegra)

- `powershell -File scripts/verify-all.ps1` (`exit 0`):
  - Pint `--test`: `passed` (`exit 0`)
  - Larastan nivel 5: `passed`, `0` errores (`exit 0`)
  - Vite build (`1.05s`) + validación de `public/build/manifest.json`: `html5-qrcode` y `exceljs` estrictamente en `dynamicImports` (`exit 0`)
  - PHPUnit suite completa sobre MariaDB `3310` (`familylock_v149_test`): `OK (44 tests, 877 assertions)` (`exit 0`)
  - Concurrencia multi-proceso MariaDB `3310` (`scripts/verify-asistencia-concurrency.php`): `1` fila insertada (`1` `registrada`, `1` `duplicado`, `exit 0`)
- Pruebas de propagación de fallo deliberado:
  - `php scripts/verify-asistencia-concurrency.php --simulate-failure`: `exit 1` (sin mensaje de aprobación)
  - `powershell -File scripts/verify-all.ps1 -SimulateFailure`: `exit 1` (detenido en la etapa fallida, sin mensaje de aprobación)
- Navegador en vivo (`http://127.0.0.1:8090/estadisticas` y flujos principales): `0` errores de consola, `0` violaciones CSP, `0` desbordamiento horizontal en `1440x900` y `390x844` (modos claro y oscuro), gráficas Chart.js (`Accesos Registrados por Jornada` y `Distribución por Rol`), tarjetas de `Asistencia a Juntas y Eventos`, ranking `Top Padres Comprometidos` con buscador y periodos (`7d`/`14d`/`30d`), `exceljs.min-*.js` confirmado con `0` descargas en carga inicial y descarga bajo demanda al pulsar `Descargar Excel`, aislamiento de `Personal` verificado en Secretaría y bloqueo `403` en Operador.

## Cuentas sintéticas de prueba (`familylock_v149_dev`, puerto `3310`)

- **Director:** `director@cam48.local` / `Director#2026`
- **Secretaria:** `secretaria@cam48.local` / `Secretaria#2026`
- **Operador:** `operador@cam48.local` / `Operador#2026`

## Limitaciones y bloqueos externos pendientes (NO listo para producción)

1. **Migración autorizada desde v1.4.8:** pendiente. No ejecutar `respaldo.sql` directamente (contiene operaciones destructivas); requiere copia autorizada preparada para migración aislada y revisión humana de `conciliacion_pendientes`.
2. **Prueba física de cámara QR sobre HTTPS (Android e iOS):** pendiente. El servidor local opera en `http://127.0.0.1:8090` sin TLS ni hardware móvil físico.
3. **Pruebas operativas de aceptación (`QA-N01` a `QA-N04`):** pendientes en campo con personal escolar.
4. **Infraestructura definitiva de producción:** pendiente (servidor web TLS con `TrustProxies`, supervisor de colas, respaldos automáticos y credenciales reales de Telegram/WhatsApp; `NOTIFICACIONES_ENVIAR_REAL` permanece en `false`).
