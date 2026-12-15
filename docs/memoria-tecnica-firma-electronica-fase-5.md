# Memoria Técnica — Fase 5: Vistas Administrativas de Configuración (CA/TSA/MinIO), Vista de Usuario ("Mis Certificados") y Componente Modal Blade

**Fecha:** 2026-12-15  
**Proyecto:** Mañutí (`Laravel 13` / `PHP 8.4` / `Larastan Nivel 9` / `Tailwind CSS v4`)  
**Fase:** 5 de 6 — Interfaz Administrativa, Bóveda Personal de Certificados y Componente Modal Reutilizable

---

## 1. Objetivo y Alcance de la Fase 5

Entregar la capa de presentación, validación HTTP y experiencia visual completa del módulo transversal de **Firma Electrónica Avanzada (FEA / FAE)** dentro de Mañutí, gobernada estrictamente por permisos ACL (`can:*`), políticas de propiedad (`FirmaCertificadoUsuarioPolicy`) y almacenamiento privado en MinIO:

1. **Panel Administrativo de Configuración (`CA / OCSP / CRL`, `TSA / NOM-151`, Políticas y `MinIO`)**.
2. **Bitácora Administrativa de Firmas Electrónicas** con filtros y verificación criptográfica en vivo.
3. **Vista de Usuario Final ("Mi Firma Electrónica / Mis Certificados")** con semáforo de vigencia, verificación ante CA y prueba efímera de llave privada (`.key`).
4. **Endpoints HTTP de Firma y Verificación** (`previsualizar-certificado`, `firmar`, `verificar`).
5. **Componente Blade Reutilizable (`<x-shared.firma-electronica-modal />`)** con soporte para certificados guardados en MinIO, modo servidor efímero y modo cliente zero-knowledge (WebCrypto API).

---

## 2. Inventario de Componentes Implementados

### 2.1. FormRequests (`app/Http/Requests/FirmaElectronica/`)

- **`ActualizarConfiguracionFirmaRequest`**: valida parámetros generales, driver activo (`FirmaElectronicaManager::availableDrivers()`), algoritmos permitidos, endpoints CA (`ocsp_url`, `crl_url`), TSA (`tsa_url`), timeouts y políticas de identidad/almacenamiento.
- **`CargarCaBundleRequest`**: valida el archivo `.pem`/`.crt` del bundle CA respetando `maxCaBundleSizeKb()`.
- **`CargarCertificadoUsuarioRequest`**: valida archivo `.cer` (`maxCertSizeKb()`), `alias` opcional y bandera `es_predeterminado`.
- **`ProbarLlavePrivadaRequest`**: valida `.key` y `contrasena_llave` para prueba efímera de correspondencia.
- **`PrevisualizarCertificadoRequest`**: acepta `.cer` multipart o `certificado_base64`.
- **`EjecutarFirmaElectronicaRequest`**: valida `contexto`, objetivo `firmable_*` o `cadena_original`, `modo`, `algoritmo`, `certificado_usuario_uuid` o `.cer` al vuelo, y credenciales efímeras o `firma_base64`.
- **`VerificarFirmaElectronicaRequest`**: soporta verificación por `uuid`/`hash_documento` o firma externa (`contenido`, `firma_base64`, `certificado_pem`/archivo).

### 2.2. Controladores (`app/Http/Controllers/`)

- **`Admin\FirmaElectronicaConfigController`**:
  - `index`: expone la configuración resuelta (sin exponer secretos en claro; solo indicadores `tsaPasswordSet` / `caApiTokenSet`) y drivers disponibles.
  - `update`: persiste cambios en `ConfiguracionSistema` (cifrando `tsa_password` y `ca_api_token` mediante `FirmaElectronicaConfigResolver::encryptSecret()` e invalidando caché).
  - `storeCaBundle` / `destroyCaBundle`: gestiona el bundle PEM de certificados raíz/intermedios en MinIO (`s3` privado).
  - `probarConexion`: ejecuta diagnósticos bajo demanda (`minio`, `ca_revocacion`, `tsa`, `all`) mediante `FirmaElectronicaDiagnosticoService`.
