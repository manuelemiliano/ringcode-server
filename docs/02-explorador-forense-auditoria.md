# Pantalla 02: Explorador Forense Unificado (Bitácora y Modal Rápida)

| Propiedad | Valor |
| :--- | :--- |
| **URLs** | `/administracion/auditoria/bitacora` (principal) y `/auditoria` (compatibilidad legada) |
| **Nombres de ruta** | `admin.auditoria.bitacora` / `admin.auditoria.index` |
| **Permiso RBAC requerido** | `audit.search` |
| **Controlador y acciones** | `AuditController::index`, `AuditController::data`, `AuditController::inspectJson`, `AuditController::export` |
| **Endpoints API** | `GET /api/administracion/auditoria/data` (`admin.auditoria.api.data`)<br>`GET /administracion/auditoria/bitacora/{id}/json` (`admin.auditoria.show.json`)<br>`GET /administracion/auditoria/bitacora/exportar` (`admin.auditoria.bitacora.export`) |
| **Vista Blade y JS** | `resources/views/admin/auditoria/index.blade.php` + `resources/js/admin/audit.js` |
| **Servicios e índices** | `AuditLog` (MongoDB), `AuditIntegrityService`, índices compuestos `idx_audit_*` |

---

## 1. Propósito de la pantalla

Es la herramienta principal de consulta e investigación sobre la colección `audit_logs` de MongoDB. Permite paginar millones de documentos mediante `KTDataTable` server-side utilizando índices compuestos, aplicar filtros forenses combinados, aislar hilos completos de transacciones distribuidas por `correlation_id`, realizar una inspección rápida en modal (Diff + Payload + HMAC) y exportar evidencia filtrada en CSV o JSON con auditoría automática de la consulta.

---

## 2. Elementos del formulario/interfaz y cómo interactúan entre sí

### 2.1 Barra superior de acciones
- **Botón `Tablero Salud`** (`audit.view`): navega a `/administracion/auditoria/dashboard`.
- **Botón `Políticas`** (`audit.policies.manage`): navega a `/administracion/auditoria/politicas`.
- **Botón `#btn_export_csv` ("Exportar CSV")** y **Botón `#btn_export_json` ("Exportar JSON")**:
  - Invocan `collectFilterParams()` en `audit.js`, agregan `format=csv` o `format=json` y descargan desde `/administracion/auditoria/bitacora/exportar`.
  - El servidor aplica exactamente los mismos filtros activos (`buildFilteredQuery`), limita a 5,000 registros y despacha automáticamente el meta-evento **`audit.record.exported`** hacia `ProcessAuditLog`.

### 2.2 Tarjeta "Filtros Forenses Avanzados"
Todos los controles se serializan dinámicamente mediante `collectFilterParams()` y se anexan al `apiEndpoint` de `KTDataTable`:

| Elemento / ID | Tipo | Interacción y efecto en la consulta MongoDB |
| :--- | :--- | :--- |
| `#filter_correlation_id` | Input texto | Filtra por coincidencia exacta `where('correlation_id', valor)`. También se rellena automáticamente al pulsar cualquier botón **Ver Hilo Completo** en la tabla o al llegar con `?correlation_id=...`. |
| `#filter_modulo` | `KTSelect` (`data-kt-select="true"`) | Poblado con módulos distintos de `permissions`. Filtra por `where('accion.modulo', valor)`. |
| `#filter_permiso` | Input texto | Búsqueda insensible a mayúsculas con regex escapado (`preg_quote`) sobre `permiso`. |
| `#filter_canal` | `KTSelect` (`data-kt-select="true"`) | Opciones: `web`, `api_rest`, `api_soap`, `webhook`, `worker`, `cli`. Filtra por `where('canal', valor)`. |
| `#filter_ip` | Input texto | Coincidencia exacta por `ip`. |
| `#filter_legal_hold` | `KTSelect` (`data-kt-select="true"`) | `1` $\rightarrow$ `where('legal_hold', true)`; `0` $\rightarrow$ `where('legal_hold', '!=', true)`. |
| `#filter_date_from` | Input `date` | Filtra `created_at >= Carbon::parse(valor)->startOfDay()`. |
| `#filter_date_to` | Input `date` | Filtra `created_at <= Carbon::parse(valor)->endOfDay()`. |
| `data-preselected-user-id` | Atributo puente (`?user_id=`) | Cuando se navega desde *Control de Usuarios*, fija `usuario_id` en los parámetros de consulta y muestra aviso en el pie de filtros. |
| **Botón `#btn_apply_filters`** | Acción | Reconstruye el endpoint con todos los filtros activos y ejecuta `datatable.reload()`. |
| **Botón `#btn_clear_filters`** | Acción | Vacía todos los inputs y selects, refresca visualmente cada instancia `KTSelect` (`KTSelect.getInstance(el).update()`), borra `preselectedUserId` y recarga la tabla completa. |

