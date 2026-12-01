# Pantalla 03: Inspector Forense de Evento y Comparador Diff

| Propiedad | Valor |
| :--- | :--- |
| **URL** | `/administracion/auditoria/bitacora/{id}` |
| **Nombre de ruta** | `admin.auditoria.show` |
| **Permiso RBAC requerido** | `audit.search` (y `audit.retention.manage` para el botón de *Legal Hold*) |
| **Controlador y acción** | `App\Http\Controllers\Admin\AuditController::show` |
| **Endpoint AJAX auxiliar** | `POST /administracion/auditoria/retencion/legal-hold` (`admin.auditoria.retencion.legal_hold`) |
| **Vista Blade** | `resources/views/admin/auditoria/show.blade.php` |
| **Servicios involucrados** | `AuditLog`, `AuditIntegrityService`, `ProcessAuditLog` (meta-auditoría `audit.record.inspected`) |

---

## 1. Propósito de la pantalla

Presenta el expediente forense íntegro de un evento individual de auditoría (identificado por `_id` de MongoDB o por `event_uuid`). Permite examinar los metadatos del actor y de la acción, verificar en vivo la validez criptográfica HMAC-SHA256 del registro, comparar visualmente el estado **Antes vs. Después** en tres columnas, recorrer el hilo completo de eventos correlacionados por `correlation_id`, inspeccionar el JSON/BSON crudo con ajuste de línea o scroll horizontal y aplicar/liberar *Legal Hold* directamente sobre la evidencia.

> **Auditoría automática de acceso:** Cada apertura de esta vista despacha obligatoriamente un evento `audit.record.inspected` registrando qué auditor consultó qué registro (`inspected_record_id`, `inspected_event_uuid`, `inspected_correlation_id`).

---

## 2. Elementos de la interfaz y cómo interactúan entre sí

### 2.1 Cabecera y botones de gobierno
- **Título e identificador:** Muestra el `_id` de MongoDB y `event_uuid`, más un badge amarillo **`Legal Hold Activo`** si `legal_hold === true`.
- **Botón `Ver Hilo Completo`** (visible si el registro posee `correlation_id`): redirige a `/administracion/auditoria/bitacora?correlation_id=<id>` (Pantalla `02`).
- **Botón `#btn_toggle_legal_hold` ("Aplicar Legal Hold" / "Liberar Legal Hold")** (visible solo si el usuario tiene `audit.retention.manage`):
  - Abre un modal **SweetAlert2** solicitando opcionalmente el motivo o número de expediente de investigación.
  - Al confirmar, envía `POST /administracion/auditoria/retencion/legal-hold` con `{ target_type: 'record_id', target_value: id, legal_hold: !actual, reason }`.
  - Actualiza el documento en MongoDB, genera el meta-evento **`audit.retention.legal_hold_updated`** y recarga la pantalla mostrando el nuevo estado.
- **Botón `Volver a Bitácora`:** Regresa a `/administracion/auditoria/bitacora`.

### 2.2 Tarjetas de resumen forense (2 columnas)
1. **Actor y Contexto:**
   - Usuario (`usuario_nombre` y `usuario_id`), `rol_activo` (si estuvo cargado), `ip`, `canal`, `created_at`, `retencion_hasta` y `correlation_id`.
2. **Acción, Política e Integridad:**
   - `permiso`, `modulo`, `metodo`, `status`, `url` (sanitizada), `modo_captura` y `fuente` de la política (`permission`, `event`, `module`, `global_policy`, `global_config`, `legacy`).
   - **Verificación Criptográfica en Vivo:** Ejecutada por `AuditIntegrityService::verifyDocument()` al cargar la página:
     - Verde: `Válida (HMAC-SHA256)` + exhibición de `hash` y `prev_hash`.
     - Rojo: `Alteración Detectada` si el hash recalculado no coincide con el almacenado.
     - Neutro: `Sin firma (Legado)` para registros anteriores a Fase 4.

### 2.3 Banda de "Campos redactados / excluidos"
- Visible cuando `politica_aplicada.campos_redactados` tiene elementos. Renderiza un badge por cada ruta protegida (ej. `correo`, `eav.celular`, `query.token`, `password`), informando explícitamente qué información fue enmascarada o suprimida por `AuditSanitizer`.

### 2.4 Comparador Visual Antes vs. Después (Diff Viewer — 3 columnas)
- Construido por `AuditController::buildDiffRows()` cruzando `datos.antes`, `datos.despues`, `datos.campos_modificados` y `politica_aplicada.campos_redactados`.
- Columnas: **Campo**, **Valor Anterior** y **Valor Nuevo**.
- Codificación visual por fila:
  - **Inserción** (`!hasBefore && hasAfter`): fondo verde suave.
  - **Modificación** (`hasBefore && hasAfter`): fondo ámbar suave.
  - **Eliminación** (`hasBefore && !hasAfter`): fondo rojo suave.
- Si el campo aparece en `campos_redactados`, añade la etiqueta **`PII Redactado`** junto al nombre del campo.