- **`Admin\FirmaElectronicaRegistroController`**:
  - `index`: listado paginado y filtrable de `firmas_electronicas` (por `contexto`, `rfc`, `serie`, `estado_revocacion` y rango de fechas).
  - `verificar`: verificación criptográfica en vivo por `uuid` vía `FirmaElectronicaService::verificarRegistro()`.
- **`FirmaElectronica\MiCertificadoFirmaController`**:
  - `index`, `store`, `setDefault`, `verify`, `testKey`, `destroy` protegidos con `Gate::authorize(...)` contra `FirmaCertificadoUsuarioPolicy` para garantizar aislamiento estricto por propietario.
  - `testKey`: valida correspondencia `.cer`/`.key` en memoria con limpieza `sodium_memzero` en bloque `finally`.
- **`FirmaElectronica\FirmaElectronicaController`**:
  - `previsualizarCertificado`, `firmar` (resolviendo `FirmableTargetRegistry` cuando existe resolvedor registrado para el contexto o `FirmaPayloadData` en caso contrario) y `verificar`, con mapeo de excepciones a HTTP `403` / `422` y limpieza explícita de credenciales.

### 2.3. Vistas Blade, Componente Modal y Navegación

- **`App\View\Components\Shared\FirmaElectronicaModal`** + **`resources/views/components/shared/firma-electronica-modal.blade.php`**:
  - Preselecciona el certificado activo del usuario guardado en MinIO (con opción de cambiar a `.cer` al vuelo y previsualización).
  - Soporta modo `servidor` (efímero) y modo `cliente` (WebCrypto API), limpia inputs sensibles tras respuesta/cierre y emite eventos JS `firma-electronica:completada` (y el evento personalizado de `callback-evento-js`).
- **`resources/views/admin/firma-electronica/configuracion.blade.php`**: panel administrativo con 4 secciones (General/Motor, CA/OCSP/CRL, TSA/NOM-151, Identidad/MinIO), diagnóstico AJAX y gestión de bundle CA.
- **`resources/views/admin/firma-electronica/registros.blade.php`**: bitácora administrativa filtrable con verificación en vivo.
- **`resources/views/profile/firma-electronica/index.blade.php`**: vista **"Mi Firma Electrónica"** con semáforo de vigencia, verificación ante CA y modal efímero para probar `.key`.
- **`routes/framework.php`** y **`app/View/Components/Backend/Sidebar.php`**: rutas protegidas con `auth`, `no-cache`, `auditar`, `check.session`, `password.force`, `password.expired`, `session.lock`, `2fa.check`, `throttle:15,1` y permisos `can:*`, junto con accesos en el menú lateral bajo **Personal → Mi Firma Electrónica** y **Administración → Firma Electrónica**.

---

## 3. Verificación y Pruebas Ejecutadas

- **Pruebas Feature HTTP (`tests/Feature/FirmaElectronica/`)**:
  - `FirmaElectronicaAdminConfigTest`: control de permisos (`200`/`403`), cifrado de secretos sin exposición en HTML, carga/eliminación de bundle CA en MinIO (`Storage::fake('s3')`), diagnóstico de conectividad (`Http::fake`) y bitácora con verificación en vivo.
  - `MiCertificadoFirmaTest`: acceso por permiso (`403`), ciclo completo de bóveda personal en MinIO, prueba efímera de `.key` (éxito y error `422`) y aislamiento estricto (`403` ante certificado de otro usuario).
  - `FirmaElectronicaEndpointTest`: previsualización `.cer`, firma con `.cer` al vuelo y guardado en MinIO, verificación por UUID, errores `422`/`403` y renderizado de `<x-shared.firma-electronica-modal />`.
  - Resultado de Fase 5: **11 pruebas pasadas, 81 aserciones**.
- **Análisis Estático (`vendor/bin/phpstan analyse --memory-limit=1G`, Larastan Nivel 9)**:
  - **0 errores** en todos los controladores, FormRequests, componente modal y `Sidebar` de la Fase 5.
