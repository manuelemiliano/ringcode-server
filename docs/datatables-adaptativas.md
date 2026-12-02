# Guía Técnica: Tablas y DataTables Adaptativas (Móvil con botón `+`)

Esta guía explica cómo funciona e implementa el patrón de **tablas adaptativas** en **El Cincuate** (tanto para listados dinámicos con `KTDataTable` como para tablas HTML estáticas renderizadas en Blade).

---

## 1. ¿Qué resuelve este patrón?

En escritorio (`>= 768px`) las tablas se muestran normalmente con todas sus columnas.  
En dispositivos móviles (`< 768px`), en lugar de forzar desplazamiento horizontal:

1. La tabla se compacta a la **información más representativa** (columna principal + subtítulo opcional) y las **acciones** a la derecha de la fila.
2. A la izquierda de cada fila aparece un botón circular **`+`** (que cambia a **`−`** al abrirse).
3. Al tocar **`+`**, se despliega debajo una **fila hija** (`tr.cincuate-fila-detalle`) con el resto de las columnas menos representativas en formato `Etiqueta : Valor`, conservando exactamente el HTML y estilos renderizados (badges, montos, barras de progreso, enlaces, etc.).
4. Si la tabla tiene un pie de totales (`<tfoot>`), la fila de totales también se adapta y conserva su botón **`+`** para desplegar los acumulados al final.

```text
Escritorio (>= 768px)
┌────────┬──────────────────────┬──────────┬──────┬────────────┬──────────┐
│ Código │ Tema                 │ Estado   │ Hito │ Resolución │ Acciones │
└────────┴──────────────────────┴──────────┴──────┴────────────┴──────────┘

Móvil (< 768px) — fila cerrada
┌─────────────────────────────────────────┬──────────┐
│ (+) D-001                               │ [Editar] │
│     Regla de costeo PEPS...             │          │
└─────────────────────────────────────────┴──────────┘

Móvil (< 768px) — fila desplegada
┌─────────────────────────────────────────┬──────────┐
│ (−) D-001                               │ [Editar] │
│     Regla de costeo PEPS...             │          │
├─────────────────────────────────────────┴──────────┤
│ ┃ Estado                             [Resuelta]    │
│ ┃ Hito                                       H0    │
│ ┃ Resolución                         2026-11-28    │
└────────────────────────────────────────────────────┘
```

---

## 2. Arquitectura y archivos clave

Todo el mecanismo es autocontenido dentro del paquete `packages/cincuate` (no requiere recompilar Vite):

| Archivo | Responsabilidad |
| --- | --- |
| `packages/cincuate/resources/views/partials/estilos-tabla-adaptativa.blade.php` | Estilos CSS responsivos (`@media (max-width: 767.98px)`) inyectados una sola vez en `@push('styles')` mediante `@once`. |
| `packages/cincuate/resources/views/components/listado.blade.php` | Componente `<x-cincuate::listado>` con prop `:adaptativa="true"`, atributos `data-cincuate-movil` / `data-cincuate-titulo` en cada `<th>` y padding vertical en el encabezado móvil. |
| `packages/cincuate/resources/js/cincuate.js` | Motor JS (`Cincuate._prepararTablaAdaptativa` y `Cincuate.inicializarTablasAdaptativas`): escucha el evento `drew` de `KTDataTable` y también decora automáticamente tablas HTML estáticas al cargar el DOM. |
| `packages/cincuate/config/cincuate.php` | Versión de assets (`version`) usada como `?v=` para romper caché del navegador cuando cambia `cincuate.js`. |
| `packages/cincuate/tests/Feature/ComponentesVistaTest.php` | Pruebas automatizadas del componente adaptativo y del JS publicable. |

---

## 3. Roles de columna en móvil (`movil` / `data-cincuate-movil`)

Cada columna de una tabla adaptativa cumple uno de estos 4 roles en pantallas `< 768px`:

