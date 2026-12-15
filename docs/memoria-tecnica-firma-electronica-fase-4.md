# Memoria Técnica — Fase 4: Servicio Orquestador, Eventos de Ciclo de Vida, Permisos ACL y Puntos de Extensión

**Fecha:** 2026-12-15  
**Proyecto:** Mañutí (`Laravel 13` / `PHP 8.4` / `Larastan Nivel 9`)  
**Fase:** 4 de 6 — Orquestador, Eventos, Permisos ACL y Extensibilidad

---

## 1. Objetivo y Alcance de la Fase 4

Implementar `FirmaElectronicaService` como fachada transaccional de aplicación sobre el motor criptográfico, la bóveda personal en MinIO, el sellado de tiempo y la verificación de revocación; despachar los eventos de ciclo de vida sin fugas de credenciales; habilitar los puntos de extensión por contexto (`FirmaAuthorizationResolver`, `FirmableTargetRegistry` y `FirmaPostProcessor`); e integrar formalmente el módulo **`Firma Electrónica`** en el sistema ACL de Mañutí.

---

## 2. Inventario de Componentes Implementados

### 2.1. Apartado de Permisos ACL (`database/seeders/`)

- **`Database\Seeders\FirmaElectronicaPermissionsSeeder`**:
  - Seeder idempotente (`firstOrCreate` + `syncWithoutDetaching`) que registra los 9 permisos bajo `module = 'Firma Electrónica'` y `auditable = true`, sincronizándolos al rol `Super Admin` (y al usuario `admin` / ID 1 si existe):
    - **Usuario final**: `firma_electronica.certificados.view`, `firma_electronica.certificados.manage`, `firma_electronica.certificados.verify`, `firma_electronica.sign`, `firma_electronica.verify`.
    - **Administración**: `firma_electronica.config.view`, `firma_electronica.config.edit`, `firma_electronica.config.test`, `firma_electronica.registros.view`.
- **`Database\Seeders\AclFullPermissionsSeeder`** y **`Database\Seeders\DatabaseSeeder`**:
  - Integran `FirmaElectronicaPermissionsSeeder::definitions()` y la ejecución del seeder dentro del sembrado completo del framework.

---

### 2.2. Eventos de Ciclo de Vida (`app/Events/FirmaElectronica/`)

Todos los eventos utilizan `Dispatchable` con propiedades `readonly` inmutables y jamás transportan `CredencialesFirmaData`, llaves privadas ni contraseñas:

- **`FirmaSolicitada`**: despachado antes de ejecutar operaciones criptográficas (`solicitud`, `contexto`, `actor`, `objetivo`); permite que listeners validen precondiciones de dominio o aborten lanzando una excepción controlada (`FirmaNoAutorizadaException`).
- **`DocumentoFirmado`**: despachado tras persistir `FirmaElectronicaRegistro` y ejecutar los post-procesadores del contexto (`registro`, `objetivo`, `contexto`, `resultado`).
- **`FirmaFallida`**: despachado en cualquier fallo de dominio o interno (`contexto`, `actor`, `codigoMotivo`, `mensajeAuditable`, `metadatos` sanitizados).
- **`FirmaVerificada`**: despachado tras verificar una firma registrada o externa (`resultado`, `?registro`).

---

### 2.3. Autorización y Resolución por Contexto (`app/Services/FirmaElectronica/`)

- **`FirmaAuthorizationResolver`**:
  - Verifica primero el permiso base ACL (`$actor->tienePermisoFirma('firma_electronica.sign')`) y posteriormente ejecuta los callbacks registrados para `'*'` y el `$contexto` específico (`registerAuthorizer(string $contexto, Closure $callback)`), lanzando `FirmaNoAutorizadaException` ante cualquier denegación.
- **`FirmableTargetRegistry`**:
  - Registro seguro de resolvedores por contexto (`registerFirmableResolver(string $contexto, Closure $resolver)`) para resolver `(contexto, firmable_type, firmable_id, actor)` hacia una instancia `Firmable` sin exponer instanciación arbitraria de clases por HTTP.

---

### 2.4. Servicio Orquestador y Registro en Contenedor

