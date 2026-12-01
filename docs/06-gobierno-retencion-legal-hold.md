# Pantalla 06: Gobierno de Retención y Legal Hold

| Propiedad | Valor |
| :--- | :--- |
| **URL** | `/administracion/auditoria/retencion` |
| **Nombre de ruta** | `admin.auditoria.retencion.index` |
| **Permiso RBAC requerido** | `audit.retention.manage` |
| **Controlador y acciones** | `AuditRetentionController::index`, `preview`, `toggleLegalHold`, `executePrune` |
| **Endpoints AJAX asociados** | `GET /administracion/auditoria/retencion/preview` (`admin.auditoria.retencion.preview`)<br>`POST /administracion/auditoria/retencion/legal-hold` (`admin.auditoria.retencion.legal_hold`)<br>`POST /administracion/auditoria/retencion/purgar` (`admin.auditoria.retencion.prune`) |
| **Vista Blade** | `resources/views/admin/auditoria/retencion/index.blade.php` |
| **Servicios involucrados** | `AuditRetentionService`, `AuditPolicy`, `AuditLog`, `LoginLog`, `ProcessAuditLog` |

---

## 1. Propósito de la pantalla

Centraliza el gobierno del ciclo de vida de la evidencia forense para cumplir con el principio de limitación del plazo de conservación (ISO/IEC 27701, GDPR, LFPDPPP) y con requerimientos de preservación legal (*Legal Hold*). Permite consultar la vista previa exacta de registros vencidos antes de purgar, congelar o liberar evidencia por registro individual (`_id`/`event_uuid`) o por hilo completo (`correlation_id`), revisar los plazos personalizados definidos por política, ejecutar depuraciones controladas con confirmación **SweetAlert2** y auditar el historial de purgas ejecutadas.

---

## 2. Elementos del formulario/interfaz y cómo interactúan entre sí

### 2.1 Cabecera y acciones principales
- **Botón `#btn_refresh_preview` ("Actualizar Vista Previa"):**
  - Invoca `GET /administracion/auditoria/retencion/preview`.
  - Recalcula en vivo mediante `AuditRetentionService::previewPrune()` los contadores de `#preview_mongo_eligible`, `#preview_legal_hold` y `#preview_sql_eligible` sin recargar la página ni borrar registros.
- **Botón `#btn_execute_prune` ("Ejecutar Purga Ahora"):**
  - Abre confirmación **SweetAlert2** advirtiendo que solo se eliminarán registros vencidos sin *Legal Hold* y que la operación quedará auditada.
  - Al confirmar, dispara `POST /administracion/auditoria/retencion/purgar` con token CSRF.
  - `AuditRetentionController::executePrune()` ejecuta `AuditRetentionService::executePrune()` (borrando en `login_log` SQL y en `audit_logs` MongoDB vía conexión `mongodb_prune` respetando `retencion_hasta < now` y `legal_hold != true`) y despacha el meta-evento **`audit.retention.pruned`**.
  - Muestra resumen en SweetAlert2 (`SQL eliminados | MongoDB eliminados | Protegidos Legal Hold`) y recarga la vista para actualizar contadores e historial.

### 2.2 Tarjetas KPI de Vista Previa (4 columnas)
1. **Retención Global Base:** Días configurados en `configuracion_sistema.security_log_retention_days` (aplica a `login_log` y a documentos legados de MongoDB sin `retencion_hasta`).
2. **MongoDB Elegibles (`#preview_mongo_eligible`):** Documentos con `legal_hold != true` y `retencion_hasta < now` (o legados vencidos).
3. **Protegidos Legal Hold (`#preview_legal_hold`):** Documentos que ya superaron su fecha de retención pero siguen **inmunes** a purga por tener `legal_hold = true`.
4. **SQL `login_log` Elegibles (`#preview_sql_eligible`):** Accesos en MariaDB/PostgreSQL anteriores a la fecha de corte global.

