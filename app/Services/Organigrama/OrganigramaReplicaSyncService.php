<?php

declare(strict_types=1);

namespace App\Services\Organigrama;

use App\Models\Area;
use App\Models\Catalogo;
use App\Models\ConfiguracionSistema;
use App\Models\Dependencia;
use App\Models\OrganigramaAsignacion;
use App\Models\OrganigramaDelegacion;
use App\Models\OrganigramaNodo;
use App\Models\OrganigramaVersion;
use App\Models\PuestoCargo;
use App\Models\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class OrganigramaReplicaSyncService
{
    public function __construct(
        private readonly OrganigramaCanonicalHasher $hasher,
        private readonly OrganigramaService $organigramaService,
    ) {}

    /**
     * Descarga el snapshot completo desde el SSO Central y lo aplica localmente.
     *
     * @return array<string, mixed>
     */
    public function pullSnapshot(bool $force = false): array
    {
        $rawBaseUrl = config('sso.base_url');
        $rawAppKey = config('sso.app_key');
        $rawApiSecret = config('sso.api_secret');

        $baseUrl = is_string($rawBaseUrl) ? rtrim($rawBaseUrl, '/') : '';
        $appKey = is_string($rawAppKey) ? $rawAppKey : '';
        $apiSecret = is_string($rawApiSecret) ? $rawApiSecret : '';

        if ($baseUrl === '' || $appKey === '' || $apiSecret === '') {
            throw new \RuntimeException('Configuración SSO incompleta (SSO_BASE_URL, SSO_APP_KEY o SSO_API_SECRET).');
        }

        $response = Http::timeout(20)
            ->acceptJson()
            ->withHeaders([
                'X-SSO-App-Key' => $appKey,
                'X-SSO-Api-Secret' => $apiSecret,
            ])
            ->get($baseUrl . '/sso/server/organigrama/snapshot');

        if (! $response->successful()) {
            throw new \RuntimeException(
                "Error al obtener snapshot de organigrama desde SSO (HTTP {$response->status()})."
            );
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new \RuntimeException('El snapshot de organigrama devuelto por el SSO no es un JSON válido.');
        }

        /** @var array<string, mixed> $snapshot */
        $snapshot = $json;

        return $this->applySnapshot($snapshot, $force);
    }

    /**
     * Aplica un snapshot completo del organigrama SSO de manera transaccional e idempotente,
     * preservando siempre los IDs autoincrementales locales de dependencias, puestos y áreas.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function applySnapshot(array $snapshot, bool $force = false): array
    {
        if (! $this->boolVal($snapshot['sync_enabled'] ?? false)) {
            return ['status' => 'disabled'];
        }

        $remoteHash = $this->str($snapshot['organigrama_hash'] ?? '');

        $result = Cache::lock('sso_organigrama_sync', 30)->block(10, function () use ($snapshot, $force, $remoteHash): array {
            if (! $force && $remoteHash !== '' && $this->hasher->computeCurrentHash() === $remoteHash) {
                return [
                    'status' => 'up_to_date',
                    'hash' => $remoteHash,
                ];
            }

            /** @var array<string, mixed> $txResult */
            $txResult = DB::transaction(fn (): array => OrganigramaSyncContext::run(function () use ($snapshot, $remoteHash): array {
                $canonical = $this->arrayVal($snapshot['canonical'] ?? []);
                $tiposUnidadPayload = $this->listOfArrays($snapshot['tipos_unidad'] ?? []);
                $areasCatalogoPayload = $this->listOfArrays($snapshot['areas_catalogo'] ?? []);
                $usuariosPayload = $this->listOfArrays($snapshot['usuarios'] ?? []);
                $versionesPayload = $this->listOfArrays($canonical['versiones_vigentes'] ?? []);

                // 1. Upsert Catalogo (TIPO_UNIDAD)
                $tiposUnidadMap = $this->syncTiposUnidad($tiposUnidadPayload, $versionesPayload);

                // 2. Upsert Dependencias (preservando IDs locales)
                $depMap = $this->syncDependencias($this->listOfArrays($canonical['dependencias'] ?? []));

                // 3. Upsert PuestosCargo (preservando IDs locales)
                $puestoMap = $this->syncPuestosCargos($this->listOfArrays($canonical['puestos_cargos'] ?? []));

                // 4. Upsert Areas en 2 pasadas (preservando IDs locales)
                $areaMap = $this->syncAreas($areasCatalogoPayload, $versionesPayload, $depMap, $tiposUnidadMap);

                // 5. Pre-provisionamiento de Usuarios
                $userMap = $this->provisionarUsuarios($usuariosPayload);

                // 6. Materialización de versiones vigentes, nodos y asignaciones
                $versionesIdsTocados = [];
                $usuariosAfectados = [];
                $versionesSincronizadas = 0;

                foreach ($versionesPayload as $versionData) {
                    $versionUuid = $this->str($versionData['uuid'] ?? '');
                    if ($versionUuid === '') {
                        continue;
                    }

                    $depUuid = $this->nullableStr($versionData['dependencia_uuid'] ?? null);
                    $dependenciaId = $depUuid !== null ? ($depMap[$depUuid] ?? $this->resolveDependenciaId($depUuid)) : null;

                    $nodosData = $this->listOfArrays($versionData['nodos'] ?? []);
                    $asignacionesData = $this->listOfArrays($versionData['asignaciones_activas'] ?? []);

                    $version = OrganigramaVersion::query()->where('uuid', $versionUuid)->first();

                    if ($version === null || $version->esBorrador()) {
                        if ($version === null) {
                            $version = OrganigramaVersion::create([
                                'uuid' => $versionUuid,
                                'dependencia_id' => $dependenciaId,
                                'sso_managed' => true,
                                'numero_version' => $this->str($versionData['numero_version'] ?? '1.0'),
                                'estado' => OrganigramaVersion::ESTADO_BORRADOR,
                                'es_vigente' => false,
                                'acta_numero' => $this->nullableStr($versionData['acta_numero'] ?? null),
                                'acta_fecha' => $this->nullableStr($versionData['acta_fecha'] ?? null),
                                'acta_archivo_sha256' => $this->nullableStr($versionData['acta_archivo_sha256'] ?? null),
                            ]);
                        } else {
                            // Si existía en borrador, limpiamos sus nodos/asignaciones previos antes de hidratar
                            $version->nodos()->delete();
                            OrganigramaAsignacion::withTrashed()
                                ->where('organigrama_version_id', $version->id)
                                ->forceDelete();
                        }

                        // Poblar nodos mientras la versión es borrador
                        foreach ($nodosData as $nodoData) {
                            $areaUuid = $this->str($nodoData['area_uuid'] ?? '');
                            $areaId = $areaMap[$areaUuid] ?? $this->resolveAreaId($areaUuid);
                            if ($areaId === null) {
                                continue;
                            }

                            $padreUuid = $this->nullableStr($nodoData['padre_area_uuid'] ?? null);
                            $padreId = $padreUuid !== null ? ($areaMap[$padreUuid] ?? $this->resolveAreaId($padreUuid)) : null;

                            $tipoSlug = $this->str($nodoData['tipo_unidad_catalogo'] ?? '');
                            $tipoUnidadId = $tiposUnidadMap[$tipoSlug] ?? $this->defaultTipoUnidadId($tiposUnidadMap);

                            OrganigramaNodo::create([
                                'organigrama_version_id' => $version->id,
                                'area_id' => $areaId,
                                'area_padre_id' => $padreId,
                                'nivel_jerarquico' => $this->intVal($nodoData['nivel_jerarquico'] ?? 1),
                                'tipo_unidad_id' => $tipoUnidadId,
                                'orden' => $this->intVal($nodoData['orden'] ?? 1),
                            ]);
                        }

                        // Poblar asignaciones mientras la versión es borrador
                        foreach ($asignacionesData as $asigData) {
                            $afectado = $this->upsertAsignacionEnVersion($version, $asigData, $areaMap, $userMap, $puestoMap);
                            if ($afectado !== null) {
                                $usuariosAfectados[$afectado] = true;
                            }
                        }

                        // Archivar definitivas vigentes previas del mismo ámbito
                        $previasQuery = OrganigramaVersion::query()
                            ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
                            ->where('es_vigente', true)
                            ->where('id', '!=', $version->id);

                        if ($dependenciaId !== null) {
                            $previasQuery->where('dependencia_id', $dependenciaId);
                        } else {
                            $previasQuery->whereNull('dependencia_id');
                        }

                        foreach ($previasQuery->get() as $previa) {
                            $previa->estado = OrganigramaVersion::ESTADO_HISTORICA;
                            $previa->es_vigente = false;
                            $previa->save();
                            $versionesIdsTocados[$previa->id] = true;
                        }

                        // Promover la nueva versión a definitiva vigente
                        $version->estado = OrganigramaVersion::ESTADO_DEFINITIVA;
                        $version->es_vigente = true;
                        $version->emitida_en = Carbon::now();
                        $version->sso_managed = true;
                        $version->sso_sync_hash = $remoteHash !== '' ? $remoteHash : null;
                        $version->save();

                        $versionesIdsTocados[$version->id] = true;
                        $versionesSincronizadas++;
                    } elseif ($version->esDefinitiva()) {
                        // Reconciliar asignaciones activas sobre la definitiva ya existente
                        $uuidsActivos = [];
                        foreach ($asignacionesData as $asigData) {
                            $asigUuid = $this->str($asigData['uuid'] ?? '');
                            if ($asigUuid !== '') {
                                $uuidsActivos[$asigUuid] = true;
                            }
                            $afectado = $this->upsertAsignacionEnVersion($version, $asigData, $areaMap, $userMap, $puestoMap);
                            if ($afectado !== null) {
                                $usuariosAfectados[$afectado] = true;
                            }
                        }

                        // Desactivar y soft-delete asignaciones sso_managed que ya no están en asignaciones_activas
                        $existentes = OrganigramaAsignacion::query()
                            ->where('organigrama_version_id', $version->id)
                            ->where('sso_managed', true)
                            ->get();

                        foreach ($existentes as $existente) {
                            $existenteUuid = (string) ($existente->uuid ?? '');
                            if (! isset($uuidsActivos[$existenteUuid])) {
                                $usuariosAfectados[$existente->usuario_id] = true;
                                $existente->activo = false;
                                $existente->save();
                                $existente->delete();
                            }
                        }

                        $version->sso_managed = true;
                        $version->sso_sync_hash = $remoteHash !== '' ? $remoteHash : null;
                        $version->save();

                        $versionesIdsTocados[$version->id] = true;
                        $versionesSincronizadas++;
                    }
                }

                // 7. Sincronizar ConfiguracionSistema (organigrama_asignaciones_en_vivo)
                $enVivo = $this->boolVal($canonical['asignaciones_en_vivo'] ?? false);
                ConfiguracionSistema::updateOrCreate(
                    ['clave' => 'organigrama_asignaciones_en_vivo'],
                    [
                        'valor' => $enVivo ? 'true' : 'false',
                        'tipo_dato' => 'boolean',
                        'categoria' => 'Organigrama',
                        'descripcion' => 'Modo de adscripciones del Organigrama sincronizado desde SSO.',
                    ]
                );
                Cache::forget('sys_config_organigrama_asignaciones_en_vivo');
                Cache::forget('global_site_config');

                // 8. Revocar delegaciones locales cuyos otorgantes ya no sean titulares vigentes e invalidar cachés
                $usuariosDeDelegaciones = $this->revocarDelegacionesHuerfanas();
                foreach ($usuariosDeDelegaciones as $uid) {
                    $usuariosAfectados[$uid] = true;
                }

                foreach (array_keys($versionesIdsTocados) as $vId) {
                    $this->organigramaService->limpiarCacheSubarboles($vId);
                    foreach (array_keys($usuariosAfectados) as $uid) {
                        $this->organigramaService->limpiarCacheDelegacionesDeUsuario($uid, $vId);
                    }
                }

                return [
                    'status' => 'synced',
                    'hash' => $this->hasher->computeCurrentHash(),
                    'versiones_sincronizadas' => $versionesSincronizadas,
                ];
            }));

            return $txResult;
        });

        return is_array($result) ? $result : ['status' => 'error'];
    }

    /**
     * Aplica una actualización incremental de asignaciones recibida vía webhook
     * `sso.organigrama.assignment_updated`. Si falta algún catálogo/versión local,
     * hace fallback automático a pullSnapshot(true).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function applyIncrementalAssignmentUpdate(array $data): array
    {
        $versionUuid = $this->str($data['version_uuid'] ?? '');
        if ($versionUuid === '') {
            return $this->pullSnapshot(true);
        }

        $version = OrganigramaVersion::query()
            ->where('uuid', $versionUuid)
            ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
            ->first();

        if (! $version instanceof OrganigramaVersion) {
            return $this->pullSnapshot(true);
        }

        $action = $this->str($data['action'] ?? 'upserted');
        $asignacionesData = $this->listOfArrays($data['asignaciones'] ?? []);
        $usuariosPayload = $this->listOfArrays($data['usuarios'] ?? []);
        $remoteHash = $this->str($data['organigrama_hash'] ?? '');

        // Pre-validación de referencias locales (area_uuid y puesto_uuid)
        if ($action !== 'deleted') {
            foreach ($asignacionesData as $asigData) {
                $areaUuid = $this->str($asigData['area_uuid'] ?? '');
                $puestoUuid = $this->str($asigData['puesto_uuid'] ?? '');

                if ($areaUuid !== '' && $this->resolveAreaId($areaUuid) === null) {
                    return $this->pullSnapshot(true);
                }
                if ($puestoUuid !== '' && $this->resolvePuestoId($puestoUuid) === null) {
                    return $this->pullSnapshot(true);
                }
            }
        }

        $result = Cache::lock('sso_organigrama_sync', 30)->block(10, function () use (
            $version,
            $versionUuid,
            $action,
            $asignacionesData,
            $usuariosPayload,
            $remoteHash
        ): array {
            /** @var array<string, mixed> $txResult */
            $txResult = DB::transaction(fn (): array => OrganigramaSyncContext::run(function () use (
                $version,
                $versionUuid,
                $action,
                $asignacionesData,
                $usuariosPayload,
                $remoteHash
            ): array {
                $userMap = $this->provisionarUsuarios($usuariosPayload);
                $usuariosAfectados = [];

                foreach ($asignacionesData as $asigData) {
                    $asigUuid = $this->str($asigData['uuid'] ?? '');
                    if ($asigUuid === '') {
                        continue;
                    }

                    $esEliminacion = $action === 'deleted'
                        || (array_key_exists('activo', $asigData) && ! $this->boolVal($asigData['activo']));

                    if ($esEliminacion) {
                        $existente = OrganigramaAsignacion::query()
                            ->where('organigrama_version_id', $version->id)
                            ->where('uuid', $asigUuid)
                            ->first();

                        if ($existente instanceof OrganigramaAsignacion) {
                            $usuariosAfectados[$existente->usuario_id] = true;
                            $existente->activo = false;
                            $existente->save();
                            $existente->delete();
                        }

                        continue;
                    }

                    $afectado = $this->upsertAsignacionEnVersion($version, $asigData, [], $userMap, []);
                    if ($afectado !== null) {
                        $usuariosAfectados[$afectado] = true;
                    }
                }

                if ($remoteHash !== '') {
                    $version->sso_sync_hash = $remoteHash;
                    $version->sso_managed = true;
                    $version->save();
                }

                $usuariosDeDelegaciones = $this->revocarDelegacionesHuerfanas();
                foreach ($usuariosDeDelegaciones as $uid) {
                    $usuariosAfectados[$uid] = true;
                }

                $this->organigramaService->limpiarCacheSubarboles($version->id);
                foreach (array_keys($usuariosAfectados) as $uid) {
                    $this->organigramaService->limpiarCacheDelegacionesDeUsuario($uid, $version->id);
                }

                return [
                    'status' => 'updated',
                    'action' => $action,
                    'version_uuid' => $versionUuid,
                ];
            }));

            return $txResult;
        });

        return is_array($result) ? $result : ['status' => 'error'];
    }

    /**
     * Zero-Blindness JIT: sincroniza las asignaciones del usuario durante el callback OAuth
     * usando el bloque `organigrama` de `/sso/userinfo`. Nunca interrumpe el login ante fallos de red.
     *
     * @param  array<string, mixed>  $organigramaInfo
     */
    public function syncUserAssignmentsJit(Usuario $usuario, array $organigramaInfo): void
    {
        if (config('sso.organigrama_sync') !== true) {
            return;
        }

        if (! $this->boolVal($organigramaInfo['sync_enabled'] ?? false)) {
            return;
        }

        $misAsignaciones = $this->listOfArrays($organigramaInfo['mis_asignaciones'] ?? []);

        $versionesReferenciadas = [];
        foreach ($misAsignaciones as $item) {
            $vUuid = $this->str($item['version_uuid'] ?? '');
            if ($vUuid !== '') {
                $versionesReferenciadas[$vUuid] = true;
            }
        }

        $necesitaPull = $this->organigramaService->versionVigente() === null;
        if (! $necesitaPull && $versionesReferenciadas !== []) {
            $existentesCount = OrganigramaVersion::query()
                ->whereIn('uuid', array_keys($versionesReferenciadas))
                ->count();
            if ($existentesCount < count($versionesReferenciadas)) {
                $necesitaPull = true;
            }
        }

        if ($necesitaPull) {
            try {
                $this->pullSnapshot(false);
            } catch (\Throwable $e) {
                Log::channel('sso')->warning('JIT organigrama pullSnapshot falló durante login', [
                    'usuario_id' => $usuario->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($misAsignaciones === []) {
            return;
        }

        // Agrupar asignaciones del usuario por version_uuid
        /** @var array<string, list<array<string, mixed>>> $porVersion */
        $porVersion = [];
        foreach ($misAsignaciones as $item) {
            $vUuid = $this->str($item['version_uuid'] ?? '');
            if ($vUuid === '') {
                continue;
            }
            $porVersion[$vUuid][] = $item;
        }

        OrganigramaSyncContext::run(function () use ($usuario, $porVersion): void {
            foreach ($porVersion as $vUuid => $items) {
                $version = OrganigramaVersion::query()
                    ->where('uuid', $vUuid)
                    ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
                    ->first();

                if (! $version instanceof OrganigramaVersion) {
                    continue;
                }

                $uuidsPresentes = [];
                foreach ($items as $asigData) {
                    $asigUuid = $this->str($asigData['uuid'] ?? '');
                    $areaUuid = $this->str($asigData['area_uuid'] ?? '');
                    $puestoUuid = $this->str($asigData['puesto_uuid'] ?? '');

                    if ($asigUuid === '' || $areaUuid === '' || $puestoUuid === '') {
                        continue;
                    }

                    $areaId = $this->resolveAreaId($areaUuid);
                    $puestoId = $this->resolvePuestoId($puestoUuid);

                    if ($areaId === null || $puestoId === null) {
                        continue;
                    }

                    $uuidsPresentes[$asigUuid] = true;

                    $asig = OrganigramaAsignacion::withTrashed()
                        ->where('uuid', $asigUuid)
                        ->first();

                    if ($asig instanceof OrganigramaAsignacion) {
                        if ($asig->trashed()) {
                            $asig->restore();
                        }
                        $asig->fill([
                            'organigrama_version_id' => $version->id,
                            'area_id' => $areaId,
                            'usuario_id' => $usuario->id,
                            'puesto_cargo_id' => $puestoId,
                            'es_titular' => $this->boolVal($asigData['es_titular'] ?? false),
                            'fecha_inicio' => $this->nullableStr($asigData['fecha_inicio'] ?? null),
                            'fecha_fin' => $this->nullableStr($asigData['fecha_fin'] ?? null),
                            'activo' => true,
                            'sso_managed' => true,
                        ]);
                        $asig->save();
                    } else {
                        OrganigramaAsignacion::create([
                            'uuid' => $asigUuid,
                            'organigrama_version_id' => $version->id,
                            'area_id' => $areaId,
                            'usuario_id' => $usuario->id,
                            'puesto_cargo_id' => $puestoId,
                            'es_titular' => $this->boolVal($asigData['es_titular'] ?? false),
                            'fecha_inicio' => $this->nullableStr($asigData['fecha_inicio'] ?? null),
                            'fecha_fin' => $this->nullableStr($asigData['fecha_fin'] ?? null),
                            'activo' => true,
                            'sso_managed' => true,
                        ]);
                    }
                }

                // Desactivar asignaciones sso_managed del usuario en esta versión que ya no vienen en userinfo
                if ($uuidsPresentes !== []) {
                    $sobrantes = OrganigramaAsignacion::query()
                        ->where('organigrama_version_id', $version->id)
                        ->where('usuario_id', $usuario->id)
                        ->where('sso_managed', true)
                        ->whereNotIn('uuid', array_keys($uuidsPresentes))
                        ->get();

                    foreach ($sobrantes as $sobrante) {
                        $sobrante->activo = false;
                        $sobrante->save();
                        $sobrante->delete();
                    }
                }

                $this->organigramaService->limpiarCacheSubarboles($version->id);
                $this->organigramaService->limpiarCacheDelegacionesDeUsuario($usuario->id, $version->id);
            }
        });
    }

    // ── Helpers de sincronización ─────────────────────────────────────────────

    /**
     * @param  list<array<string, mixed>>  $tiposUnidadPayload
     * @param  list<array<string, mixed>>  $versionesPayload
     * @return array<string, int>
     */
    private function syncTiposUnidad(array $tiposUnidadPayload, array $versionesPayload): array
    {
        $padre = Catalogo::withTrashed()
            ->where('catalogo', 'TIPO_UNIDAD')
            ->whereNull('catalogo_id')
            ->first();

        if ($padre instanceof Catalogo) {
            if ($padre->trashed()) {
                $padre->restore();
            }
            if ($padre->activo !== 'true') {
                $padre->activo = 'true';
                $padre->save();
            }
        } else {
            $padre = Catalogo::create([
                'catalogo_id' => null,
                'catalogo' => 'TIPO_UNIDAD',
                'etiqueta' => 'Tipo de Unidad Administrativa',
                'activo' => 'true',
                'orden' => 1,
                'valor' => null,
            ]);
        }

        // Combinar tipos_unidad explícitos con los que vengan dentro de nodos
        /** @var array<string, array{etiqueta: string, valor: string, orden: int}> $porSlug */
        $porSlug = [];
        $ordenFallback = 1;

        foreach ($tiposUnidadPayload as $tu) {
            $slug = $this->str($tu['catalogo'] ?? '');
            if ($slug === '') {
                continue;
            }
            $porSlug[$slug] = [
                'etiqueta' => $this->str($tu['etiqueta'] ?? $slug),
                'valor' => $this->str($tu['valor'] ?? 'normal'),
                'orden' => $this->intVal($tu['orden'] ?? $ordenFallback),
            ];
            $ordenFallback++;
        }

        foreach ($versionesPayload as $versionData) {
            foreach ($this->listOfArrays($versionData['nodos'] ?? []) as $nodoData) {
                $slug = $this->str($nodoData['tipo_unidad_catalogo'] ?? '');
                if ($slug === '' || isset($porSlug[$slug])) {
                    continue;
                }
                $porSlug[$slug] = [
                    'etiqueta' => $this->str($nodoData['tipo_unidad_etiqueta'] ?? $slug),
                    'valor' => $this->str($nodoData['tipo_unidad_valor'] ?? 'normal'),
                    'orden' => $ordenFallback++,
                ];
            }
        }

        /** @var array<string, int> $map */
        $map = [];

        foreach ($porSlug as $slug => $meta) {
            $item = Catalogo::withTrashed()
                ->where('catalogo', $slug)
                ->first();

            if ($item instanceof Catalogo) {
                if ($item->trashed()) {
                    $item->restore();
                }
                $item->fill([
                    'catalogo_id' => $padre->id,
                    'etiqueta' => $meta['etiqueta'],
                    'valor' => $meta['valor'],
                    'orden' => $meta['orden'],
                    'activo' => 'true',
                ]);
                $item->save();
            } else {
                $item = Catalogo::create([
                    'catalogo_id' => $padre->id,
                    'catalogo' => $slug,
                    'etiqueta' => $meta['etiqueta'],
                    'valor' => $meta['valor'],
                    'orden' => $meta['orden'],
                    'activo' => 'true',
                ]);
            }

            $map[$slug] = $item->id;
        }

        // Incluir hijos ya existentes en el mapa para fallbacks
        $hijosExistentes = Catalogo::query()
            ->where('catalogo_id', $padre->id)
            ->get();
        foreach ($hijosExistentes as $hijo) {
            if (! isset($map[$hijo->catalogo])) {
                $map[$hijo->catalogo] = $hijo->id;
            }
        }

        Cache::forget('cat_slug_TIPO_UNIDAD');
        Cache::forget("cat_children_{$padre->id}");

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $dependenciasPayload
     * @return array<string, int>
     */
    private function syncDependencias(array $dependenciasPayload): array
    {
        /** @var array<string, int> $map */
        $map = [];

        foreach ($dependenciasPayload as $item) {
            $uuid = $this->str($item['uuid'] ?? '');
            $codigo = $this->str($item['codigo'] ?? '');
            if ($uuid === '' || $codigo === '') {
                continue;
            }

            $dep = Dependencia::withTrashed()->where('uuid', $uuid)->first()
                ?? Dependencia::withTrashed()->where('codigo', $codigo)->first();

            $attrs = [
                'uuid' => $uuid,
                'codigo' => $codigo,
                'siglas' => $this->nullableStr($item['siglas'] ?? null),
                'nombre' => $this->str($item['nombre'] ?? $codigo),
                'activo' => $this->boolVal($item['activo'] ?? true),
                'sso_managed' => true,
            ];

            if ($dep instanceof Dependencia) {
                if ($dep->trashed()) {
                    $dep->restore();
                }
                $dep->fill($attrs);
                $dep->save();
            } else {
                $dep = Dependencia::create($attrs);
            }

            $map[$uuid] = $dep->id;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $puestosPayload
     * @return array<string, int>
     */
    private function syncPuestosCargos(array $puestosPayload): array
    {
        /** @var array<string, int> $map */
        $map = [];

        foreach ($puestosPayload as $item) {
            $uuid = $this->str($item['uuid'] ?? '');
            $codigo = $this->str($item['codigo'] ?? '');
            if ($uuid === '' || $codigo === '') {
                continue;
            }

            $puesto = PuestoCargo::withTrashed()->where('uuid', $uuid)->first()
                ?? PuestoCargo::withTrashed()->where('codigo', $codigo)->first();

            $attrs = [
                'uuid' => $uuid,
                'codigo' => $codigo,
                'nombre' => $this->str($item['nombre'] ?? $codigo),
                'nivel_sugerido' => $this->intVal($item['nivel_sugerido'] ?? 1),
                'activo' => $this->boolVal($item['activo'] ?? true),
                'sso_managed' => true,
            ];

            if ($puesto instanceof PuestoCargo) {
                if ($puesto->trashed()) {
                    $puesto->restore();
                }
                $puesto->fill($attrs);
                $puesto->save();
            } else {
                $puesto = PuestoCargo::create($attrs);
            }

            $map[$uuid] = $puesto->id;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $areasCatalogoPayload
     * @param  list<array<string, mixed>>  $versionesPayload
     * @param  array<string, int>  $depMap
     * @param  array<string, int>  $tiposUnidadMap
     * @return array<string, int>
     */
    private function syncAreas(
        array $areasCatalogoPayload,
        array $versionesPayload,
        array $depMap,
        array $tiposUnidadMap
    ): array {
        // Combinar areas_catalogo y nodos de versiones_vigentes indexados por uuid
        /** @var array<string, array<string, mixed>> $areasCombinadas */
        $areasCombinadas = [];

        foreach ($areasCatalogoPayload as $areaData) {
            $uuid = $this->str($areaData['uuid'] ?? '');
            if ($uuid !== '') {
                $areasCombinadas[$uuid] = $areaData;
            }
        }

        foreach ($versionesPayload as $versionData) {
            foreach ($this->listOfArrays($versionData['nodos'] ?? []) as $nodoData) {
                $uuid = $this->str($nodoData['area_uuid'] ?? '');
                if ($uuid === '') {
                    continue;
                }
                $areasCombinadas[$uuid] = [
                    'uuid' => $uuid,
                    'dependencia_uuid' => $nodoData['dependencia_uuid'] ?? ($areasCombinadas[$uuid]['dependencia_uuid'] ?? ''),
                    'padre_area_uuid' => $nodoData['padre_area_uuid'] ?? ($areasCombinadas[$uuid]['padre_area_uuid'] ?? null),
                    'area_sucesora_uuid' => $nodoData['area_sucesora_uuid'] ?? ($areasCombinadas[$uuid]['area_sucesora_uuid'] ?? null),
                    'tipo_unidad_catalogo' => $nodoData['tipo_unidad_catalogo'] ?? ($areasCombinadas[$uuid]['tipo_unidad_catalogo'] ?? ''),
                    'nivel_jerarquico' => $nodoData['nivel_jerarquico'] ?? ($areasCombinadas[$uuid]['nivel_jerarquico'] ?? 1),
                    'codigo' => $nodoData['codigo'] ?? ($areasCombinadas[$uuid]['codigo'] ?? ''),
                    'siglas' => $nodoData['siglas'] ?? ($areasCombinadas[$uuid]['siglas'] ?? null),
                    'nombre' => $nodoData['nombre'] ?? ($areasCombinadas[$uuid]['nombre'] ?? ''),
                    'activo' => $nodoData['activo'] ?? ($areasCombinadas[$uuid]['activo'] ?? true),
                ];
            }
        }

        /** @var array<string, int> $areaMap */
        $areaMap = [];
        /** @var array<string, Area> $modelosPorUuid */
        $modelosPorUuid = [];

        // Primera pasada: crear/actualizar áreas preservando ID local (sin FKs padre/sucesora todavía)
        foreach ($areasCombinadas as $uuid => $item) {
            $codigo = $this->str($item['codigo'] ?? '');
            if ($codigo === '') {
                continue;
            }

            $depUuid = $this->str($item['dependencia_uuid'] ?? '');
            $dependenciaId = $depMap[$depUuid] ?? $this->resolveDependenciaId($depUuid);
            if ($dependenciaId === null) {
                continue;
            }

            $tipoSlug = $this->str($item['tipo_unidad_catalogo'] ?? '');
            $tipoUnidadId = $tiposUnidadMap[$tipoSlug] ?? $this->defaultTipoUnidadId($tiposUnidadMap);

            $area = Area::withTrashed()->where('uuid', $uuid)->first()
                ?? Area::withTrashed()->where('codigo', $codigo)->first();

            $attrs = [
                'uuid' => $uuid,
                'dependencia_id' => $dependenciaId,
                'tipo_unidad_id' => $tipoUnidadId,
                'nivel_jerarquico' => $this->intVal($item['nivel_jerarquico'] ?? 1),
                'codigo' => $codigo,
                'siglas' => $this->nullableStr($item['siglas'] ?? null),
                'nombre' => $this->str($item['nombre'] ?? $codigo),
                'activo' => $this->boolVal($item['activo'] ?? true),
                'sso_managed' => true,
            ];

            if ($area instanceof Area) {
                if ($area->trashed()) {
                    $area->restore();
                }
                $area->fill($attrs);
                $area->save();
            } else {
                $area = Area::create(array_merge($attrs, [
                    'area_padre_id' => null,
                    'area_sucesora_id' => null,
                ]));
            }

            $areaMap[$uuid] = $area->id;
            $modelosPorUuid[$uuid] = $area;
        }

        // Segunda pasada: resolver area_padre_id y area_sucesora_id por UUID
        foreach ($areasCombinadas as $uuid => $item) {
            if (! isset($modelosPorUuid[$uuid])) {
                continue;
            }

            $area = $modelosPorUuid[$uuid];
            $padreUuid = $this->nullableStr($item['padre_area_uuid'] ?? null);
            $sucesoraUuid = $this->nullableStr($item['area_sucesora_uuid'] ?? null);

            $padreId = $padreUuid !== null ? ($areaMap[$padreUuid] ?? $this->resolveAreaId($padreUuid)) : null;
            $sucesoraId = $sucesoraUuid !== null ? ($areaMap[$sucesoraUuid] ?? $this->resolveAreaId($sucesoraUuid)) : null;

            if ($area->area_padre_id !== $padreId || $area->area_sucesora_id !== $sucesoraId) {
                $area->area_padre_id = $padreId;
                $area->area_sucesora_id = $sucesoraId;
                $area->save();
            }
        }

        return $areaMap;
    }

    /**
     * @param  list<array<string, mixed>>  $usuariosPayload
     * @return array<string, int>
     */
    private function provisionarUsuarios(array $usuariosPayload): array
    {
        /** @var array<string, int> $map */
        $map = [];

        if ($usuariosPayload === []) {
            return $map;
        }

        $rawStatusId = Catalogo::query()->where('catalogo', 'USR_ACTIVO')->value('id');
        $statusActivoId = is_numeric($rawStatusId) ? (int) $rawStatusId : 1;

        foreach ($usuariosPayload as $item) {
            $uuid = $this->str($item['uuid'] ?? '');
            $correo = $this->str($item['correo'] ?? '');
            $username = $this->str($item['usuario'] ?? '');

            if ($uuid === '') {
                continue;
            }

            $usuario = Usuario::withTrashed()->where('uuid', $uuid)->first();

            if ($usuario === null && $correo !== '') {
                $usuario = Usuario::withTrashed()->where('correo', $correo)->first();
            }

            if ($usuario === null && $username !== '') {
                $usuario = Usuario::withTrashed()->where('usuario', $username)->first();
            }

            if ($usuario instanceof Usuario) {
                if ($usuario->trashed()) {
                    $usuario->restore();
                }
                $usuario->uuid = $uuid;
                $usuario->sso_managed = true;
                $usuario->save();
            } else {
                $usuario = Usuario::create([
                    'uuid' => $uuid,
                    'usuario' => $username !== '' ? $username : ($correo !== '' ? $correo : 'sso_' . substr($uuid, 0, 8)),
                    'nombres' => $this->str($item['nombres'] ?? 'Usuario'),
                    'apellido_paterno' => $this->str($item['apellido_paterno'] ?? 'SSO'),
                    'apellido_materno' => $this->nullableStr($item['apellido_materno'] ?? null),
                    'correo' => $correo !== '' ? $correo : ($uuid . '@sso.local'),
                    'password' => Hash::make(Str::random(40)),
                    'cat_status' => $statusActivoId,
                    'sso_managed' => true,
                    'must_change_password' => false,
                    'email_verified_at' => Carbon::now(),
                ]);
            }

            $map[$uuid] = $usuario->id;
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $asigData
     * @param  array<string, int>  $areaMap
     * @param  array<string, int>  $userMap
     * @param  array<string, int>  $puestoMap
     */
    private function upsertAsignacionEnVersion(
        OrganigramaVersion $version,
        array $asigData,
        array $areaMap,
        array $userMap,
        array $puestoMap
    ): ?int {
        $asigUuid = $this->str($asigData['uuid'] ?? '');
        $areaUuid = $this->str($asigData['area_uuid'] ?? '');
        $usuarioUuid = $this->str($asigData['usuario_uuid'] ?? '');
        $puestoUuid = $this->str($asigData['puesto_uuid'] ?? '');

        if ($asigUuid === '' || $areaUuid === '' || $usuarioUuid === '' || $puestoUuid === '') {
            return null;
        }

        $areaId = $areaMap[$areaUuid] ?? $this->resolveAreaId($areaUuid);
        $usuarioId = $userMap[$usuarioUuid] ?? $this->resolveUsuarioId($usuarioUuid);
        $puestoId = $puestoMap[$puestoUuid] ?? $this->resolvePuestoId($puestoUuid);

        if ($areaId === null || $usuarioId === null || $puestoId === null) {
            return null;
        }

        $attrs = [
            'uuid' => $asigUuid,
            'sso_managed' => true,
            'organigrama_version_id' => $version->id,
            'area_id' => $areaId,
            'usuario_id' => $usuarioId,
            'puesto_cargo_id' => $puestoId,
            'es_titular' => $this->boolVal($asigData['es_titular'] ?? false),
            'fecha_inicio' => $this->nullableStr($asigData['fecha_inicio'] ?? null),
            'fecha_fin' => $this->nullableStr($asigData['fecha_fin'] ?? null),
            'activo' => true,
            'documento_numero' => $this->nullableStr($asigData['documento_numero'] ?? null),
            'documento_fecha' => $this->nullableStr($asigData['documento_fecha'] ?? null),
            'documento_archivo_sha256' => $this->nullableStr($asigData['documento_archivo_sha256'] ?? null),
        ];

        $existente = OrganigramaAsignacion::withTrashed()->where('uuid', $asigUuid)->first();

        if ($existente instanceof OrganigramaAsignacion) {
            if ($existente->trashed()) {
                $existente->restore();
            }
            $existente->fill($attrs);
            $existente->save();
        } else {
            OrganigramaAsignacion::create($attrs);
        }

        return $usuarioId;
    }

    /**
     * Revoca delegaciones locales activas cuyo otorgante ya no sea titular activo
     * del área origen en ninguna versión definitiva vigente.
     *
     * @return list<int> IDs de usuarios afectados (otorgantes y delegados)
     */
    private function revocarDelegacionesHuerfanas(): array
    {
        $versionesVigentesIds = OrganigramaVersion::query()
            ->where('estado', OrganigramaVersion::ESTADO_DEFINITIVA)
            ->where('es_vigente', true)
            ->pluck('id')
            ->all();

        $delegacionesActivas = OrganigramaDelegacion::query()
            ->where('activo', true)
            ->get();

        /** @var list<int> $usuariosAfectados */
        $usuariosAfectados = [];

        foreach ($delegacionesActivas as $delegacion) {
            $sigueSiendoTitular = $versionesVigentesIds !== [] && OrganigramaAsignacion::query()
                ->whereIn('organigrama_version_id', $versionesVigentesIds)
                ->where('area_id', $delegacion->area_origen_id)
                ->where('usuario_id', $delegacion->usuario_otorgante_id)
                ->where('es_titular', true)
                ->where('activo', true)
                ->exists();

            if (! $sigueSiendoTitular) {
                $delegacion->activo = false;
                $delegacion->revocado_en = Carbon::now();
                $delegacion->observaciones = 'Delegación revocada automáticamente por sincronización de organigrama SSO.';
                $delegacion->save();

                $usuariosAfectados[] = $delegacion->usuario_otorgante_id;
                $usuariosAfectados[] = $delegacion->usuario_delegado_id;
            }
        }

        return array_values(array_unique($usuariosAfectados));
    }

    // ── Resolvers y type helpers estrictos ────────────────────────────────────

    private function resolveDependenciaId(string $uuid): ?int
    {
        if ($uuid === '') {
            return null;
        }
        $id = Dependencia::withTrashed()->where('uuid', $uuid)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    private function resolveAreaId(string $uuid): ?int
    {
        if ($uuid === '') {
            return null;
        }
        $id = Area::withTrashed()->where('uuid', $uuid)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    private function resolvePuestoId(string $uuid): ?int
    {
        if ($uuid === '') {
            return null;
        }
        $id = PuestoCargo::withTrashed()->where('uuid', $uuid)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    private function resolveUsuarioId(string $uuid): ?int
    {
        if ($uuid === '') {
            return null;
        }
        $id = Usuario::withTrashed()->where('uuid', $uuid)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @param  array<string, int>  $tiposUnidadMap
     */
    private function defaultTipoUnidadId(array $tiposUnidadMap): int
    {
        foreach ($tiposUnidadMap as $id) {
            return $id;
        }

        $padreId = Catalogo::query()->where('catalogo', 'TIPO_UNIDAD')->whereNull('catalogo_id')->value('id');
        if (is_numeric($padreId)) {
            $hijoId = Catalogo::query()->where('catalogo_id', (int) $padreId)->value('id');
            if (is_numeric($hijoId)) {
                return (int) $hijoId;
            }
        }

        throw new \RuntimeException('No existe ningún catálogo TIPO_UNIDAD disponible para asignar al área.');
    }

    /**
     * @return array<string, mixed>
     */
    private function arrayVal(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listOfArrays(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $out[] = $item;
            }
        }

        return $out;
    }

    private function str(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return '';
    }

    private function nullableStr(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $s = $this->str($value);

        return $s !== '' ? $s : null;
    }

    private function intVal(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function boolVal(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['true', '1', 'si', 'yes'], true);
        }

        return (bool) $value;
    }
}
