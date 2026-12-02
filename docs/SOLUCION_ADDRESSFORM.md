# Solución Completa: Paquete `activemediacdmx/addressform` para Framedev

Este documento concentra toda la solución creada para agregar búsqueda automática por **código postal SEPOMEX** y gestión de **múltiples direcciones por usuario (`1:N` con dirección principal)** mediante un paquete Composer reutilizable en **Framedev**.

---

## 1. Repositorio del paquete Composer

El paquete completo ya se encuentra **publicado en GitHub** y listo para instalarse en cualquier proyecto Framedev mediante Composer:

- **Repositorio GitHub:** https://github.com/activemediacdmx/addressform
- **URL VCS (HTTPS):** `https://github.com/activemediacdmx/addressform.git`
- **URL SSH:** `git@github.com:activemediacdmx/addressform.git`
- **Rama publicada:** `main` (commit `08da1ac`, soporte multi-origen polimórfico `origen` + `origen_id`, `LICENSE` MIT y todos los datos SEPOMEX)
- **Copia local:** `/var/www/addressform`
- **Nombre Composer:** `activemediacdmx/addressform`
- **Namespace PSR-4:** `AddressForm\` y `AddressForm\Database\Seeders\`
- **ServiceProvider (auto-discovery):** `AddressForm\AddressFormServiceProvider`
- **Compatibilidad:** PHP `^8.4`, Laravel `^12.0|^13.0` (Framedev12 / Framedev13)

---

## 2. Inventario completo de archivos del paquete (`/var/www/addressform`)

### Manifiesto, configuración y pruebas
- `composer.json` — Manifiesto Composer con *auto-discovery* de `AddressFormServiceProvider`.
- `config/addressform.php` — Configuración (`user_model`, `default_origen`, `origenes`, `routes`, `user_menu`, `layout`, `data_path`).
- `README.md` — Guía de instalación y uso del paquete.
- `phpunit.xml` — Configuración de pruebas unitarias.
- `tests/Unit/AddressFormLogicTest.php` — Pruebas unitarias (6 tests, 24 aserciones aprobadas).
- `.gitignore` — Exclusiones de Git.

### Base de datos (`database/`)
- **Migraciones (`database/migrations/`):**
  1. `2026_03_09_000001_create_cat_tipo_asenta_table.php`
  2. `2026_03_09_000002_create_cat_zona_table.php`
  3. `2026_03_09_000003_create_cat_estado_table.php`
  4. `2026_03_09_000004_create_cat_mnpio_table.php`
  5. `2026_03_09_000005_create_cat_ciudad_table.php`
  6. `2026_03_09_000006_create_asentamiento_table.php`
  7. `2026_03_09_000007_create_direcciones_table.php` — Relación polimórfica `1:N` por (`origen`, `origen_id`) con índices compuestos (sin FK rígida hacia `usuarios`), más `etiqueta` y `es_principal`.
- **Seeder (`database/seeders/`):**
  - `CodigosPostalesSeeder.php` — Carga los 6 catálogos respetando el orden de llaves foráneas; intenta `LOAD DATA LOCAL INFILE` en MySQL/MariaDB (detectando `LF`/`CRLF` y manejando `NULLIF`) y hace *fallback* automático a inserción por lotes (`fgetcsv` + `insert`) si `LOCAL INFILE` no está habilitado o se usa otro motor.
- **Datos SEPOMEX (`database/data/`):**
  - `cat_tipo_asenta.csv` (24 registros)
  - `cat_zona.csv` (3 registros)
  - `cat_estado.csv` (32 registros)
  - `cat_mnpio.csv` (2,478 registros)
  - `cat_ciudad.csv` (672 registros)
  - `asentamiento.csv` (157,813 registros)

### Código fuente (`src/`)
- `src/AddressFormServiceProvider.php` — Registra servicios, migraciones, vistas, componente `<x-addressform::formulario />`, rutas, comando `addressform:seed`, assets publicables y entrada opcional en `UserMenuRegistry` de Framedev.
- **Consola:**
  - `src/Console/SembrarCodigosPostalesCommand.php` (`php artisan addressform:seed [--fresh] [--path=] [--chunk=1000] [--method=auto|infile|insert]`).
- **Modelos (`src/Models/`):**
  - `CatTipoAsenta.php`, `CatZona.php`, `CatEstado.php`, `CatMnpio.php`, `CatCiudad.php`
  - `Asentamiento.php` (incluye accesor `codigo_postal` con relleno a 5 dígitos, `scopePorCodigoPostal` y `toFormularioArray()`).
  - `Direccion.php` (relación polimórfica `propietario()` por `origen`/`origen_id` y `asentamiento()`, scopes `deOrigen()`, `dePropietario()`, `deUsuario()` y `conCatalogos()`, y accesor `direccion_completa` formado automáticamente desde el directorio SEPOMEX).
- **Trait (`src/Traits/`):**
  - `TieneDirecciones.php` — Trait reutilizable para agregar `$modelo->direcciones()` (`MorphMany`), `$modelo->direccionPrincipal()` (`MorphOne`) y borrado en cascada Eloquent a cualquier modelo (`Usuario`, `Cliente`, `Proveedor`, etc.).
- **Contratos y Servicios (`src/Contracts/`, `src/Services/`):**
  - `CodigoPostalServiceInterface.php` / `CodigoPostalService.php`
  - `DireccionServiceInterface.php` / `DireccionService.php` (garantiza relación `1:N`, unicidad de `es_principal` por usuario y promoción automática al eliminar la dirección principal).
- **HTTP (`src/Http/`):**
  - `Requests/GuardarDireccionRequest.php`
  - `Controllers/CodigoPostalController.php` (`GET /direcciones/buscar-cp/{codigo}`)
  - `Controllers/DireccionController.php` (CRUD completo en `/direcciones`, soporta HTML y JSON)

### Rutas, vistas y JavaScript (`routes/`, `resources/`)
- `routes/addressform.php` — Rutas CRUD `/direcciones` y consulta JSON `/direcciones/buscar-cp/{codigo}`.
- `resources/js/addressform.js` — Autocompletado en JavaScript puro (sin Vite): al capturar 5 dígitos consulta `/direcciones/buscar-cp/{cp}`, llena Estado, Municipio/Alcaldía, Ciudad, Tipo de asentamiento, Zona, puebla el selector de Colonia/Asentamiento y actualiza en vivo la vista previa de `direccion_completa`.
- `resources/views/components/formulario.blade.php` — Componente reutilizable `<x-addressform::formulario />`.
- `resources/views/direcciones/index.blade.php` — Listado de direcciones del usuario autenticado.
- `resources/views/direcciones/form.blade.php` — Formulario de creación/edición.
- `resources/views/partials/mensajes.blade.php` — Alertas de estado y errores de validación.

---

## 3. Instrucciones de implementación desde GitHub en Framedev

### Paso 1: Registrar el repositorio GitHub en `composer.json` de Framedev

Agrega el bloque `repositories` en el `composer.json` de tu proyecto Framedev:

```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/activemediacdmx/addressform.git"
    }
]
```

> Si en tu servidor trabajas con llave SSH registrada en GitHub, también puedes usar `"url": "git@github.com:activemediacdmx/addressform.git"`.

### Paso 2: Instalar el paquete mediante Composer

```bash
composer require activemediacdmx/addressform:dev-main
```

*(Si en el futuro creas un tag semántico en GitHub como `v1.0.0`, podrás requerirlo con `composer require activemediacdmx/addressform:^1.0`).*

### Paso 3: Ejecutar migraciones, publicar JS y sembrar catálogos SEPOMEX

```bash
php artisan migrate
php artisan vendor:publish --tag=addressform-assets --force
php artisan addressform:seed
php artisan optimize:clear
```

> - `php artisan migrate` crea las 7 tablas (`cat_tipo_asenta`, `cat_zona`, `cat_estado`, `cat_mnpio`, `cat_ciudad`, `asentamiento` y `direcciones` ligada a `usuarios.id`).
> - `php artisan addressform:seed` carga los **157,813 asentamientos** y sus 5 catálogos desde los CSV incluidos en el paquete (usa `LOAD DATA LOCAL INFILE` cuando está habilitado y hace *fallback* automático a inserción por lotes en cualquier motor).
> - Al finalizar, quedan disponibles automáticamente las rutas `/direcciones` y la entrada **Mis direcciones** en el menú superior de usuario (`UserMenuRegistry`), sin modificar archivos del núcleo de Framedev.

### Paso 4 (opcional): Personalización

```bash
# Publicar configuración (para ajustar modelo/tabla de usuarios, prefijo, layout o menú)
php artisan vendor:publish --tag=addressform-config

