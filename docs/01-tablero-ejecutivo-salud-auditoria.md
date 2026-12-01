# Pantalla 01: Tablero Ejecutivo y Salud de Auditoría

| Propiedad | Valor |
| :--- | :--- |
| **URL** | `/administracion/auditoria/dashboard` |
| **Nombre de ruta** | `admin.auditoria.dashboard` |
| **Permiso RBAC requerido** | `audit.view` |
| **Controlador y acción** | `App\Http\Controllers\Admin\AuditController::dashboard` |
| **Endpoints AJAX asociados** | `POST /administracion/auditoria/dashboard/verify-integrity` (`admin.auditoria.dashboard.verify_integrity`)<br>`POST /administracion/auditoria/dashboard/replay-fallback` (`admin.auditoria.dashboard.replay_fallback`) |
| **Vista Blade** | `resources/views/admin/auditoria/dashboard.blade.php` |
| **Servicios involucrados** | `AuditDashboardService`, `AuditIntegrityService`, `AuditFallbackStorage`, `AuditRetentionService` |

---

## 1. Propósito de la pantalla

Es la consola ejecutiva y operativa en tiempo real del subsistema de **Auditoría Universal**. Permite a responsables de seguridad, infraestructura y cumplimiento supervisar el volumen de eventos en MongoDB, el estado de salud de Redis y la cola `auditoria` de Laravel Horizon, la cobertura de políticas activas, la existencia de eventos en respaldo cifrado en disco ante caídas de MongoDB y la verificación criptográfica bajo demanda de la cadena HMAC-SHA256.

---

## 2. Elementos de la interfaz y cómo interactúan entre sí

### 2.1 Cabecera y barra de navegación rápida
- **Botón `Explorador Forense`** (visible si el usuario tiene `audit.search`): navega a `/administracion/auditoria/bitacora`.
- **Botón `Políticas`** (visible si tiene `audit.policies.manage`): navega a `/administracion/auditoria/politicas`.
- **Botón `Retención y Legal Hold`** (visible si tiene `audit.retention.manage`): navega a `/administracion/auditoria/retencion`.

### 2.2 Banners condicionales de alerta operativa
1. **Alerta Crítica de MongoDB** (`! $health['mongo']['connected']`):
   - Se muestra automáticamente si `AuditDashboardService::collectMongoMetrics()` falla al conectar o consultar `audit_logs`. Despliega el mensaje técnico de error sin provocar un HTTP 500 en el tablero.
2. **Banner de Respaldo Cifrado Activo** (`$health['fallback']['pending_count'] > 0`):
   - Muestra el número de archivos `*.audit.enc` pendientes en `storage/app/private/audit-fallback`.
   - **Botón `#btn_replay_fallback` ("Re-inyectar ahora")**:
     - Dispara `POST /administracion/auditoria/dashboard/replay-fallback` con token CSRF.
     - Ejecuta `AuditFallbackStorage::replayPending(500)` y limpia la caché del último hash (`AuditIntegrityService::forgetCachedLastHash()`).
     - Deshabilita el botón durante la petición, muestra resultado con **SweetAlert2** (`Re-inyectados | Fallidos | Restantes`) y recarga el tablero para refrescar contadores y alertas.

### 2.3 Tarjetas KPI principales (4 columnas)
1. **Total Eventos (MongoDB):** Muestra conteo total en `audit_logs`, eventos de **Hoy** y de las últimas **24h**.
2. **Cola Horizon (`auditoria`):** Muestra trabajos pendientes en Redis (`Redis::llen('queues:auditoria')`), estado de conexión de Redis (`Conectado`/`Caído`) y trabajos fallidos en `failed_jobs` filtrados por la cola `auditoria`.
3. **Políticas Dinámicas:** Muestra `activas / total` desde la tabla SQL `audit_policies` y el conteo de permisos con `permissions.auditable = 1`.
4. **Integridad y Legal Hold:** Muestra documentos con firma criptográfica (`integridad.hash` existente), algoritmo activo (`HMAC-SHA256`) y cantidad de registros protegidos bajo `legal_hold = true`.

