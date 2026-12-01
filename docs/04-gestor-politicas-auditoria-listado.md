# Pantalla 04: Gestor de Políticas de Auditoría (Listado)

| Propiedad | Valor |
| :--- | :--- |
| **URL** | `/administracion/auditoria/politicas` |
| **Nombre de ruta** | `admin.auditoria.politicas.index` |
| **Permiso RBAC requerido** | `audit.policies.manage` |
| **Controlador y acciones** | `AuditPolicyController::index`, `AuditPolicyController::data`, `AuditPolicyController::toggleActive`, `AuditPolicyController::destroy` |
| **Endpoints API** | `GET /administracion/auditoria/politicas/api` (`admin.auditoria.politicas.data`)<br>`PATCH /administracion/auditoria/politicas/{policy}/toggle` (`admin.auditoria.politicas.toggle`)<br>`DELETE /administracion/auditoria/politicas/{policy}` (`admin.auditoria.politicas.destroy`) |
| **Vista Blade y JS** | `resources/views/admin/auditoria/politicas/index.blade.php` + `resources/js/admin/audit-policies.js` |
| **Modelo / Caché** | `AuditPolicy` + `AuditPolicyObserver` $\rightarrow$ `AuditPolicyResolver::flushCache()` (`Cache::tags(['audit_policies'])`) |

---

## 1. Propósito de la pantalla

Centraliza el catálogo de reglas dinámicas almacenadas en la tabla SQL `audit_policies` que gobiernan **qué se captura, qué se omite, qué se enmascara, qué porcentaje de `GET` se muestrea y cuántos días se retiene** cada evento del sistema. Permite buscar, filtrar por alcance y modo de captura, activar/desactivar políticas en caliente con invalidación inmediata de Redis, editar reglas existentes o eliminarlas.

---

## 2. Elementos del formulario/interfaz y cómo interactúan entre sí

### 2.1 Cabecera y navegación
- **Botón `Tablero`** (visible con `audit.view`): navega a `/administracion/auditoria/dashboard`.
- **Botón `Nueva Política`:** Navega a `/administracion/auditoria/politicas/crear`. Si el listado está prefiltrado con `?permission_slug=<slug>` (por ejemplo, al llegar desde la pantalla de *Permisos*), propaga automáticamente ese `permission_slug` hacia el formulario de creación.

### 2.2 Banner contextual "Prefiltrado para el permiso RBAC"
- Aparece únicamente cuando se recibe `?permission_slug=<slug>` en la URL (típicamente desde la matriz de **Permisos**).
- Muestra el slug objetivo dentro de un recuadro con borde gris del tema (`border-border`), ofreciendo dos botones:
  - **`Crear política para <slug>`:** Abre el formulario (`05`) con el alcance `Permiso RBAC` y el slug preseleccionados.
  - **`Ver todas`:** Limpia el prefiltro volviendo a `/administracion/auditoria/politicas`.
- Internamente, `#audit-policies-config` pasa `data-permission-slug` a `audit-policies.js` para que la consulta inicial de `KTDataTable` filtre por ese permiso exacto.

### 2.3 Barra de filtros de la tarjeta "Políticas Registradas"
1. **`#policy_filter_scope` (`KTSelect`, `data-kt-select="true"`):**
   - Opciones: *Todos los alcances*, `Permiso RBAC` (`permission`), `Evento Explícito` (`event`), `Módulo` (`module`), `Global` (`global`).
   - Al cambiar (`change`), `audit-policies.js` reconstruye `apiEndpoint` y recarga `KTDataTable` (`reloadTable()`).
2. **`#policy_filter_mode` (`KTSelect`, `data-kt-select="true"`):**
   - Opciones: *Todos los modos*, `Solo Metadatos` (`metadata_only`), `Payload Filtrado` (`payload_filtered`), `Antes y Después (Diff)` (`diff_antes_despues`), `Completo Sanitizado` (`full_sanitized`).
   - Se combina con `#policy_filter_scope` y `permission_slug` al recargar la tabla.
3. **Buscador libre (`[data-kt-datatable-search="#kt_datatable_audit_policies"]`):**
   - Al presionar `Enter`, envía `search=...` al backend filtrando con `LIKE` sobre `name`, `permission_slug`, `module` y `event_key`.

### 2.4 Grilla Server-Side (`#kt_datatable_audit_policies`)
Consume `GET /administracion/auditoria/politicas/api` con ordenamiento seguro (`allowedSorts`) y paginación configurable:
- **Política (`name`):** Nombre y descripción truncada.
- **Alcance / Objetivo (`scope_type`):** Etiqueta legible del alcance y código `<code>` del objetivo (`permission_slug`, `module`, `event_key` o *Política Global*).
- **Modo de Captura (`capture_mode`):** Badge del modo + badges adicionales **`Legal Hold`** (si `legal_hold_default = true`) y **`Suprimida`** (si `is_auditable = false`).
- **Muestreo / Retención (`sampling_rate`):** Formato `<rate>% GET · <N días | Global>`.
- **Estado (`is_active`) — Botón interactivo de toggle:**
  - Al hacer clic invoca `window.toggleAuditPolicy(toggleUrl)` $\rightarrow$ `PATCH /politicas/{id}/toggle` con token CSRF.
  - `AuditPolicyController::toggleActive()` invierte `is_active`, registra `updated_by` y guarda; **`AuditPolicyObserver::saved()` invalida automáticamente `Cache::tags(['audit_policies'])`** y la tabla se recarga mostrando el nuevo estado (*Activa* / *Inactiva*).
