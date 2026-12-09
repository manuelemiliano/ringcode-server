<?php

declare(strict_types=1);

namespace App\Services\Organigrama;

use App\Models\Area;
use App\Models\Catalogo;
use App\Models\Dependencia;
use App\Models\OrganigramaAsignacion;
use App\Models\OrganigramaNodo;
use App\Models\OrganigramaVersion;
use App\Models\PuestoCargo;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Motor de validación (dry-run) e importación de archivos Mermaid estándar
 * para construir Dependencias, Áreas, Puestos, Usuarios (con Rol) y Asignaciones
 * dentro de un borrador del Organigrama sin alterar versiones definitivas.
 *
 * @phpstan-type ParsedDependencia array{subgraph_id: string, codigo: string, siglas: string|null, nombre: string, line: int, existe?: bool}
 * @phpstan-type ParsedArea array{node_id: string, dependencia_codigo: string, codigo: string, siglas: string|null, nombre: string, nivel_jerarquico: int, tipo_unidad_clave: string, padre_node_id: string|null, area_padre_codigo: string|null, es_staff_link: bool, line: int, tipo_unidad_id?: int, tipo_unidad_etiqueta?: string|null, existe?: bool}
 * @phpstan-type ParsedPuesto array{codigo: string, nombre: string, nivel_sugerido: int, descripcion: string, line: int, existe?: bool}
 * @phpstan-type ParsedUsuario array{usuario: string, nombres: string, apellido_paterno: string, apellido_materno: string|null, correo: string, rol: string, line: int, role_id?: int|null, rol_existe?: bool, existe?: bool}
 * @phpstan-type ParsedRol array{nombre: string, descripcion: string, existe: bool, line: int}
 * @phpstan-type ParsedAsignacion array{area_codigo: string, usuario_ref: string, puesto_codigo: string, es_titular: bool, fecha_inicio: string, line: int}
 * @phpstan-type ImportIssue array{line: int, message: string, solution: string}
 */
class MermaidOrganigramaImportService
{
    public function __construct(
        private readonly OrganigramaService $organigramaService
    ) {
    }