### 2.4 Sección "Volumen de Eventos (Últimos 7 días)"
- **Gráfica horizontal ApexCharts (`#audit_volume_7d_chart`):**
  - Renderiza un gráfico de barras verticales por día con la serie de agregación `$dateToString` de los últimos 7 días en UTC (`$health['mongo']['daily_series']`).
  - Incluye etiquetas numéricas sobre cada barra y tooltip interactivo.
- **Tira horizontal de tarjetas diarias con iconos KeenIcons (`ki-calendar`):**
  - Muestra cada uno de los 7 días de forma horizontal (`flex-row flex-wrap`) resaltando en color primario los días con actividad (`count > 0`) y en tono neutro los días sin eventos.
- **Badge superior `Total 7d`:** Consolida la suma semanal.

### 2.5 Tarjeta "Integridad de Cadena HMAC"
- **Badge de estado (`Activo` / `Inactivo`):** Refleja `config('audit.integrity.enabled')`.
- **Botón `#btn_verify_integrity` ("Verificar Cadena HMAC (últimos 1,000)"):**
  - Envía `POST /administracion/auditoria/dashboard/verify-integrity` con `{ "limit": 1000 }`.
  - Cambia temporalmente el texto a *"Verificando cadena..."* y bloquea doble clic.
  - Invoca `AuditIntegrityService::verifyMongoCollection(1000)` verificando cada firma (`hash_equals`) y cada eslabón `prev_hash`.
  - Actualiza dinámicamente **`#integrity_result_box`**:
    - En verde (`bg-success/10 text-success`): *"Cadena Íntegra: X revisados (Y firmados, Z legados). Sin alteraciones."*
    - En rojo (`bg-destructive/10 text-destructive`): *"Alerta Forense: Firmas inválidas: N | Rupturas de enlace: M."*
    - Ante caída de MongoDB (HTTP 503): alerta modal con SweetAlert2.
- **Resumen inferior:** Muestra `Retención global base` (`security_log_retention_days`) y `Respaldo cifrado pendiente`.

### 2.6 Tarjetas de distribución inferior
1. **Eventos por Canal:** Agregación MongoDB agrupada por `canal` (`web`, `api_rest`, `api_soap`, `webhook`, `worker`, `cli`).
2. **Cobertura de Políticas por Alcance:** Conteo agrupado por `scope_type` (`permission`, `event`, `module`, `global`).

---

## 3. Pantallas vinculadas y procesos que las conectan

```mermaid
flowchart LR
    V1["01. Tablero Ejecutivo y Salud<br/>(/administracion/auditoria/dashboard)"]
    V2["02. Explorador Forense<br/>(/administracion/auditoria/bitacora)"]
    V4["04. Gestor de Políticas<br/>(/administracion/auditoria/politicas)"]
    V6["06. Retención y Legal Hold<br/>(/administracion/auditoria/retencion)"]
    HOR["Laravel Horizon<br/>(/horizon)"]

    V1 -- "Navegación directa<br/>(investigar picos o fallos HMAC)" --> V2
    V1 -- "Navegación directa<br/>(ajustar cobertura o muestreo)" --> V4
    V1 -- "Navegación directa<br/>(gestionar retención/Legal Hold)" --> V6
    V1 -. "Monitorea cola 'auditoria'<br/>y failed_jobs" .-> HOR
    V4 -. "Cambios en audit_policies<br/>actualizan KPI Políticas Dinámicas" .-> V1
    V6 -. "Purgas y Legal Hold<br/>actualizan KPIs MongoDB y Hold" .-> V1
```