### 2.3 Tarjeta "Registros Forenses" (`KTDataTable` Server-Side)
- **Buscador rápido (`[data-kt-datatable-search="#kt_datatable_audit"]`):**
  - Al presionar `Enter`, recarga la tabla enviando `search=...`.
  - Soporta prefijos especiales en `AuditController::buildFilteredQuery()`: `uid:<id>` (por `usuario_id`), `cid:<correlation_id>` (por `correlation_id`) o texto libre (regex sobre `usuario_nombre`, `permiso`, `correlation_id`, `accion.modulo`, `url`, `ip`).
- **Columnas renderizadas por `audit.js`:**
  1. **Fecha (`date`):** Fecha exacta + tiempo relativo (`date_human`). Ordenable.
  2. **Usuario / IP (`usuario`):** Nombre del actor + dirección IP. Ordenable.
  3. **Módulo / Canal (`modulo`):** Módulo funcional + badge de canal. Ordenable.
  4. **Permiso / Evento (`permiso`):** Slug/evento, descripción y enlace clicable del `correlation_id` (al hacer clic ejecuta `window.filterByCorrelation(cid)`).
  5. **Método / URL (`details`):** Verbo HTTP coloreado + URL truncada (URL completa sanitizada en `title`).
  6. **Estado / Forense (`status`):** Código HTTP + badges dinámicos: `Diff (N)` si existen campos modificados, `HMAC` si está firmado y `Hold` si tiene `legal_hold = true`.
  7. **Inspección (`actions`):**
     - **Botón Vista Rápida (`ki-code`):** Llama `window.inspectAuditEvent(id)` $\rightarrow$ `GET /bitacora/{id}/json` y abre `#modal_payload`.
     - **Botón Ver Hilo Completo (`ki-route`):** Solo si tiene `correlation_id`; coloca el ID en `#filter_correlation_id` y recarga la tabla aislando todo el hilo.
     - **Botón Inspector Completo (`ki-eye`):** Navega a `/administracion/auditoria/bitacora/{id}` (Pantalla `03`).

### 2.4 Modal de Inspección Rápida (`#modal_payload`)
- Acotada al `50%` de ancho (máx. `440px`, mínimo `320px`) centrada con `KTModal`.
- Al abrirse mediante `GET /bitacora/{id}/json`, el backend registra automáticamente el meta-evento **`audit.record.inspected`** (`mode: modal_json`).
- Muestra:
  - `#modal_meta_bar`: badges de modo de captura, canal y estado de firma HMAC (*Válida* / *Alterada*).
  - `#modal_diff_section`: se despliega automáticamente si `diff_rows.length > 0` con tabla comparativa de 3 columnas coloreada (verde inserción, ámbar modificación, rojo eliminación).
  - `#json_content`: bloque `<pre class="json_code">` con el payload sanitizado y scroll vertical.
  - `#modal_full_link`: botón para saltar a la Pantalla `03` (Inspector Completo).

---

## 3. Pantallas vinculadas y procesos que las conectan

