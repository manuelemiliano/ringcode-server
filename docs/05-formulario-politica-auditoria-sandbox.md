# Pantalla 05: Formulario de Política de Auditoría (Crear / Editar + Sandbox en Vivo)

| Propiedad | Valor |
| :--- | :--- |
| **URLs** | `/administracion/auditoria/politicas/crear` (Crear)<br>`/administracion/auditoria/politicas/{policy}/editar` (Editar) |
| **Nombres de ruta** | `admin.auditoria.politicas.create` / `admin.auditoria.politicas.edit` |
| **Permiso RBAC requerido** | `audit.policies.manage` |
| **Controlador y acciones** | `AuditPolicyController::create`, `store`, `edit`, `update`, `searchPermissions`, `sandbox` |
| **Endpoints AJAX asociados** | `GET /administracion/auditoria/politicas/permisos-auditables?q=` (`admin.auditoria.politicas.permissions.search`)<br>`POST /administracion/auditoria/politicas/sandbox` (`admin.auditoria.politicas.sandbox`) |
| **Validador** | `App\Http\Requests\AuditPolicyRequest` |
| **Vista Blade** | `resources/views/admin/auditoria/politicas/form.blade.php` |
| **Servicios involucrados** | `AuditSanitizer`, `ResolvedAuditPolicy`, `AuditPolicyObserver`, `ConfiguracionSistema` |

---

## 1. Propósito de la pantalla

Permite crear o modificar una política dinámica de auditoría con control granular sobre alcance, modo de captura, filtrado recursivo (*Allowlist* / *Denylist*), enmascaramiento de datos personales (PII), porcentaje de muestreo `GET`, días de retención y *Legal Hold* por defecto. Incorpora además un **Sandbox de Sanitización en Vivo** que ejecuta el mismo `AuditSanitizer` del *worker* de Horizon para previsualizar exactamente cómo quedará guardado un documento en MongoDB antes de activar la regla.

---

## 2. Elementos del formulario y cómo interactúan entre sí

El formulario está estructurado en **4 secciones de ancho completo** con filas horizontales etiqueta–control:

### 2.1 Sección 1: Identificación y Alcance (`Scope`)
| Elemento | Nombre / ID | Interacción y reglas de validación |
| :--- | :--- | :--- |
| Switch **Política Activa** | `is_active` | Determina si `AuditPolicyResolver` considera la política (`scopeActive`). Por defecto `true`. |
| Switch **Auditable** | `is_auditable` | Si es `false`, suprime explícitamente la auditoría para el alcance configurado (incluso si `permissions.auditable = 1`). |
| **Nombre de la Política** | `name` (`#policy_name_input`) | Obligatorio, máx. 150 caracteres. Al llegar desde `?permission_slug=X`, se prellena como `Política para X`. |
| **Tipo de Alcance** | `scope_type` (`#scope_type_select`, `KTSelect`) | Valores de `AuditPolicyScope`: `permission`, `event`, `module`, `global`. **Interacción clave:** Al cambiar (`change`), `syncScopeBlocks()` muestra únicamente el bloque de objetivo correspondiente (`#scope_field_permission`, `#scope_field_module` o `#scope_field_event`) y oculta los otros; en backend `AuditPolicyRequest::prepareForValidation()` limpia a `null` los campos de alcances no elegidos. |
| **Buscador AJAX de Permisos** | `#permission_ajax_search` | Visible cuando `scope_type = permission`. Tras debounce de 250ms consulta `GET /permisos-auditables?q=...` (solo `permissions.auditable = 1`), repuebla `#permission_slug_select` y sincroniza la UI invocando `KTSelect.getInstance(permSelect).update()`. |
| **Selector Permiso RBAC** | `permission_slug` (`#permission_slug_select`, `KTSelect` con `enableSearch: true`) | Obligatorio si `scope_type = permission`; validación `Rule::unique('audit_policies', 'permission_slug')->ignore($id)`. |
| **Campo Módulo** | `module` (`#policy_module_input` + `<datalist>`) | Visible y obligatorio si `scope_type = module`; sugiere módulos existentes desde `permissions`. Único en `audit_policies`. |
| **Campo Evento Explícito** | `event_key` (`#policy_event_input`) | Visible y obligatorio si `scope_type = event` (ej. `auditar:intento_login`, `audit.record.exported`). Único en `audit_policies`. |
| **Descripción / Justificación** | `description` | Opcional, máx. 1,000 caracteres para trazabilidad normativa. |

