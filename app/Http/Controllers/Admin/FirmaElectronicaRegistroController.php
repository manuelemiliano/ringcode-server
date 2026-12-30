<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\FirmaElectronica\EstadoRevocacionCertificado;
use App\Exceptions\FirmaElectronica\FirmaElectronicaException;
use App\Http\Controllers\Controller;
use App\Models\FirmaElectronicaRegistro;
use App\Services\FirmaElectronica\FirmaElectronicaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FirmaElectronicaRegistroController extends Controller
{
    public function index(Request $request): View
    {
        $query = FirmaElectronicaRegistro::query()
            ->with('actor')
            ->latest('firmado_en');

        $contexto = $request->string('contexto')->trim()->toString();
        if ($contexto !== '') {
            $query->where('contexto', $contexto);
        }

        $rfc = strtoupper($request->string('rfc')->trim()->toString());
        if ($rfc !== '') {
            $query->where('certificado_sujeto_rfc', 'like', "%{$rfc}%");
        }

        $serie = $request->string('serie')->trim()->toString();
        if ($serie !== '') {
            $query->where('certificado_serie', 'like', "%{$serie}%");
        }

        $estadoRevocacion = $request->string('estado_revocacion')->trim()->toString();
        if ($estadoRevocacion !== '') {
            $query->where('estado_revocacion', $estadoRevocacion);
        }

        $fechaDesde = $request->string('fecha_desde')->trim()->toString();
        if ($fechaDesde !== '') {
            $query->whereDate('firmado_en', '>=', $fechaDesde);
        }

        $fechaHasta = $request->string('fecha_hasta')->trim()->toString();
        if ($fechaHasta !== '') {
            $query->whereDate('firmado_en', '<=', $fechaHasta);
        }

        $registros = $query->paginate(20)->withQueryString();

        $contextos = FirmaElectronicaRegistro::query()
            ->select('contexto')
            ->distinct()
            ->orderBy('contexto')
            ->pluck('contexto');

        return view('admin.firma-electronica.registros', [
            'pageTitle' => 'Bitácora de Firmas Electrónicas',
            'registros' => $registros,
            'contextos' => $contextos,
            'estadosRevocacion' => EstadoRevocacionCertificado::cases(),
            'filtros' => [
                'contexto' => $contexto,
                'rfc' => $rfc,
                'serie' => $serie,
                'estado_revocacion' => $estadoRevocacion,
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
            ],
        ]);
    }

    public function verificar(string $uuid, FirmaElectronicaService $service): JsonResponse
    {
        try {
            $resultado = $service->verificarRegistro($uuid);

            return response()->json([
                'valida' => $resultado->valida,
                'mensaje' => $resultado->mensaje,
                'estado_vigencia' => $resultado->certificado?->estadoVigencia->value,
                'estado_vigencia_label' => $resultado->certificado?->estadoVigencia->label(),
                'estado_revocacion' => $resultado->estadoRevocacion->value,
                'estado_revocacion_label' => $resultado->estadoRevocacion->label(),
                'cadena_ca_valida' => $resultado->detalles['cadena_ca_valida'] ?? null,
                'certificado_serie' => $resultado->certificado?->numeroSerie,
                'titular' => $resultado->certificado?->nombreComun,
                'rfc' => $resultado->certificado?->rfc,
                'verificado_en' => $resultado->verificadoEn->toIso8601String(),
                'detalles' => $resultado->detalles,
            ]);
        } catch (FirmaElectronicaException $e) {
            return response()->json([
                'valida' => false,
                'codigo' => $e->codigoAuditable(),
                'mensaje' => $e->getMessage(),
            ], 422);
        }
    }
}