    /**
     * Parsea y valida un documento Mermaid SIN modificar la base de datos (Dry-Run).
     *
     * @return array{
     *     valid: bool,
     *     errors: array<int, ImportIssue>,
     *     warnings: array<int, ImportIssue>,
     *     summary: array<string, int>,
     *     parsed: array{
     *         dependencias: array<int, ParsedDependencia>,
     *         areas: array<int, ParsedArea>,
     *         puestos: array<int, ParsedPuesto>,
     *         roles: array<int, ParsedRol>,
     *         usuarios: array<int, ParsedUsuario>,
     *         asignaciones: array<int, ParsedAsignacion>
     *     }
     * }
     */
    public function validar(string $contenido): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $contenido) ?: [];
        /** @var array<int, ImportIssue> $errors */
        $errors = [];
        /** @var array<int, ImportIssue> $warnings */
        $warnings = [];

        $hasHeader = false;
        $currentDepCode = null;

        /** @var array<string, ParsedDependencia> $dependencias */
        $dependencias = [];
        /** @var array<string, ParsedArea> $nodosPorId */
        $nodosPorId = [];
        /** @var array<string, string> $codigoAreaANodeId */
        $codigoAreaANodeId = [];
        /** @var array<int, array{from: string, to: string, staff: bool, line: int}> $edges */
        $edges = [];
        /** @var array<string, ParsedPuesto> $puestos */
        $puestos = [];
        /** @var array<string, ParsedRol> $rolesDeclarados */
        $rolesDeclarados = [];
        /** @var array<string, ParsedUsuario> $usuarios */
        $usuarios = [];
        /** @var array<int, ParsedAsignacion> $asignaciones */
        $asignaciones = [];

        foreach ($lines as $idx => $rawLine) {
            $lineNo = $idx + 1;
            $line = trim($rawLine);

            if ($line === '' || str_starts_with($line, '```')) {
                continue;
            }

            if (preg_match('/^(flowchart|graph)\s+(TD|TB|LR|RL|BT)\b/i', $line)) {
                $hasHeader = true;
                continue;
            }

            if (str_starts_with($line, '%%')) {
                $directiveBody = trim(substr($line, 2));

                if (preg_match('/^ROL\s*:\s*(.+)$/i', $directiveBody, $m)) {
                    $parts = array_map('trim', explode('|', $m[1]));
                    $rolNombre = $parts[0];
                    $rolDesc = $parts[1] ?? 'Rol creado desde importación Mermaid';
                    if ($rolNombre === '') {
                        $errors[] = $this->issue($lineNo, 'Directiva ROL sin nombre.', 'Especifica el nombre del rol: %% ROL: Nombre del Rol | Descripción opcional');
                        continue;
                    }
                    $rolesDeclarados[mb_strtolower($rolNombre)] = [
                        'nombre' => $rolNombre,
                        'descripcion' => $rolDesc,
                        'existe' => false,
                        'line' => $lineNo,
                    ];
                    continue;
                }

                if (preg_match('/^PUESTO\s*:\s*(.+)$/i', $directiveBody, $m)) {
                    $parts = array_map('trim', explode('|', $m[1]));
                    if (count($parts) < 3) {
                        $errors[] = $this->issue($lineNo, 'Directiva PUESTO incompleta.', 'Usa el formato exacto: %% PUESTO: CODIGO | Nombre | N1 | Descripción opcional');
                        continue;
                    }
                    $codigo = strtoupper($parts[0]);
                    $nombre = $parts[1];
                    $nivel = $this->parseNivel($parts[2]);
                    $descripcion = $parts[3] ?? '';

                    if ($codigo === '' || $nombre === '') {
                        $errors[] = $this->issue($lineNo, 'El código y nombre del puesto son obligatorios.', 'Completa los dos primeros segmentos separados por |: %% PUESTO: DIR-01 | Director(a) | N1');
                        continue;
                    }
                    if ($nivel === null) {
                        $errors[] = $this->issue($lineNo, "Nivel sugerido inválido en puesto '{$codigo}': '{$parts[2]}'.", 'Indica un nivel entre N1 y N20 (o 1 a 20). Ejemplo: N2');
                        continue;
                    }

                    $puestos[$codigo] = [
                        'codigo' => $codigo,
                        'nombre' => $nombre,
                        'nivel_sugerido' => $nivel,
                        'descripcion' => $descripcion,
                        'line' => $lineNo,
                    ];
                    continue;
                }

                if (preg_match('/^USUARIO\s*:\s*(.+)$/i', $directiveBody, $m)) {
                    $parts = array_map('trim', explode('|', $m[1]));
                    if (count($parts) < 6) {
                        $errors[] = $this->issue($lineNo, 'Directiva USUARIO incompleta.', 'Incluye los 6 campos separados por |: %% USUARIO: usuario | nombres | ap_paterno | ap_materno | correo@dominio.com | Rol');
                        continue;
                    }
                    $username = $parts[0];
                    $nombres = $parts[1];
                    $apPaterno = $parts[2];
                    $apMaterno = $parts[3];
                    $correo = strtolower($parts[4]);
                    $rolNombre = $parts[5];

                    if ($username === '' || $nombres === '' || $apPaterno === '' || ! filter_var($correo, FILTER_VALIDATE_EMAIL) || $rolNombre === '') {
                        $errors[] = $this->issue($lineNo, 'Datos inválidos en USUARIO.', 'Verifica que usuario, nombres, apellido paterno, correo válido (con @) y nombre de rol no estén vacíos.');
                        continue;
                    }

                    $usuarios[$correo] = [
                        'usuario' => $username,
                        'nombres' => $nombres,
                        'apellido_paterno' => $apPaterno,
                        'apellido_materno' => $apMaterno !== '' ? $apMaterno : null,
                        'correo' => $correo,
                        'rol' => $rolNombre,
                        'line' => $lineNo,
                    ];
                    continue;
                }

                if (preg_match('/^ASIGNACION\s*:\s*(.+)$/i', $directiveBody, $m)) {
                    $parts = array_map('trim', explode('|', $m[1]));
                    if (count($parts) < 4) {
                        $errors[] = $this->issue($lineNo, 'Directiva ASIGNACION incompleta.', 'Usa el formato: %% ASIGNACION: CODIGO_AREA | correo_o_usuario | CODIGO_PUESTO | titular|adscrito | YYYY-MM-DD');
                        continue;
                    }
                    $areaCodigo = strtoupper($parts[0]);
                    $usuarioRef = strtolower($parts[1]);
                    $puestoCodigo = strtoupper($parts[2]);
                    $rolArea = strtolower($parts[3]);
                    $fechaInicio = isset($parts[4]) && $parts[4] !== '' ? $parts[4] : now()->toDateString();

                    if (! in_array($rolArea, ['titular', 'adscrito'], true)) {
                        $errors[] = $this->issue($lineNo, "Rol de asignación inválido '{$parts[3]}'.", "Reemplaza '{$parts[3]}' por 'titular' o 'adscrito'.");
                        continue;
                    }
                    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio)) {
                        $errors[] = $this->issue($lineNo, "Fecha de inicio inválida '{$fechaInicio}'.", 'Usa formato ISO YYYY-MM-DD (ejemplo: 2026-01-15) o déjala vacía para usar la fecha actual.');
                        continue;
                    }

                    $asignaciones[] = [
                        'area_codigo' => $areaCodigo,
                        'usuario_ref' => $usuarioRef,
                        'puesto_codigo' => $puestoCodigo,
                        'es_titular' => $rolArea === 'titular',
                        'fecha_inicio' => $fechaInicio,
                        'line' => $lineNo,
                    ];
                    continue;
                }

                continue;
            }

            if (preg_match('/^subgraph\s+([A-Za-z0-9_]+)\s*\["([^"]+)"\]$/i', $line, $m)) {
                $parts = array_map('trim', explode('|', $m[2]));
                if (count($parts) >= 3) {
                    $depCodigo = strtoupper($parts[0]);
                    $depSiglas = $parts[1] !== '' ? $parts[1] : null;
                    $depNombre = $parts[2];
                } elseif (count($parts) === 2) {
                    $depCodigo = strtoupper($parts[0]);
                    $depSiglas = null;
                    $depNombre = $parts[1];
                } else {
                    $depCodigo = strtoupper($m[1]);
                    $depSiglas = null;
                    $depNombre = $parts[0];
                }

                $dependencias[$depCodigo] = [
                    'subgraph_id' => $m[1],
                    'codigo' => $depCodigo,
                    'siglas' => $depSiglas,
                    'nombre' => $depNombre,
                    'line' => $lineNo,
                ];
                $currentDepCode = $depCodigo;
                continue;
            }

            if (strtolower($line) === 'end') {
                $currentDepCode = null;
                continue;
            }

            if (preg_match('/^(classDef|class|style|linkStyle)\s+/i', $line)) {
                continue;
            }

            if (preg_match('/^([A-Za-z0-9_]+)\s*(-->|-\.->)\s*([A-Za-z0-9_]+)$/', $line, $m)) {
                $edges[] = [
                    'from' => $m[1],
                    'to' => $m[3],
                    'staff' => $m[2] === '-.->',
                    'line' => $lineNo,
                ];
                continue;
            }

            if (preg_match('/^([A-Za-z0-9_]+)\s*\["([^"]+)"\]$/', $line, $m)) {
                $nodeId = $m[1];
                $parts = array_map('trim', explode('|', $m[2]));

                if (count($parts) < 4) {
                    $errors[] = $this->issue($lineNo, "Nodo '{$nodeId}' incompleto.", "Completa los segmentos del nodo: {$nodeId}[\"CODIGO | SIGLAS | Nombre | N1 | CLAVE_TIPO_UNIDAD\"]");
                    continue;
                }

                if (count($parts) >= 5) {
                    $areaCodigo = strtoupper($parts[0]);
                    $areaSiglas = $parts[1] !== '' ? $parts[1] : null;
                    $areaNombre = $parts[2];
                    $nivel = $this->parseNivel($parts[3]);
                    $tipoClave = strtoupper($parts[4]);
                } else {
                    $areaCodigo = strtoupper($parts[0]);
                    $areaSiglas = null;
                    $areaNombre = $parts[1];
                    $nivel = $this->parseNivel($parts[2]);
                    $tipoClave = strtoupper($parts[3]);
                }

                if ($nivel === null) {
                    $errors[] = $this->issue($lineNo, "Nivel jerárquico inválido en nodo '{$nodeId}'.", 'Indica el nivel como N1, N2, N3... hasta N20.');
                    continue;
                }

                if (isset($nodosPorId[$nodeId])) {
                    $errors[] = $this->issue($lineNo, "El identificador de nodo '{$nodeId}' está duplicado.", "Cambia el ID '{$nodeId}' por un identificador único dentro del archivo Mermaid.");
                    continue;
                }

                if (isset($codigoAreaANodeId[$areaCodigo])) {
                    $errors[] = $this->issue($lineNo, "El código de área '{$areaCodigo}' está duplicado en el archivo.", "Asigna un código único a esta área (ej. {$areaCodigo}-2).");
                    continue;
                }

                if ($currentDepCode === null) {
                    $errors[] = $this->issue($lineNo, "El área '{$areaCodigo}' está fuera de un bloque subgraph de Dependencia.", 'Mueve esta línea dentro de un bloque subgraph DEP_ID["CODIGO | SIGLAS | Nombre"] ... end.');
                    continue;
                }

                $nodosPorId[$nodeId] = [
                    'node_id' => $nodeId,
                    'dependencia_codigo' => $currentDepCode,
                    'codigo' => $areaCodigo,
                    'siglas' => $areaSiglas,
                    'nombre' => $areaNombre,
                    'nivel_jerarquico' => $nivel,
                    'tipo_unidad_clave' => $tipoClave,
                    'padre_node_id' => null,
                    'area_padre_codigo' => null,
                    'es_staff_link' => false,
                    'line' => $lineNo,
                ];
                $codigoAreaANodeId[$areaCodigo] = $nodeId;
                continue;
            }

            $errors[] = $this->issue($lineNo, "Sintaxis no reconocida: '{$line}'.", 'Revisa que la línea siga el estándar (subgraph, nodo ID["..."], flecha A --> B o directiva %% PUESTO/USUARIO/ROL/ASIGNACION).');
        }

        if (! $hasHeader) {
            $errors[] = $this->issue(1, 'Falta el encabezado Mermaid obligatorio.', 'Agrega "flowchart TD" en la primera línea del archivo.');
        }

        if ($dependencias === [] || $nodosPorId === []) {
            $errors[] = $this->issue(1, 'Faltan dependencias o áreas en el archivo.', 'Declara al menos un bloque subgraph de Dependencia con un nodo de Área en su interior.');
        }

        foreach ($edges as $edge) {
            if (! isset($nodosPorId[$edge['from']])) {
                $errors[] = $this->issue($edge['line'], "El nodo origen '{$edge['from']}' no está definido.", "Declara el nodo {$edge['from']}[\"CODIGO | SIGLAS | Nombre | N1 | TIPO\"] antes o dentro de su subgraph.");
                continue;
            }
            if (! isset($nodosPorId[$edge['to']])) {
                $errors[] = $this->issue($edge['line'], "El nodo destino '{$edge['to']}' no está definido.", "Declara el nodo {$edge['to']}[\"CODIGO | SIGLAS | Nombre | N2 | TIPO\"] dentro de su subgraph.");
                continue;
            }
            if ($edge['from'] === $edge['to']) {
                $errors[] = $this->issue($edge['line'], "Un área no puede depender de sí misma ('{$edge['from']}').", "Elimina la conexión {$edge['from']} --> {$edge['to']} o conéctala a su jefe directo real.");
                continue;
            }
            if ($nodosPorId[$edge['to']]['padre_node_id'] !== null) {
                $errors[] = $this->issue($edge['line'], "El nodo '{$edge['to']}' tiene más de un área padre asignada.", "Deja una sola flecha apuntando hacia '{$edge['to']}'.");
                continue;
            }

            $nodosPorId[$edge['to']]['padre_node_id'] = $edge['from'];
            $nodosPorId[$edge['to']]['area_padre_codigo'] = $nodosPorId[$edge['from']]['codigo'];
            $nodosPorId[$edge['to']]['es_staff_link'] = $edge['staff'];
        }

        foreach ($nodosPorId as $nodeId => $node) {
            $visitados = [$nodeId];
            $cursor = $node['padre_node_id'];
            while ($cursor !== null && isset($nodosPorId[$cursor])) {
                if (in_array($cursor, $visitados, true)) {
                    $errors[] = $this->issue($node['line'], "Se detectó un ciclo jerárquico que involucra al nodo '{$nodeId}'.", 'Elimina la flecha que cierra el bucle para mantener una jerarquía en árbol válida.');
                    break;
                }
                $visitados[] = $cursor;
                $cursor = $nodosPorId[$cursor]['padre_node_id'];
            }
        }

        $tiposUnidadDb = $this->organigramaService->obtenerTiposUnidad(false)->keyBy(static fn (Catalogo $c): string => strtoupper((string) $c->catalogo));
        $clavesValidas = $tiposUnidadDb->keys()->implode(', ');
        foreach ($nodosPorId as $nodeId => $node) {
            $clave = $node['tipo_unidad_clave'];
            /** @var Catalogo|null $tipo */
            $tipo = $tiposUnidadDb->get($clave);
            if (! $tipo instanceof Catalogo) {
                $errors[] = $this->issue($node['line'], "Tipo de unidad '{$clave}' no existe en el catálogo TIPO_UNIDAD.", "Usa una clave válida ({$clavesValidas}) o regístrala primero en Administración → Catálogos → TIPO_UNIDAD.");
            } else {
                $nodosPorId[$nodeId]['tipo_unidad_id'] = $tipo->id;
                $nodosPorId[$nodeId]['tipo_unidad_etiqueta'] = $tipo->etiqueta;
                if ($node['es_staff_link'] && strtolower((string) $tipo->valor) !== 'staff') {
                    $warnings[] = $this->issue($node['line'], "El nodo '{$node['codigo']}' usa conector discontinuo (-.->) pero su tipo '{$clave}' no es staff.", 'Cambia el conector a --> o asigna el tipo TU_ASESORIA_STAFF si es una unidad de asesoría.');
                }
            }
        }

        $depsExistentes = Dependencia::query()->pluck('codigo')->map(static fn (mixed $c): string => strtoupper(is_scalar($c) ? (string) $c : ''))->flip();
        $depsNuevas = 0;
        foreach ($dependencias as $depKey => $dep) {
            $existe = $depsExistentes->has($dep['codigo']);
            $dependencias[$depKey]['existe'] = $existe;
            if ($existe) {
                $warnings[] = $this->issue($dep['line'], "Dependencia '{$dep['codigo']}' ya existe.", 'Se actualizarán sus datos con los valores del archivo.');
            } else {
                $depsNuevas++;
            }
        }

        $areasExistentes = Area::query()->pluck('codigo')->map(static fn (mixed $c): string => strtoupper(is_scalar($c) ? (string) $c : ''))->flip();
        $areasNuevas = 0;
        foreach ($nodosPorId as $nodeId => $node) {
            $existe = $areasExistentes->has($node['codigo']);
            $nodosPorId[$nodeId]['existe'] = $existe;
            if ($existe) {
                $warnings[] = $this->issue($node['line'], "Área '{$node['codigo']}' ya existe.", 'Se actualizará su nodo en el borrador sin afectar versiones definitivas.');
            } else {
                $areasNuevas++;
            }
        }

        $puestosExistentes = PuestoCargo::query()->pluck('codigo')->map(static fn (mixed $c): string => strtoupper(is_scalar($c) ? (string) $c : ''))->flip();
        $puestosNuevos = 0;
        foreach ($puestos as $puestoKey => $puesto) {
            $existe = $puestosExistentes->has($puesto['codigo']);
            $puestos[$puestoKey]['existe'] = $existe;
            if ($existe) {
                $warnings[] = $this->issue($puesto['line'], "Puesto '{$puesto['codigo']}' ya existe.", 'Se actualizará con los datos del archivo.');
            } else {
                $puestosNuevos++;
            }
        }

        // Verificar roles existentes y detectar roles nuevos a crear automáticamente
        $rolesDb = Role::query()->get()->keyBy(static fn (Role $r): string => mb_strtolower($r->name));
        foreach ($rolesDeclarados as $rk => $rd) {
            $rolesDeclarados[$rk]['existe'] = $rolesDb->has($rk);
        }

        $usuariosPorCorreo = Usuario::query()->pluck('correo')->map(static fn (mixed $c): string => strtolower(is_scalar($c) ? (string) $c : ''))->flip();
        $usuariosPorUsername = Usuario::query()->pluck('usuario')->map(static fn (mixed $u): string => strtolower(is_scalar($u) ? (string) $u : ''))->flip();
        $usuariosNuevos = 0;

        foreach ($usuarios as $usrKey => $usr) {
            $rolKey = mb_strtolower($usr['rol']);
            /** @var Role|null $role */
            $role = $rolesDb->get($rolKey);
            if ($role instanceof Role) {
                $usuarios[$usrKey]['role_id'] = $role->id;
                $usuarios[$usrKey]['rol_existe'] = true;
                if (! isset($rolesDeclarados[$rolKey])) {
                    $rolesDeclarados[$rolKey] = [
                        'nombre' => $role->name,
                        'descripcion' => (string) ($role->description ?? ''),
                        'existe' => true,
                        'line' => $usr['line'],
                    ];
                }
            } else {
                $usuarios[$usrKey]['role_id'] = null;
                $usuarios[$usrKey]['rol_existe'] = false;
                if (! isset($rolesDeclarados[$rolKey])) {
                    $rolesDeclarados[$rolKey] = [
                        'nombre' => $usr['rol'],
                        'descripcion' => 'Rol creado automáticamente vía importación Mermaid',
                        'existe' => false,
                        'line' => $usr['line'],
                    ];
                }
                $warnings[] = $this->issue(
                    $usr['line'],
                    "El rol '{$usr['rol']}' no existe aún en el sistema.",
                    'Se creará automáticamente al autorizar la importación (sin permisos iniciales; podrás configurar sus permisos en Administración → Roles).'
                );
            }

            $existe = $usuariosPorCorreo->has($usr['correo']) || $usuariosPorUsername->has(strtolower($usr['usuario']));
            $usuarios[$usrKey]['existe'] = $existe;
            if ($existe) {
                $warnings[] = $this->issue($usr['line'], "Usuario '{$usr['correo']}' ya existe.", 'Se reutilizará el usuario existente y se vinculará su rol sin duplicarlo.');
            } else {
                $usuariosNuevos++;
            }
        }

        $rolesNuevos = 0;
        foreach ($rolesDeclarados as $rd) {
            if (! $rd['existe']) {
                $rolesNuevos++;
            }
        }

        foreach ($asignaciones as $asig) {
            $areaOk = isset($codigoAreaANodeId[$asig['area_codigo']]) || $areasExistentes->has($asig['area_codigo']);
            if (! $areaOk) {
                $errors[] = $this->issue($asig['line'], "Asignación referencia un área inexistente: '{$asig['area_codigo']}'.", "Declara el nodo con código '{$asig['area_codigo']}' dentro de un subgraph o corrige el código en la directiva ASIGNACION.");
            }

            $puestoOk = isset($puestos[$asig['puesto_codigo']]) || $puestosExistentes->has($asig['puesto_codigo']);
            if (! $puestoOk) {
                $errors[] = $this->issue($asig['line'], "Asignación referencia un puesto inexistente: '{$asig['puesto_codigo']}'.", "Agrega la directiva %% PUESTO: {$asig['puesto_codigo']} | Nombre | N1 o usa un código de puesto existente.");
            }

            $ref = $asig['usuario_ref'];
            $userInFile = isset($usuarios[$ref]) || collect($usuarios)->contains(static fn (array $u): bool => strtolower($u['usuario']) === $ref);
            $userInDb = $usuariosPorCorreo->has($ref) || $usuariosPorUsername->has($ref);
            if (! $userInFile && ! $userInDb) {
                $errors[] = $this->issue($asig['line'], "Asignación referencia un usuario inexistente: '{$ref}'.", "Agrega la directiva %% USUARIO: ... | {$ref} | Rol o verifica que el correo/usuario ya exista en el sistema.");
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'warnings' => $warnings,
            'summary' => [
                'dependencias_total' => count($dependencias),
                'dependencias_nuevas' => $depsNuevas,
                'areas_total' => count($nodosPorId),
                'areas_nuevas' => $areasNuevas,
                'puestos_total' => count($puestos),
                'puestos_nuevos' => $puestosNuevos,
                'roles_total' => count($rolesDeclarados),
                'roles_nuevos' => $rolesNuevos,
                'usuarios_total' => count($usuarios),
                'usuarios_nuevos' => $usuariosNuevos,
                'asignaciones_total' => count($asignaciones),
                'errores' => count($errors),
                'advertencias' => count($warnings),
            ],
            'parsed' => [
                'dependencias' => array_values($dependencias),
                'areas' => array_values($nodosPorId),
                'puestos' => array_values($puestos),
                'roles' => array_values($rolesDeclarados),
                'usuarios' => array_values($usuarios),
                'asignaciones' => $asignaciones,
            ],
        ];
    }

    /**
     * Aplica una importación Mermaid previamente validada dentro de un borrador del organigrama.
     *
     * @return array{
     *     borrador: OrganigramaVersion,
     *     summary: array<string, int>,
     *     usuarios_creados: array<int, array{usuario: string, correo: string, rol: string}>
     * }
     */
    public function aplicar(string $contenido, Usuario $actor, ?string $password = null): array
    {
        $validacion = $this->validar($contenido);
        if (! $validacion['valid']) {
            throw ValidationException::withMessages([
                'mermaid' => ['El archivo Mermaid contiene errores de validación y no puede aplicarse.'],
            ]);
        }

        $passwordVerificado = false;
        if ($this->organigramaService->requierePasswordParaModificar()) {
            $this->organigramaService->verificarPassword($actor, $password, null, 'importacion_mermaid');
            $passwordVerificado = true;
        }

        $rawCatActivo = Catalogo::query()->where('catalogo', 'USR_ACTIVO')->value('id');
        $catActivoId = is_numeric($rawCatActivo) ? (int) $rawCatActivo : 0;
        if ($catActivoId <= 0) {
            throw ValidationException::withMessages([
                'mermaid' => ['No se encontró el estatus USR_ACTIVO en el catálogo del sistema para dar de alta usuarios.'],
            ]);
        }

        return DB::transaction(function () use ($validacion, $actor, $passwordVerificado, $catActivoId): array {
            $borrador = $this->organigramaService->obtenerOCrearBorradorActivo($actor);
            $parsed = $validacion['parsed'];

            /** @var array<string, Dependencia> $depsMap */
            $depsMap = [];
            foreach ($parsed['dependencias'] as $depData) {
                $dep = Dependencia::updateOrCreate(
                    ['codigo' => $depData['codigo']],
                    [
                        'siglas' => $depData['siglas'],
                        'nombre' => $depData['nombre'],
                        'activo' => true,
                    ]
                );
                $depsMap[$depData['codigo']] = $dep;
            }

            /** @var array<string, PuestoCargo> $puestosMap */
            $puestosMap = [];
            foreach ($parsed['puestos'] as $puestoData) {
                $puesto = PuestoCargo::updateOrCreate(
                    ['codigo' => $puestoData['codigo']],
                    [
                        'nombre' => $puestoData['nombre'],
                        'nivel_sugerido' => $puestoData['nivel_sugerido'],
                        'descripcion' => $puestoData['descripcion'] !== '' ? $puestoData['descripcion'] : null,
                        'activo' => true,
                    ]
                );
                $puestosMap[$puestoData['codigo']] = $puesto;
            }

            // 3. Roles del sistema (verifica si existe; si no existe, lo crea automáticamente)
            /** @var array<string, Role> $rolesMap */
            $rolesMap = Role::query()->get()->keyBy(static fn (Role $r): string => mb_strtolower($r->name))->all();
            foreach ($parsed['roles'] as $rolData) {
                $key = mb_strtolower($rolData['nombre']);
                if (! isset($rolesMap[$key])) {
                    $rolesMap[$key] = Role::create([
                        'name' => $rolData['nombre'],
                        'description' => $rolData['descripcion'] !== '' ? $rolData['descripcion'] : 'Rol creado automáticamente vía importación Mermaid',
                    ]);
                }
            }

            $usuariosCreados = [];
            /** @var array<string, Usuario> $usuariosMap */
            $usuariosMap = [];
            foreach ($parsed['usuarios'] as $usrData) {
                $correo = strtolower($usrData['correo']);
                $username = $usrData['usuario'];
                $rolKey = mb_strtolower($usrData['rol']);
                $roleId = $usrData['role_id'] ?? ($rolesMap[$rolKey]->id ?? 0);

                $usuario = Usuario::query()
                    ->whereRaw('LOWER(correo) = ?', [$correo])
                    ->orWhereRaw('LOWER(usuario) = ?', [strtolower($username)])
                    ->first();

                if (! $usuario instanceof Usuario) {
                    $usuario = Usuario::create([
                        'usuario' => $username,
                        'nombres' => $usrData['nombres'],
                        'apellido_paterno' => $usrData['apellido_paterno'],
                        'apellido_materno' => $usrData['apellido_materno'],
                        'correo' => $correo,
                        'password' => Hash::make(Str::random(24)),
                        'cat_status' => $catActivoId,
                        'must_change_password' => true,
                        'password_changed_at' => now(),
                    ]);
                    $usuariosCreados[] = [
                        'usuario' => $usuario->usuario,
                        'correo' => $usuario->correo,
                        'rol' => $usrData['rol'],
                    ];
                }

                if ($roleId > 0) {
                    $usuario->roles()->syncWithoutDetaching([$roleId]);
                }

                $usuariosMap[$correo] = $usuario;
                $usuariosMap[strtolower($usuario->usuario)] = $usuario;
            }

            /** @var array<string, Area> $areasMap */
            $areasMap = [];
            $existeDefinitiva = $this->organigramaService->existeVersionDefinitiva();

            foreach ($parsed['areas'] as $areaData) {
                $dep = $depsMap[$areaData['dependencia_codigo']];
                $tipoId = $areaData['tipo_unidad_id'] ?? 0;
                $nivel = $areaData['nivel_jerarquico'];

                $area = Area::query()->where('codigo', $areaData['codigo'])->first();
                if ($area instanceof Area) {
                    $payload = [
                        'dependencia_id' => $dep->id,
                        'tipo_unidad_id' => $tipoId,
                        'siglas' => $areaData['siglas'],
                        'nombre' => $areaData['nombre'],
                        'activo' => true,
                    ];
                    if (! $existeDefinitiva) {
                        $payload['nivel_jerarquico'] = $nivel;
                    }
                    $area->update($payload);
                } else {
                    $area = Area::create([
                        'dependencia_id' => $dep->id,
                        'area_padre_id' => null,
                        'tipo_unidad_id' => $tipoId,
                        'nivel_jerarquico' => $nivel,
                        'codigo' => $areaData['codigo'],
                        'siglas' => $areaData['siglas'],
                        'nombre' => $areaData['nombre'],
                        'activo' => true,
                    ]);
                }

                $areasMap[$areaData['codigo']] = $area;
            }

            $orden = 1;
            foreach ($parsed['areas'] as $areaData) {
                $area = $areasMap[$areaData['codigo']];
                $padreCodigo = $areaData['area_padre_codigo'];
                $padreId = $padreCodigo !== null && isset($areasMap[$padreCodigo]) ? $areasMap[$padreCodigo]->id : null;
                $tipoId = $areaData['tipo_unidad_id'] ?? $area->tipo_unidad_id;
                $nivel = $areaData['nivel_jerarquico'];

                if (! $existeDefinitiva) {
                    $area->update([
                        'area_padre_id' => $padreId,
                        'nivel_jerarquico' => $nivel,
                    ]);
                }

                OrganigramaNodo::updateOrCreate(
                    [
                        'organigrama_version_id' => $borrador->id,
                        'area_id' => $area->id,
                    ],
                    [
                        'area_padre_id' => $padreId,
                        'nivel_jerarquico' => $nivel,
                        'tipo_unidad_id' => $tipoId,
                        'orden' => $orden++,
                    ]
                );
            }

            foreach ($parsed['asignaciones'] as $asigData) {
                $areaCodigo = $asigData['area_codigo'];
                $puestoCodigo = $asigData['puesto_codigo'];
                $usuarioRef = strtolower($asigData['usuario_ref']);
                $esTitular = $asigData['es_titular'];
                $fechaInicio = $asigData['fecha_inicio'];

                $area = $areasMap[$areaCodigo] ?? Area::query()->where('codigo', $areaCodigo)->firstOrFail();
                $puesto = $puestosMap[$puestoCodigo] ?? PuestoCargo::query()->where('codigo', $puestoCodigo)->firstOrFail();
                $usuario = $usuariosMap[$usuarioRef]
                    ?? Usuario::query()
                        ->whereRaw('LOWER(correo) = ?', [$usuarioRef])
                        ->orWhereRaw('LOWER(usuario) = ?', [$usuarioRef])
                        ->firstOrFail();

                if ($esTitular) {
                    OrganigramaAsignacion::query()
                        ->where('organigrama_version_id', $borrador->id)
                        ->where('area_id', $area->id)
                        ->where('usuario_id', '!=', $usuario->id)
                        ->where('es_titular', true)
                        ->where('activo', true)
                        ->update([
                            'activo' => false,
                            'fecha_fin' => now()->toDateString(),
                        ]);
                }

                $existente = OrganigramaAsignacion::query()
                    ->where('organigrama_version_id', $borrador->id)
                    ->where('area_id', $area->id)
                    ->where('usuario_id', $usuario->id)
                    ->where('activo', true)
                    ->first();

                if ($existente instanceof OrganigramaAsignacion) {
                    $existente->update([
                        'puesto_cargo_id' => $puesto->id,
                        'es_titular' => $esTitular,
                        'fecha_inicio' => $fechaInicio,
                    ]);
                } else {
                    OrganigramaAsignacion::create([
                        'organigrama_version_id' => $borrador->id,
                        'area_id' => $area->id,
                        'usuario_id' => $usuario->id,
                        'puesto_cargo_id' => $puesto->id,
                        'es_titular' => $esTitular,
                        'fecha_inicio' => $fechaInicio,
                        'activo' => true,
                    ]);
                }
            }

            $this->organigramaService->registrarAuditoria(
                accion: 'importacion_mermaid',
                actor: $actor,
                version: $borrador,
                entidadTipo: OrganigramaVersion::class,
                entidadId: $borrador->id,
                passwordVerificado: $passwordVerificado,
                datosNuevos: $validacion['summary'],
                observaciones: "Importación Mermaid aplicada al borrador v{$borrador->numero_version}."
            );

            $this->organigramaService->limpiarCacheSubarboles($borrador->id);

            return [
                'borrador' => $borrador,
                'summary' => $validacion['summary'],
                'usuarios_creados' => $usuariosCreados,
            ];
        });
    }

    /**
     * Genera la plantilla estándar .mmd lista para descargar o probar.
     */
    public function plantillaEjemplo(): string
    {
        return <<<'MMD'
flowchart TD
    %% ==========================================================
    %% PLANTILLA ESTÁNDAR MERMAID PARA IMPORTACIÓN DE ORGANIGRAMA
    %% ==========================================================

    %% 1. PUESTOS Y CARGOS (Formato -> %% PUESTO: CODIGO | Nombre | N1 | Descripción opcional)
    %% PUESTO: DIR-GRAL | Director(a) General | N1 | Titular de la Dirección General
    %% PUESTO: DIR-AREA | Director(a) de Área | N2 | Responsable de Dirección de Área
    %% PUESTO: JEFE-DEPTO | Jefe(a) de Departamento | N3 | Responsable de Departamento
    %% PUESTO: ASESOR | Asesor(a) Jurídico(a) | N2 | Asesoría técnica de tipo Staff

    %% 2. USUARIOS (Formato -> %% USUARIO: usuario | nombres | ap_paterno | ap_materno | correo | Rol)
    %% USUARIO: ana.garcia | Ana | García | López | ana.garcia@ejemplo.com | Super Admin
    %% USUARIO: carlos.ruiz | Carlos | Ruiz | Díaz | carlos.ruiz@ejemplo.com | Super Admin

    %% 3. DEPENDENCIAS (subgraph) Y ÁREAS (nodos)
    %% Nodo: NODE_ID["CODIGO | SIGLAS | Nombre | N1 | CLAVE_TIPO_UNIDAD"]
    subgraph DEP_CENTRAL["DEP-01 | DC | Dependencia Central"]
        DG["DG-01 | DG | Dirección General | N1 | TU_DIRECCION_GENERAL"]
        STAFF_JUR["AJ-01 | AJ | Asesoría Jurídica | N2 | TU_ASESORIA_STAFF"]
        DIR_TI["DTI-01 | DTI | Dirección de Tecnologías | N2 | TU_DIRECCION"]
        DEPTO_DEV["DEV-01 | DEV | Departamento de Desarrollo | N3 | TU_DEPARTAMENTO"]
    end

    %% 4. RELACIONES JERÁRQUICAS (--> normal | -.-> Staff / Asesoría)
    DG --> DIR_TI
    DG -.-> STAFF_JUR
    DIR_TI --> DEPTO_DEV

    %% 5. ASIGNACIONES (Formato -> %% ASIGNACION: CODIGO_AREA | correo | CODIGO_PUESTO | titular|adscrito | YYYY-MM-DD)
    %% ASIGNACION: DG-01 | ana.garcia@ejemplo.com | DIR-GRAL | titular | 2026-01-01
    %% ASIGNACION: DTI-01 | carlos.ruiz@ejemplo.com | DIR-AREA | titular | 2026-01-01
MMD;
    }

    /**
     * Genera el prompt dinámico para copiar y pegar en cualquier IA, incluyendo los catálogos y roles reales del sistema.
     */
    public function generarPromptParaIa(): string
    {
        $tipos = $this->organigramaService->obtenerTiposUnidad(true)
            ->map(static fn (Catalogo $t): string => "- {$t->catalogo} ({$t->etiqueta}, comportamiento: " . ($t->valor ?: 'normal') . ')')
            ->implode("\n");

        $roles = Role::query()->orderBy('name')->get(['name'])
            ->map(static fn (Role $r): string => "- {$r->name}")
            ->implode("\n");

        return <<<PROMPT
Actúa como arquitecto organizacional. Genera ÚNICAMENTE un bloque de código Mermaid (`flowchart TD`) siguiendo ESTRICTAMENTE el siguiente estándar para importación directa al sistema de Organigrama. No agregues texto fuera del bloque de código.

### REGLAS DEL ESTÁNDAR
1. Encabezado obligatorio en la primera línea: `flowchart TD`
2. Puestos y cargos (en comentarios `%%`):
   `%% PUESTO: CODIGO | Nombre del puesto | N{nivel_sugerido} | Descripción breve`
3. Roles de usuario del sistema (en comentarios `%%`):
   `%% ROL: Nombre del Rol | Descripción breve del rol`
   - El sistema verificará automáticamente si cada rol ya existe (para reutilizarlo) o lo creará si no existe.
   - NO asignes `Super Admin` a usuarios operativos salvo que se indique explícitamente; reutiliza un rol existente o declara el rol apropiado con `%% ROL:`.
4. Usuarios del sistema (en comentarios `%%`; si no existen se darán de alta con el rol indicado):
   `%% USUARIO: username | Nombres | Apellido Paterno | Apellido Materno | correo@dominio.com | NombreDelRol`
5. Dependencias mediante `subgraph`:
   `subgraph ID_DEP["CODIGO_DEP | SIGLAS | Nombre de la Dependencia"]`
   ... nodos de esa dependencia ...
   `end`
6. Áreas / Unidades (siempre dentro de su `subgraph`):
   `ID_NODO["CODIGO_AREA | SIGLAS | Nombre del Área | N{nivel_jerarquico} | CLAVE_TIPO_UNIDAD"]`
   - Se permiten saltos de nivel (ejemplo: un nodo N3 conectado directo a un nodo N1).
7. Conexiones jerárquicas (un solo padre por nodo, sin ciclos):
   - Línea jerárquica normal: `ID_PADRE --> ID_HIJO`
   - Unidad Staff / Asesoría: `ID_PADRE -.-> ID_STAFF`
8. Asignaciones de usuarios a áreas y puestos (en comentarios `%%`):
   `%% ASIGNACION: CODIGO_AREA | correo@dominio.com | CODIGO_PUESTO | titular | YYYY-MM-DD`
   (usa `titular` o `adscrito`).

### CLAVES VÁLIDAS DE TIPO_UNIDAD EN ESTE SISTEMA
{$tipos}

### ROLES ACTUALMENTE REGISTRADOS EN EL SISTEMA (reutilízalos o crea nuevos con `%% ROL:`)
{$roles}

### DATOS DE MI ORGANIZACIÓN A CONVERTIR:
[PEGA AQUÍ TU ESTRUCTURA, LISTA DE ÁREAS, PUESTOS, ROLES Y PERSONAL]
PROMPT;
    }

    /**
     * Exporta una versión del organigrama (o una facción filtrada por $areaIdsPermitidos)
     * a formato Markdown (.md) con bloque Mermaid estándar 100% compatible con el motor de importación.
     *
     * @param  array<int, int>|null  $areaIdsPermitidos
     */
    public function exportarMermaidMarkdown(
        OrganigramaVersion $version,
        ?int $dependenciaId = null,
        ?array $areaIdsPermitidos = null
    ): string {
        $nodosQuery = $version->nodos()
            ->with(['area.dependencia', 'tipoUnidad'])
            ->orderBy('nivel_jerarquico')
            ->orderBy('orden')
            ->orderBy('id');

        $nodos = $nodosQuery->get();
        if ($dependenciaId !== null) {
            $nodos = $nodos->filter(static fn (OrganigramaNodo $n): bool => $n->area !== null && $n->area->dependencia_id === $dependenciaId)->values();
        }
        if ($areaIdsPermitidos !== null) {
            $nodos = $nodos->filter(static fn (OrganigramaNodo $n): bool => in_array($n->area_id, $areaIdsPermitidos, true))->values();
        }

        $areaIds = $nodos->pluck('area_id')->all();

        $asignaciones = OrganigramaAsignacion::query()
            ->with(['usuario.roles', 'puestoCargo', 'area'])
            ->where('organigrama_version_id', $version->id)
            ->where('activo', true)
            ->when($areaIds !== [], static fn ($q) => $q->whereIn('area_id', $areaIds))
            ->orderByDesc('es_titular')
            ->orderBy('area_id')
            ->get();

        // Roles únicos presentes en los usuarios asignados
        $rolesLines = [];
        $rolesSeen = [];
        foreach ($asignaciones as $asig) {
            $rol = $asig->usuario?->roles->first();
            if ($rol instanceof Role && ! isset($rolesSeen[$rol->id])) {
                $rolesSeen[$rol->id] = true;
                $desc = $this->sanitizePipe((string) ($rol->description ?? 'Rol del sistema'));
                $rolesLines[] = "    %% ROL: {$this->sanitizePipe($rol->name)} | {$desc}";
            }
        }

        // Puestos únicos
        $puestosLines = [];
        $puestosSeen = [];
        foreach ($asignaciones as $asig) {
            $puesto = $asig->puestoCargo;
            if ($puesto instanceof PuestoCargo && ! isset($puestosSeen[$puesto->id])) {
                $puestosSeen[$puesto->id] = true;
                $desc = $this->sanitizePipe((string) ($puesto->descripcion ?? ''));
                $puestosLines[] = "    %% PUESTO: {$this->sanitizePipe($puesto->codigo)} | {$this->sanitizePipe($puesto->nombre)} | N{$puesto->nivel_sugerido}"
                    . ($desc !== '' ? " | {$desc}" : '');
            }
        }

        // Dependencias y nodos agrupados por dependencia
        $nodosPorDep = $nodos->groupBy(static fn (OrganigramaNodo $n): int => $n->area->dependencia_id ?? 0);
        $areaIdToNodeId = [];
        $subgraphsBlocks = [];

        foreach ($nodosPorDep as $depId => $grupoNodos) {
            /** @var OrganigramaNodo|null $primero */
            $primero = $grupoNodos->first();
            $dep = $primero?->area?->dependencia;
            if (! $dep instanceof Dependencia) {
                continue;
            }

            $depSubId = 'DEP_' . preg_replace('/[^A-Za-z0-9_]/', '_', $dep->codigo);
            $depLabel = $this->sanitizePipe($dep->codigo)
                . ' | ' . $this->sanitizePipe((string) ($dep->siglas ?? ''))
                . ' | ' . $this->sanitizePipe($dep->nombre);

            $block = ["    subgraph {$depSubId}[\"{$depLabel}\"]"];
            foreach ($grupoNodos as $nodo) {
                $area = $nodo->area;
                $tipo = $nodo->tipoUnidad;
                if (! $area instanceof Area || ! $tipo instanceof Catalogo) {
                    continue;
                }
                $nodeId = 'A_' . $area->id;
                $areaIdToNodeId[$area->id] = $nodeId;
                $nodeLabel = $this->sanitizePipe($area->codigo)
                    . ' | ' . $this->sanitizePipe((string) ($area->siglas ?? ''))
                    . ' | ' . $this->sanitizePipe($area->nombre)
                    . " | N{$nodo->nivel_jerarquico} | " . $this->sanitizePipe((string) $tipo->catalogo);
                $block[] = "        {$nodeId}[\"{$nodeLabel}\"]";
            }
            $block[] = '    end';
            $subgraphsBlocks[] = implode("\n", $block);
        }

        // Relaciones jerárquicas
        $edgesLines = [];
        foreach ($nodos as $nodo) {
            if ($nodo->area_padre_id !== null && isset($areaIdToNodeId[$nodo->area_padre_id], $areaIdToNodeId[$nodo->area_id])) {
                $from = $areaIdToNodeId[$nodo->area_padre_id];
                $to = $areaIdToNodeId[$nodo->area_id];
                $esStaff = strtolower((string) ($nodo->tipoUnidad->valor ?? 'normal')) === 'staff';
                $arrow = $esStaff ? '-.->' : '-->';
                $edgesLines[] = "    {$from} {$arrow} {$to}";
            }
        }

        // Usuarios y asignaciones
        $usuariosLines = [];
        $usuariosSeen = [];
        $asigLines = [];
        foreach ($asignaciones as $asig) {
            $usr = $asig->usuario;
            $area = $asig->area;
            $puesto = $asig->puestoCargo;
            if (! $usr instanceof Usuario || ! $area instanceof Area || ! $puesto instanceof PuestoCargo) {
                continue;
            }

            if (! isset($usuariosSeen[$usr->id])) {
                $usuariosSeen[$usr->id] = true;
                $rolNombre = $usr->roles->first()->name ?? 'Usuario';
                $usuariosLines[] = sprintf(
                    '    %%%% USUARIO: %s | %s | %s | %s | %s | %s',
                    $this->sanitizePipe($usr->usuario),
                    $this->sanitizePipe($usr->nombres),
                    $this->sanitizePipe($usr->apellido_paterno),
                    $this->sanitizePipe((string) ($usr->apellido_materno ?? '')),
                    $this->sanitizePipe($usr->correo),
                    $this->sanitizePipe($rolNombre)
                );
            }

            $rolArea = $asig->es_titular ? 'titular' : 'adscrito';
            $fechaInicio = $asig->fecha_inicio?->format('Y-m-d') ?? now()->toDateString();
            $asigLines[] = sprintf(
                '    %%%% ASIGNACION: %s | %s | %s | %s | %s',
                $this->sanitizePipe($area->codigo),
                $this->sanitizePipe($usr->correo),
                $this->sanitizePipe($puesto->codigo),
                $rolArea,
                $fechaInicio
            );
        }

        $sections = [
            "# Organigrama v{$version->numero_version} ({$version->estado})",
            '',
            'Exportado el ' . now()->format('Y-m-d H:i') . '. Puedes editar el bloque `mermaid` y volverlo a subir en **Organigrama → Importación** para aplicar correcciones en borrador.',
            '',
            '```mermaid',
            'flowchart TD',
        ];

        if ($rolesLines !== []) {
            $sections[] = '    %% ROLES DEL SISTEMA';
            $sections = array_merge($sections, $rolesLines, ['']);
        }
        if ($puestosLines !== []) {
            $sections[] = '    %% PUESTOS Y CARGOS';
            $sections = array_merge($sections, $puestosLines, ['']);
        }
        if ($subgraphsBlocks !== []) {
            $sections[] = '    %% DEPENDENCIAS Y ÁREAS';
            $sections[] = implode("\n\n", $subgraphsBlocks);
            $sections[] = '';
        }
        if ($edgesLines !== []) {
            $sections[] = '    %% RELACIONES JERÁRQUICAS';
            $sections = array_merge($sections, $edgesLines, ['']);
        }
        if ($usuariosLines !== []) {
            $sections[] = '    %% USUARIOS';
            $sections = array_merge($sections, $usuariosLines, ['']);
        }
        if ($asigLines !== []) {
            $sections[] = '    %% ASIGNACIONES';
            $sections = array_merge($sections, $asigLines);
        }

        $sections[] = '```';
        $sections[] = '';

        return implode("\n", $sections);
    }

    private function sanitizePipe(string $value): string
    {
        return trim(str_replace(['|', '"', "\r", "\n"], ['-', "'", ' ', ' '], $value));
    }

    /**
     * @return ImportIssue
     */
    private function issue(int $line, string $message, string $solution): array
    {
        return [
            'line' => $line,
            'message' => $message,
            'solution' => $solution,
        ];
    }

    private function parseNivel(string $raw): ?int
    {
        $clean = strtoupper(trim($raw));
        if (str_starts_with($clean, 'N')) {
            $clean = substr($clean, 1);
        }
        if (! ctype_digit($clean)) {
            return null;
        }
        $nivel = (int) $clean;

        return ($nivel >= 1 && $nivel <= 20) ? $nivel : null;
    }
}
