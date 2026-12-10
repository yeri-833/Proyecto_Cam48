# Manual de Usuario: FamilyLock CAM #48

Guía práctica para el personal del Centro de Atención Múltiple #48 Tonalpouhqui según el rol asignado a su cuenta.

## 1. Inicio de sesión y recuperación de acceso

1. Ingrese con su correo institucional y contraseña en la pantalla de inicio (`/login`).
2. Al iniciar sesión, el sistema lo lleva automáticamente a su pantalla de trabajo:
   - **Director / Secretaria:** Panel de Control (`/dashboard`).
   - **Operador:** Terminal de Accesos QR (`/kiosco`).
3. Si olvidó su contraseña, utilice el enlace **¿Olvidaste tu contraseña?** en `/login`.
4. Puede cambiar entre modo claro y oscuro en cualquier momento desde el botón de tema en la barra superior.

---

## 2. Guía para Operador (Puerta de acceso)

El perfil de **Operador** trabaja exclusivamente en la **Terminal de Accesos QR** a pantalla completa para agilizar la entrada y proteger la privacidad del padrón escolar.

### Cómo registrar entradas con Lector USB

1. Verifique que el botón **Lector USB** esté activo y la insignia muestre **Lector listo**. Si muestra *Toca aquí para enfocar*, haga clic en cualquier punto de la tarjeta del escáner.
2. Acerque la credencial QR del alumno, tutor o personal al lector óptico.
3. Interprete la respuesta inmediata en pantalla y sonido:
   - **Verde (Acceso autorizado):** entrada registrada correctamente. Si el tutor fue convocado a una junta programada hoy, su asistencia a la junta se registra automáticamente.
   - **Ámbar (Enfriamiento activo):** la credencial ya fue escaneada hace menos de 5 minutos. No es necesario volver a pasarla.
   - **Rojo (Acceso denegado):** credencial alterada, ilegible o persona dada de baja. Pida al visitante acudir con Dirección.

### Uso de Cámara Web y Bloqueo ECC

- Si no cuenta con lector USB, cambie al modo **Cámara Web** (requiere conexión segura HTTPS y permiso de cámara) y enfoque el código QR al centro del recuadro.
- Puede silenciar/activar los tonos auditivos y alternar pantalla completa desde los iconos superiores.
- **Bloquear:** activa el bloqueo ECC de la terminal para impedir que alguien cierre sesión o salga del escáner mientras la pantalla queda en puerta. Para salir del bloqueo se requiere la contraseña del Operador o de Dirección.

---

## 3. Guía para Secretaría

El perfil de **Secretaria** administra alumnos, tutores, credenciales escolares, agenda de eventos, notificaciones y reportes generales (sin acceso a datos de Personal ni a Expedientes Privados).

### Padrón de Alumnos (`/dashboard`)

- Use la barra superior para filtrar por estado (**Activos**, **Inactivos**, **Todos**), por nivel educativo o buscar por nombre y matrícula (los ceros iniciales como `001-PRI` se conservan intactos).
- Pulse las tarjetas superiores (**Alumnos activos**, **Asistencias hoy**, **Pendientes hoy**) para filtrar rápidamente la tabla.
- Haga clic en el icono de **ojo** de un alumno para abrir su ficha completa y vincular o desvincular tutores autorizados a recogerlo.
- Pulse **Nuevo Alumno** o el icono de **lápiz** para registrar o actualizar datos y fotografía (las fotos se optimizan automáticamente y se borran sus metadatos de ubicación).
- Abra el **Calendario Escolar** con el botón de calendario en la esquina superior derecha.

### Tutores (`/tutores`) y Credenciales (`/credenciales`)

- En **Tutores** registre padres o familiares autorizados, teléfonos y contactos de mensajería (Telegram/WhatsApp).
- En **Credenciales** seleccione alumnos o tutores activos para previsualizar frente y reverso (formato CR80), descargar en PNG, imprimir individualmente o generar planillas A4. Use **Regenerar QR** si una credencial se extravía.

### Agenda de Eventos (`/eventos`) y Notificaciones (`/notificaciones`)

- En **Agenda** cree juntas o eventos escolares, convoque tutores y revise el avance de asistencia en tiempo real.
- En **Notificaciones** consulte el estado de envíos (`Pendiente`, `Enviado`, `Fallido`, `Revisión humana`), envíe avisos manuales y procese envíos pendientes. Si un envío aparece en **Revisión humana**, verifique primero si el tutor recibió el aviso antes de elegir su resolución.

### Historial (`/historial`) y Estadísticas (`/estadisticas`)

- En **Historial** filtre accesos por rango de fechas, rol o búsqueda y exporte el listado en CSV.
- En **Estadísticas** consulte gráficas por periodo (`7d`, `14d`, `30d`), asistencia a juntas por familias únicas, ranking de padres comprometidos y descargue el reporte ejecutivo en **PDF** o **Excel**.

---

## 4. Guía para Dirección

El perfil de **Director** cuenta con todas las herramientas de Secretaría más las siguientes funciones exclusivas:

1. **Pase de Lista completo (`/kiosco`):**
   - **Lista rápida (predeterminada):** marque asistencias en 1 clic por grupo o rol, o escriba el nombre y pulse `Enter` mientras el lector USB sigue activo en segundo plano.
   - **Visor QR / Cámara Web y Modo kiosco:** cambie al modo escáner o bloquee el equipo como terminal de puerta cuando deje la estación atendiendo entradas.
2. **Directorio de Personal (`/personal`):** alta, edición, baja lógica y emisión de credenciales QR del personal docente y administrativo.
3. **Expedientes Privados (`/expedientes`):** bóveda documental exclusiva de Dirección.
   - Suba documentos PDF, imágenes (JPG/PNG) o Word (máx. 10 MB) asociados a un alumno.
   - Pulse **Ver** para abrir el visor integrado en la misma pantalla (sin salir de la aplicación ni abrir pestañas externas) con controles de zoom, navegación entre documentos y descarga controlada.
4. **Gestión de Cuentas (`/register`):** cree nuevas cuentas de `Director`, `Secretaria` u `Operador` con contraseñas seguras (mínimo 10 caracteres, mayúsculas, minúsculas, números y símbolo).