### 2.2 Sección 2: Modo de Captura y Reglas de Campos (PII)
1. **Selector Radio de Modo de Captura (`capture_mode`):**
   - `metadata_only` (*Solo Metadatos*): omite `payload` y `diff`.
   - `payload_filtered` (*Payload Filtrado*): captura `payload` aplicando allowlist/denylist/PII.
   - `diff_antes_despues` (*Antes y Después*): omite `payload`, activa `AuditChangeCollector` y calcula `diff` en Horizon.
   - `full_sanitized` (*Completo Sanitizado*): captura `payload`, cabeceras seguras y `diff` sanitizados.
   - **Interacción con Sandbox:** El Sandbox lee directamente el radio `capture_mode` marcado en pantalla sin necesidad de guardar primero.
2. **Constructores Visuales de Chips (`[data-chip-field]`):**
   - Existen tres instancias independientes: **`allowlist`** (`#hidden_allowlist`), **`denylist`** (`#hidden_denylist`) y **`masked_fields`** (`#hidden_masked_fields`).
   - Cada constructor mantiene un estado en `chipState[field]`, admite ingreso individual o múltiple separado por comas (al presionar `Enter` o pulsar **"Agregar"**), evita duplicados, permite quitar chips con `&times;` y sincroniza el arreglo JSON en el `<input type="hidden">` enviado al servidor y al Sandbox.
3. **Switch `Heredar security_pii_fields globales` (`inherit_global_pii` / `#chk_inherit_pii`):**
   - Muestra los campos actualmente configurados en `configuracion_sistema.security_pii_fields`.
   - Si está activo (`true`), tanto `AuditPolicyResolver` como el Sandbox fusionan los campos globales PII con los chips de `masked_fields`.

### 2.3 Sección 3: Muestreo, Retención y *Legal Hold*
- **`sampling_rate` (`1–100`):** Porcentaje de muestreo para consultas `GET`/`HEAD` (mutaciones siempre 100%).
- **`retention_days` (`1–36500`, opcional):** Días específicos para calcular `retencion_hasta`; si se deja vacío hereda `security_log_retention_days` (default `1825`).
- **`priority` (`0–65535`):** Prioridad de desempate (mayor = más prioritario).
- **Switch `legal_hold_default`:** Si está activo, todo evento generado bajo esta política nace con `legal_hold = true` (inmune a purga).
- **Botones `Cancelar` y `Guardar / Actualizar Política`:** Al guardar, `AuditPolicyObserver` invalida `Cache::tags(['audit_policies'])` en caliente.

### 2.4 Sección 4: Sandbox de Sanitización en Vivo
- **`#sandbox_input_json`:** Área de texto prellenada con un JSON realista que contiene texto normal, correo, teléfono, RFC, `password` y un JWT.
- **`#sandbox_input_url`:** URL de ejemplo con *query strings* sensibles (`correo`, `token`).
- **Botón `#btn_run_sandbox` ("Probar Sanitización"):**
  - Recolecta en vivo el `capture_mode` seleccionado, `chipState.allowlist`, `chipState.denylist`, `chipState.masked_fields`, `#chk_inherit_pii`, `#sandbox_input_json` y `#sandbox_input_url`.
  - Envía `POST /administracion/auditoria/politicas/sandbox` con CSRF.
  - `AuditPolicyController::sandbox()` construye un `ResolvedAuditPolicy` transitorio (sin tocar BD ni Redis) y ejecuta `AuditSanitizer::sanitizePayload()` y `AuditSanitizer::sanitizeUrl()`.
  - Oculta `#sandbox_placeholder`, despliega el JSON formateado en `#sandbox_output_json` y pinta badges amarillos en `#sandbox_redacted_badges` por cada campo redactado o excluido.
  - Ante JSON sintácticamente inválido (HTTP 422), muestra alerta con SweetAlert2.

---

## 3. Pantallas vinculadas y procesos que las conectan

