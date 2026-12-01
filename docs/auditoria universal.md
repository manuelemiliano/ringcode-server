# Arquitectura y Estrategia de Evolución: Sistema de Auditoría Universal y Robusta (Mañuti Framework)

**Versión:** 1.0  
**Stack Base:** PHP 8.5 / Laravel 12+ | MariaDB / PostgreSQL | Redis 7.0+ & Laravel Horizon | MongoDB 7.0+ | Blade + Tailwind CSS + KTDataTable  
**Estándares Objetivo:** ISO/IEC 27001, ISO/IEC 27701, GDPR, LFPDPPP, SOC 2  

---

## 1. Estrategia Arquitectónica Seleccionada (Desacoplamiento RBAC + Políticas Dinámicas)

Para transformar la bitácora forense actual de **Mañuti** en un **sistema de auditoría universal, dinámico y de alto rendimiento**, se adopta una arquitectura de **tres capas desacopladas** que conserva intacta la velocidad del ciclo HTTP y evita inflar las tablas nucleares del modelo RBAC:

1. **Disparador por Capacidad (`permissions.auditable`):**
   - Se mantiene la columna booleana `auditable` (`TINYINT(1)`) en la tabla `permissions` como interruptor maestro de alto nivel para rutas protegidas mediante `can:slug.permiso`.
   - Para rutas públicas, acciones administrativas explícitas (`auditar:accion`), *jobs* de Horizon, comandos Artisan o integraciones API/IPC sin permiso RBAC asociado, el disparo opera mediante identificador explícito de evento.
2. **Motor de Políticas Dinámicas (`audit_policies` + Caché en Redis):**
   - Toda la inteligencia sobre **qué guardar, qué omitir, cómo enmascarar y cómo capturar el antes y el después** se desacopla de `permissions` y reside en una entidad dedicada (`audit_policies`), gobernada en caliente y cacheada con etiquetas (`Cache::tags(['audit_policies'])`) en Redis.
   - La resolución de la política aplicable sigue una jerarquía de precedencia determinista:
     1. **Regla específica por Acción / Evento / Permiso** (ej. `users.update`, `auditar:intento_login`).
     2. **Regla por Módulo** (ej. `Usuarios`, `Legal y Compliance`, `SSO`).
     3. **Política Global por Defecto** definida en `configuracion_sistema`.
3. **Captura Ligera en HTTP y Procesamiento Forense Asíncrono (`AuditMiddleware` $\rightarrow$ Redis $\rightarrow$ Horizon $\rightarrow$ MongoDB):**
   - **En el hilo síncrono (HTTP / Dominio):** El interceptor únicamente evalúa la política desde Redis en microsegundos, extrae el *snapshot* previo (`before`) de atributos originales en memoria (o por consulta acotada por clave primaria solo si la política exige `diff`) y despacha `ProcessAuditLog` hacia Redis.
   - **En segundo plano (Worker de Horizon):** Se ejecuta el cálculo de diferencias (`diff` entre `antes` y `después`), la aplicación de *allowlists* / *denylists*, la redacción recursiva de datos personales (PII) y secretos, el encadenamiento criptográfico (`hash`) y la inserción BSON final en la colección `auditoria` de MongoDB.

```mermaid
flowchart TD
    REQ["Petición HTTP / Evento de Dominio / Job"] --> RESOLVE["1. Resolver Política Efectiva<br/>(Permiso / Evento -> Módulo -> Global)<br/>[Lectura O(1) desde Redis]"]
    RESOLVE --> CHECK{"¿Auditable según<br/>permiso o política?"}
    CHECK -- No --> PASS["Continuar flujo sin overhead"]
    CHECK -- Sí --> SNAP{"¿Política exige<br/>Antes / Después?"}
    
    SNAP -- No --> EXEC["Ejecutar Lógica de Negocio"]
    SNAP -- Sí --> BEFORE["Capturar Snapshot 'antes'<br/>(Atributos originales en memoria / PK acotada)"]
    BEFORE --> EXEC
    
    EXEC --> DISPATCH["Despachar ProcessAuditLog a Redis<br/>(Payload crudo + Before + After + Política ID)"]
    DISPATCH --> RESP["Respuesta HTTP Inmediata (Cero Bloqueo)"]
    
    subgraph HORIZON ["Procesamiento Asíncrono (Laravel Horizon Worker)"]
        DISPATCH --> WORKER["Worker de Auditoría"]
        WORKER --> DIFF["Calcular Diff (Solo campos modificados)"]
        DIFF --> FILTER["Aplicar Allowlist / Denylist"]
        FILTER --> REDACT["Redacción Recursiva de PII y Secretos"]
        REDACT --> HASH["Calcular Hash Encadenado (prev_hash + BSON)"]
        HASH --> MONGO[("MongoDB 7.0<br/>Colección 'auditoria'")]
    end
```

