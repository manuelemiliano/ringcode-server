<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Database\Seeder;

class FirmaElectronicaPermissionsSeeder extends Seeder
{
    /**
     * Definición canónica de permisos del módulo Firma Electrónica.
     *
     * @return array<string, array{name: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            'firma_electronica.certificados.view' => [
                'name' => 'Ver Mis Certificados de Firma Electrónica',
                'description' => 'Acceder a "Mi Firma Electrónica" y consultar sus propios certificados .cer y su estado de vigencia.',
            ],
            'firma_electronica.certificados.manage' => [
                'name' => 'Gestionar Mis Certificados de Firma Electrónica',
                'description' => 'Cargar, actualizar alias, marcar como predeterminado y eliminar sus propios certificados .cer en MinIO.',
            ],
            'firma_electronica.certificados.verify' => [
                'name' => 'Verificar Certificados y Probar Llave Privada',
                'description' => 'Ejecutar verificación en vivo de vigencia, cadena CA, revocación OCSP/CRL y prueba efímera de llave .key sobre sus propios certificados.',
            ],
            'firma_electronica.sign' => [
                'name' => 'Ejecutar Firmas Electrónicas',
                'description' => 'Ejecutar firmas electrónicas y previsualizar certificados .cer en contextos autorizados.',
            ],
            'firma_electronica.verify' => [
                'name' => 'Verificar Firmas Electrónicas',
                'description' => 'Verificar la validez criptográfica de firmas electrónicas por UUID, hash o firma externa.',
            ],
            'firma_electronica.config.view' => [
                'name' => 'Ver Configuración de Firma Electrónica',
                'description' => 'Acceder al panel visual de configuración de Firma Electrónica (CA, OCSP/CRL, TSA, políticas y MinIO).',
            ],
            'firma_electronica.config.edit' => [
                'name' => 'Editar Configuración de Firma Electrónica',
                'description' => 'Modificar parámetros de Firma Electrónica, endpoints de CA/OCSP/CRL/TSA, políticas de identidad y bundles CA en MinIO.',
            ],
            'firma_electronica.config.test' => [
                'name' => 'Probar Conectividad de Firma Electrónica',
                'description' => 'Ejecutar pruebas de conectividad y diagnóstico contra endpoints de CA (OCSP/CRL), servidor TSA y almacenamiento MinIO.',
            ],
            'firma_electronica.registros.view' => [
                'name' => 'Ver Bitácora de Firmas Electrónicas',
                'description' => 'Consultar la bitácora administrativa de firmas electrónicas emitidas y verificar evidencias públicas.',
            ],
        ];
    }

    public function run(): void
    {
        $role = Role::firstOrCreate(
            ['name' => 'Super Admin'],
            ['description' => 'Acceso total al sistema']
        );

        $permissionIds = [];
        foreach (self::definitions() as $slug => $definition) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'module' => 'Firma Electrónica',
                    'auditable' => true,
                ]
            );

            $permissionIds[] = $permission->id;
        }

        $role->permissions()->syncWithoutDetaching($permissionIds);

        $administrator = Usuario::where('usuario', 'admin')->first() ?? Usuario::find(1);
        if ($administrator instanceof Usuario) {
            $administrator->roles()->syncWithoutDetaching([$role->id]);
        }

        $this->command->info('Permisos de Firma Electrónica sincronizados y asignados al rol Super Admin.');
    }
}