# Publicar vistas si deseas personalizarlas
php artisan vendor:publish --tag=addressform-views
```

### Actualizaciones futuras desde GitHub

Cada vez que se suban cambios a `main` en `activemediacdmx/addressform`, actualiza tu proyecto Framedev con:

```bash
composer update activemediacdmx/addressform
php artisan vendor:publish --tag=addressform-assets --force
php artisan optimize:clear
```

---

## 4. Módulo temporal de pruebas (CRUD 1:N de direcciones por cualquier usuario)

Si deseas agregar temporalmente en tu repositorio correcto de Framedev la pantalla de pruebas con selector de usuario + CRUD `1:N` con dirección principal, copia los siguientes 4 elementos:

### 4.1. Entrada temporal en `app/View/Components/Backend/Sidebar.php`

Justo debajo de `Dashboard` dentro de `defineMenu()`:

```php
            // [TEMPORAL] Prueba del paquete activemediacdmx/addressform
            [
                'title' => 'Prueba Direcciones (CP)',
                'icon' => 'ki-geolocation',
                'route' => 'pruebas.addressform.index',
                'active_prefixes' => ['pruebas.addressform'],
            ],
```

### 4.2. Rutas temporales en `routes/app.php`

```php
<?php

declare(strict_types=1);

use App\Http\Controllers\AddressFormPruebaController;
use Illuminate\Support\Facades\Route;