| Rol | Comportamiento en móvil (`< 768px`) | Uso recomendado |
| --- | --- | --- |
| `principal` | Siempre visible. Contiene el botón **`+`** a la izquierda y el valor principal. Debe haber **una** columna `principal` (si no se marca ninguna, se toma la primera columna). | `Código`, `Folio`, `Periodo`, `Clave`, `Criterio`. |
| `subtitulo` | Se oculta como columna horizontal y su contenido se inserta **debajo** del valor principal dentro de la misma celda. Se pueden marcar 1 o 2 columnas como `subtitulo`. | `Nombre`, `Artículo`, `Tema`, `Concepto`, `Cliente`, `Proveedor`. |
| `acciones` | Se mantiene visible a la **derecha** de la fila (`width: 1%; white-space: nowrap; text-align: right;`). Si una columna se llama `acciones` y no define `movil`, toma este rol automáticamente. | Botones `Editar`, `Ver`, `Kardex`, menú `...` o un importe clave (ej. `Pendiente`). |
| `detalle` | Se oculta como columna horizontal y aparece en la **fila desplegable** al pulsar **`+`** con su título como etiqueta. Es el rol por defecto de cualquier columna no marcada. | `Fecha`, `Estado`, `Tipo`, `Importe`, `Hito`, `Saldo`, etc. |

> **Nota:** El orden de las columnas en escritorio **no cambia**. Puedes marcar como `principal` una columna que esté en segunda posición (por ejemplo `Folio` después de `Fecha`): en escritorio `Fecha` seguirá primera y en móvil se mostrará `Folio` arriba y `Fecha` dentro del despliegue.

---

## 4. Caso A: Implementar en una DataTable (`<x-cincuate::listado>`)

Este es el caso de todas las pantallas que usan `KTDataTable` + `Cincuate.tabla()`.

### Paso 1: Configurar el componente en la vista Blade

Agrega `:adaptativa="true"` y define `'movil'` en cada elemento del arreglo `:columnas`:

```blade
<x-cincuate::listado
    id="decisiones"
    titulo="Decisiones registradas"
    placeholder="Buscar por código, tema o hito..."
    :adaptativa="true"
    :columnas="[
        ['campo' => 'codigo', 'titulo' => 'Código', 'movil' => 'principal'],
        ['campo' => 'tema', 'titulo' => 'Tema', 'movil' => 'subtitulo'],
        ['campo' => 'estado', 'titulo' => 'Estado', 'movil' => 'detalle'],
        ['campo' => 'hito_bloqueado', 'titulo' => 'Hito', 'movil' => 'detalle'],
        ['campo' => 'fecha_resolucion', 'titulo' => 'Resolución', 'movil' => 'detalle'],
        ['campo' => 'acciones', 'titulo' => 'Acciones', 'movil' => 'acciones'],
    ]"
/>
```

### Paso 2: Cargar scripts (igual que cualquier listado)

```blade
@push('scripts')
    @include('cincuate::partials.script', ['archivo' => 'cincuate.js'])
    @include('cincuate::partials.script', ['archivo' => 'decisiones.js'])
@endpush
```

### Paso 3: Inicializar `Cincuate.tabla()` sin cambios adicionales

No hace falta modificar el archivo JS de la página (`decisiones.js`). Cuando `Cincuate.tabla()` detecta `data-cincuate-adaptativa="true"` en `#kt_datatable_{id}`, registra automáticamente `Cincuate._prepararTablaAdaptativa(el)` sobre el evento `drew` de `KTDataTable`.

Esto garantiza que el botón **`+`** y las filas desplegables se reconstruyan correctamente tras:
- Carga inicial vía AJAX.
- Búsqueda por texto.
- Ordenamiento por columna.
- Cambio de página o tamaño de página.
- Recargas manuales (`tabla.reload()`).

---

## 5. Caso B: Implementar en una tabla HTML estática (sin `KTDataTable`)

Úsalo para tablas renderizadas directamente en Blade (por ejemplo `inicio.blade.php`, `almacenes/index.blade.php`, `inventario/traspasos/index.blade.php`, `resumen/comparativo.blade.php`, o tablas secundarias de resumen como en `cxp/index.blade.php` y `caja/index.blade.php`).