```mermaid
flowchart LR
    V4["04. Gestor de Políticas (Listado)<br/>(/politicas)"] -- "Crear / Editar" --> V5["05. Formulario Política + Sandbox<br/>(/politicas/crear | /editar)"]
    PERM["Editar Permiso<br/>(/permisos/{id}/editar)"] -- "Botón 'Configurar política de captura'<br/>(edit si existe / index?permission_slug)" --> V5
    V5 -- "Guardar (AuditPolicyObserver<br/>flushes Cache::tags)" --> V4
    CFG["Variables del Sistema<br/>(/configuracion)"] -. "Provee security_pii_fields y<br/>security_log_retention_days heredados" .-> V5
    V5 -. "Define retencion_hasta y<br/>legal_hold_default" .-> V6["06. Retención y Legal Hold"]
```

| Pantalla vinculada | Archivo de documentación | Proceso que las vincula |
| :--- | :--- | :--- |
| **Gestor de Políticas (Listado)** | [`04-gestor-politicas-auditoria-listado.md`](./04-gestor-politicas-auditoria-listado.md) | Punto de entrada para crear/editar y destino de redirección tras guardar o cancelar. |
| **Editar Permiso** | `/permisos/{id}/editar` (`permissions.edit`) | `PermissionController::edit()` verifica si ya existe una política para el slug del permiso; si existe, el enlace *"Configurar política de captura"* abre directamente esta pantalla en modo edición. |
| **Variables del Sistema** | `/configuracion` (`system.config`) | Suministra los valores heredados de `security_pii_fields` y `security_log_retention_days` mostrados como referencia en el formulario y usados en el Sandbox. |
| **Retención y Legal Hold** | [`06-gobierno-retencion-legal-hold.md`](./06-gobierno-retencion-legal-hold.md) | Muestra los valores de `retention_days` y `legal_hold_default` definidos en este formulario dentro de la tabla *Plazos de Conservación por Política*. |

---

## 4. Casos de uso

### CU-05.1 — Diseñar y probar una política de privacidad estricta con el Sandbox antes de guardar
- **Actor:** Administrador de Seguridad (`audit.policies.manage`).
- **Flujo normal:**
  1. Abre `/administracion/auditoria/politicas/crear`.
  2. Selecciona `Alcance = Permiso RBAC`, busca `users.edit` en `#permission_ajax_search` y lo selecciona.
  3. Elige `Modo de Captura = Payload Filtrado`, añade `nombres, correo, telefono_movil` en **Allowlist** y `correo, telefono_movil` en **Campos a Enmascarar**.
  4. Pulsa **"Probar Sanitización"**: el Sandbox confirma que `password`, `token` y cualquier campo fuera de la allowlist desaparecen, y que `correo` (`c***@dominio.com`) y `telefono_movil` (`****5678`) quedan enmascarados.
  5. Pulsa **"Guardar Política"**: se crea la regla y se invalida `Cache::tags(['audit_policies'])`.
- **Postcondiciones:** Política validada empíricamente y activa en producción sin errores de configuración.

### CU-05.2 — Crear una política por Módulo con retención extendida y *Legal Hold* por defecto
- **Actor:** Oficial de Cumplimiento (`audit.policies.manage`).
- **Flujo normal:**
  1. Cambia `Tipo de Alcance` a `Módulo`; el formulario oculta el selector de permisos y muestra `#policy_module_input`.
  2. Elige `Legal y Compliance`, modo `Antes y Después (Diff)`, retención `3650` días (10 años) y activa **`Legal Hold por defecto`**.
  3. Guarda la política.
- **Postcondiciones:** Todas las acciones auditables del módulo *Legal y Compliance* sin regla propia capturan `diff`, se retienen 10 años y nacen protegidas contra purga.

### CU-05.3 — Intento de duplicación de política o JSON inválido en Sandbox (Excepciones)
- **Actor:** Administrador de Seguridad (`audit.policies.manage`).
- **Flujo A (Duplicado):** Intenta guardar una segunda política para `users.edit`; `AuditPolicyRequest` rechaza el envío mostrando el recuadro de errores en la parte superior y preservando `old()` de todos los campos y chips.
- **Flujo B (JSON roto en Sandbox):** Pega `{ "nombres": ` incompleto y pulsa *"Probar Sanitización"*; el backend responde HTTP 422 y SweetAlert2 informa el error de sintaxis JSON sin perder el formulario.
