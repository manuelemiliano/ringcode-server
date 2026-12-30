<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Permission;
use App\Models\PuestoCargo;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class OrganigramaSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedTiposUnidad();
        $this->seedPuestosCargos();
        $this->seedPermisos();
        $this->seedConfiguracion();
    }

    private function seedConfiguracion(): void
    {
        ConfiguracionSistema::firstOrCreate(
            ['clave' => 'organigrama_asignaciones_en_vivo'],
            [
                'valor' => 'false',
                'tipo_dato' => 'boolean',
                'categoria' => 'Organigrama',
                'descripcion' => 'Modo de adscripciones del Organigrama: false = Estricto (exige documento de nombramiento PDF y versión borrador); true = Flexible (cambios de personal en vivo sobre la estructura vigente sin requerir nueva Acta).',
            ]
        );
        Cache::forget('global_site_config');
    }

    private function seedTiposUnidad(): void
    {
        $grupoTipoUnidad = Catalogo::firstOrCreate(
            ['catalogo' => 'TIPO_UNIDAD'],
            [
                'catalogo_id' => null,
                'etiqueta' => 'Tipos de Unidad Organizacional',
                'activo' => 'true',
                'orden' => 10,
                'valor' => 'organigrama',
            ]
        );

        $tipos = [
            ['catalogo' => 'TU_DIRECCION_GENERAL', 'etiqueta' => 'Dirección General', 'valor' => 'normal', 'orden' => 1],
            ['catalogo' => 'TU_DIRECCION', 'etiqueta' => 'Dirección', 'valor' => 'normal', 'orden' => 2],
            ['catalogo' => 'TU_SUBDIRECCION', 'etiqueta' => 'Subdirección', 'valor' => 'normal', 'orden' => 3],
            ['catalogo' => 'TU_COORDINACION', 'etiqueta' => 'Coordinación', 'valor' => 'normal', 'orden' => 4],
            ['catalogo' => 'TU_DEPARTAMENTO', 'etiqueta' => 'Departamento', 'valor' => 'normal', 'orden' => 5],
            ['catalogo' => 'TU_UNIDAD', 'etiqueta' => 'Unidad', 'valor' => 'normal', 'orden' => 6],
            ['catalogo' => 'TU_ASESORIA_STAFF', 'etiqueta' => 'Asesoría / Staff', 'valor' => 'staff', 'orden' => 7],
        ];

        foreach ($tipos as $tipo) {
            Catalogo::firstOrCreate(
                ['catalogo' => $tipo['catalogo']],
                [
                    'catalogo_id' => $grupoTipoUnidad->id,
                    'etiqueta' => $tipo['etiqueta'],
                    'valor' => $tipo['valor'],
                    'orden' => $tipo['orden'],
                    'activo' => 'true',
                ]
            );
        }

        Cache::forget('cat_slug_TIPO_UNIDAD');
        Cache::forget("cat_children_{$grupoTipoUnidad->id}");
    }

    private function seedPuestosCargos(): void
    {
        $puestos = [
            ['codigo' => 'DIR-GRAL', 'nombre' => 'Director(a) General', 'nivel_sugerido' => 1, 'descripcion' => 'Titular de la Dirección General o máxima autoridad administrativa.'],
            ['codigo' => 'DIR-AREA', 'nombre' => 'Director(a) de Área', 'nivel_sugerido' => 2, 'descripcion' => 'Responsable de una Dirección de Área.'],
            ['codigo' => 'SUBDIR', 'nombre' => 'Subdirector(a)', 'nivel_sugerido' => 3, 'descripcion' => 'Responsable de una Subdirección operativa o técnica.'],
            ['codigo' => 'COORD', 'nombre' => 'Coordinador(a)', 'nivel_sugerido' => 4, 'descripcion' => 'Responsable de coordinación de procesos o equipos.'],
            ['codigo' => 'JEFE-DEPTO', 'nombre' => 'Jefe(a) de Departamento', 'nivel_sugerido' => 5, 'descripcion' => 'Responsable de un Departamento.'],
            ['codigo' => 'JEFE-UNID', 'nombre' => 'Titular de Unidad', 'nivel_sugerido' => 5, 'descripcion' => 'Responsable de una Unidad administrativa o técnica.'],
            ['codigo' => 'ASESOR', 'nombre' => 'Asesor(a) / Staff', 'nivel_sugerido' => 2, 'descripcion' => 'Cargo de asesoría técnica, jurídica o estratégica de tipo staff.'],
            ['codigo' => 'ANALISTA', 'nombre' => 'Analista Especializado(a)', 'nivel_sugerido' => 6, 'descripcion' => 'Personal técnico o administrativo adscrito a un área.'],
        ];

        foreach ($puestos as $puesto) {
            PuestoCargo::firstOrCreate(
                ['codigo' => $puesto['codigo']],
                [
                    'nombre' => $puesto['nombre'],
                    'nivel_sugerido' => $puesto['nivel_sugerido'],
                    'descripcion' => $puesto['descripcion'],
                    'activo' => true,
                ]
            );
        }
    }

    private function seedPermisos(): void
    {
        $rolAdmin = Role::firstOrCreate(
            ['name' => 'Super Admin'],
            ['description' => 'Acceso total al sistema']
        );

        $permisos = [
            'organigrama.view' => ['name' => 'Ver Organigrama', 'desc' => 'Consultar el diagrama organizacional, versiones vigentes e históricas y descargar actas.'],
            'organigrama.mi_estructura.view' => ['name' => 'Ver Mi Organigrama (Solo lectura por alcance)', 'desc' => 'Visualizar únicamente la facción del organigrama correspondiente al área y subordinados del usuario, sin edición.'],
            'organigrama.edit' => ['name' => 'Editar Organigrama (Borrador)', 'desc' => 'Modificar la jerarquía, nodos y estructura organizacional en borrador.'],
            'organigrama.emit' => ['name' => 'Emitir Versión Definitiva de Organigrama', 'desc' => 'Oficializar un borrador como versión definitiva inmutable adjuntando el Acta PDF y verificando contraseña.'],
            'organigrama.areas.manage' => ['name' => 'Gestionar Dependencias, Áreas y Adscripciones', 'desc' => 'Administrar dependencias, áreas y asignación de usuarios con sus puestos/cargos.'],
            'organigrama.scope.all' => ['name' => 'Alcance Global en Estructura Organizacional', 'desc' => 'Permite consultar recursos de todas las áreas sin restricción de encapsulamiento jerárquico.'],
            'organigrama.catalogos.manage' => ['name' => 'Gestionar Catálogos Organizacionales', 'desc' => 'Administrar el catálogo de Tipos de Unidad y el catálogo de Puestos y Cargos.'],
        ];

        $ids = [];
        foreach ($permisos as $slug => $data) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $data['name'],
                'description' => $data['desc'],
                'module' => 'Organigrama',
                'auditable' => true,
            ]);
            $ids[] = $perm->id;
        }

        $rolAdmin->permissions()->syncWithoutDetaching($ids);
    }
}
