<?php

declare(strict_types=1);

namespace App\Services\FirmaElectronica\Data;

use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use JsonSerializable;
use LogicException;
use SensitiveParameter;
use WeakMap;

final class CredencialesFirmaData implements JsonSerializable
{
    /**
     * Almacén efímero en memoria desacoplado de las propiedades de instancia
     * para impedir exposición accidental mediante var_export(), serialize() o reflexión directa.
     *
     * @var WeakMap<self, array{llave_privada: ?string, passphrase: ?string}>|null
     */
    private static ?WeakMap $secretVault = null;

    private function __construct(
        public readonly ModoFirmaElectronica $modo,
        public readonly ?string $certificadoContenido = null,
        public readonly ?string $certificadoUsuarioUuid = null,
        public readonly ?string $firmaClienteBase64 = null,
        public readonly bool $llaveEsBase64 = false,
        #[SensitiveParameter] ?string $llavePrivadaContenido = null,
        #[SensitiveParameter] ?string $passphrase = null,
    ) {
        if ($llavePrivadaContenido !== null || $passphrase !== null) {
            self::vault()[$this] = [
                'llave_privada' => $llavePrivadaContenido,
                'passphrase' => $passphrase,
            ];
        }
    }

    /**
     * Construye credenciales para firma efímera en servidor.
     */
    public static function fromArchivosServidor(
        #[SensitiveParameter] string $llavePrivadaContenido,
        #[SensitiveParameter] string $passphrase,
        ?string $certificadoContenido = null,
        ?string $certificadoUsuarioUuid = null,
        bool $llaveEsBase64 = false,
    ): self {
        return new self(
            modo: ModoFirmaElectronica::SERVIDOR,
            certificadoContenido: $certificadoContenido,
            certificadoUsuarioUuid: $certificadoUsuarioUuid,
            firmaClienteBase64: null,
            llaveEsBase64: $llaveEsBase64,
            llavePrivadaContenido: $llavePrivadaContenido,
            passphrase: $passphrase,
        );
    }

    /**
     * Construye credenciales para verificación de firma precalculada en cliente (zero-knowledge).
     */
    public static function fromFirmaCliente(
        string $firmaBase64,
        ?string $certificadoContenido = null,
        ?string $certificadoUsuarioUuid = null,
    ): self {
        return new self(
            modo: ModoFirmaElectronica::CLIENTE,
            certificadoContenido: $certificadoContenido,
            certificadoUsuarioUuid: $certificadoUsuarioUuid,
            firmaClienteBase64: $firmaBase64,
        );
    }

    public function llavePrivadaContenido(): ?string
    {
        $vault = self::vault();

        return isset($vault[$this]) ? $vault[$this]['llave_privada'] : null;
    }

    public function passphrase(): ?string
    {
        $vault = self::vault();

        return isset($vault[$this]) ? $vault[$this]['passphrase'] : null;
    }

    /**
     * Limpia explícitamente de memoria los buffers sensibles de llave privada y contraseña.
     */
    public function wipe(): void
    {
        $vault = self::vault();
        if (! isset($vault[$this])) {
            return;
        }

        $secrets = $vault[$this];
        if (function_exists('sodium_memzero')) {
            if (is_string($secrets['llave_privada']) && $secrets['llave_privada'] !== '') {
                $buffer = $secrets['llave_privada'];
                sodium_memzero($buffer);
            }
            if (is_string($secrets['passphrase']) && $secrets['passphrase'] !== '') {
                $buffer = $secrets['passphrase'];
                sodium_memzero($buffer);
            }
        }

        unset($vault[$this]);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'modo' => $this->modo->value,
            'tiene_certificado_contenido' => $this->certificadoContenido !== null && $this->certificadoContenido !== '',
            'certificado_usuario_uuid' => $this->certificadoUsuarioUuid,
            'tiene_firma_cliente' => $this->firmaClienteBase64 !== null && $this->firmaClienteBase64 !== '',
            'llave_es_base64' => $this->llaveEsBase64,
            'llave_privada' => '[REDACTED]',
            'passphrase' => '[REDACTED]',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('CredencialesFirmaData no puede ser serializado por seguridad criptográfica.');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new LogicException('CredencialesFirmaData no puede ser deserializado por seguridad criptográfica.');
    }

    /**
     * @return WeakMap<self, array{llave_privada: ?string, passphrase: ?string}>
     */
    private static function vault(): WeakMap
    {
        if (self::$secretVault === null) {
            /** @var WeakMap<self, array{llave_privada: ?string, passphrase: ?string}> $map */
            $map = new WeakMap();
            self::$secretVault = $map;
        }

        return self::$secretVault;
    }
}
