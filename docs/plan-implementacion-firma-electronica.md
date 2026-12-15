# Plan de Implementación por Fases: Firma Electrónica Avanzada (FEA / FAE) en Mañutí

## 1. Visión Arquitectónica y Reglas Invariantes

Este documento define la hoja de ruta por fases para implementar el módulo transversal de **Firma Electrónica Avanzada (FEA / FAE)** dentro del framework base **Mañutí** (`Laravel 13` / `PHP 8.4` / `Larastan Nivel 9` / `Tailwind CSS v4`).

### Reglas de Oro de Arquitectura
1. **Propiedad exclusiva del Framework**: Mañutí es dueño del motor criptográfico, parseo y validación X.509 (vigencia, cadena CA/SAT, correspondencia de llaves, extracción de RFC/CURP), consulta de revocación (`OCSP` / `CRL`), sellado de tiempo (`RFC 3161` / `NOM-151`), bóveda personal de certificados públicos (`.cer`) en MinIO, panel visual de configuración administrativa, permisos ACL dedicados, persistencia polimórfica de evidencias, trazabilidad en auditoría y componente reutilizable (API + UI Blade).
2. **Aislamiento total respecto a paquetes consumidores**: Cero referencias en `app/`, `config/`, `database/`, `routes/` o `resources/` a namespaces, modelos, estados o tablas de paquetes externos (ej. `Simpledoc\*`).
3. **Integración por Contratos, DTOs y Eventos**: Todo paquete externo o módulo interno futuro (ej. aceptación legal con FEA o emisión de actas de organigrama) interactúa mediante interfaces tipadas, DTOs inmutables (`readonly`), eventos del ciclo de vida, el trait `TieneFirmasElectronicas` y puntos de extensión registrados en `ServiceProvider`, heredando automáticamente toda la configuración administrada visualmente desde la interfaz de Mañutí.
4. **Seguridad Criptográfica, Propiedad Estricta y Zero-Leakage**:
   - **Separación estricta entre certificado público (`.cer`) y credenciales privadas (`.key` / contraseña)**:
     - El certificado público (`.cer`) de cada usuario **sí puede almacenarse en MinIO** (disco `s3`, visibilidad `private`, prefijo aislado por `usuario_id` y verificación de integridad `SHA-256`) para evitar cargarlo en cada firma y permitir la verificación continua de vigencia y revocación.
     - **Prohibición absoluta** de almacenar, cachear, encolar o registrar en BD, MinIO, logs o auditoría archivos `.key`, llaves privadas en PEM/DER/Base64 o contraseñas de llave privada. Las llaves privadas y sus contraseñas únicamente se reciben de forma efímera al momento de firmar o al ejecutar una prueba temporal de correspondencia `.cer`/`.key`.
   - **Aislamiento total por usuario**: Los certificados almacenados en la bóveda personal pertenecen exclusivamente a su propietario (`usuario_id`). Ningún otro usuario puede listarlos, descargarlos, verificarlos ni utilizarlos para firmar (protegido por `FirmaCertificadoUsuarioPolicy`, consultas con scope por propietario y descarga/lectura únicamente vía controlador autenticado, jamás por URLs públicas de MinIO).
   - **Protección en memoria y auditoría**: Marcado de parámetros sensibles con `#[\SensitiveParameter]`, redacción en `__debugInfo()` / `JsonSerializable`, limpieza explícita de memoria (`sodium_memzero` cuando aplique) y destrucción de buffers temporales en bloques `finally`.
   - Endurecimiento sincronizado con `AuditMiddleware` (`SYNC_STRIP_FIELDS`) y `config/audit.php` (`sanitizer.mandatory_secrets`) para que ningún secreto criptográfico transite hacia Redis/Horizon ni MongoDB (`audit_logs`).
   - Soporte nativo para ambos modos de operación: **firma en servidor** (efímera en memoria) y **firma en cliente / zero-knowledge** (WebCrypto en navegador enviando únicamente firma digital resultante + certificado público `.cer` para verificación criptográfica en servidor).
5. **Administración 100% Visual y Controlada por Permisos (ACL)**:
   - Toda la configuración operativa (motor/driver activo, endpoints de Autoridad Certificadora `OCSP`/`CRL`, bundles de certificados raíz/intermedios CA en MinIO, servidor `TSA`/`PSC NOM-151`, políticas de validación RFC/CURP, alertas de vencimiento y almacenamiento MinIO) es administrable visualmente desde la interfaz de Mañutí mediante `ConfiguracionSistema` (con caché, auditoría y cifrado de credenciales TSA/CA), con fallback transparente a `config/firma_electronica.php` / `.env`.
   - Todas las vistas y acciones (tanto de usuario final como de administración) están gobernadas por un apartado propio de permisos dentro del módulo **`Firma Electrónica`** en el sistema ACL (`permissions`).

---

## 2. Mapa de Archivos a Crear y Modificar