### 2.3 Formulario "Aplicar o Liberar Legal Hold sobre Evidencia"
| Elemento / ID | Tipo | Interacción y efecto |
| :--- | :--- | :--- |
| `#lh_target_type` | `KTSelect` (`data-kt-select="true"`) | Elige si el bloqueo/liberación aplica a todo un hilo (`correlation_id`) o a un registro individual (`record_id`: ObjectId de 24 hex o `event_uuid`). |
| `#lh_target_value` | Input texto monoespaciado | Identificador objetivo (obligatorio; si está vacío, SweetAlert2 detiene el envío con advertencia). |
| `#lh_reason` | Input texto | Motivo o referencia de expediente (opcional, máx. 500 caracteres), registrado en el payload de auditoría. |
| **Botón `Bloquear` (`data-lh-action="1"`)** | Acción | Envía `POST /retencion/legal-hold` con `legal_hold: true`. Actualiza los documentos coincidentes en MongoDB, despacha **`audit.retention.legal_hold_updated`** y recarga la vista. |
| **Botón `Liberar` (`data-lh-action="0"`)** | Acción | Envía `POST /retencion/legal-hold` con `legal_hold: false`. Devuelve los documentos a su regla normal de `retencion_hasta`, despacha **`audit.retention.legal_hold_updated`** y recarga la vista. |

### 2.4 Tablas de Gobierno
1. **Plazos de Conservación por Política:**
   - Lista todas las filas de `audit_policies` ordenadas por `legal_hold_default DESC, retention_days ASC`, mostrando política, alcance, días de retención (o `Global (Nd)`) y si marcan *Legal Hold* por defecto.
   - Enlace **`Administrar Políticas`** (visible con `audit.policies.manage`) redirige a la Pantalla `04`.
2. **Registros Activos bajo Legal Hold (Top 50):**
   - Consulta los últimos 50 documentos de MongoDB con `legal_hold = true`.
   - Cada fila ofrece:
     - **Enlace `Ver`:** Abre el Inspector Forense completo (`/administracion/auditoria/bitacora/{id}`, Pantalla `03`).
     - **Botón `.btn-release-hold` ("Liberar"):** Pide confirmación SweetAlert2 y llama `sendLegalHold('record_id', id, false, 'Liberado desde consola de retención')`.
3. **Bitácora de Depuraciones Ejecutadas:**
   - Consulta los últimos 20 eventos en MongoDB con `permiso = 'audit.retention.pruned'` (tanto ejecuciones manuales desde esta pantalla como ejecuciones programadas del cron diario `privacy:prune-logs`).
   - Muestra fecha, actor (`SYSTEM (Retention)` o usuario administrador), SQL eliminados, MongoDB eliminados y registros protegidos por *Legal Hold*.

---

## 3. Pantallas vinculadas y procesos que las conectan

```mermaid
flowchart LR
    V6["06. Retención y Legal Hold<br/>(/administracion/auditoria/retencion)"]
    V3["03. Inspector Forense y Diff<br/>(/bitacora/{id})"]
    V4["04. Gestor de Políticas<br/>(/politicas)"]
    V1["01. Tablero y Salud<br/>(/dashboard)"]
    CFG["Variables del Sistema<br/>(/configuracion)"]
    CRON["Scheduler Diario 03:00<br/>(php artisan privacy:prune-logs)"]

    V6 -- "Enlace 'Ver' sobre registro<br/>bajo Legal Hold" --> V3
    V3 -- "Botón 'Aplicar/Liberar Legal Hold'<br/>(mismo endpoint POST /legal-hold)" --> V6
    V6 -- "Enlace 'Administrar Políticas'" --> V4
    V4 -. "Define retention_days y<br/>legal_hold_default por política" .-> V6
    CFG -. "Define security_log_retention_days" .-> V6
    CRON -. "Registra audit.retention.pruned<br/>en Bitácora de Depuraciones" .-> V6
    V6 -. "Actualiza KPIs de total y Legal Hold" .-> V1
```

