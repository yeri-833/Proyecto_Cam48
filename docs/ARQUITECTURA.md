# Arquitectura: FamilyLock CAM #48

FamilyLock es un monolito modular construido sobre **Laravel 13**, **Inertia.js v3**, **Vue 3**, **Tailwind CSS v4** y **MariaDB 12 (InnoDB)** para el control de acceso escolar, credenciales QR, agenda de juntas, expedientes privados y seguimiento de asistencia del Centro de Atención Múltiple #48 Tonalpouhqui.

## 1. Stack técnico verificado

| Capa | Tecnología | Notas clave |
| --- | --- | --- |
| Backend | PHP 8.5, Laravel 13, Inertia.js v3 | `Model::shouldBeStrict(! app()->isProduction())`, `ext-gd` obligatorio |
| Base de datos | MariaDB 12 (InnoDB) | Sesiones, caché y cola unificados en MariaDB (cero Redis para operación escolar simple) |
| Frontend | Vue 3 (`<script setup>`), Tailwind CSS v4, Vite 8 | Code-splitting por página en `resources/js/app.js` + recuperación `vite:preloadError` |
| Librerías bajo demanda | `html5-qrcode`, `pdfjs-dist`, `exceljs` | Cargadas exclusivamente mediante `dynamicImports` cuando el usuario entra al flujo |
| Calidad | Laravel Pint, Larastan (nivel 5), PHPUnit 12 | Puerta fail-fast en `scripts/verify-all.ps1` + prueba multi-proceso de concurrencia |

## 2. Estructura de carpetas (plana y predecible)

Se conserva deliberadamente la arquitectura estándar de Laravel + Inertia sin subárboles redundantes (`app/Domains/`, `app-modules/`, `resources/js/Modules/`):

```text
app/
├── Http/
│   ├── Controllers/          # 13 controladores por recurso + 4 de Auth/
│   └── Middleware/           # EnsureAuthorizedProfile, EnforceKioscoLock, HandleInertiaRequests, SecurityHeaders
├── Jobs/                     # ProcesarNotificacionCanalJob (outbox asíncrono)
├── Models/                   # 15 modelos Eloquent sobre esquema normalizado
├── Providers/                # AppServiceProvider (Model::shouldBeStrict + Gates RBAC)
└── Services/                 # Lógica de dominio pura (FirmaQr, RegistroAsistencias, FamiliaService,
                              # FotoPrivadaService, BandejaNotificaciones, KioscoLockService,
                              # PersonasService, AuditoriaAcceso, Proveedores/)
database/
├── migrations/               # 8 migraciones (usuarios/infraestructura + 5 módulos de dominio)
└── seeders/                  # DatabaseSeeder (bloqueado en producción)
resources/
├── css/app.css               # Tailwind v4 + tokens y clases de componentes
└── js/
    ├── app.js                # Entry Inertia v3 con import.meta.glob perezoso
    ├── Layouts/AppShell.vue  # Navegación lateral, cambio de tema y alertas
    ├── Pages/                # 16 páginas Inertia agrupadas por área funcional
    ├── Components/           # 22 componentes reutilizables y subvistas (Kiosco, Dashboard, PDF, Credenciales)
    ├── composables/          # useAlertas, useCountUp
    └── utils/                # kioskAudio, motionEngine, reportesEstadisticas
docs/                         # 5 documentos vivos + configuración de servidor privado
scripts/                      # mariadb-dev.ps1, serve-dev.ps1, verify-all.ps1, verify-asistencia-concurrency.php
```

## 3. Modelo de datos e invariantes en MariaDB

El esquema está normalizado en cinco bloques sobre tablas InnoDB:

1. **Identidad y vínculos (`personas`, `alumnos`, `tutores`, `personal`, `alumno_tutor`, `alumno_tutor_historial`, `tutor_contactos_secundarios`, `conciliacion_pendientes`):**
   - `alumnos.matricula`, `personal.identificador_institucional` y `sujetos_asistencia.identificador_qr` usan colación binaria **`utf8mb4_nopad_bin`** para preservar ceros iniciales (`001` y `1` coexisten sin colisión).
   - `sujetos_asistencia` impone una restricción `CHECK` en MariaDB para asegurar que cada fila apunte exactamente a una entidad (`alumno_id`, `tutor_id` o `personal_id`).
   - Las bajas son lógicas (`activo = false`) para mantener integridad histórica en bitácoras y estadísticas.