```mermaid
flowchart LR
    USR["Control de Usuarios<br/>(/usuarios)"] -- "?user_id=N<br/>(Historial de usuario)" --> V2["02. Explorador Forense<br/>(/administracion/auditoria/bitacora)"]
    V1["01. Tablero y Salud"] -- "Investigación operativa" --> V2
    V2 -- "Clic en Inspector Completo<br/>o desde Modal Rápida" --> V3["03. Inspector de Evento y Diff<br/>(/bitacora/{id})"]
    V3 -- "Botón 'Ver Hilo Completo'<br/>(?correlation_id=...)" --> V2
    V2 -- "Acceso directo a reglas" --> V4["04. Gestor de Políticas"]
    V2 -. "Exportación / Inspección<br/>generan audit.record.exported<br/>y audit.record.inspected" .-> V2
```

| Pantalla vinculada | Archivo de documentación | Proceso que las vincula |
| :--- | :--- | :--- |
| **Tablero y Salud** | [`01-tablero-ejecutivo-salud-auditoria.md`](./01-tablero-ejecutivo-salud-auditoria.md) | Punto de entrada desde el monitoreo de KPIs/alertas hacia la búsqueda detallada. |
| **Inspector Forense de Evento** | [`03-inspector-forense-evento-diff.md`](./03-inspector-forense-evento-diff.md) | El Explorador abre el detalle de cada evento (`/bitacora/{id}`); desde el Inspector el botón *"Ver Hilo Completo"* regresa al Explorador prefiltrado por `correlation_id`. |
| **Gestor de Políticas** | [`04-gestor-politicas-auditoria-listado.md`](./04-gestor-politicas-auditoria-listado.md) | Permite ajustar en caliente el modo de captura o redactado de campos si el auditor detecta exceso o falta de detalle en los registros. |
| **Control de Usuarios** | `/usuarios` (`users.view`) | Envía el parámetro `?user_id=<id>` para abrir el Explorador prefiltrado por ese usuario. |

---

## 4. Casos de uso

### CU-02.1 — Trazabilidad transversal de una transacción completa por `correlation_id`
- **Actor:** Auditor de Seguridad (`audit.search`).
- **Disparador:** Clic en el enlace `correlation_id` o botón **Ver Hilo Completo** (`ki-route`) de una fila.
- **Flujo normal:**
  1. `audit.js` copia el `correlation_id` en `#filter_correlation_id` y recarga `KTDataTable`.
  2. MongoDB resuelve la consulta en $O(\log n)$ usando `idx_audit_correlation_id`.
  3. La tabla muestra únicamente todos los eventos (HTTP, jobs de Horizon, webhooks, meta-eventos) que comparten ese `correlation_id`.
- **Postcondiciones:** El auditor visualiza la secuencia exacta de la transacción distribuida.

### CU-02.2 — Inspección rápida en modal de un cambio con Diff
- **Actor:** Auditor (`audit.search`).
- **Disparador:** Clic en botón **Vista Rápida** (`ki-code`).
- **Flujo normal:**
  1. `window.inspectAuditEvent(id)` solicita `GET /administracion/auditoria/bitacora/{id}/json`.
  2. `AuditController::inspectJson()` verifica HMAC, arma `diff_rows` y despacha `audit.record.inspected`.
  3. Se abre `#modal_payload` mostrando badges forenses, tabla Diff de 3 columnas y payload sanitizado.
- **Flujo de excepción:** Si el documento fue purgado o el ID no existe (404), SweetAlert2 muestra mensaje de error sin romper la grilla.

### CU-02.3 — Exportación de evidencia filtrada (CSV / JSON) con trazabilidad
- **Actor:** Auditor / Oficial de Cumplimiento (`audit.search`).
- **Precondiciones:** Filtros definidos (ej. rango de fechas + módulo `Legal y Compliance` + `legal_hold = 1`).
- **Flujo normal:**
  1. El usuario presiona **"Exportar CSV"** (o **"Exportar JSON"**).
  2. `AuditController::export()` ejecuta el mismo `buildFilteredQuery()`, despacha **`audit.record.exported`** registrando formato, filtros y total exportado, y transmite el archivo vía `StreamedResponse`.
- **Postcondiciones:** Archivo descargado localmente y evento `audit.record.exported` persistido en MongoDB.
