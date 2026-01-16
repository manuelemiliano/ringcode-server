<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Documento;
use App\Models\DocumentoVersion;
use App\Models\Role;
use App\Models\Catalogo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class LegalDocumentController extends Controller
{
    public function index()
    {
        return view('admin.legal.index',['pageTitle' => 'Documentos legales']);
    }

    /**
     * Genera una nueva versión (Borrador) basada en la última publicada
     */
    public function createVersion(Documento $legal)
    {
        // 1. Validar que no exista ya un borrador pendiente
        $ultima = $legal->ultimaVersion; // Sin paréntesis (Modelo)
        $idBorrador = Catalogo::where('catalogo', 'DOC_BORRADOR')->value('id');

        if ($ultima->cat_status == $idBorrador) {
            return redirect()->route('admin.legal.edit', $legal->id)
                             ->with('warning', 'Ya existe un borrador pendiente (v'.$ultima->version.'). Redirigiendo a edición.');
        }

        // 2. Calcular nueva versión
        // Lógica simple: Incrementamos en 0.1. (1.0 -> 1.1)
        $nuevaVersionNumero = number_format((float)$ultima->version + 0.1, 1);

        // 3. Clonar contenido
        DocumentoVersion::create([
            'documento_id' => $legal->id,
            'version' => $nuevaVersionNumero,
            'contenido' => $ultima->contenido, // Copiamos el contenido actual
            'cat_status' => $idBorrador,
            'fecha_publicacion' => null
        ]);

        // 4. Redirigir al editor
        return redirect()->route('admin.legal.edit', $legal->id)
                         ->with('success', "Nueva versión v$nuevaVersionNumero creada. Ya puedes editarla.");
    }

    public function update(Request $request, Documento $legal)
    {
        // ... validaciones ...
        $request->validate([
            'nombre' => 'required|max:255',
            // Asegúrate que este nombre coincida con el del HTML
            'cat_tipo_documento' => 'required|exists:catalogos,id', 
            'roles' => 'required|array|min:1',
            'contenido' => 'required|string',
        ]);
        
        DB::transaction(function () use ($request, $legal) {
            // 1. Actualizar Metadatos
            $legal->update([
                'nombre' => $request->nombre,
                'cat_tipo_documento' => $request->cat_tipo_documento,
                'obligatorio' => $request->has('obligatorio')
            ]);

            // 2. Sincronizar Roles
            $legal->roles()->sync($request->roles);

            // 3. Actualizar Contenido
            // CORRECCIÓN: Accedemos como propiedad para obtener el objeto y luego update()
            $legal->ultimaVersion->update([
                'contenido' => $request->contenido
            ]);
        });

        return redirect()->route('admin.legal.index')->with('success', 'Borrador actualizado correctamente.');
    }

    public function edit(Documento $legal)
    {
        // CORRECCIÓN: Quitar paréntesis '()' para obtener el Modelo, no la Relación
        $ultimaVersion = $legal->ultimaVersion; 

        // Validación de nulidad por si acaso (aunque siempre debería haber una)
        if (!$ultimaVersion) {
            return back()->with('error', 'Error de integridad: El documento no tiene versiones.');
        }

        $idBorrador = Catalogo::where('catalogo', 'DOC_BORRADOR')->value('id');

        if ($ultimaVersion->cat_status != $idBorrador) {
            return back()->with('warning', 'El documento ya está publicado. Para modificarlo, debes crear una nueva versión.');
        }

        return view('admin.legal.form', [
            'documento' => $legal,
            'version'   => $ultimaVersion,
            'roles'     => Role::all(),
            'tipos'     => Catalogo::getOpciones('SYS_TIPO_DOC'),
            'selectedRoles' => $legal->roles->pluck('id')->toArray(),
            'pageTitle' => 'Editar documento'
        ]);
    }

    public function publish(Documento $legal)
    {
        // CORRECCIÓN: Quitamos los paréntesis () para obtener el Modelo
        $versionBorrador = $legal->ultimaVersion; 

        // Validación de seguridad por si no existe
        if (!$versionBorrador) {
            return back()->with('error', 'No se encontró ninguna versión para este documento.');
        }

        $idBorrador = Catalogo::where('catalogo', 'DOC_BORRADOR')->value('id');

        if ($versionBorrador->cat_status != $idBorrador) {
            return back()->with('error', 'La última versión no es un borrador o ya fue publicada.');
        }

        DB::transaction(function () use ($legal, $versionBorrador) {
            $idPublicado = Catalogo::where('catalogo', 'DOC_PUBLICADO')->value('id');
            $idObsoleto = Catalogo::where('catalogo', 'DOC_OBSOLETO')->value('id');

            // 1. Buscar si hay una versión publicada ACTUALMENTE y volverla obsoleta
            // Nota: Aquí usamos versionActual sin paréntesis, eso está bien.
            $versionAnterior = $legal->versionActual; 
            
            if ($versionAnterior) {
                $versionAnterior->update(['cat_status' => $idObsoleto]);
            }

            // 2. Publicar el Borrador
            $versionBorrador->update([
                'cat_status' => $idPublicado,
                'fecha_publicacion' => now()
            ]);
        });

        return redirect()->route('admin.legal.index')
                         ->with('success', 'Documento publicado correctamente. Ahora es visible para los usuarios.');
    }

public function data(Request $request)
    {
        // Cargamos relaciones para el estatus compuesto
        $query = Documento::with(['tipo', 'roles', 'versionActual', 'ultimaVersion.estatus']);

        // 1. Búsqueda
        $search = $request->input('search') ?? $request->input('query');
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                  ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        // 2. ORDENAMIENTO ROBUSTO (Corrección del error)
        // Capturamos inputs considerando las variantes de KTDataTable
        $sortField = $request->input('sortField') ?? $request->input('sort.field');
        $sortOrder = $request->input('sortOrder') ?? $request->input('sort.order');

        // Validación estricta: Si es vacío o es el string "null", usar default
        if (empty($sortField) || $sortField === 'null') {
            $sortField = 'created_at';
        }
        
        if (empty($sortOrder) || $sortOrder === 'null') {
            $sortOrder = 'desc';
        }
        
        $query->orderBy($sortField, $sortOrder);
        
        // 3. Paginación
        $perPage = (int) ($request->input('pageSize') ?? 10);
        $docs = $query->paginate($perPage);

        // 4. Transformación (Lógica de Estatus Compuesto)
        $data = $docs->getCollection()->transform(function ($doc) {
            
            // Datos de la versión PUBLICADA (La que ven los usuarios)
            $publicada = $doc->versionActual;
            
            // Datos de la ÚLTIMA versión (Lo que trabaja el admin)
            $ultima = $doc->ultimaVersion;

            return [
                'id' => $doc->id,
                'nombre' => $doc->nombre,
                'slug' => $doc->slug,
                'tipo' => $doc->tipo?->etiqueta ?? 'N/A',
                
                // Datos combinados para el JS
                'v_publica' => $publicada ? $publicada->version : null,
                'v_ultima'  => $ultima ? $ultima->version : null,
                'status_ultimo' => $ultima ? $ultima->estatus->catalogo : null, // Ej: DOC_BORRADOR

                'roles_count' => $doc->roles->count(),
                'roles_names' => $doc->roles->pluck('name')->implode(', '),
                'obligatorio' => $doc->obligatorio,
                'actions' => 'view'
            ];
        });

        return response()->json([
            'data' => $data,
            'totalCount' => $docs->total(),
            'page' => $docs->currentPage(),
            'pageSize' => $docs->perPage(),
            'totalPages' => $docs->lastPage()
        ]);
    }
    
    public function create()
    {
        // Cargamos catálogos necesarios
        return view('admin.legal.form', [
            'documento' => new Documento(),
            'version' => new DocumentoVersion(), // Versión vacía para el editor
            'roles' => Role::all(),
            'tipos' => Catalogo::getOpciones('SYS_TIPO_DOC'),
            'selectedRoles' => [],
            'pageTitle' => 'Nuevo documento legal'
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'required|max:255',
            'slug' => 'required|unique:documentos,slug|alpha_dash',
            'cat_tipo_documento' => 'required|exists:catalogos,id',
            'roles' => 'required|array|min:1',
            'contenido' => 'required|string', // El Markdown
        ]);

        DB::transaction(function () use ($request) {
            // 1. Crear el Documento (La Carpeta)
            $doc = Documento::create([
                'nombre' => $request->nombre,
                'slug' => $request->slug,
                'cat_tipo_documento' => $request->cat_tipo_documento,
                'obligatorio' => $request->has('obligatorio')
            ]);

            // 2. Asignar Roles
            $doc->roles()->sync($request->roles);

            // 3. Crear la Versión 1.0 (Borrador)
            $estatusBorrador = Catalogo::where('catalogo', 'DOC_BORRADOR')->first()->id;
            
            DocumentoVersion::create([
                'documento_id' => $doc->id,
                'version' => '1.0',
                'contenido' => $request->contenido,
                'cat_status' => $estatusBorrador,
                'fecha_publicacion' => null
            ]);
        });

        return redirect()->route('admin.legal.index')->with('success', 'Documento creado. La versión 1.0 está en Borrador.');
    }

    /**
     * Muestra el documento renderizado (Markdown -> HTML)
     */
    public function show(Documento $legal)
    {
        // Obtenemos la última versión (sea borrador o publicada) para previsualizar
        $ultimaVersion = $legal->versiones()->latest()->first();
        
        $Parsedown = new \Parsedown();
        $htmlContent = $Parsedown->text($ultimaVersion->contenido);
        $pageTitle = 'Documento borrador';

        return view('admin.legal.show', compact('legal', 'ultimaVersion', 'htmlContent','pageTitle'));
    }

    // Nota: El método EDIT será más complejo (manejo de versiones), lo veremos en la siguiente interacción
    // si te parece bien, para no saturar este paso.
}