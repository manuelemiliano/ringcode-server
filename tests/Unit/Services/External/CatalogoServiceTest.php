<?php

declare(strict_types=1);

namespace Tests\Unit\Services\External;

use App\Models\Catalogo;
use App\Services\External\CatalogoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CatalogoServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function retorna_opciones_activas_ordenadas_o_vacio_si_no_existe_slug(): void
    {
        $service = new CatalogoService();

        $this->assertSame([], $service->getOptions('SLUG_INEXISTENTE'));

        $padre = Catalogo::create([
            'catalogo' => 'CAT_ESTADOS',
            'etiqueta' => 'Estados',
            'activo' => 'true',
            'orden' => 1,
        ]);

        $segundo = Catalogo::create([
            'catalogo_id' => $padre->id,
            'catalogo' => 'EST_B',
            'etiqueta' => 'Jalisco',
            'valor' => 'JAL',
            'activo' => 'true',
            'orden' => 2,
        ]);

        $primero = Catalogo::create([
            'catalogo_id' => $padre->id,
            'catalogo' => 'EST_A',
            'etiqueta' => 'CDMX',
            'valor' => 'CMX',
            'activo' => 'true',
            'orden' => 1,
        ]);

        Catalogo::create([
            'catalogo_id' => $padre->id,
            'catalogo' => 'EST_INACTIVO',
            'etiqueta' => 'Oculto',
            'valor' => 'OCU',
            'activo' => 'false',
            'orden' => 0,
        ]);

        $options = $service->getOptions('CAT_ESTADOS');

        $this->assertSame([
            ['id' => $primero->id, 'etiqueta' => 'CDMX', 'valor' => 'CMX'],
            ['id' => $segundo->id, 'etiqueta' => 'Jalisco', 'valor' => 'JAL'],
        ], $options);
    }

    #[Test]
    public function ping_retorna_mensaje_de_servicio_en_linea(): void
    {
        $service = new CatalogoService();
        $this->assertStringStartsWith('Pong! El sistema está en línea:', $service->ping());
    }
}