### Estructura Estándar del Documento BSON en MongoDB (`auditoria`)

```json
{
  "_id": "ObjectId('...')",
  "event_uuid": "9c8b7a6d-...",
  "correlation_id": "req-2026-...",
  "canal": "web | api_rest | api_soap | webhook | worker | cli",
  "actor": {
    "usuario_id": 42,
    "usuario_nombre": "Ana Martínez",
    "rol_activo": "Administrador",
    "ip": "192.168.1.50",
    "user_agent": "Mozilla/5.0..."
  },
  "accion": {
    "permiso": "users.update",
    "modulo": "Usuarios",
    "metodo": "PUT",
    "url": "/administracion/usuarios/42",
    "status": 200
  },
  "politica_aplicada": {
    "policy_id": 12,
    "modo_captura": "diff_antes_despues",
    "campos_redactados": ["correo", "telefono_movil"]
  },
  "datos": {
    "payload": {
      "nombres": "Carlos",
      "correo": "c***@dominio.com"
    },
    "antes": {
      "cat_status": "USR_ACTIVO",
      "rol": "Operador"
    },
    "despues": {
      "cat_status": "USR_SUSPENDIDO",
      "rol": "Auditor"
    },
    "campos_modificados": ["cat_status", "rol"]
  },
  "integridad": {
    "prev_hash": "a3f8c9...",
    "hash": "9f21d0...",
    "algoritmo": "HMAC-SHA256"
  },
  "retencion_hasta": "ISODate('2031-12-01T00:00:00Z')",
  "created_at": "ISODate('2026-12-01T14:41:00Z')"
}
```

---

## 2. Brechas Funcionales y Normativas a Resolver

Aunque el framework ya cuenta con persistencia asíncrona en MongoDB, *snapshot* de nombre de usuario y herramientas de privacidad (cifrado AES-256 en EAV, derechos ARCO y depuración programada), para alcanzar un estándar robusto de auditoría empresarial y cumplimiento normativo se deben cerrar las siguientes brechas:

### 2.1 Matriz de Cumplimiento Normativo y Riesgos Actuales