| Pantalla vinculada | Archivo de documentación | Proceso que las vincula |
| :--- | :--- | :--- |
| **Explorador Forense** | [`02-explorador-forense-auditoria.md`](./02-explorador-forense-auditoria.md) | Cuando el Tablero detecta un pico de volumen, una alerta HMAC o un canal inusual, el auditor salta al Explorador para inspeccionar los registros concretos. |
| **Gestor de Políticas** | [`04-gestor-politicas-auditoria-listado.md`](./04-gestor-politicas-auditoria-listado.md) | Las políticas activas y su distribución por alcance alimentan el KPI *Políticas Dinámicas* y *Cobertura por Alcance*; si el volumen `GET` crece, el admin ajusta `sampling_rate` allí. |
| **Retención y Legal Hold** | [`06-gobierno-retencion-legal-hold.md`](./06-gobierno-retencion-legal-hold.md) | El KPI *Integridad y Legal Hold* y el dato *Retención global base* reflejan directamente el estado gobernado desde Retención y Legal Hold. |
| **Laravel Horizon** | `/horizon` (`horizon.view`) | El Tablero consulta la profundidad real de `queues:auditoria` en Redis y `failed_jobs` para alertar represamientos de `ProcessAuditLog`. |

---

## 4. Casos de uso

### CU-01.1 — Supervisión diaria de salud de la infraestructura de auditoría
- **Actor:** Administrador de Seguridad / SRE (permiso `audit.view`).
- **Precondiciones:** Sesión activa con `audit.view`.
- **Flujo normal:**
  1. Accede desde el menú lateral **Administración $\rightarrow$ Auditoría Universal $\rightarrow$ Tablero y Salud**.
  2. Revisa que no aparezcan banners críticos de MongoDB ni de respaldo en disco.
  3. Comprueba que `Redis: Conectado`, `Fallidos: 0` y que la gráfica de los últimos 7 días refleja el patrón operativo esperado.
- **Postcondiciones:** Estado operativo validado sin afectar el rendimiento de la plataforma.

### CU-01.2 — Verificación bajo demanda de integridad criptográfica HMAC-SHA256
- **Actor:** Auditor Interno / Oficial de Cumplimiento (`audit.view`).
- **Disparador:** Clic en **"Verificar Cadena HMAC (últimos 1,000)"**.
- **Flujo normal:**
  1. El navegador ejecuta `POST /administracion/auditoria/dashboard/verify-integrity`.
  2. `AuditIntegrityService` valida la firma y el encadenamiento `prev_hash` de los últimos 1,000 documentos.
  3. `#integrity_result_box` muestra confirmación en verde con el conteo de documentos firmados y legados.
- **Flujo de excepción (alteración detectada):**
  - Si un registro fue modificado o eliminado directamente en MongoDB, `#integrity_result_box` despliega una alerta roja indicando cuántas firmas inválidas y rupturas de enlace se detectaron. El auditor se dirige al Explorador Forense (`02`) y ejecuta `php artisan audit:verify-integrity` para obtener los `event_uuid` comprometidos.

### CU-01.3 — Recuperación manual de eventos tras una caída temporal de MongoDB
- **Actor:** Administrador de Sistemas (`audit.view`).
- **Precondiciones:** MongoDB sufrió una desconexión previa y `ProcessAuditLog` guardó archivos `*.audit.enc` en `storage/app/private/audit-fallback`; MongoDB ya volvió a operar.
- **Flujo normal:**
  1. El administrador visualiza el banner amarillo **"Respaldo Cifrado Activo: Existen N eventos cifrados..."**.
  2. Pulsa **"Re-inyectar ahora"** (`#btn_replay_fallback`).
  3. `AuditController::replayFallback()` ejecuta `AuditFallbackStorage::replayPending(500)` y resetea el caché del último hash.
  4. SweetAlert2 informa cuántos registros fueron re-inyectados y recarga la pantalla; el banner desaparece y el KPI *Total Eventos* aumenta en $N$.
- **Flujo de excepción (MongoDB sigue inaccesible):**
  - `failed > 0`, los archivos permanecen cifrados en disco sin pérdida de datos y SweetAlert2 muestra advertencia (*Re-inyección parcial*).