### Paso 1: Envolver la tabla con `data-cincuate-adaptativa="true"` y anotar cada `<th>`

```blade
<div class="kt-card">
    <div class="kt-card-header">
        <h3 class="kt-card-title">Traspasos registrados</h3>
    </div>
    <div class="kt-card-content" data-cincuate-adaptativa="true">
        <div class="kt-scrollable-x-auto">
            <table class="kt-table kt-table-border">
                <thead>
                    <tr>
                        <th data-cincuate-movil="detalle" data-cincuate-titulo="Fecha">Fecha</th>
                        <th data-cincuate-movil="principal" data-cincuate-titulo="Folio">Folio</th>
                        <th data-cincuate-movil="subtitulo" data-cincuate-titulo="Origen">Origen</th>
                        <th data-cincuate-movil="subtitulo" data-cincuate-titulo="Destino">Destino</th>
                        <th data-cincuate-movil="detalle" data-cincuate-titulo="Costo PEPS">Costo PEPS</th>
                        <th data-cincuate-movil="detalle" data-cincuate-titulo="Estado">Estado</th>
                        <th data-cincuate-movil="acciones" data-cincuate-titulo="Acciones">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($traspasos as $trf)
                        <tr>
                            <td>{{ $trf->fecha_traspaso->format('Y-m-d H:i') }}</td>
                            <td><strong>{{ $trf->folio }}</strong></td>
                            <td>{{ $trf->almacenOrigen->nombre }}</td>
                            <td>{{ $trf->almacenDestino->nombre }}</td>
                            <td>${{ $trf->costo_total }}</td>
                            <td><span class="kt-badge kt-badge-sm kt-badge-success">{{ $trf->estado->etiqueta() }}</span></td>
                            <td><a class="kt-btn kt-btn-sm kt-btn-outline" href="...">Ver detalle</a></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-secondary-foreground py-6">
                                No hay traspasos registrados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
```

### Paso 2: Incluir los estilos y `cincuate.js`

Si la vista **no** tiene ya un `<x-cincuate::listado :adaptativa="true" />`, incluye el partial de estilos y `cincuate.js`:

```blade
@include('cincuate::partials.estilos-tabla-adaptativa')

@push('scripts')
    @include('cincuate::partials.script', ['archivo' => 'cincuate.js'])
@endpush
```

Al cargarse el DOM, `Cincuate.inicializarTablasAdaptativas()` detecta automáticamente todos los contenedores `[data-cincuate-adaptativa="true"]:not([data-kt-datatable="true"])` y los decora.

### Filas vacías (`@empty`) y totales (`<tfoot>`)

- **Estado vacío (`@empty`):** cualquier fila con menos celdas que encabezados (`tr.cells.length < ths.length`, como un `<td colspan="7">`) se ignora automáticamente y se muestra limpia sin botón `+`.
- **Totales (`<tfoot>`):** si la tabla tiene un `<tfoot>` (como en `resumen/comparativo.blade.php`), `cincuate.js` también procesa sus filas. Las celdas vacías dentro de `<tfoot>` (por ejemplo una columna `Estado` vacía en la fila `TOTAL`) se omiten automáticamente del desplegable para mostrar solo las cantidades.

---

## 6. Buenas prácticas y errores comunes en móvil

Al implementar o auditar una vista móvil, revisa siempre estos 5 puntos:

1. **Botones del encabezado de página sin `flex-wrap`:**
   - Incorrecto: `<div class="flex items-center gap-2.5">` con 2 o más botones largos (provoca desplazamiento horizontal en toda la página).
   - Correcto: `<div class="flex flex-wrap items-center gap-2.5">`.

2. **Tablas con `table-fixed` y anchos fijos (`w-52`, `w-44`, etc.):**
   - En móvil, `table-fixed` comprime los encabezados y hace que los títulos se solapen incluso cuando la tabla está vacía.
   - Usa `table-auto md:table-fixed` y prefija los anchos con `md:` (`md:w-52`, `md:w-44`, etc.).