| Pilar / Normativa | Qué aporta hoy Mañuti | Brecha o Riesgo Detectado | Requerimiento Técnico para Cerrar la Brecha |
| :--- | :--- | :--- | :--- |
| **Integridad e Inmutabilidad**<br>*(ISO/IEC 27001 / Forense)* | Escritura asíncrona en MongoDB y separación de `login_logs` y `system_errors`. | No existen mecanismos criptográficos anti-manipulación ni restricción explícita de permisos de base de datos para evitar alteraciones (`UPDATE`/`DELETE`) sobre documentos ya registrados. | Implementar encadenamiento criptográfico (`prev_hash` + `hash` HMAC-SHA256) por lote/secuencia y restringir el rol de MongoDB de la aplicación a `insert` y `find` en `auditoria`. |
| **Minimización y Privacidad**<br>*(ISO/IEC 27701 / GDPR / LFPDPPP)* | Cifrado AES-256 en EAV, exportación ARCO y anonimización de usuario preservando *snapshot* de nombre. | Los `payload` libres o *query strings* en MongoDB pueden almacenar PII no prevista si solo se limpian 5 claves fijas en raíz, dificultando la minimización desde el diseño. | Incorporar un sanitizador recursivo profundo guiado por políticas dinámicas (*allowlist* / *denylist* + enmascaramiento de PII y cabeceras) antes de persistir en MongoDB. |
| **Limitación de Retención**<br>*(ISO/IEC 27701 / Sectorial)* | Comando `privacy:prune-logs` gobernado por una única variable global (`security_log_retention_days`, default 1825 días). | Una ventana única es insuficiente cuando eventos operativos, accesos, errores y cambios críticos exigen tiempos de conservación distintos o bloqueo legal (*legal hold*). | Definir retención granular por política/categoría de evento (`retention_days`), soporte de *Legal Hold* (inmunidad ante purga) e índices TTL o purga segmentada en MongoDB. |
| **Control de Acceso y Auditoría de la Auditoría**<br>*(ISO/IEC 27001 / SOC 2)* | Acceso a bitácora y Horizon protegido mediante permisos RBAC (`horizon.view`, `audit.search`). | Falta trazabilidad específica sobre quién consulta, filtra, inspecciona detalles o exporta registros de auditoría, así como alertas ante fallos silenciosos de la cola de auditoría. | Auditar obligatoriamente toda lectura/exportación de la bitácora forense y configurar alertas críticas ante fallos en `ProcessAuditLog` o caída de conexión con MongoDB/Redis. |
| **Sincronía Temporal y Trazabilidad Transversal**<br>*(ISO/IEC 27001 / Forense)* | Uso de UTC en `created_at` y recomendación de `chrony` en nodos de infraestructura. | Coexistencia de bitácoras aisladas (`auditoria`, `login_logs`, `system_errors`, `sso_audit_log`) sin un identificador de correlación único que una toda la transacción distribuida. | Inyectar `correlation_id` desde el ingreso de cada petición/job y propagarlo a colas, *webhooks* y subprocesos IPC, verificando sincronía NTP/Chrony en todos los nodos. |

### 2.2 Listado Consolidado de Faltantes Técnicos

1. **Catálogo y persistencia de políticas dinámicas (`audit_policies`):** Soporte para modos de captura (`metadata_only`, `payload_filtered`, `diff_antes_despues`, `full_sanitized`), *allowlist*, *denylist*, campos a enmascarar, muestreo (*sampling*) y días de retención.
2. **Motor de captura `Antes / Después` de bajo impacto:** *Trait* o *Observer* ligero para modelos Eloquent/EAV y puntos de dominio que capturen atributos originales sin disparar consultas $N+1$.
3. **Sanitizador y enmascarador recursivo (Deep Redaction):** Procesamiento en profundidad de arreglos anidados, JSON embebidos y parámetros de URL (*query strings*).
4. **Propagador de `correlation_id` y contexto de canal:** Middleware inicial y contexto de *jobs* para rastrear transacciones de extremo a extremo (HTTP $\rightarrow$ Horizon $\rightarrow$ Webhook/IPC).
5. **Módulo de integridad criptográfica y *Legal Hold*:** Firma HMAC encadenada en el *worker* de Horizon y bandera de retención legal para impedir borrados durante investigaciones.
6. **Observabilidad y resiliencia de captura:** Canal de respaldo (*fallback* a disco cifrado o cola de contingencia) si MongoDB no responde, más métricas en Prometheus/Grafana y alertas de pérdida de eventos.

---

## 3. Roadmap y Flujo Lógico de Desarrollo

La implementación se organiza en **cinco fases incrementales** para no interrumpir la operación actual del framework:

```mermaid
flowchart LR
    F1["Fase 1: Cimientos de Datos<br/>- Tabla audit_policies<br/>- Caché Redis con tags<br/>- Migración de índices MongoDB"]
    F2["Fase 2: Motor Dinámico y PII<br/>- Resolver política por jerarquía<br/>- Sanitizador recursivo<br/>- Allowlist / Denylist"]
    F3["Fase 3: Antes y Después<br/>- Trait AuditableChanges<br/>- Captura ligera en memoria<br/>- Cálculo de Diff en Horizon"]
    F4["Fase 4: Blindaje Normativo<br/>- Hash encadenado HMAC<br/>- Retención granular + Legal Hold<br/>- Correlation ID + Fallback"]
    F5["Fase 5: UI Administrativa<br/>- Gestor de Políticas<br/>- Visor Forense con Diff<br/>- Tablero de Salud y Retención"]

    F1 --> F2 --> F3 --> F4 --> F5
```

