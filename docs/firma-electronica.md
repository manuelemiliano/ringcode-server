# Guía de Integración: Firma Electrónica Avanzada (FEA / FAE) en Mañutí

## 1. Visión General y Arquitectura

El módulo transversal de **Firma Electrónica Avanzada (FEA / FAE)** forma parte del core de **Mañutí** (`Laravel 13` / `PHP 8.4` / `Larastan Nivel 9` / `Tailwind CSS v4`). Está diseñado bajo una arquitectura desacoplada basada en **Contratos, DTOs `readonly`, Eventos y Puntos de Extensión**, de modo que ningún componente del core conoce ni depende de paquetes externos.

### Garantías de Seguridad y Propiedad
- **Separación estricta entre certificado público (`.cer`) y llave privada (`.key`)**:
  - El `.cer` público puede resguardarse en la bóveda personal del usuario en **MinIO** (disco `s3`, visibilidad `private`, prefijo aislado por `usuario_id` y verificación de integridad `SHA-256`).
  - **Cero persistencia de secretos**: la llave privada (`.key`) y su contraseña jamás se guardan en base de datos, MinIO, caché, colas ni logs. Se procesan de forma efímera en memoria (`CredencialesFirmaData::wipe()` + `sodium_memzero` en bloques `finally`) y se redactan en `AuditMiddleware` / `config/audit.php`.