// [TEMPORAL] Rutas de prueba para el paquete activemediacdmx/addressform
Route::middleware([
    'auth',
    'no-cache',
    'auditar',
    'check.session',
    'password.force',
    'password.expired',
    'session.lock',
    '2fa.check',
])
    ->prefix('pruebas/addressform')
    ->name('pruebas.addressform.')
    ->group(function (): void {
        Route::get('/', [AddressFormPruebaController::class, 'index'])->name('index');
        Route::post('/', [AddressFormPruebaController::class, 'store'])->name('store');
        Route::put('/{direccion}', [AddressFormPruebaController::class, 'update'])->name('update');
        Route::patch('/{direccion}/principal', [AddressFormPruebaController::class, 'marcarPrincipal'])->name('principal');
        Route::delete('/{direccion}', [AddressFormPruebaController::class, 'destroy'])->name('destroy');
    });
```

### 4.3. Controlador temporal `app/Http/Controllers/AddressFormPruebaController.php`

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AddressForm\Contracts\DireccionServiceInterface;
use AddressForm\Http\Requests\GuardarDireccionRequest;
use AddressForm\Models\Direccion;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AddressFormPruebaController extends Controller
{
    public function __construct(
        private readonly DireccionServiceInterface $direccionService,
    ) {}

    public function index(Request $request): View
    {
        $usuarios = Usuario::query()
            ->orderBy('nombres')
            ->orderBy('apellido_paterno')
            ->get(['id', 'usuario', 'nombres', 'apellido_paterno', 'apellido_materno', 'correo']);

        $usuarioId = (int) ($request->integer('usuario_id') ?: ($request->user()?->getKey() ?? 0));
        $usuarioSeleccionado = $usuarios->firstWhere('id', $usuarioId) ?? $usuarios->first();

        $direcciones = $usuarioSeleccionado !== null
            ? $this->direccionService->listarPorUsuario((int) $usuarioSeleccionado->id)
            : collect();

        $direccionEditando = null;
        if ($request->filled('editar') && $usuarioSeleccionado !== null) {
            $direccionEditando = Direccion::query()
                ->conCatalogos()
                ->deUsuario((int) $usuarioSeleccionado->id)
                ->where('id', $request->integer('editar'))
                ->first();
        }

        return view('pruebas.addressform', [
            'usuarios' => $usuarios,
            'usuarioSeleccionado' => $usuarioSeleccionado,
            'direcciones' => $direcciones,
            'direccionEditando' => $direccionEditando,
        ]);
    }

    public function store(GuardarDireccionRequest $request): RedirectResponse
    {
        $usuarioId = $this->resolverUsuarioId($request);
        $this->direccionService->crear($usuarioId, $request->validated());

        return redirect()
            ->route('pruebas.addressform.index', ['usuario_id' => $usuarioId])
            ->with('status', 'Dirección agregada correctamente al usuario.');
    }

    public function update(GuardarDireccionRequest $request, Direccion $direccion): RedirectResponse
    {
        $this->direccionService->actualizar($direccion, $request->validated());

        return redirect()
            ->route('pruebas.addressform.index', ['usuario_id' => $direccion->origen_id])
            ->with('status', 'Dirección actualizada correctamente.');
    }

    public function marcarPrincipal(Direccion $direccion): RedirectResponse
    {
        $this->direccionService->marcarComoPrincipal($direccion);

        return redirect()
            ->route('pruebas.addressform.index', ['usuario_id' => $direccion->origen_id])
            ->with('status', 'Dirección establecida como principal.');
    }

    public function destroy(Direccion $direccion): RedirectResponse
    {
        $usuarioId = $direccion->origen_id;
        $this->direccionService->eliminar($direccion);

        return redirect()
            ->route('pruebas.addressform.index', ['usuario_id' => $usuarioId])
            ->with('status', 'Dirección eliminada correctamente.');
    }

    private function resolverUsuarioId(Request $request): int
    {
        $usuarioId = $request->integer('usuario_id');
        if ($usuarioId > 0 && Usuario::query()->whereKey($usuarioId)->exists()) {
            return $usuarioId;
        }

        return (int) $request->user()->getKey();
    }
}
```