### Detalle de Ejecución por Fase

- **Fase 1 — Modelo de Políticas y Caché (Cimientos):**
  - Crear la migración `audit_policies` en MariaDB/PostgreSQL vinculada opcionalmente a `permission_slug`, `module` o `event_key`.
  - Implementar el servicio `AuditPolicyResolver` con caché en Redis invalidada automáticamente mediante `Cache::tags(['audit_policies'])` al guardar cambios.
  - Actualizar índices en MongoDB (`correlation_id`, `accion.permiso`, `accion.modulo`, `retencion_hasta`, `created_at`).
- **Fase 2 — Sanitización Profunda y Filtrado Dinámico:**
  - Refactorizar `AuditMiddleware` y `ProcessAuditLog` para aplicar las reglas de la política resuelta: exclusión de campos (*denylist*), selección estricta (*allowlist*) y enmascaramiento recursivo de PII (RFC, CURP, correos, teléfonos, tokens, cabeceras).
  - Incorporar soporte de muestreo (*sampling rate* de 1% a 100%) para consultas de lectura masiva (`GET`).
- **Fase 3 — Captura de Estado `Antes / Después` sin Latencia:**
  - Desarrollar el *trait* `TracksAuditChanges` para modelos Eloquent y el patrón EAV (`configuracion_usuarios`), capturando únicamente los atributos sucios (`getOriginal()` vs `getDirty()`) en memoria durante la transacción.
  - Delegar la construcción del objeto `diff` (`antes`, `despues`, `campos_modificados`) exclusivamente al *worker* `ProcessAuditLog` en Horizon.
- **Fase 4 — Integridad Forense, Retención Granular y Resiliencia:**
  - Implementar `CorrelationIdMiddleware` y propagación automática en encabezados HTTP y *payloads* de colas.
  - Añadir cálculo de firma encadenada HMAC-SHA256 en el *worker* de inserción y configurar un usuario de MongoDB de solo escritura/lectura (`insert`, `find`) para la colección `auditoria`.
  - Evolucionar `privacy:prune-logs` para respetar `retencion_hasta` por documento y excluir registros marcados con `legal_hold = true`.
  - Añadir mecanismo de respaldo en disco cifrado ante indisponibilidad temporal de MongoDB.
- **Fase 5 — Interfaces Administrativas y Gobierno:**
  - Construir las vistas Blade bajo `@extends('layouts.backend.base')` con **Tailwind CSS**, **KTDataTable Server-Side** y notificaciones **SweetAlert2**.

---

## 4. Estrategia de Pantallas y Vistas Administrativas

Para gestionar, administrar y auditar el sistema de manera granular sin depender de modificaciones en código o despliegue de migraciones, se incorporan **cinco vistas especializadas** bajo el módulo de **Seguridad y Auditoría**, protegidas mediante capacidades RBAC atómicas:

### 4.1 Inventario de Vistas y Permisos RBAC

| Vista / Ruta Propuesta | Permiso RBAC Requerido | Propósito Funcional |
| :--- | :--- | :--- |
| **1. Tablero Ejecutivo y Salud de Auditoría**<br>`/administracion/auditoria/dashboard` | `audit.view` | Monitoreo en tiempo real de volumen de eventos, estado de colas de auditoría en Horizon, alertas de fallos de escritura en MongoDB e integridad de cadena de *hashes*. |
| **2. Explorador Forense Unificado**<br>`/administracion/auditoria/bitacora` | `audit.search` | Consulta de eventos mediante `KTDataTable` server-side con filtros avanzados (`correlation_id`, usuario, módulo, permiso, IP, canal, rango de fechas y *Legal Hold*). |
| **3. Inspector de Evento y Comparador Diff**<br>`/administracion/auditoria/bitacora/{id}` (o Modal/Drawer) | `audit.search` | Visualización estructurada del documento BSON, trazabilidad completa por `correlation_id`, vista lado a lado de **Antes vs. Después** resaltando campos modificados y verificación de firma HMAC. |
| **4. Gestor de Políticas de Auditoría**<br>`/administracion/auditoria/politicas` | `audit.policies.manage` | CRUD dinámico para configurar qué se guarda y qué se omite por permiso, módulo o evento (modo de captura, *allowlist*, *denylist*, campos a enmascarar, muestreo y retención). |
| **5. Gobierno de Retención y Legal Hold**<br>`/administracion/auditoria/retencion` | `audit.retention.manage` | Administración de plazos de conservación por categoría normativa, bloqueo de registros bajo investigación (*Legal Hold*), vista previa de purga y bitácora de depuraciones ejecutadas. |