2. **Agenda y convocatorias (`eventos`, `evento_convocatorias`):**
   - Las fechas se almacenan en UTC y se interpretan/presentan siempre en zona escolar `America/Mexico_City` (`RegistroAsistencias::ZONA_ESCOLAR`).
   - `FamiliaService` resuelve componentes conexos (BFS) sobre el grafo bipartito `alumnos <-> tutores` para contabilizar familias únicas en juntas sin duplicar cuando asisten ambos padres o tienen varios hijos inscritos.
3. **Asistencia (`asistencias`):**
   - Un único servicio (`RegistroAsistencias`) procesa lecturas QR (USB/Cámara) y pases manuales con bloqueo transaccional, ventana de enfriamiento de 5 minutos (299s vs 300s) y resolución automática de junta convocada para tutores.
4. **Expedientes privados (`expedientes`):**
   - Metadatos en MariaDB y binarios en disco privado `local` (`storage/app/private`), nunca bajo `public/`.
5. **Bandeja Outbox (`notificaciones`, `notificacion_canales`):**
   - Clave de idempotencia única, reserva temporal (`reservado_hasta_utc`), backoff exponencial (`proximo_intento_utc`) y aislamiento de estados inciertos (`incierto_revision`) que requieren resolución humana explícita.

## 4. Flujos críticos del sistema

### Escaneo QR en Terminal de Puerta y Panel de Dirección

```mermaid
flowchart LR
    A["Lector USB HID / Cámara Web"] --> B["Kiosco.vue (orquestador)"]
    B --> C["POST /kiosco/procesar-qr"]
    C --> D["FirmaQr::verificar()"]
    D -->|Firma inválida| E["422 / Acceso denegado"]
    D -->|Firma válida| F["RegistroAsistencias::registrar()"]
    F --> G{"¿Enfriamiento < 5 min?"}
    G -->|Sí| H["Warning: Enfriamiento activo"]
    G -->|No| I["Insertar asistencia + vincular junta convocada"]
    I --> J["200 OK + recarga parcial Inertia"]
```

### Procesamiento automático del Outbox de notificaciones

```mermaid
flowchart LR
    A["Cron OS cada 1 min: schedule:run"] --> B["notificaciones:procesar-outbox"]
    B --> C["BandejaNotificaciones::recuperarReservasExpiradas()"]
    C --> D["Libera canales 'enviando' con reservado_hasta_utc vencida"]
    D --> E["Selecciona 'pendiente' con proximo_intento_utc <= ahora"]
    E --> F{"Resultado proveedor externo"}
    F -->|2xx| G["Estado: enviado"]
    F -->|429 / 5xx temporal| H["Estado: pendiente + backoff"]
    F -->|Timeout / 504 incierto| I["Estado: incierto_revision (solo resolución humana)"]
```

### Visor privado de Expedientes (sin salir de la aplicación)

```mermaid
flowchart LR
    A["Expedientes/Index.vue"] --> B["DocumentPreviewModal.vue"]
    B -->|Imagen| C["GET /expedientes/{id}/ver (no-store)"]
    B -->|PDF| D["PdfCanvasViewer.vue (lazy import pdfjs-dist)"]
    D --> E["Web Worker local (worker-src 'self')"]
    E --> F["Render HiDPI en canvas dentro del modal"]
```

## 5. Decisiones arquitectónicas vigentes (ADR resumidos)

| ID | Decisión | Motivo |
| --- | --- | --- |
| **ADR-01** | Monolito estándar Laravel + Inertia sin `Domains/` ni `Modules/` | El equipo escolar requiere bajo costo cognitivo y navegación inmediata por convención estándar de Laravel. |
| **ADR-02** | Base de datos MariaDB para sesiones, caché y colas (sin Redis) | Un solo plantel no justifica operar un daemon adicional; el scheduler OS ejecuta el outbox cada minuto. |
| **ADR-03** | Code-splitting por página en `resources/js/app.js` con `vite:preloadError` | Reduce el bundle inicial en ~73% (`225 KB` frente a `847 KB`) y protege pestañas abiertas todo el día ante actualizaciones de hashes. |
| **ADR-04** | `ExcelJS` se mantiene diferido en cliente (`dynamicImports`) | Permite incrustar logotipo institucional y gráficas Chart.js HD en `.xlsx`; sus alertas transitivas en `uuid` son de bajo riesgo y aisladas al clic autenticado. |
| **ADR-05** | Re-codificación obligatoria de fotografías con GD (`FotoPrivadaService`) | Elimina metadatos EXIF/GPS (privacidad de menores), corrige orientación, valida integridad CRC y limita salida a 800 px. |
| **ADR-06** | Compatibilidad criptográfica de QR y roles heredados de `v1.4.8` | Las credenciales impresas en `v1.4.8` y alias `Directivo`/`Secretario` siguen funcionando sin reimpresión masiva forzada. |