- **Acciones (`actions`):**
  - **Editar (`ki-pencil`):** Abre `/administracion/auditoria/politicas/{id}/editar` (Pantalla `05`).
  - **Eliminar (`ki-trash`):** Invoca `window.deleteAuditPolicy(destroyUrl, name)`, solicita confirmación con **SweetAlert2** (*"Se eliminará ... y se invalidará la caché en Redis"*) y envía el formulario oculto `#delete_policy_form` (`DELETE /politicas/{id}`).

---

## 3. Pantallas vinculadas y procesos que las conectan

```mermaid
flowchart LR
    PERM["Gestión de Permisos<br/>(/permisos y /permisos/{id}/editar)"] -- "Enlace 'Configurar política'<br/>(?permission_slug=slug)" --> V4["04. Gestor de Políticas (Listado)<br/>(/administracion/auditoria/politicas)"]
    V4 -- "Crear / Editar política" --> V5["05. Formulario Política + Sandbox<br/>(/politicas/crear | /editar)"]
    V5 -- "Guardar / Cancelar<br/>(Observer limpia Redis)" --> V4
    V4 -- "Navegación rápida" --> V1["01. Tablero y Salud"]
    V6["06. Retención y Legal Hold"] -- "Enlace 'Administrar Políticas'" --> V4
    V4 -. "Cambios en audit_policies<br/>gobiernan en caliente el motor" .-> ENGINE["AuditPolicyResolver + AuditMiddleware<br/>(Todas las rutas auditables)"]
```

| Pantalla vinculada | Archivo de documentación | Proceso que las vincula |
| :--- | :--- | :--- |
| **Formulario de Política + Sandbox** | [`05-formulario-politica-auditoria-sandbox.md`](./05-formulario-politica-auditoria-sandbox.md) | Destino de creación/edición y retorno tras guardar cambios en `audit_policies`. |
| **Gestión de Permisos** | `/permisos` y `/permisos/{id}/editar` (`permissions.view` / `permissions.edit`) | Cuando un permiso tiene `auditable = 1`, muestra el enlace directo **"Configurar política de captura"** que abre este listado prefiltrado por `permission_slug` (o directo al formulario si ya existe política). |
| **Tablero y Salud** | [`01-tablero-ejecutivo-salud-auditoria.md`](./01-tablero-ejecutivo-salud-auditoria.md) | Refleja el conteo de políticas activas/totales y cobertura por alcance. |
| **Retención y Legal Hold** | [`06-gobierno-retencion-legal-hold.md`](./06-gobierno-retencion-legal-hold.md) | Lista los plazos de retención personalizados configurados en cada política y enlaza aquí para ajustarlos. |

---

## 4. Casos de uso

### CU-04.1 — Acceso sincronizado desde la matriz de Permisos RBAC
- **Actor:** Administrador de Seguridad (`permissions.view` + `audit.policies.manage`).
- **Disparador:** Clic en **"Configurar política"** junto a un permiso con `Auditable = Sí` en `/permisos`.
- **Flujo normal:**
  1. Navega a `/administracion/auditoria/politicas?permission_slug=users.edit`.
  2. El banner contextual muestra el permiso prefiltrado y `KTDataTable` filtra automáticamente si ya existe regla para `users.edit`.
  3. Si no existe, el botón **"Crear política para users.edit"** abre la Pantalla `05` prellenada; si existe, el administrador pulsa el ícono **Editar**.
- **Postcondiciones:** Experiencia unificada sin sobrecargar la tabla relacional `permissions`.

### CU-04.2 — Desactivar temporalmente una política sin eliminarla (invalidación en caliente)
- **Actor:** Administrador de Seguridad (`audit.policies.manage`).
- **Disparador:** Clic sobre el botón de estado **`Activa`** en una fila del listado.
- **Flujo normal:**
  1. `audit-policies.js` ejecuta `PATCH /administracion/auditoria/politicas/{id}/toggle`.
  2. `AuditPolicy` actualiza `is_active = false`; `AuditPolicyObserver` ejecuta `Cache::tags(['audit_policies'])->flush()`.
  3. Las peticiones entrantes dejan de usar esa regla inmediatamente y caen al siguiente nivel de precedencia (Módulo o Política Global).
- **Postcondiciones:** Política preservada para reactivación futura y caché Redis sincronizada al instante.

### CU-04.3 — Eliminar una política con confirmación SweetAlert2
- **Actor:** Administrador de Seguridad (`audit.policies.manage`).
- **Disparador:** Clic en el botón **Eliminar** (`ki-trash`).
- **Flujo normal:**
  1. SweetAlert2 solicita confirmación explícita indicando el nombre de la política.
  2. Al confirmar, se envía `DELETE /administracion/auditoria/politicas/{id}`.
  3. `AuditPolicy::delete()` dispara `AuditPolicyObserver::deleted()` limpiando la caché y redirige con toast de confirmación.
- **Flujo alternativo:** Si el usuario cancela en SweetAlert2, no se envía petición alguna.