### 4.2 Diseño Funcional Detallado de las Pantallas Clave

#### A. Gestor de Políticas de Auditoría (`politicas/index.blade.php` y `politicas/form.blade.php`)
Es la pantalla central para controlar dinámicamente el comportamiento del motor sin tocar `permissions`:
- **Selector de Alcance (Scope):** Permite vincular la regla a un **Permiso específico** (buscador AJAX sobre `permissions` con `auditable = 1`), un **Módulo completo** (`Usuarios`, `SSO`, `Legal`, etc.) o un **Evento explícito** (`auditar:*`).
- **Selector de Modo de Captura:**
  - `Solo Metadatos`: Guarda quién, cuándo, desde dónde y qué ruta/permiso ejecutó (sin `payload`).
  - `Payload Filtrado`: Guarda los datos de entrada aplicando *allowlist* o *denylist*.
  - `Antes y Después (Diff)`: Captura exclusivamente los atributos modificados en la entidad.
  - `Completo Sanitizado`: Guarda `payload` + `antes/después` con redacción de PII.
- **Constructor Visual de Reglas de Campos (Tags / Chips):**
  - *Campos Permitidos (Allowlist)*: Lista explícita de claves a conservar.
  - *Campos Excluidos (Denylist)*: Claves que nunca deben enviarse a MongoDB.
  - *Campos a Enmascarar (PII)*: Claves que se guardarán parcialmente ofuscadas (ej. `****1234`) heredando por defecto `security_pii_fields`.
- **Parámetros Operativos y Normativos:** Porcentaje de muestreo (`1% - 100%` para peticiones `GET`), días de retención específicos y botón de prueba en vivo (*Sandbox de Sanitización*) donde el administrador pega un JSON de ejemplo y visualiza exactamente cómo quedaría guardado en MongoDB.

#### B. Explorador Forense e Inspector `Antes / Después` (`bitacora/index.blade.php`)
- **Grilla Server-Side (`KTDataTable`):** Consume `/api/administracion/auditoria/data` paginando directamente sobre MongoDB mediante índices compuestos para soportar millones de documentos sin degradar el navegador.
- **Comparador Visual de Cambios (`Diff Viewer`):** Al abrir un registro de tipo `diff_antes_despues`, despliega una tabla comparativa de tres columnas (**Campo**, **Valor Anterior**, **Valor Nuevo**) destacando inserciones en verde, modificaciones en ámbar y eliminaciones en rojo, ocultando automáticamente cualquier campo marcado como redactado.
- **Botón de Trazabilidad Transversal (`Ver Hilo Completo`):** Filtra automáticamente todos los eventos (petición web, *jobs* de Horizon, *webhooks* emitidos y errores) que comparten el mismo `correlation_id`.
- **Auditoría de Consulta:** Toda apertura de detalle o exportación (CSV/JSON) desde esta vista registra automáticamente un evento `audit.record.inspected` o `audit.record.exported` en MongoDB.

#### C. Matriz Sincronizada desde `permissions`
- En la vista existente de administración de permisos, al activar el *checkbox* `auditable`, se muestra un enlace directo (**"Configurar política de captura"**) que redirige al Gestor de Políticas prefiltrado por ese `permission_slug`, manteniendo la experiencia de usuario unificada sin sobrecargar la tabla relacional de permisos.