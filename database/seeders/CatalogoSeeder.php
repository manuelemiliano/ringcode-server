<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Catalogo;

class CatalogoSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Crear la Categoría Padre (El agrupador)
        // Usamos firstOrCreate para evitar duplicados si corres el seeder dos veces
        $grupoLostPass = Catalogo::firstOrCreate(
            ['catalogo' => 'SYS_LOST_PASSWORD'], // Buscamos por código único
            [
                'catalogo_id' => null, // Es raíz, no tiene padre
                'etiqueta' => 'Estatus Recuperación Contraseña',
                'activo' => 'true',
                'orden' => 1
            ]
        );

        // 2. Crear los Estatus (Hijos)
        
        // Estatus: PENDIENTE (El usuario pidió el link pero no lo ha usado)
        Catalogo::firstOrCreate(
            ['catalogo' => 'LP_PENDIENTE'], 
            [
                'catalogo_id' => $grupoLostPass->id, // Lo vinculamos al padre
                'etiqueta' => 'Pendiente',
                'activo' => 'true',
                'orden' => 1,
                'valor' => 'pending' // Valor auxiliar por si sirve en lógica
            ]
        );

        // Estatus: USADO (El usuario ya cambió su contraseña con este token)
        Catalogo::firstOrCreate(
            ['catalogo' => 'LP_USADO'], 
            [
                'catalogo_id' => $grupoLostPass->id,
                'etiqueta' => 'Usado',
                'activo' => 'true',
                'orden' => 2,
                'valor' => 'used'
            ]
        );

        // Estatus: EXPIRADO (El tiempo de validez pasó)
        Catalogo::firstOrCreate(
            ['catalogo' => 'LP_EXPIRADO'], 
            [
                'catalogo_id' => $grupoLostPass->id,
                'etiqueta' => 'Expirado',
                'activo' => 'true',
                'orden' => 3,
                'valor' => 'expired'
            ]
        );


        
        // 1. Agrupador
        $grupoEstatusUser = Catalogo::firstOrCreate(
            ['catalogo' => 'SYS_ESTATUS_USUARIO'],
            [
                'etiqueta' => 'Estatus de Usuario',
                'activo' => 'true'
            ]
        );

        // 2. Opción: Activo (Acceso Normal)
        Catalogo::firstOrCreate(
            ['catalogo' => 'USR_ACTIVO'],
            [
                'catalogo_id' => $grupoEstatusUser->id,
                'etiqueta' => 'Activo',
                'orden' => 1
            ]
        );

        // 3. Opción: Bloqueo Temporal (Por intentos fallidos)
        Catalogo::firstOrCreate(
            ['catalogo' => 'USR_BLOQUEO_TEMP'],
            [
                'catalogo_id' => $grupoEstatusUser->id,
                'etiqueta' => 'Bloqueado Temporalmente',
                'orden' => 2
            ]
        );

        // 4. Opción: Bloqueo Manual (Baja administrativa)
        Catalogo::firstOrCreate(
            ['catalogo' => 'USR_SUSPENDIDO'],
            [
                'catalogo_id' => $grupoEstatusUser->id,
                'etiqueta' => 'Suspendido Administrativamente',
                'orden' => 3
            ]
        );

        // Grupo: Estatus de Configuración
        $grupoConfig = Catalogo::firstOrCreate(
            ['catalogo' => 'SYS_ESTATUS_CONFIG'],
            ['etiqueta' => 'Estatus de Configuración', 'activo' => 'true']
        );

        // Opción: ACTIVO (El valor vigente)
        Catalogo::firstOrCreate(
            ['catalogo' => 'CFG_ACTIVO'],
            ['catalogo_id' => $grupoConfig->id, 'etiqueta' => 'Vigente/Activo', 'orden' => 1]
        );

        // Opción: HISTORICO (Valores pasados)
        Catalogo::firstOrCreate(
            ['catalogo' => 'CFG_HISTORICO'],
            ['catalogo_id' => $grupoConfig->id, 'etiqueta' => 'Histórico', 'orden' => 2]
        );

        // 1. Estatus de Documentos (Versiones)
        $grupoDocStatus = Catalogo::firstOrCreate(
            ['catalogo' => 'SYS_ESTATUS_DOC'],
            ['etiqueta' => 'Estatus de Documento', 'activo' => 'true']
        );

        Catalogo::firstOrCreate(['catalogo' => 'DOC_BORRADOR'], ['catalogo_id' => $grupoDocStatus->id, 'etiqueta' => 'Borrador', 'orden' => 1]);
        Catalogo::firstOrCreate(['catalogo' => 'DOC_PUBLICADO'], ['catalogo_id' => $grupoDocStatus->id, 'etiqueta' => 'Publicado (Vigente)', 'orden' => 2]);
        Catalogo::firstOrCreate(['catalogo' => 'DOC_OBSOLETO'], ['catalogo_id' => $grupoDocStatus->id, 'etiqueta' => 'Obsoleto / Histórico', 'orden' => 3]);

        // 2. Tipos de Documento
        $grupoDocType = Catalogo::firstOrCreate(
            ['catalogo' => 'SYS_TIPO_DOC'],
            ['etiqueta' => 'Tipo de Documento', 'activo' => 'true']
        );

        Catalogo::firstOrCreate(['catalogo' => 'DOC_LEGAL'], ['catalogo_id' => $grupoDocType->id, 'etiqueta' => 'Legal (Términos, Privacidad)', 'orden' => 1]);
        Catalogo::firstOrCreate(['catalogo' => 'DOC_AVISO'], ['catalogo_id' => $grupoDocType->id, 'etiqueta' => 'Aviso / Notificación', 'orden' => 2]);

    }
}