### 4.4. Vista temporal `resources/views/pruebas/addressform.blade.php`

```blade
@extends('layouts.backend.base')

@section('content')
    <div class="kt-container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">
                <div class="flex items-center gap-2">
                    <h1 class="text-xl font-medium leading-none text-mono">
                        Prueba AddressForm (Direcciones 1:N por Usuario)
                    </h1>
                    <span class="kt-badge kt-badge-sm kt-badge-warning">Temporal</span>
                </div>
                <div class="flex items-center gap-2 text-sm font-normal text-secondary-foreground">
                    Paquete <code>activemediacdmx/addressform</code> · Búsqueda por código postal SEPOMEX + CRUD de múltiples direcciones con dirección principal
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <a class="kt-btn kt-btn-light" href="{{ route('addressform.direcciones.index') }}">
                    Vista propia del paquete (/direcciones)
                </a>
            </div>
        </div>
    </div>

    @include('addressform::partials.mensajes')

    <div class="kt-container-fixed flex flex-col gap-6">
        <div class="kt-card">
            <div class="kt-card-content py-5">
                <form method="GET" action="{{ route('pruebas.addressform.index') }}" class="flex flex-wrap items-end gap-4">
                    <div class="flex flex-col gap-1.5 grow min-w-64">
                        <label class="kt-form-label">Usuario seleccionado</label>
                        <select name="usuario_id" class="kt-select" onchange="this.form.submit()">
                            @foreach ($usuarios as $u)
                                <option value="{{ $u->id }}" @selected($usuarioSeleccionado && $usuarioSeleccionado->id === $u->id)>
                                    #{{ $u->id }} · {{ trim($u->nombres.' '.$u->apellido_paterno.' '.$u->apellido_materno) }} ({{ $u->usuario }} — {{ $u->correo }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="kt-btn kt-btn-light">Cargar direcciones</button>
                    @if ($usuarioSeleccionado)
                        <div class="text-sm text-secondary-foreground pb-2">
                            Direcciones registradas: <strong class="text-mono">{{ $direcciones->count() }}</strong>
                        </div>
                    @endif
                </form>
            </div>
        </div>

        @if ($usuarioSeleccionado)
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
                <div class="xl:col-span-7">
                    <form
                        method="POST"
                        action="{{ $direccionEditando
                            ? route('pruebas.addressform.update', $direccionEditando)
                            : route('pruebas.addressform.store') }}"
                    >
                        @csrf
                        @if ($direccionEditando)
                            @method('PUT')
                        @endif
                        <input type="hidden" name="usuario_id" value="{{ $usuarioSeleccionado->id }}" />

                        <div class="kt-card">
                            <div class="kt-card-header gap-2">
                                <h3 class="kt-card-title">
                                    {{ $direccionEditando
                                        ? 'Editar dirección #'.$direccionEditando->id
                                        : 'Agregar dirección a '.$usuarioSeleccionado->nombres }}
                                </h3>
                                @if ($direccionEditando)
                                    <a
                                        href="{{ route('pruebas.addressform.index', ['usuario_id' => $usuarioSeleccionado->id]) }}"
                                        class="kt-btn kt-btn-sm kt-btn-light"
                                    >
                                        Cancelar edición
                                    </a>
                                @endif
                            </div>

                            <div class="kt-card-content py-6">
                                <x-addressform::formulario :direccion="$direccionEditando" />
                            </div>

                            <div class="kt-card-footer justify-end gap-2.5">
                                @if ($direccionEditando)
                                    <a
                                        href="{{ route('pruebas.addressform.index', ['usuario_id' => $usuarioSeleccionado->id]) }}"
                                        class="kt-btn kt-btn-light"
                                    >
                                        Cancelar
                                    </a>
                                @endif
                                <button type="submit" class="kt-btn kt-btn-primary">
                                    {{ $direccionEditando ? 'Actualizar dirección' : 'Guardar dirección' }}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="xl:col-span-5 flex flex-col gap-4">
                    <div class="kt-card">
                        <div class="kt-card-header">
                            <h3 class="kt-card-title">
                                Direcciones de {{ trim($usuarioSeleccionado->nombres.' '.$usuarioSeleccionado->apellido_paterno) }}
                            </h3>
                            <span class="kt-badge kt-badge-sm kt-badge-light">{{ $direcciones->count() }}</span>
                        </div>

                        <div class="kt-card-content py-5 flex flex-col gap-4">
                            @forelse ($direcciones as $dir)
                                <div class="rounded-lg border {{ $dir->es_principal ? 'border-primary/50 bg-primary/5' : 'border-border' }} p-4 flex flex-col gap-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <span class="font-medium text-sm text-mono">
                                                {{ $dir->etiqueta ?: 'Dirección #'.$dir->id }}
                                            </span>
                                            @if ($dir->es_principal)
                                                <span class="kt-badge kt-badge-sm kt-badge-primary">Principal</span>
                                            @endif
                                        </div>
                                        <span class="text-xs text-secondary-foreground">
                                            C.P. {{ $dir->asentamiento?->codigo_postal }}
                                        </span>
                                    </div>

                                    <p class="text-sm text-mono leading-relaxed">
                                        {{ $dir->direccion_completa }}
                                    </p>

                                    @if (filled($dir->referencias))
                                        <p class="text-xs text-secondary-foreground">
                                            <strong>Referencias:</strong> {{ $dir->referencias }}
                                        </p>
                                    @endif

                                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-border/60">
                                        <div class="flex items-center gap-2">
                                            <a
                                                href="{{ route('pruebas.addressform.index', ['usuario_id' => $usuarioSeleccionado->id, 'editar' => $dir->id]) }}"
                                                class="kt-btn kt-btn-xs kt-btn-light"
                                            >
                                                Editar
                                            </a>

                                            @if (! $dir->es_principal)
                                                <form method="POST" action="{{ route('pruebas.addressform.principal', $dir) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="kt-btn kt-btn-xs kt-btn-light">
                                                        Marcar principal
                                                    </button>
                                                </form>
                                            @endif
                                        </div>

                                        <form
                                            method="POST"
                                            action="{{ route('pruebas.addressform.destroy', $dir) }}"
                                            onsubmit="return confirm('¿Eliminar esta dirección?');"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="kt-btn kt-btn-xs kt-btn-danger">
                                                Eliminar
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @empty
                                <div class="text-center py-6 text-sm text-secondary-foreground">
                                    Este usuario aún no tiene direcciones ligadas. Agrega la primera usando el formulario de la izquierda.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    @push('scripts')
        <script src="{{ asset('vendor/addressform/js/addressform.js') }}"></script>
    @endpush
@endsection
```

### 4.5. Retirar archivos temporales al finalizar pruebas
Una vez validado el paquete en el repositorio correcto de Framedev, basta con eliminar `app/Http/Controllers/AddressFormPruebaController.php`, `routes/app.php`, `resources/views/pruebas/addressform.blade.php` y el bloque `[TEMPORAL]` en `app/View/Components/Backend/Sidebar.php`.