| Pantalla / Proceso vinculado | Archivo de documentación | Proceso que las vincula |
| :--- | :--- | :--- |
| **Inspector Forense de Evento** | [`03-inspector-forense-evento-diff.md`](./03-inspector-forense-evento-diff.md) | Comparte `POST /retencion/legal-hold` y enlaza bidireccionalmente los registros bloqueados para inspeccionarlos en detalle. |
| **Gestor de Políticas** | [`04-gestor-politicas-auditoria-listado.md`](./04-gestor-politicas-auditoria-listado.md) | Los plazos granulares (`retention_days`) y `legal_hold_default` de `audit_policies` se visualizan aquí y se editan en `04`/`05`. |
| **Tablero y Salud** | [`01-tablero-ejecutivo-salud-auditoria.md`](./01-tablero-ejecutivo-salud-auditoria.md) | Refleja el impacto de purgas y bloqueos *Legal Hold* en los KPIs ejecutivos. |
| **Variables del Sistema** | `/configuracion` (`system.config`) | Gobierna `security_log_retention_days` (respaldo global de retención). |
| **Cron `privacy:prune-logs`** | `routes/console.php` | Ejecuta el mismo `AuditRetentionService::executePrune()` todos los días a las 03:00 y alimenta la tabla *Bitácora de Depuraciones Ejecutadas*. |

---

## 4. Casos de uso

### CU-06.1 — Bloquear un hilo completo de transacción bajo *Legal Hold* por investigación
- **Actor:** Oficial de Cumplimiento / Jurídico (`audit.retention.manage`).
- **Precondiciones:** Se cuenta con el `correlation_id` de un incidente obtenido desde el Explorador Forense (`02`).
- **Flujo normal:**
  1. Selecciona `Tipo de Objetivo = Hilo completo (Correlation ID)` en `#lh_target_type`.
  2. Pega `req-20261201-...` en `#lh_target_value` y escribe el expediente en `#lh_reason`.
  3. Pulsa **"Bloquear"**.
  4. `AuditRetentionController::toggleLegalHold()` marca `legal_hold = true` en todos los documentos del hilo, despacha `audit.retention.legal_hold_updated` y muestra en SweetAlert2 la cantidad de documentos afectados.
  5. Al recargar, los documentos aparecen en *Registros Activos bajo Legal Hold* y quedan inmunes a cualquier purga.

### CU-06.2 — Ejecutar una purga manual controlada tras validar la vista previa
- **Actor:** Responsable de Cumplimiento (`audit.retention.manage`).
- **Flujo normal:**
  1. Pulsa **"Actualizar Vista Previa"** (`#btn_refresh_preview`) para confirmar cuántos documentos vencidos serán eliminados y cuántos permanecen protegidos por *Legal Hold*.
  2. Pulsa **"Ejecutar Purga Ahora"** (`#btn_execute_prune`) y confirma en SweetAlert2.
  3. `AuditRetentionService::executePrune()` elimina únicamente los elegibles sin *Legal Hold* y emite `audit.retention.pruned`.
  4. La ejecución queda registrada inmediatamente en la tabla inferior **Bitácora de Depuraciones Ejecutadas**.
- **Flujo de excepción:** Si `security_log_retention_days` fuera `<= 0` o MongoDB no respondiera, el endpoint devuelve HTTP 503 con el mensaje de error y no se modifica ningún registro.

### CU-06.3 — Liberar *Legal Hold* al concluir una investigación
- **Actor:** Oficial de Cumplimiento (`audit.retention.manage`).
- **Disparador:** Clic en **"Liberar"** en una fila de *Registros Activos bajo Legal Hold*.
- **Flujo normal:**
  1. Confirma en SweetAlert2 que el registro volverá a regirse por su fecha `retencion_hasta`.
  2. Se actualiza `legal_hold = false`, se registra `audit.retention.legal_hold_updated` y el registro desaparece de la tabla de bloqueados (quedando elegible para la próxima purga si su `retencion_hasta` ya venció).
