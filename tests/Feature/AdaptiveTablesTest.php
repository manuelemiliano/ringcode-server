<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdaptiveTablesTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function datatableViews(): array
    {
        return [
            'resources/views/admin/users/index.blade.php',
            'resources/views/admin/roles/index.blade.php',
            'resources/views/admin/permissions/index.blade.php',
            'resources/views/admin/catalogos/index.blade.php',
            'resources/views/admin/legal/index.blade.php',
            'resources/views/admin/errors/index.blade.php',
            'resources/views/admin/logs/index.blade.php',
            'resources/views/admin/auditoria/index.blade.php',
            'resources/views/admin/auditoria/politicas/index.blade.php',
            'resources/views/admin/auditoria/retencion/index.blade.php',
            'resources/views/admin/reverb/index.blade.php',
            'resources/views/admin/sessions/content/index.blade.php',
        ];
    }

    #[Test]
    public function el_motor_y_estilos_de_tablas_adaptativas_existen_y_estan_enlazados_en_el_layout(): void
    {
        $this->assertFileExists(public_path('assets/js/adaptive-tables.js'));
        $this->assertFileExists(resource_path('views/layouts/backend/partials/adaptive-table-styles.blade.php'));

        $head = File::get(resource_path('views/layouts/backend/partials/head.blade.php'));
        $scripts = File::get(resource_path('views/layouts/backend/partials/scripts.blade.php'));

        $this->assertStringContainsString("layouts.backend.partials.adaptive-table-styles", $head);
        $this->assertStringContainsString("assets/js/adaptive-tables.js", $scripts);
    }

    #[Test]
    public function todas_las_datatables_de_la_solucion_tienen_configuracion_adaptativa(): void
    {
        foreach ($this->datatableViews() as $relativePath) {
            $content = File::get(base_path($relativePath));

            $this->assertStringContainsString(
                'data-adaptive-table="true"',
                $content,
                "Falta data-adaptive-table=\"true\" en {$relativePath}"
            );

            $this->assertStringContainsString(
                'data-adaptive-mobile="principal"',
                $content,
                "Falta columna principal en {$relativePath}"
            );

            $this->assertStringContainsString(
                'data-adaptive-mobile="detalle"',
                $content,
                "Falta al menos una columna detalle en {$relativePath}"
            );
        }

        // Retención tiene 3 tablas adaptativas
        $retencion = File::get(base_path('resources/views/admin/auditoria/retencion/index.blade.php'));
        $this->assertSame(3, substr_count($retencion, 'data-adaptive-table="true"'));
    }
}