3. **Selects o filtros con `min-w-*` sin prefijo responsivo:**
   - Incorrecto: `class="kt-select min-w-[230px]"` dentro de un contenedor estrecho.
   - Correcto: contenedor con `w-full sm:w-auto` y select con `w-full sm:min-w-[230px]`.

4. **Barras de progreso (`kt-progress`) dentro de columnas `detalle`:**
   - Al moverse al panel desplegable (`display: flex; justify-content: space-between`), un contenedor `flex` sin ancho mínimo puede colapsar la barra.
   - Agrega `min-w-[120px]` al `<div class="flex items-center gap-2.5 min-w-[120px]">` que envuelve la barra `.kt-progress`.

5. **Cambios en `packages/cincuate/resources/js/cincuate.js`:**
   - Cada vez que modifiques `cincuate.js` (u otro JS del paquete):
     1. Incrementa `'version'` en `packages/cincuate/config/cincuate.php`.
     2. Publica los assets hacia `public/vendor/cincuate/js/`:
        ```bash
        php artisan vendor:publish --tag=cincuate-assets --force
        ```

---

## 7. Cómo funciona internamente (`cincuate.js`)

Resumen del ciclo de vida de `Cincuate._prepararTablaAdaptativa(el)`:

1. Marca el contenedor con `data-cincuate-adaptativa-lista="true"` para evitar registrar listeners duplicados.
2. Lee los `<th>` del `<thead>` y construye la metadata `{ indice, rol, titulo }`.
3. En `decorarFilas()` (disparado en `drew` para `KTDataTable`, o de inmediato en tablas estáticas):
   - Recorre `tbody` y `tfoot`.
   - Asigna a cada `<td>` la clase `cincuate-col-{rol}` (`cincuate-col-principal`, `cincuate-col-subtitulo`, `cincuate-col-detalle`, `cincuate-col-acciones`).
   - En la celda `principal`, mueve sus nodos hijos originales (preservando eventos DOM) dentro de `.cincuate-celda-principal-contenido`, inserta el botón `.cincuate-toggle-detalle` (`+`) y anexa los bloques `.cincuate-movil-subtitulo` con el HTML de las columnas `subtitulo`.
   - Crea `<tr class="cincuate-fila-detalle" hidden>` justo después de la fila padre con `<td colspan="{visiblesMovil}">` y una lista `<dl class="cincuate-detalle-lista">` que contiene cada columna `detalle`.
4. Registra una única delegación de evento `click` sobre `el` para alternar `filaDetalle.hidden`, `aria-expanded`, `aria-label`, el símbolo `+` ↔ `−` y la clase `cincuate-fila-abierta`.
5. En escritorio (`>= 768px`), el CSS oculta `.cincuate-toggle-detalle`, `.cincuate-movil-subtitulo` y `.cincuate-fila-detalle`, de modo que la tabla se visualiza sin alteraciones.

---

## 8. Checklist de verificación antes de dar por terminada una pantalla

- [ ] Probar en DevTools con ancho móvil (`375px` y `390px`) y verificar que **no exista scroll horizontal** en la página.
- [ ] Confirmar que en la fila móvil se ve el botón **`+`**, la información principal (+ subtítulo) y las acciones a la derecha.
- [ ] Pulsar **`+`** y confirmar que se despliega la información adicional, el botón cambia a **`−`** y vuelve a cerrarse al pulsarlo de nuevo.
- [ ] Probar búsqueda, ordenamiento y cambio de página (en `KTDataTable`) para confirmar que las nuevas filas también se decoran.
- [ ] Verificar el estado vacío (sin resultados) y el modo escritorio (`>= 768px`).
- [ ] Ejecutar las pruebas automatizadas del componente y de la capa correspondiente:
  ```bash
  php artisan test packages/cincuate/tests/Feature/ComponentesVistaTest.php
  ```