### Archivos Nuevos
```text
config/
└── firma_electronica.php

database/
├── migrations/
│   ├── 2026_12_15_000001_create_firmas_electronicas_table.php
│   └── 2026_12_15_000002_create_firma_electronica_certificados_usuario_table.php
└── seeders/
    └── FirmaElectronicaPermissionsSeeder.php

app/Contracts/FirmaElectronica/
├── FirmaActor.php
├── Firmable.php
├── FirmaDriver.php
├── FirmaElectronicaContract.php
├── FirmaPostProcessor.php
├── RevocacionVerifier.php
└── TimestampAuthority.php

app/Enums/FirmaElectronica/
├── AlgoritmoFirma.php
├── EstadoRevocacionCertificado.php
├── EstadoVigenciaCertificado.php
└── ModoFirmaElectronica.php

app/Exceptions/FirmaElectronica/
├── FirmaElectronicaException.php
├── CertificadoInvalidoException.php
├── CertificadoRevocadoException.php
├── FirmaInvalidaException.php
├── FirmaNoAutorizadaException.php
├── IdentidadFirmanteNoCoincideException.php
├── LlavePrivadaInvalidaException.php
└── SelloTiempoException.php

app/Services/FirmaElectronica/
├── Data/
│   ├── CertificadoInfoData.php
│   ├── CredencialesFirmaData.php
│   ├── DiagnosticoConexionData.php
│   ├── FirmaPayloadData.php
│   ├── FirmaResultadoData.php
│   ├── FirmaSolicitudData.php
│   ├── FirmaVerificacionData.php
│   ├── FirmaVerificacionResultadoData.php
│   ├── RevocacionResultadoData.php
│   └── SelloTiempoData.php
├── Drivers/
│   ├── LocalMockFirmaDriver.php
│   └── OpenSslEfirmaDriver.php
├── Revocacion/
│   ├── HttpOcspCrlVerifier.php
│   └── NullRevocacionVerifier.php
├── Timestamp/
│   ├── NullTimestampAuthority.php
│   └── Rfc3161HttpTimestampAuthority.php
├── Storage/
│   └── FirmaElectronicaStorageService.php
├── Support/
│   └── X509CertificateParser.php
├── FirmaAuthorizationResolver.php
├── FirmableTargetRegistry.php
├── FirmaCertificadoUsuarioService.php
├── FirmaElectronicaConfigResolver.php
├── FirmaElectronicaDiagnosticoService.php
├── FirmaElectronicaManager.php
└── FirmaElectronicaService.php

app/Models/
├── FirmaElectronicaCertificadoUsuario.php
└── FirmaElectronicaRegistro.php

app/Policies/
└── FirmaCertificadoUsuarioPolicy.php

app/Traits/
└── TieneFirmasElectronicas.php

app/Events/FirmaElectronica/
├── DocumentoFirmado.php
├── FirmaFallida.php
├── FirmaSolicitada.php
└── FirmaVerificada.php

app/Http/
├── Controllers/
│   ├── FirmaElectronica/
│   │   ├── FirmaElectronicaController.php
│   │   └── MiCertificadoFirmaController.php
│   └── Admin/
│       ├── FirmaElectronicaConfigController.php
│       └── FirmaElectronicaRegistroController.php
└── Requests/FirmaElectronica/
    ├── ActualizarConfiguracionFirmaRequest.php
    ├── CargarCaBundleRequest.php
    ├── CargarCertificadoUsuarioRequest.php
    ├── EjecutarFirmaElectronicaRequest.php
    ├── PrevisualizarCertificadoRequest.php
    ├── ProbarLlavePrivadaRequest.php
    └── VerificarFirmaElectronicaRequest.php

app/View/Components/Shared/
└── FirmaElectronicaModal.php

resources/views/
├── components/shared/
│   └── firma-electronica-modal.blade.php
├── profile/firma-electronica/
│   └── index.blade.php
└── admin/firma-electronica/
    ├── configuracion.blade.php
    └── registros.blade.php

tests/
├── Support/
│   └── OpenSslTestCertificateFactory.php
├── Unit/FirmaElectronica/
│   ├── CertificadoParserTest.php
│   ├── CredencialesFirmaRedactionTest.php
│   ├── FirmaElectronicaConfigResolverTest.php
│   ├── LocalMockFirmaDriverTest.php
│   └── OpenSslEfirmaDriverTest.php
└── Feature/FirmaElectronica/
    ├── FirmaElectronicaAdminConfigTest.php
    ├── FirmaElectronicaEndpointTest.php
    ├── FirmaElectronicaExtensibilityTest.php
    ├── FirmaElectronicaPermissionsTest.php
    ├── FirmaElectronicaServiceTest.php
    ├── MiCertificadoFirmaTest.php
    └── TieneFirmasElectronicasTraitTest.php

docs/
├── plan-implementacion-firma-electronica.md   (este documento)
└── firma-electronica.md                       (guía de integración para paquetes)
```

### Archivos Existentes a Modificar (Puntos de Integración)
- `app/Models/Usuario.php`: implementar `App\Contracts\FirmaElectronica\FirmaActor` (exponiendo `id`, nombre completo, `correo`, leyendo `rfc` / `curp` desde configuración EAV `getConfig('rfc')` / `getConfig('curp')` compatible con cifrado PII) y relación `certificadosFirmaElectronica(): HasMany`.
- `app/Providers/AppServiceProvider.php` (o `App\Providers\FirmaElectronicaServiceProvider` registrado en `bootstrap/providers.php`): bindings singletons (`FirmaElectronicaConfigResolver`, `FirmaElectronicaStorageService`, `FirmaElectronicaManager`, `FirmaAuthorizationResolver`, `FirmableTargetRegistry`, `FirmaCertificadoUsuarioService`, `FirmaElectronicaContract` → `FirmaElectronicaService`), registro de `FirmaCertificadoUsuarioPolicy` y alias `'framework.firma-electronica'`.
- `app/Http/Middleware/AuditMiddleware.php` y `config/audit.php`: añadir campos sensibles de FEA (`llave_privada`, `key_file`, `key_base64`, `key_pem`, `contrasena_llave`, `password_llave`, `passphrase`, `tsa_password`, `ca_api_token`) a `SYNC_STRIP_FIELDS` y `mandatory_secrets`.
- `database/seeders/AclFullPermissionsSeeder.php`, `database/seeders/SystemConfigSeeder.php` y `database/seeders/DatabaseSeeder.php`: registrar el apartado de permisos del módulo **`Firma Electrónica`** y las claves base en `configuracion_sistema` bajo la categoría **`Firma Electrónica`**.
- `routes/framework.php` (y opcionalmente `routes/api.php`): registrar rutas protegidas de firma, vista personal de certificados y panel administrativo de configuración/registros, todas con middleware `can:<permiso>` y condicionadas por `config('firma_electronica.routes.enabled', true)`.
- Vistas de navegación del framework (`resources/views/layouts/` y `resources/views/profile/`): agregar accesos condicionados con `@can(...)` a **"Mi Firma Electrónica"** (perfil/usuario) y **"Firma Electrónica"** (Administración → Configuración y Registros).

---

## 3. Plan de Ejecución por Fases

```mermaid
flowchart LR
    F1["Fase 1\nContratos, DTOs,\nEnums y Excepciones"] --> F2["Fase 2\nConfig Dinámica, MinIO,\nMotor Cripto, CA y TSA"]
    F2 --> F3["Fase 3\nPersistencia, Bóveda\nPersonal, Policy y Auditoría"]
    F3 --> F4["Fase 4\nOrquestador, Eventos,\nPermisos ACL y Extensión"]
    F4 --> F5["Fase 5\nUI Admin CA/Config,\nUI Mis Certificados y Modal"]
    F5 --> F6["Fase 6\nPHPUnit, Larastan L9\ny Guía de Integración"]
```

---

### Fase 1: Fundamentos de Dominio — Contratos, DTOs, Enums y Excepciones

**Objetivo**: Establecer la API pública inmutable y 100% tipada (`declare(strict_types=1);`) sin dependencias de infraestructura, permitiendo que el contrato entre Mañutí y cualquier paquete consumidor quede fijo desde el inicio.

#### Tareas
1. **Enums de dominio (`app/Enums/FirmaElectronica/`)**:
   - `AlgoritmoFirma`: `SHA256 = 'SHA-256'`, `SHA384 = 'SHA-384'`, `SHA512 = 'SHA-512'` con mapeo a constantes OpenSSL (`OPENSSL_ALGO_SHA256`, etc.).
   - `ModoFirmaElectronica`: `SERVIDOR = 'servidor'`, `CLIENTE = 'cliente'`.
   - `EstadoRevocacionCertificado`: `NO_VERIFICADO = 'no_verificado'`, `VIGENTE = 'vigente'`, `REVOCADO = 'revocado'`, `DESCONOCIDO = 'desconocido'`.
   - `EstadoVigenciaCertificado`: `VIGENTE = 'vigente'`, `PROXIMO_A_VENCER = 'proximo_a_vencer'`, `VENCIDO = 'vencido'`, `AUN_NO_VIGENTE = 'aun_no_vigente'` (con método auxiliar para calcular estado y días restantes dado un umbral configurable de alerta).