### 2.5 Tabla "Hilo Completo de Trazabilidad"
- Se despliega automáticamente cuando existen 2 o más documentos en MongoDB compartiendo el mismo `correlation_id` (hasta 50 eventos ordenados cronológicamente ascendentes).
- Resalta en azul la fila del evento actual y ofrece el enlace **Inspeccionar** para navegar directamente al detalle de cualquier otro evento del hilo.

### 2.6 Bloques "Payload Sanitizado" y "Documento BSON Completo"
- Dos tarjetas con `min-width: 0` y contenedores `.audit-code-box` con borde gris del tema (`#dbdfe9`), fondo `#f9fafb`, altura máxima `24rem` y scroll vertical automático.
- **Botón `.btn-toggle-wrap` ("Scroll horizontal" / "Ajustar líneas")** en la cabecera de cada tarjeta:
  - Por defecto activa ajuste de línea (`white-space: pre-wrap; overflow-wrap: anywhere`) evitando desbordamientos.
  - Al pulsarlo, alterna la clase `.code-nowrap` (`white-space: pre; overflow-x: auto`) para leer líneas extensas de JSON/BSON sin cortes.

---

## 3. Pantallas vinculadas y procesos que las conectan

```mermaid
flowchart LR
    V2["02. Explorador Forense<br/>(/bitacora)"] -- "Inspección de fila<br/>(audita audit.record.inspected)" --> V3["03. Inspector Forense y Diff<br/>(/bitacora/{id})"]
    V3 -- "Botón 'Ver Hilo Completo'<br/>(?correlation_id=...)" --> V2
    V3 -- "Botón 'Aplicar/Liberar Legal Hold'<br/>(POST /retencion/legal-hold)" --> V6["06. Retención y Legal Hold<br/>(/retencion)"]
    V6 -- "Enlace 'Ver' desde tabla<br/>Registros bajo Legal Hold" --> V3
```

| Pantalla vinculada | Archivo de documentación | Proceso que las vincula |
| :--- | :--- | :--- |
| **Explorador Forense** | [`02-explorador-forense-auditoria.md`](./02-explorador-forense-auditoria.md) | Origen de la inspección individual y destino del botón *"Ver Hilo Completo"* por `correlation_id`. |
| **Retención y Legal Hold** | [`06-gobierno-retencion-legal-hold.md`](./06-gobierno-retencion-legal-hold.md) | Comparte el endpoint `POST /retencion/legal-hold`; todo registro bloqueado aquí aparece inmediatamente listado en *Registros Activos bajo Legal Hold* en la Pantalla `06`, y viceversa (el botón *Ver* de la Pantalla `06` abre esta vista). |

---

## 4. Casos de uso

### CU-03.1 — Auditar cambios de perfil y EAV de un usuario mediante el Comparador Diff
- **Actor:** Auditor de Seguridad (`audit.search`).
- **Precondiciones:** Existe un evento generado bajo modo `diff_antes_despues` o `full_sanitized`.
- **Flujo normal:**
  1. El auditor abre `/administracion/auditoria/bitacora/{id}` desde el Explorador.
  2. El sistema verifica la firma HMAC y muestra el badge verde `Válida (HMAC-SHA256)`.
  3. El auditor revisa la tabla Diff de 3 columnas viendo, por ejemplo, `nombres` (`Laura` $\rightarrow$ `Laura Elena`) y `eav.celular` (`****2222` $\rightarrow$ `****5432`, etiquetado `PII Redactado`).
  4. En segundo plano se registra automáticamente el evento `audit.record.inspected`.
- **Postcondiciones:** Cambio verificado y trazabilidad de la inspección garantizada.

### CU-03.2 — Congelar evidencia bajo investigación con *Legal Hold* desde el Inspector
- **Actor:** Auditor / Oficial de Cumplimiento (`audit.search` + `audit.retention.manage`).
- **Disparador:** Clic en **"Aplicar Legal Hold"** (`#btn_toggle_legal_hold`).
- **Flujo normal:**
  1. Ingresa el motivo *"Expediente Legal #2026-08"* en SweetAlert2 y confirma.
  2. `AuditRetentionController::toggleLegalHold()` actualiza `legal_hold = true` en MongoDB y despacha `audit.retention.legal_hold_updated`.
  3. La página se recarga mostrando el badge **`Legal Hold Activo`**; el registro queda inmune a `privacy:prune-logs`.
- **Flujo alternativo (sin permiso `audit.retention.manage`):** El botón no se renderiza en la UI y cualquier llamada directa al endpoint recibe HTTP `403 Forbidden`.

### CU-03.3 — Lectura de documento BSON extenso alternando ajuste de línea y scroll horizontal
- **Actor:** Analista Forense (`audit.search`).
- **Flujo normal:**
  1. Por defecto visualiza el documento BSON ajustado al ancho del recuadro con scroll vertical.
  2. Si desea copiar o leer líneas largas de URLs/hashes sin saltos visuales, pulsa **"Scroll horizontal"** en la cabecera de *Documento BSON Completo*; el contenedor cambia a `code-nowrap` con barra horizontal.
