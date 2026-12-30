<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\FirmaElectronicaCertificadoUsuario;
use App\Models\Usuario;

/**
 * Garantiza aislamiento estricto por propietario para los certificados personales en MinIO.
 */
class FirmaCertificadoUsuarioPolicy
{
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->hasPermission('firma_electronica.certificados.view');
    }

    public function create(Usuario $usuario): bool
    {
        return $usuario->hasPermission('firma_electronica.certificados.manage');
    }

    public function view(Usuario $usuario, FirmaElectronicaCertificadoUsuario $certificado): bool
    {
        return $this->esPropietario($usuario, $certificado)
            && $usuario->hasPermission('firma_electronica.certificados.view');
    }

    public function verify(Usuario $usuario, FirmaElectronicaCertificadoUsuario $certificado): bool
    {
        return $this->esPropietario($usuario, $certificado)
            && $usuario->hasPermission('firma_electronica.certificados.verify');
    }

    public function setDefault(Usuario $usuario, FirmaElectronicaCertificadoUsuario $certificado): bool
    {
        return $this->esPropietario($usuario, $certificado)
            && $usuario->hasPermission('firma_electronica.certificados.manage');
    }

    public function delete(Usuario $usuario, FirmaElectronicaCertificadoUsuario $certificado): bool
    {
        return $this->esPropietario($usuario, $certificado)
            && $usuario->hasPermission('firma_electronica.certificados.manage');
    }

    public function useForSigning(Usuario $usuario, FirmaElectronicaCertificadoUsuario $certificado): bool
    {
        return $this->esPropietario($usuario, $certificado)
            && $certificado->activo
            && $usuario->hasPermission('firma_electronica.sign');
    }

    private function esPropietario(Usuario $usuario, FirmaElectronicaCertificadoUsuario $certificado): bool
    {
        return (int) $certificado->usuario_id === (int) $usuario->id;
    }
}