- **`App\Services\FirmaElectronica\FirmaElectronicaService`** (implementa `FirmaElectronicaContract`):
  - **`firmar(FirmaSolicitudData $solicitud, CredencialesFirmaData $credenciales): FirmaResultadoData`**:
    1. Valida módulo habilitado, modo permitido (`servidor` / `cliente`) y algoritmo permitido según `FirmaElectronicaConfigResolver`.
    2. Ejecuta `FirmaAuthorizationResolver::autorizar(...)` y despacha `FirmaSolicitada`.
    3. Resuelve el `.cer` (subido al vuelo o desde la bóveda personal en MinIO validando propiedad estricta del actor y `FirmaCertificadoUsuarioPolicy::useForSigning`), parsea con `X509CertificateParser` y valida vigencia y cadena CA.
    4. Valida políticas de identidad (`requireRfcMatch`, `requireCurpMatch`).
    5. Consulta revocación ante `RevocacionVerifier` (rechazando certificados revocados o estado `DESCONOCIDO` cuando `fail_open = false`).
    6. Ejecuta firma (`servidor`) o validación de firma precalculada (`cliente`) mediante `FirmaElectronicaManager::driver(...)`.
    7. Solicita sellado de tiempo a `TimestampAuthority` si está habilitado y respalda la constancia `.tst` en MinIO cuando `storeTimestampTokens()` está activo.
    8. Dentro de `DB::transaction()`: persiste `FirmaElectronicaRegistro` (incluyendo `ip`, `user_agent` y `correlation_id` de `CorrelationContext`), ejecuta `FirmaPostProcessor` registrados para `'*'` y el `$contexto`, y despacha `DocumentoFirmado`.
    9. En `catch`: despacha `FirmaFallida` con motivo sanitizado y relanza; en `finally`: invoca `$credenciales->wipe()`.
  - **`previsualizarCertificado(string $contenidoCer)`**: parsea y retorna `CertificadoInfoData`.
  - **`verificarRegistro(FirmaElectronicaRegistro|string $uuidOHash)`** y **`verificarFirmaExterna(FirmaVerificacionData $verificacion)`**: validan firma criptográfica, vigencia, cadena CA y revocación, despachando `FirmaVerificada`.
  - **`registerAuthorizer(...)`**, **`registerPostProcessor(...)`** y alias **`registrarPostProcessor(...)`**.
- **`App\Providers\AppServiceProvider`**:
  - Registra como singletons `FirmaAuthorizationResolver`, `FirmableTargetRegistry`, `FirmaElectronicaService`, el binding `FirmaElectronicaContract::class => FirmaElectronicaService::class` y el alias `'framework.firma-electronica'`.

---

## 3. Verificación y Pruebas Ejecutadas

- **Seeder idempotente**: `php artisan db:seed --class=FirmaElectronicaPermissionsSeeder --force` ejecutado dos veces consecutivas sin errores ni duplicados.
- **Pruebas PHPUnit (`php artisan test tests/Unit/FirmaElectronica tests/Feature/FirmaElectronica`)**:
  - `FirmaElectronicaPermissionsTest`: idempotencia del seeder, presencia de los 9 permisos bajo `Firma Electrónica`, sincronización con `Super Admin`, cobertura en `AclFullPermissionsSeeder` y verificación mediante `Usuario::tienePermisoFirma()`.
  - `FirmaElectronicaServiceTest`: resolución singleton de contrato/alias, flujo completo de firma con `.cer` al vuelo y con `.cer` en MinIO, aislamiento estricto entre usuarios, modo cliente zero-knowledge, validación RFC con `FirmaFallida`, verificación de registros/firmas externas y limpieza `wipe()` de credenciales.
  - `FirmaElectronicaExtensibilityTest`: ejecución de `FirmaPostProcessor`, bloqueo por `registerAuthorizer`, aborto controlado desde listener de `FirmaSolicitada`, `FirmableTargetRegistry` y driver extendido vía `FirmaElectronicaManager::extend()`.
  - Resultado completo de la suite: **38 pruebas pasadas, 229 aserciones**.
- **Análisis Estático (`vendor/bin/phpstan analyse --memory-limit=1G`, Larastan Nivel 9)**:
  - **0 errores** en todos los componentes de la Fase 4 (el único aviso global del proyecto corresponde al trait `TieneFirmasElectronicas` aún sin modelo consumidor en `app/Models/`).
