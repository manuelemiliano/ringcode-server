<?php

declare(strict_types=1);

namespace App\View\Components\Shared;

use App\Enums\FirmaElectronica\AlgoritmoFirma;
use App\Enums\FirmaElectronica\ModoFirmaElectronica;
use App\Models\FirmaElectronicaCertificadoUsuario;
use App\Models\Usuario;
use App\Services\FirmaElectronica\FirmaElectronicaConfigResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;

class FirmaElectronicaModal extends Component
{
    public string $resolvedEndpoint;

    public string $resolvedPreviewEndpoint;

    public string $resolvedModo;

    public bool $allowServerSide;

    public bool $allowClientSide;

    public string $defaultAlgorithm;

    /**
     * @var list<string>
     */
    public array $allowedAlgorithms;

    public int $alertaDias;

    /**
     * @var Collection<int, FirmaElectronicaCertificadoUsuario>
     */
    public Collection $certificadosGuardados;

    public ?FirmaElectronicaCertificadoUsuario $certificadoPredeterminado;

    public function __construct(
        public string $contexto = 'framework.general',
        public ?string $endpoint = null,
        public ?string $previewEndpoint = null,
        public ?string $firmableType = null,
        public ?string $firmableId = null,
        public ?string $hashPreview = null,
        public ?string $cadenaOriginal = null,
        public ?string $modo = null,
        public ?string $callbackEventoJs = null,
        public bool $usarCertificadoGuardado = true,
        public string $modalId = 'modal-firma-electronica',
        public string $titulo = 'Firma Electrónica Avanzada',
    ) {
        $config = app(FirmaElectronicaConfigResolver::class);

        $this->resolvedEndpoint = $endpoint
            ?? (Route::has('firma-electronica.sign') ? route('firma-electronica.sign') : '/firma-electronica/firmar');

        $this->resolvedPreviewEndpoint = $previewEndpoint
            ?? (Route::has('firma-electronica.preview') ? route('firma-electronica.preview') : '/firma-electronica/previsualizar-certificado');

        $this->allowServerSide = $config->allowServerSideMode();
        $this->allowClientSide = $config->allowClientSideMode();
        $this->defaultAlgorithm = $config->defaultAlgorithm()->value;
        $this->allowedAlgorithms = array_map(
            static fn (AlgoritmoFirma $algo): string => $algo->value,
            $config->allowedAlgorithms(),
        );
        $this->alertaDias = $config->certificadoAlertaVencimientoDias();

        if ($modo !== null && ModoFirmaElectronica::tryFrom($modo) !== null) {
            $this->resolvedModo = $modo;
        } else {
            $this->resolvedModo = $this->allowServerSide
                ? ModoFirmaElectronica::SERVIDOR->value
                : ModoFirmaElectronica::CLIENTE->value;
        }

        $user = Auth::user();
        if ($this->usarCertificadoGuardado && $user instanceof Usuario && $config->storeUserCertificates()) {
            $this->certificadosGuardados = $user->certificadosFirmaElectronica()
                ->where('activo', true)
                ->orderByDesc('es_predeterminado')
                ->orderByDesc('created_at')
                ->get();
        } else {
            $this->certificadosGuardados = new Collection();
        }

        $this->certificadoPredeterminado = $this->certificadosGuardados->firstWhere('es_predeterminado', true)
            ?? $this->certificadosGuardados->first();
    }

    public function render(): View
    {
        return view('components.shared.firma-electronica-modal');
    }
}