- **Aislamiento por propietario**: `FirmaCertificadoUsuarioPolicy` garantiza que cada usuario únicamente pueda ver, verificar, probar o usar para firmar sus propios certificados (`403` ante cualquier intento cruzado).
- **Dos modos de firma**:
  - **`servidor`**: firma efímera en memoria con `OpenSslEfirmaDriver` (compatible con `.key` DER PKCS#8 encriptado del SAT y PEM, RSA o ECDSA).
  - **`cliente` (zero-knowledge)**: firma generada en el navegador con WebCrypto API (`window.crypto.subtle`) enviando al servidor únicamente la firma Base64 + `.cer` para verificación criptográfica.

---

## 2. Permisos ACL (`Firma Electrónica`)

Todos los permisos se siembran de forma idempotente mediante `Database\Seeders\FirmaElectronicaPermissionsSeeder` (integrado en `AclFullPermissionsSeeder`) bajo el módulo **`Firma Electrónica`** (`auditable = true`):

| Permiso (`slug`) | Alcance |
| :--- | :--- |
| `firma_electronica.certificados.view` | Ver la vista **Mi Firma Electrónica** (`/perfil/firma-electronica`) y sus propios certificados. |
| `firma_electronica.certificados.manage` | Cargar `.cer` a MinIO, marcar predeterminado y eliminar sus propios certificados. |
| `firma_electronica.certificados.verify` | Ejecutar verificación de vigencia/CA/OCSP y prueba efímera de `.key` sobre sus certificados. |
| `firma_electronica.sign` | Previsualizar certificados y ejecutar firmas electrónicas en contextos autorizados. |
| `firma_electronica.verify` | Verificar firmas electrónicas por UUID, hash o firma externa. |
| `firma_electronica.config.view` | Acceder al panel visual de configuración administrativa (`/admin/firma-electronica/configuracion`). |
| `firma_electronica.config.edit` | Modificar configuración (driver, CA/OCSP/CRL, TSA, políticas) y gestionar bundles CA en MinIO. |
| `firma_electronica.config.test` | Ejecutar pruebas de conectividad contra CA (OCSP/CRL), TSA y MinIO. |
| `firma_electronica.registros.view` | Consultar la bitácora administrativa de firmas (`/admin/firma-electronica/registros`) y verificar evidencias. |

---

## 3. Almacenamiento en MinIO (`s3`) y Administración Visual

### Estructura en MinIO (`FirmaElectronicaStorageService`)
Configurado en `config/firma_electronica.php` (`disk = 's3'`, `base_dir = 'firma-electronica'`, visibilidad `private`):
- **Certificados de usuario**: `firma-electronica/usuarios/{usuario_id}/certificados/{uuid}.cer`
- **Bundles CA (raíz/intermedios)**: `firma-electronica/ca-bundles/{uuid}.pem`
- **Constancias de sellado de tiempo (opcional)**: `firma-electronica/constancias/{anio}/{mes}/{firma_uuid}.tst`

> `FirmaElectronicaStorageService` inspecciona el contenido antes de escribir y lanza `CertificadoInvalidoException` si detecta encabezados de llave privada (`PRIVATE KEY`).

### Administración Visual (`ConfiguracionSistema`)
Desde **Administración → Firma Electrónica → Configuración** (`admin.firma-electronica.config.index`), los administradores pueden gestionar sin desplegar código:
- Motor/driver activo (`openssl_efirma`, `local_mock` bloqueado en producción, o drivers custom extendidos).
- Validación de cadena CA, carga/eliminación de bundle PEM en MinIO, endpoints **OCSP** / **CRL**, política `fail_open`/`fail_closed`, timeout y TTL de caché.
- Endpoint **TSA / PSC NOM-151** (RFC 3161) con credenciales cifradas en BD (`Crypt::encryptString`).
- Políticas de identidad (`require_rfc_match`, `require_curp_match`), algoritmo por defecto y alertas de vencimiento.
- Pruebas de conectividad en vivo contra **MinIO**, **CA (OCSP/CRL)** y **TSA**.

---

## 4. Guía de Integración para Paquetes Externos

A continuación se muestra un ejemplo conceptual de cómo un paquete externo (p. ej. `simpledoc/core`) consume y extiende el módulo de Firma Electrónica de Mañutí sin modificar el framework.

### Paso 1: Implementar `Firmable` y usar `TieneFirmasElectronicas` en el Modelo

```php
<?php

declare(strict_types=1);

namespace Simpledoc\Core\Models;

use App\Contracts\FirmaElectronica\Firmable;
use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Traits\TieneFirmasElectronicas;
use Illuminate\Database\Eloquent\Model;

class Oficio extends Model implements Firmable
{
    use TieneFirmasElectronicas;

    public function firmableTipo(): string
    {
        return 'simpledoc.oficio';
    }

    public function firmableId(): int|string
    {
        return (string) $this->getKey();
    }

    public function firmableCadenaOriginal(): string
    {
        return sprintf(
            '||1.0|%s|%s|%s|%s||',
            $this->folio,
            $this->asunto,
            $this->contenido_sha256,
            $this->updated_at?->toIso8601String() ?? ''
        );
    }

    public function firmableHashDocumento(AlgoritmoFirma $algoritmo = AlgoritmoFirma::SHA256): string
    {
        return hash($algoritmo->hashAlgorithm(), $this->firmableCadenaOriginal());
    }

    public function firmableMetadatos(): array
    {
        return [
            'folio' => $this->folio,
            'area_id' => $this->area_id,
        ];
    }
}
```

Con `TieneFirmasElectronicas`, el modelo adquiere automáticamente:
- `$oficio->firmasElectronicas()` (relación `MorphMany` hacia `FirmaElectronicaRegistro`)
- `$oficio->estaFirmadoElectronicamente('simpledoc.oficio.emision')`
- `$oficio->ultimaFirmaValida('simpledoc.oficio.emision')`

### Paso 2: Bridge Opcional con Degradación Elegante

Si el paquete debe funcionar incluso cuando Firma Electrónica está deshabilitada desde la UI administrativa:

```php
<?php

declare(strict_types=1);

namespace Simpledoc\Core\Support;

use App\Contracts\FirmaElectronica\FirmaElectronicaContract;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;

final class SimpledocFirmaElectronicaBridge
{
    public function __construct(
        private readonly FirmaElectronicaConfigResolver $config,
        private readonly ?FirmaElectronicaContract $firmaService = null,
    ) {}

    public function disponible(): bool
    {
        return $this->firmaService !== null && $this->config->enabled();
    }

    public function service(): FirmaElectronicaContract
    {
        if (! $this->disponible() || $this->firmaService === null) {
            throw new \RuntimeException('El módulo de Firma Electrónica no está habilitado.');
        }

        return $this->firmaService;
    }
}
```

### Paso 3: Registrar Resolver, Authorizer, PostProcessor y Listener en el `ServiceProvider`

En el método `boot()` del `ServiceProvider` del paquete:

```php
<?php

declare(strict_types=1);

namespace Simpledoc\Core\Providers;

use App\Contracts\FirmaElectronica\FirmaActor;
use App\Contracts\FirmaElectronica\Firmable;
use App\Contracts\FirmaElectronica\FirmaElectronicaContract;
use App\Contracts\FirmaElectronica\FirmaPostProcessor;
use App\Events\FirmaElectronica\DocumentoFirmado;
use App\Services\FirmaElectronica\Data\FirmaPayloadData;
use App\Services\FirmaElectronica\Data\FirmaResultadoData;
use App\Services\FirmaElectronica\Data\FirmaSolicitudData;
use App\Services\FirmaElectronica\FirmableTargetRegistry;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Simpledoc\Core\Models\Oficio;

class SimpledocServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $contexto = 'simpledoc.oficio.emision';

        // 1. Resolver seguro (contexto, firmable_type, firmable_id) -> Firmable
        $this->app->make(FirmableTargetRegistry::class)->registerFirmableResolver(
            $contexto,
            static function (string $type, string $id, FirmaActor $actor): ?Firmable {
                if ($type !== 'simpledoc.oficio') {
                    return null;
                }

                return Oficio::query()->find($id);
            },
        );

        /** @var FirmaElectronicaContract $firmaService */
        $firmaService = $this->app->make(FirmaElectronicaContract::class);

        // 2. Regla de autorización de dominio (ej. RBAC + Organigrama/Delegaciones)
        $firmaService->registerAuthorizer(
            $contexto,
            static function (FirmaActor $actor, Firmable|FirmaPayloadData $objetivo, array $opciones): bool {
                if (! $objetivo instanceof Oficio) {
                    return false;
                }

                return (int) $objetivo->firmante_usuario_id === (int) $actor->firmaActorId();
            },
        );

        // 3. Post-procesador transaccional (ej. estampado PAdES o sellado de artefacto)
        $firmaService->registerPostProcessor($contexto, new class implements FirmaPostProcessor {
            public function procesar(
                FirmaResultadoData $resultado,
                Firmable|FirmaPayloadData $objetivo,
                FirmaSolicitudData $solicitud,
            ): void {
                if ($objetivo instanceof Oficio) {
                    $objetivo->update([
                        'estado' => 'firmado',
                        'ultima_firma_uuid' => $resultado->registroUuid,
                    ]);
                }
            }
        });

        // 4. Listener de ciclo de vida filtrado estrictamente por contexto
        Event::listen(DocumentoFirmado::class, static function (DocumentoFirmado $event) use ($contexto): void {
            if ($event->registro->contexto !== $contexto) {
                return;
            }

            // Disparar notificación o flujo posterior del paquete consumidor
        });
    }
}
```

### Paso 4: Incluir `<x-shared.firma-electronica-modal />` en Blade

El componente preselecciona automáticamente el certificado activo del usuario guardado en MinIO (con opción de usar otro `.cer` al vuelo), maneja modo `servidor` o `cliente` (WebCrypto), limpia credenciales en el DOM tras finalizar y emite eventos JS:

```blade
<button
    type="button"
    onclick="window.dispatchEvent(new CustomEvent('abrir-modal-firma', { detail: { modalId: 'modal-firma-oficio' } }))"
    class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium"
>
    Firmar Oficio Electrónicamente
</button>

<x-shared.firma-electronica-modal
    modal-id="modal-firma-oficio"
    titulo="Firmar Oficio {{ $oficio->folio }}"
    contexto="simpledoc.oficio.emision"
    firmable-type="simpledoc.oficio"
    :firmable-id="(string) $oficio->id"
    :cadena-original="$oficio->firmableCadenaOriginal()"
    :hash-preview="$oficio->firmableHashDocumento()"
    callback-evento-js="simpledoc:oficio-firmado"
/>

<script>
    window.addEventListener('simpledoc:oficio-firmado', (event) => {
        // event.detail contiene: { uuid, firmado_en, certificado_serie, hash_documento, sello_tiempo_en }
        console.info('Firma registrada:', event.detail.uuid);
        window.location.reload();
    });
</script>
```

---

## 5. Extensión de Drivers Criptográficos

Para registrar un driver adicional (por ejemplo, HSM remoto o firma biométrica institucional) y exponerlo automáticamente en el selector de la UI administrativa:

```php
use App\Services\FirmaElectronica\FirmaElectronicaManager;
use Illuminate\Contracts\Container\Container;

$this->app->make(FirmaElectronicaManager::class)->extend(
    driver: 'hsm_institucional',
    callback: static fn (Container $container): FirmaDriver => $container->make(MiHsmFirmaDriver::class),
    label: 'HSM Institucional (PKCS#11)',
);
```

---

## 6. Verificación Programática

```php
/** @var \App\Contracts\FirmaElectronica\FirmaElectronicaContract $firma */
$firma = app(\App\Contracts\FirmaElectronica\FirmaElectronicaContract::class);

// Por UUID de FirmaElectronicaRegistro o por hash del documento
$resultado = $firma->verificarRegistro($uuidOFirmaHash);

if ($resultado->valida) {
    // $resultado->firmaCriptograficaValida === true
    // $resultado->certificadoVigente === true
}
```