2. **Jerarquía de Excepciones (`app/Exceptions/FirmaElectronica/`)**:
   - `FirmaElectronicaException` (abstracta/base con `codigoAuditable(): string` y metadatos seguros sin secretos para `FirmaFallida`).
   - `CertificadoInvalidoException` (formato corrupto, expirado, aún no vigente, cadena CA no confiable, integridad SHA-256 comprometida).
   - `LlavePrivadaInvalidaException` (contraseña incorrecta, formato PKCS#8/PEM inválido o llave que no corresponde al `.cer`).
   - `IdentidadFirmanteNoCoincideException` (RFC o CURP del certificado distinto al del `FirmaActor` según política).
   - `CertificadoRevocadoException` (estado revocado en OCSP o lista CRL).
   - `FirmaInvalidaException` (verificación criptográfica fallida o digest alterado).
   - `FirmaNoAutorizadaException` (rechazo por permisos ACL, `FirmaAuthorizationResolver` o listener de `FirmaSolicitada`).
   - `SelloTiempoException` (fallo de comunicación o validación con TSA / PSC NOM-151 cuando es obligatorio).
3. **DTOs `readonly` (`app/Services/FirmaElectronica/Data/`)**:
   - `CertificadoInfoData`: número de serie hexadecimal, emisor DN, sujeto DN, nombre común, RFC extraído, CURP extraído, fechas `CarbonImmutable` (`vigenteDesde`, `vigenteHasta`), `EstadoVigenciaCertificado`, días restantes, PEM normalizado, huella SHA-256 del certificado y algoritmo de llave pública.
   - `CredencialesFirmaData`: soporta construcción para modo servidor (`fromArchivosServidor(#[\SensitiveParameter] ...)`, aceptando `.cer` cargado al vuelo o proveniente del certificado del propio usuario en MinIO) y modo cliente/zero-knowledge (`fromFirmaCliente(string $certificadoContenido, string $firmaBase64, ...)`). Implementa `__debugInfo()`, `__serialize()` bloqueado y `JsonSerializable` redactado (`[REDACTED]`) + método `wipe()` para limpiar buffers en memoria.
   - `DiagnosticoConexionData`: resultado tipado para pruebas desde UI contra endpoints CA (OCSP/CRL), TSA y bucket MinIO (`exitoso`, `servicio`, `endpoint`, `httpStatus`, `latenciaMs`, `mensaje`, `detalles`).
   - `FirmaPayloadData`: implementación de valor para firmar payloads ad-hoc cuando no se pasa una instancia `Firmable`.
   - `FirmaSolicitudData`, `FirmaResultadoData`, `FirmaVerificacionData`, `FirmaVerificacionResultadoData`, `RevocacionResultadoData`, `SelloTiempoData`.
4. **Contratos (`app/Contracts/FirmaElectronica/`)**:
   - `FirmaActor` (siguiendo el patrón de `App\Contracts\OrganigramaActor`) + adaptación en `App\Models\Usuario`.
   - `Firmable`, `FirmaDriver`, `RevocacionVerifier`, `TimestampAuthority`, `FirmaPostProcessor` y `FirmaElectronicaContract`.

#### Criterio de Aceptación de Fase 1
- Todos los contratos, enums, excepciones y DTOs pasan `vendor/bin/phpstan analyse` en Nivel 9.
- Prueba unitaria verificando que `var_export`, `print_r`, `json_encode` y trazas de excepción sobre `CredencialesFirmaData` jamás exponen la llave privada ni la contraseña.

---

### Fase 2: Configuración Dinámica (UI + BD), Almacenamiento MinIO, Motor Criptográfico, CA/OCSP/CRL y TSA

**Objetivo**: Implementar la capa de configuración dual (`ConfiguracionSistema` administrable desde UI + fallback a `config/firma_electronica.php`), el servicio de almacenamiento privado en **MinIO (`s3`)**, el `FirmaElectronicaManager` extensible y los motores criptográficos, de revocación CA y de sellado de tiempo.

#### Tareas
1. **Archivo Base `config/firma_electronica.php` y `FirmaElectronicaConfigResolver`**:
   - Define defaults y variables `.env` de respaldo para:
     - `enabled`, `default` (`env('FIRMA_ELECTRONICA_DRIVER', 'openssl_efirma')`).
     - `policies`:
       - `require_rfc_match` (`true`), `require_curp_match` (`false`).
       - `verify_ca_chain` (`false` en dev / `true` en prod), `ca_bundle_path` (ruta en MinIO o local).
       - `certificado_alerta_vencimiento_dias` (`30`).
       - `revocation`: `enabled`, `driver` (`null` | `http_ocsp_crl`), `ocsp_url`, `crl_url`, `fail_open` (`false` en prod), `timeout_seconds` (`10`), `cache_ttl_seconds` (`3600`), `cache_store`.
       - `timestamp`: `enabled`, `required`, `driver` (`null` | `rfc3161_http`), `tsa_url`, `tsa_username`, `tsa_password`, `timeout_seconds` (`15`).
       - `allowed_algorithms`: `['SHA-256', 'SHA-384', 'SHA-512']`, `default_algorithm`: `'SHA-256'`.
       - `allow_server_side_mode`: `true`, `allow_client_side_mode`: `true`.
     - `storage` (**MinIO / S3 privado**, siguiendo `config/organigrama.php` y `config/database_backups.php`):
       - `disk`: `env('FIRMA_ELECTRONICA_DISK', 's3')` (apuntando al disco `s3` configurado con MinIO en `config/filesystems.php`).
       - `base_dir`: `env('FIRMA_ELECTRONICA_STORAGE_DIR', 'firma-electronica')`.
       - Subdirectorios lógicos con visibilidad `private`:
         - Certificados públicos de usuario: `firma-electronica/usuarios/{usuario_id}/certificados/{uuid}.cer`
         - Bundles CA (raíz/intermedios): `firma-electronica/ca-bundles/{uuid}.pem`
         - Constancias de sellado de tiempo (ASN.1/TST): `firma-electronica/constancias/{anio}/{mes}/{firma_uuid}.tst`
       - `max_cert_size_kb`: `512`, `max_ca_bundle_size_kb`: `2048`, `store_user_certificates`: `true`, `store_timestamp_tokens`: `false`.
     - `routes`: `enabled` (`true`), `prefix` (`'firma-electronica'`), `middleware`.
   - `FirmaElectronicaConfigResolver`: lee primero desde `ConfiguracionSistema` (categoría `'Firma Electrónica'`, con caché invalidado por `ConfiguracionSistemaObserver` al guardar desde la UI) y cae a `config('firma_electronica.*')` si no existe valor en BD. Descifra automáticamente secretos almacenados en BD (`tsa_password`, `ca_api_token`) con `Crypt::decryptString()`.
   - Sembrado inicial en `SystemConfigSeeder.php` con todas las claves de la categoría **`Firma Electrónica`**.
2. **Servicio de Almacenamiento MinIO (`FirmaElectronicaStorageService`)**:
   - Operaciones tipadas sobre el disco configurado (`s3` / MinIO) siempre con visibilidad `private`:
     - `guardarCertificadoUsuario(int $usuarioId, string $uuid, string $contenidoPemODer): array{disk, path, sha256, size}`
     - `leerCertificadoUsuario(FirmaElectronicaCertificadoUsuario $certificado): string` (verificando integridad `SHA-256` contra el registro en BD antes de devolver el contenido).
     - `eliminarCertificadoUsuario(FirmaElectronicaCertificadoUsuario $certificado): void`
     - `guardarCaBundle(string $uuid, string $contenidoPem): array{disk, path, sha256, size}` y `leerCaBundleActivo(): ?string`
     - `guardarConstanciaTiempo(...)` (opcional) y `verificarConectividadMinio(): DiagnosticoConexionData`.
   - Regla explícita: este servicio **rechaza** cualquier intento de almacenar llaves privadas (detectando encabezados `PRIVATE KEY` / `ENCRYPTED PRIVATE KEY` y lanzando excepción de seguridad).
3. **Parser X.509 y Compatibilidad e.firma SAT (`X509CertificateParser`)**:
   - Detección automática DER vs PEM y normalización a PEM X.509.
   - Lectura con `openssl_x509_parse()` y extracción robusta de:
     - Serie hexadecimal normalizada (convirtiendo serial decimal/hex de OpenSSL a representación consistente).
     - RFC desde `subject['x500UniqueIdentifier']` / OID `2.5.4.45` (manejando formatos de persona física y persona moral `AAA010101AAA / XXXX010101XXX`).
     - CURP desde `subject['serialNumber']` / OID `2.5.4.5`.
     - Ventana de vigencia (`validFrom_time_t`, `validTo_time_t`), cálculo de `EstadoVigenciaCertificado` y validación opcional contra bundle CA cargado desde MinIO (`openssl_x509_checkpurpose`).
4. **Driver `OpenSslEfirmaDriver`**:
   - Conversión/lectura en memoria de `.key` en formato DER PKCS#8 encriptado (estándar SAT) y PEM encriptado hacia `OpenSSLAsymmetricKey` sin escribir archivos persistentes en disco.
   - Verificación `openssl_x509_check_private_key()` antes de firmar (expuesta también como método `verificarCorrespondenciaLlave()` para la prueba efímera desde la vista del usuario).
   - Generación de firma digital RSA / ECDSA (`openssl_sign`) sobre la cadena original o payload canónico con el algoritmo permitido (`SHA-256` por defecto) y soporte opcional de envoltorio CMS/PKCS#7.
   - Modo `CLIENTE` (zero-knowledge): omite lectura de `.key` y valida inmediatamente la firma recibida con `openssl_verify()` contra la llave pública extraída del `.cer`.
   - Limpieza garantizada de variables sensibles (`sodium_memzero` si la extensión `sodium` está activa) dentro de `finally`.
5. **Driver `LocalMockFirmaDriver`**:
   - Bloqueo estricto con excepción si `app()->isProduction()`.
   - Firma HMAC/determinista reproducible para entornos `local` y pruebas de paquetes consumidores sin certificados reales.
6. **Revocación CA (`RevocacionVerifier`), Sellado de Tiempo (`TimestampAuthority`) y Diagnóstico**:
   - `NullRevocacionVerifier` y `HttpOcspCrlVerifier` (lee `ocsp_url`, `crl_url`, timeout y TTL dinámicamente desde `FirmaElectronicaConfigResolver`, con caché por `certificado_serie`).
   - `NullTimestampAuthority` y `Rfc3161HttpTimestampAuthority` (lee `tsa_url` y credenciales descifradas desde `FirmaElectronicaConfigResolver`, compatible con `application/timestamp-query` / `application/timestamp-reply` para PSC NOM-151).
   - `FirmaElectronicaDiagnosticoService`: ejecuta pruebas de conectividad bajo demanda desde la interfaz administrativa hacia el endpoint OCSP/CRL de la CA, el endpoint TSA y el bucket MinIO.
7. **`FirmaElectronicaManager`**:
   - Patrón Manager tipado con soporte `driver(?string $name = null): FirmaDriver`, `availableDrivers(): array` (para poblar dinámicamente el selector de driver en la UI administrativa, incluyendo drivers añadidos por paquetes) y `extend(string $driver, Closure $creator): self`.

#### Criterio de Aceptación de Fase 2
- Pruebas unitarias generando pares RSA/ECDSA y certificados X.509 autofirmados (con OIDs de RFC y CURP, vigentes, próximos a vencer y expirados) en memoria con funciones `openssl_*` de PHP (cero llaves commiteadas en Git).
- Pruebas unitarias verificando prioridad `ConfiguracionSistema` → `config/firma_electronica.php`, descifrado de secretos y rechazo de almacenamiento de llaves privadas en `FirmaElectronicaStorageService`.
- Validación exitosa de firma y verificación, y fallo controlado ante contraseña errónea, par `.cer`/`.key` discordante, certificado expirado y alteración de 1 byte.

---

### Fase 3: Persistencia Polimórfica, Bóveda de Certificados de Usuario en MinIO, Policy de Propiedad, Trait y Auditoría

**Objetivo**: Crear la capa de persistencia inmutable/auditable de evidencias criptográficas, la bóveda personal de certificados públicos (`.cer`) estrictamente aislada por usuario en MinIO y el trait agnóstico para cualquier modelo Eloquent.

#### Tareas
1. **Migración Idempotente de Evidencias (`2026_12_15_000001_create_firmas_electronicas_table.php`)**:
   - Guardada con `if (! Schema::hasTable('firmas_electronicas'))` siguiendo la convención de Mañutí.
   - Columnas:
     - `id` (BIGINT PK), `uuid` (UUID unique).
     - `contexto` (`string`, 100, indexado — ej. `framework.legal`, `simpledoc.oficio`).
     - `firmable_type` (`string`, 191) y `firmable_id` (`string`, 64 — string para soportar modelos de paquetes con PK entera, UUID o ULID).
     - `actor_type` (`string`, 191, nullable) y `actor_id` (`string`, 64).
     - `modo_firma` (`string`, 20: `servidor` | `cliente`), `driver` (`string`, 60), `algoritmo` (`string`, 30).
     - `hash_documento` (`string`, 128, indexado), `cadena_original` (`longText`), `firma_digital` (`longText` Base64).
     - `certificado_serie` (`string`, 128, indexado), `certificado_emisor` (`text`), `certificado_sujeto_nombre` (`string`, 255, nullable), `certificado_sujeto_rfc` (`string`, 20, nullable, indexado), `certificado_sujeto_curp` (`string`, 25, nullable), `certificado_vigente_desde` (`timestamp`), `certificado_vigente_hasta` (`timestamp`), `certificado_pem` (`longText`).
     - `estado_revocacion` (`string`, 30), `sello_tiempo_token` (`longText`, nullable Base64), `sello_tiempo_storage_path` (`string`, 255, nullable), `sello_tiempo_en` (`timestamp`, nullable).
     - `ip` (`string`, 45, nullable), `user_agent` (`string`, 500, nullable), `metadatos_json` (`json`, nullable), `firmado_en` (`timestamp`).
     - `timestamps()`.
   - Índices compuestos optimizados: `(firmable_type, firmable_id)`, `(contexto, firmable_type, firmable_id)`, `(actor_type, actor_id)`, `uuid`, `hash_documento`, `certificado_serie`.
2. **Migración Idempotente de Certificados Personales (`2026_12_15_000002_create_firma_electronica_certificados_usuario_table.php`)**:
   - Guardada con `if (! Schema::hasTable('firma_electronica_certificados_usuario'))`.
   - Columnas:
     - `id` (BIGINT PK), `uuid` (UUID unique).
     - `usuario_id` (FK a `usuarios.id`, `cascadeOnDelete()`, indexado).
     - `alias` (`string`, 120, nullable — ej. `"e.firma Personal 2026"`).
     - `storage_disk` (`string`, 40, default `'s3'`), `storage_path` (`string`, 255 — ruta privada en MinIO `firma-electronica/usuarios/{usuario_id}/certificados/{uuid}.cer`), `archivo_sha256` (`string`, 64), `archivo_tamano_bytes` (`unsignedInteger`).
     - `certificado_serie` (`string`, 128), `certificado_huella_sha256` (`string`, 64), `certificado_emisor` (`text`), `certificado_sujeto_nombre` (`string`, 255, nullable), `certificado_sujeto_rfc` (`string`, 20, nullable), `certificado_sujeto_curp` (`string`, 25, nullable), `algoritmo_llave_publica` (`string`, 40, nullable).
     - `vigente_desde` (`timestamp`), `vigente_hasta` (`timestamp`).
     - `estado_revocacion` (`string`, 30, default `'no_verificado'`), `ultima_verificacion_en` (`timestamp`, nullable), `detalle_ultima_verificacion` (`string`, 500, nullable).
     - `es_predeterminado` (`boolean`, default `false`), `activo` (`boolean`, default `true`).
     - `timestamps()`, `softDeletes()`.
   - Restricción única compuesta `(usuario_id, certificado_serie)` (considerando registros activos) para evitar duplicados por usuario y garantizar aislamiento.
3. **Modelos y Policy de Propiedad Estricta**:
   - `App\Models\FirmaElectronicaRegistro`: `TracksAuditChanges`, generación automática de `uuid`, casts estrictos (`datetime`, `array`, enums), relaciones `MorphTo` (`firmable()` y `actor()`). Exclusión en `auditExcludedAttributes()` de blobs pesados redundantes (`certificado_pem`, `sello_tiempo_token`).
   - `App\Models\FirmaElectronicaCertificadoUsuario`: `TracksAuditChanges`, relación `usuario(): BelongsTo`, scope `scopeDelUsuario(Builder $query, int $usuarioId)`, métodos calculados `estadoVigencia(): EstadoVigenciaCertificado` y `diasRestantesVigencia(): int`.
   - `App\Policies\FirmaCertificadoUsuarioPolicy`: garantiza que `view`, `verify`, `setDefault`, `delete` y `useForSigning` solo retornen `true` cuando `$certificado->usuario_id === $usuario->id` **y** el usuario posea el permiso ACL correspondiente (sin bypass para ver/usar el certificado de otro usuario).
4. **Servicio de Bóveda Personal (`FirmaCertificadoUsuarioService`)**:
   - `registrarCertificado(Usuario $usuario, string $contenidoCer, ?string $alias = null, bool $predeterminado = true): FirmaElectronicaCertificadoUsuario`: parsea con `X509CertificateParser`, valida política de RFC/CURP y cadena CA si aplica, sube `.cer` a MinIO con visibilidad privada, persiste metadata y actualiza `es_predeterminado`.
   - `verificarVigenciaYRevocacion(FirmaElectronicaCertificadoUsuario $certificado): array`: verifica integridad SHA-256 del `.cer` en MinIO, recalcula vigencia temporal, valida cadena CA y consulta estado OCSP/CRL en vivo actualizando `estado_revocacion` y `ultima_verificacion_en`.
   - `probarCorrespondenciaLlave(FirmaElectronicaCertificadoUsuario $certificado, #[\SensitiveParameter] string $llaveContenido, #[\SensitiveParameter] string $passphrase): bool`: valida en memoria que `.key` + contraseña correspondan al `.cer` guardado en MinIO y destruye los secretos inmediatamente en `finally`.
   - `eliminarCertificado(FirmaElectronicaCertificadoUsuario $certificado): void`: elimina el objeto en MinIO y aplica soft-delete/baja auditada del registro.
5. **Trait `App\Traits\TieneFirmasElectronicas`**:
   - `firmasElectronicas(): MorphMany`
   - `ultimaFirmaValida(): ?FirmaElectronicaRegistro`
   - `estaFirmadoElectronicamente(?string $contexto = null): bool`
   - Anotaciones genéricas `@phpstan-require-extends \Illuminate\Database\Eloquent\Model` para cumplir Larastan Nivel 9 en cualquier modelo consumidor.
6. **Endurecimiento del Subsistema de Auditoría**:
   - Actualizar `AuditMiddleware::SYNC_STRIP_FIELDS` y `config/audit.php` (`sanitizer.mandatory_secrets`) con todos los nombres de campos de llaves privadas, contraseñas de FEA y credenciales TSA/CA, asegurando que tampoco se serialicen archivos `.key` en requests multipart.

#### Criterio de Aceptación de Fase 3
- `php artisan migrate` y rollback limpios e idempotentes para ambas tablas.
- Pruebas confirmando aislamiento estricto: el usuario B recibe `403` al intentar consultar, verificar, eliminar o firmar con el `uuid` de un certificado perteneciente al usuario A.
- Prueba de integración sobre un modelo Eloquent dummy confirmando `TieneFirmasElectronicas` y registro de auditoría sin secretos.

---

### Fase 4: Servicio Orquestador, Eventos de Ciclo de Vida, Permisos ACL y Puntos de Extensión

**Objetivo**: Construir `FirmaElectronicaService` como fachada de aplicación transaccional e integrar formalmente el apartado de permisos del módulo **`Firma Electrónica`** en el sistema ACL de Mañutí.

#### Tareas
1. **Apartado de Permisos de Firma Electrónica en `permissions` (`FirmaElectronicaPermissionsSeeder` + `AclFullPermissionsSeeder`)**:
   - Todos los permisos se registran bajo el módulo dedicado **`Firma Electrónica`** (`module = 'Firma Electrónica'`, `auditable = true`), visibles y asignables desde **Administración → Roles y Permisos**, y sincronizados al rol `Super Admin`:
     - **Vistas y Funcionalidades de Usuario Final**:
       - `firma_electronica.certificados.view`: Ver vista "Mi Firma Electrónica" y consultar sus propios certificados y estado de vigencia.
       - `firma_electronica.certificados.manage`: Cargar, actualizar alias, marcar predeterminado y eliminar sus propios certificados `.cer` almacenados en MinIO.
       - `firma_electronica.certificados.verify`: Ejecutar verificación en vivo de vigencia, cadena CA, revocación OCSP/CRL y prueba efímera de llave privada `.key` sobre sus propios certificados.
       - `firma_electronica.sign`: Ejecutar firmas electrónicas y previsualizar certificados en contextos autorizados.
       - `firma_electronica.verify`: Verificar validez criptográfica de firmas electrónicas por UUID, hash o firma externa.
     - **Vistas y Funcionalidades de Administración**:
       - `firma_electronica.config.view`: Acceder al panel visual de configuración de Firma Electrónica (CA, OCSP/CRL, TSA, políticas y MinIO).
       - `firma_electronica.config.edit`: Modificar parámetros de Firma Electrónica, endpoints de CA/OCSP/CRL/TSA, políticas de identidad y cargar/gestionar bundles de certificados CA en MinIO.
       - `firma_electronica.config.test`: Ejecutar pruebas de conectividad y diagnóstico contra endpoints de CA (OCSP/CRL), servidor TSA y almacenamiento MinIO.
       - `firma_electronica.registros.view`: Consultar la bitácora administrativa de firmas electrónicas emitidas y verificar evidencias públicas.
2. **Eventos (`app/Events/FirmaElectronica/`)**:
   - `FirmaSolicitada`: despachado antes de ejecutar operaciones criptográficas; permite que listeners validen precondiciones de dominio o aborten con excepción controlada.
   - `DocumentoFirmado`: contiene `FirmaElectronicaRegistro $registro`, `Firmable|FirmaPayloadData $objetivo` y `string $contexto`.
   - `FirmaFallida`: contiene `string $contexto`, `FirmaActor $actor`, `string $codigoMotivo`, `string $mensajeAuditable` y metadatos del firmable (**nunca** `CredencialesFirmaData`).
   - `FirmaVerificada`: contiene `FirmaVerificacionResultadoData $resultado` y referencia opcional al `FirmaElectronicaRegistro`.
3. **Autorización y Resolución por Contexto**:
   - `FirmaAuthorizationResolver`: permite `registerAuthorizer(string $contexto, Closure $callback)` donde `$callback(FirmaActor $actor, Firmable|FirmaPayloadData $objetivo, array $opciones): bool`, complementando el permiso base `firma_electronica.sign`.
   - `FirmableTargetRegistry`: permite que paquetes registren `registerFirmableResolver(string $contexto, Closure $resolver)` para resolver de forma segura `(contexto, firmable_type, firmable_id)` hacia una instancia `Firmable` sin exponer instanciación arbitraria de clases por HTTP.
4. **Flujo Orquestado en `FirmaElectronicaService`**:
   - `firmar(...)`:
     1. Resolver contexto, verificar configuración activa (`FirmaElectronicaConfigResolver`), autorización (`FirmaAuthorizationResolver`) y disparar `FirmaSolicitada`.
     2. Resolver el `.cer` (ya sea subido al vuelo o recuperado desde MinIO vía `FirmaCertificadoUsuarioService` validando propiedad estricta del actor) y validar certificado (estructura, vigencia y cadena CA).
     3. Validar políticas de identidad (`certificado.rfc === actor.firmaActorRfc()`, `curp` si aplica).
     4. Verificar estado OCSP/CRL vía `RevocacionVerifier` si la política lo exige.
     5. Ejecutar firma (en modo `servidor`) o validación criptográfica de firma precalculada (en modo `cliente`) mediante el `FirmaDriver` activo.
     6. Solicitar constancia de tiempo a `TimestampAuthority` si está habilitada (y respaldar `.tst` en MinIO si `store_timestamp_tokens` está activo).
     7. Persistir `FirmaElectronicaRegistro` (capturando `ip`, `userAgent` y `correlation_id` actual si existe).
     8. Ejecutar `FirmaPostProcessor` registrados para el `$contexto` (ej. estampado PAdES o congelamiento de artefacto).
     9. Despachar `DocumentoFirmado`.
     10. En caso de cualquier fallo de dominio: despachar `FirmaFallida` con motivo sanitizado y relanzar excepción; en `finally`: invocar `$credenciales->wipe()`.
   - `verificarRegistro(FirmaElectronicaRegistro|string $uuidOHash): FirmaVerificacionResultadoData`.
   - `verificarFirmaExterna(string $contenidoOHash, string $firmaBase64, string $certificadoPem): FirmaVerificacionResultadoData`.
   - `registerAuthorizer(...)` y `registerPostProcessor(...)` (con alias `registrarPostProcessor(...)`).
5. **Registro en Container (`AppServiceProvider`)**:
   - Registrar singletons, policy y alias en `register()` para que los paquetes puedan extender drivers, authorizers y post-processors desde el método `boot()` de sus propios ServiceProviders sin perder la configuración administrada en UI.

#### Criterio de Aceptación de Fase 4
- Seeder de permisos idempotente ejecutado correctamente y módulo **`Firma Electrónica`** visible en la gestión de Roles y Permisos.
- Suite de pruebas Feature verificando el flujo completo de `FirmaElectronicaService` (tanto con `.cer` al vuelo como con `.cer` almacenado en MinIO del usuario), políticas RFC/CURP, ejecución de `FirmaPostProcessor`, bloqueo por `Authorizer`/permisos y emisión exacta de los 4 eventos sin fugas de credenciales.

---

### Fase 5: Vistas Administrativas de Configuración (CA/TSA/MinIO), Vista de Usuario ("Mis Certificados") y Componente Modal Blade

**Objetivo**: Entregar la experiencia visual completa y administrable dentro de Mañutí —tanto para administradores (configuración de CA/OCSP/CRL, TSA, políticas, MinIO y bitácora) como para usuarios finales (gestión personal de certificados y verificación de vigencia)— además del componente modal reutilizable para cualquier vista del framework o paquete externo.

#### Tareas
1. **Panel Administrativo Visual de Configuración (`Admin\FirmaElectronicaConfigController` + `resources/views/admin/firma-electronica/configuracion.blade.php`)**:
   - Rutas protegidas con `auth`, `no-cache`, `auditar`, `check.session` y permisos `can:firma_electronica.config.view`, `can:firma_electronica.config.edit`, `can:firma_electronica.config.test`:
     - `GET /admin/firma-electronica/configuracion` (`admin.firma-electronica.config.index`)
     - `PUT /admin/firma-electronica/configuracion` (`admin.firma-electronica.config.update`)
     - `POST /admin/firma-electronica/configuracion/ca-bundle` (`admin.firma-electronica.config.ca-bundle.store`) y `DELETE .../ca-bundle`
     - `POST /admin/firma-electronica/configuracion/probar-conexion` (`admin.firma-electronica.config.test`)
   - Interfaz visual con Tailwind CSS v4 (soporte claro/oscuro) organizada en pestañas/secciones:
     - **General y Motor**: estado del módulo, selector de driver activo (incluyendo drivers extendidos por paquetes), modos habilitados (`servidor` / `cliente`), algoritmo por defecto y días de alerta previa de vencimiento.
     - **Autoridad Certificadora (CA) y Revocación (OCSP / CRL)**: activación de validación de cadena CA, carga/inspección/reemplazo del bundle PEM de certificados raíz/intermedios (guardado en MinIO), configuración de **Endpoint OCSP** (`ocsp_url`), **Endpoint CRL** (`crl_url`), política `fail_open`/`fail_closed`, timeout, TTL de caché y botón **"Probar conexión CA"**.
     - **Sellado de Tiempo (TSA / PSC NOM-151)**: habilitación, obligatoriedad, **Endpoint TSA** (`tsa_url`), usuario, contraseña (cifrada en BD, jamás expuesta en claro en el HTML), timeout y botón **"Probar conexión TSA"**.
     - **Políticas de Identidad y Almacenamiento (MinIO)**: validación obligatoria de `RFC` / `CURP`, permitir bóveda de `.cer` de usuarios en MinIO, respaldo de constancias `.tst`, estado del disco `s3` (MinIO) y botón **"Probar conexión MinIO"**.
2. **Vista Administrativa de Bitácora y Verificación de Firmas (`Admin\FirmaElectronicaRegistroController` + `resources/views/admin/firma-electronica/registros.blade.php`)**:
   - Protegida con `can:firma_electronica.registros.view`.
   - Listado paginado y filtrable de `firmas_electronicas` (por contexto, RFC, serie, rango de fechas, estado de revocación) con botón de verificación criptográfica en vivo.
3. **Vista de Usuario Final: "Mi Firma Electrónica / Mis Certificados" (`FirmaElectronica\MiCertificadoFirmaController` + `resources/views/profile/firma-electronica/index.blade.php`)**:
   - Rutas protegidas con `can:firma_electronica.certificados.view`, `can:firma_electronica.certificados.manage`, `can:firma_electronica.certificados.verify`:
     - `GET /perfil/firma-electronica` (`firma-electronica.mis-certificados.index`)
     - `POST /perfil/firma-electronica/certificados` (`firma-electronica.mis-certificados.store`)
     - `PATCH /perfil/firma-electronica/certificados/{certificado}/predeterminado` (`firma-electronica.mis-certificados.default`)
     - `POST /perfil/firma-electronica/certificados/{certificado}/verificar` (`firma-electronica.mis-certificados.verify`)
     - `POST /perfil/firma-electronica/certificados/{certificado}/probar-llave` (`firma-electronica.mis-certificados.test-key`)
     - `DELETE /perfil/firma-electronica/certificados/{certificado}` (`firma-electronica.mis-certificados.destroy`)
   - Funcionalidades visuales para el usuario:
     - Formulario para cargar su certificado público `.cer` con alias opcional (almacenado únicamente para él en MinIO) y aviso transparente de que su llave privada `.key` y contraseña nunca se guardan en el servidor.
     - Tarjetas/listado de sus propios certificados mostrando serie, titular, RFC, CURP, emisor, fechas de vigencia y **semáforo visual de vigencia** (`Vigente`, `Próximo a vencer en X días`, `Vencido`, `Revocado`).
     - Acción **"Verificar vigencia y estado ante CA"** que consulta vigencia temporal, cadena CA y revocación OCSP/CRL en tiempo real.
     - Modal opcional **"Probar mi llave privada (.key)"** para confirmar que su archivo `.key` y contraseña corresponden al `.cer` seleccionado (efímero en memoria, cero persistencia).
     - Selector de certificado predeterminado y eliminación segura (borrado en MinIO + registro).
4. **Endpoints Base de Firma y Verificación (`FirmaElectronica\FirmaElectronicaController`)**:
   - `POST /firma-electronica/previsualizar-certificado` (`firma-electronica.preview`, `can:firma_electronica.sign`): recibe `.cer` (jamás requiere `.key`) y devuelve JSON con `CertificadoInfoData`.
   - `POST /firma-electronica/firmar` (`firma-electronica.sign`, `can:firma_electronica.sign`): acepta ya sea `certificado_usuario_uuid` (del certificado del propio usuario en MinIO, validado con `FirmaCertificadoUsuarioPolicy`) o un archivo `.cer` al vuelo, construye `CredencialesFirmaData` (modo `servidor` o `cliente`) y devuelve JSON estructurado (`uuid`, `firmado_en`, `certificado_serie`, `hash_documento`, `sello_tiempo_en`).
   - `POST /firma-electronica/verificar` (`firma-electronica.verify`, `can:firma_electronica.verify`): verifica un `uuid` o firma externa.
   - Mapeo limpio de excepciones de dominio a HTTP `422` / `403` con códigos legibles (`certificado_expirado`, `llave_incorrecta`, `rfc_no_coincide`, `certificado_revocado`, `no_autorizado`).
   - Rutas protegidas con `auth`, `no-cache`, `auditar`, `check.session`, `throttle:15,1` y permisos `can:*`.
5. **Componente Blade Reutilizable (`<x-shared.firma-electronica-modal />`)**:
   - Clase `App\View\Components\Shared\FirmaElectronicaModal` y vista `resources/views/components/shared/firma-electronica-modal.blade.php` estilizada con Tailwind CSS v4 (claro/oscuro).
   - Props soportadas: `endpoint`, `preview-endpoint`, `contexto`, `firmable-type`, `firmable-id`, `hash-preview`, `cadena-original`, `modo`, `callback-evento-js`, `usar-certificado-guardado` (default `true`).
   - Funcionalidad JS encapsulada:
     - Si el usuario tiene un certificado activo guardado en MinIO, lo preselecciona mostrando su serie, RFC y badge de vigencia (permitiendo cambiarlo por otro `.cer` al vuelo si lo desea).
     - En modo `servidor`: solicita únicamente `.key` + contraseña (o `.cer` + `.key` + contraseña si no usa uno guardado) con limpieza inmediata de inputs tras respuesta o cierre del modal.
     - En modo `cliente` (zero-knowledge): desencriptación local PKCS#8 y firma con **WebCrypto API** (`window.crypto.subtle`) en el navegador, transmitiendo al servidor únicamente la firma Base64 y la referencia/contenido del `.cer` público.
     - Emisión de `window.dispatchEvent(new CustomEvent('firma-electronica:completada', { detail }))` (más evento personalizado si se especificó en `callback-evento-js`).

#### Criterio de Aceptación de Fase 5
- Pruebas Feature HTTP (`actingAs`) validando:
  - Acceso permitido/denegado (`200` / `403`) según cada permiso del módulo **`Firma Electrónica`**.
  - Carga, listado privado, verificación de vigencia/OCSP, prueba efímera de `.key` y eliminación en MinIO (`Storage::fake('s3')`) desde "Mi Firma Electrónica", confirmando que otro usuario no puede acceder al certificado ajeno (`403`).
  - Guardado visual de configuración (endpoints CA/OCSP/CRL, TSA, bundle CA en MinIO, políticas) y pruebas de conectividad desde el panel administrativo.
  - Previsualización `.cer`, firma exitosa con certificado guardado en MinIO y con `.cer` al vuelo (`200`), rechazo por autorización (`403`), errores (`422`) y renderizado limpio de `<x-shared.firma-electronica-modal />`.

---

### Fase 6: Aseguramiento de Calidad Estática, Suite Completa de Pruebas y Documentación de Integración

**Objetivo**: Garantizar cumplimiento estricto de calidad (`Larastan Nivel 9` + `PHPUnit 12`) y documentar con ejemplos ejecutables cómo un paquete externo consume y extiende el módulo sin tocar el core de Mañutí.

#### Tareas
1. **Factoría Criptográfica Efímera para Tests (`tests/Support/OpenSslTestCertificateFactory.php`)**:
   - Helper reutilizable que genera en tiempo de ejecución pares RSA/ECDSA, certificados X.509 autofirmados (con `x500UniqueIdentifier` para RFC, `serialNumber` para CURP, rangos de vigencia configurables para simular certificados vigentes, próximos a vencer y vencidos) y llaves privadas PKCS#8 encriptadas con passphrase en memoria.
2. **Cobertura Exhaustiva de PHPUnit**:
   - Firma y verificación exitosa con `OpenSslEfirmaDriver` (modo servidor, modo cliente/zero-knowledge, `.cer` al vuelo y `.cer` recuperado de MinIO).
   - Bóveda personal de certificados (`MiCertificadoFirmaTest`): almacenamiento en MinIO (`Storage::fake('s3')`), aislamiento estricto entre usuarios (`403`), verificación de vigencia y revocación OCSP (mock HTTP), prueba efímera de `.key` sin persistencia y eliminación física en MinIO.
   - Configuración administrativa (`FirmaElectronicaAdminConfigTest`): actualización desde UI de endpoints CA (OCSP/CRL), TSA, carga de bundle CA en MinIO, cifrado de secretos y diagnóstico de conectividad.
   - Matriz de permisos ACL (`FirmaElectronicaPermissionsTest`): verificación de cada permiso del módulo **`Firma Electrónica`** sobre vistas y endpoints.
   - Casos negativos obligatorios: contraseña incorrecta, `.key` que no corresponde al `.cer`, certificado expirado, alteración de 1 byte en el contenido/hash, RFC distinto al del `FirmaActor`, certificado revocado (mock OCSP), intento de guardar `.key` en MinIO y bloqueo de `LocalMockFirmaDriver` en entorno `production`.
   - Extensibilidad: `FirmaElectronicaManager::extend(...)` con driver custom (y su exposición en la UI de configuración), `registerAuthorizer(...)`, `registerPostProcessor(...)` y listeners filtrados por `$event->registro->contexto`.
   - Trait `TieneFirmasElectronicas` sobre un modelo Eloquent dummy agnóstico.
   - Verificación explícita de no-fuga de secretos en logs, payloads de auditoría y eventos.
3. **Verificación Estática y Estilo**:
   - Ejecutar `vendor/bin/phpstan analyse --memory-limit=1G` (Nivel 9 en `phpstan.neon`: cero errores).
   - Ejecutar `php artisan test` (100% verde sin regresiones en la suite existente).
4. **Guía Oficial de Integración (`docs/firma-electronica.md`)**:
   - Arquitectura, permisos ACL, almacenamiento MinIO y administración visual en Mañutí.
   - Ejemplo completo de referencia mostrando cómo un paquete externo (ej. `simpledoc/core`, documentado únicamente como ejemplo conceptual en Markdown) implementa:
     1. `Firmable` + `TieneFirmasElectronicas` en su modelo de dominio.
     2. Un `Bridge` opcional (estilo `SimpledocFirmaElectronicaBridge`) con degradación elegante si el módulo está deshabilitado desde la UI.
     3. Registro en su propio `ServiceProvider` de `registerFirmableResolver`, `registerAuthorizer` (combinando RBAC + `OrganigramaService` + delegaciones), `registerPostProcessor` (ej. estampado PAdES en PDF) y listener de `DocumentoFirmado` filtrado por `contexto`.
     4. Inclusión del componente `<x-shared.firma-electronica-modal />` en su vista Blade aprovechando el certificado del usuario guardado en MinIO y reaccionando al evento JS `firma-electronica:completada`.

---

## 4. Resumen de Entregables y Orden de Validación

| Fase | Entregable Principal | Validación Clave |
| :--- | :--- | :--- |
| **Fase 1** | Contratos, Enums (incl. `EstadoVigenciaCertificado`), Excepciones, DTOs `readonly` y `Usuario implements FirmaActor` | `phpstan` Nivel 9 + test de redacción de `CredencialesFirmaData` |
| **Fase 2** | `config/firma_electronica.php`, `FirmaElectronicaConfigResolver` (BD+UI), `FirmaElectronicaStorageService` (MinIO privado), `FirmaElectronicaManager`, Drivers, CA/OCSP/CRL, TSA y Diagnóstico | Unit tests criptográficos con X.509 efímeros, prioridad de config UI y rechazo de `.key` en MinIO |
| **Fase 3** | Migraciones (`firmas_electronicas` y `firma_electronica_certificados_usuario`), Modelos, `FirmaCertificadoUsuarioPolicy`, `FirmaCertificadoUsuarioService`, `TieneFirmasElectronicas` y sanitización en `AuditMiddleware` | `artisan migrate` + tests de aislamiento por usuario en MinIO + trait + auditoría sin secretos |
| **Fase 4** | `FirmaElectronicaPermissionsSeeder` (módulo `Firma Electrónica` en ACL), `FirmaElectronicaService`, `FirmaAuthorizationResolver`, `FirmableTargetRegistry`, Eventos y bindings en `AppServiceProvider` | Feature tests de orquestación, permisos ACL, eventos, authorizers y post-processors |
| **Fase 5** | Panel Admin de Configuración (CA/OCSP/CRL, TSA, MinIO, políticas), Bitácora Admin, Vista de Usuario ("Mi Firma Electrónica" y verificación de vigencia), `FirmaElectronicaController` y `<x-shared.firma-electronica-modal />` | Feature tests HTTP (`200`, `403`, `422`), permisos por vista/acción, MinIO fake y renderizado Blade |
| **Fase 6** | Suite completa PHPUnit, validación Larastan Nivel 9 y guía `docs/firma-electronica.md` | `vendor/bin/phpstan analyse` (0 errores) y `php artisan test` (0 fallos) |
