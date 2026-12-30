<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Requests;

use App\Enums\AuditCaptureMode;
use App\Enums\AuditPolicyScope;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Requests\AuditPolicyRequest;
use App\Models\AuditPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FormRequestsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function login_request_autoriza_valida_y_formatea_error_422_json(): void
    {
        $request = new LoginRequest();
        $this->assertTrue($request->authorize());

        $rules = $request->rules();
        $messages = $request->messages();

        $valid = Validator::make([
            'login' => 'usuario1',
            'password' => 'secreto123',
            'device_name' => 'Flutter iOS',
        ], $rules, $messages);
        $this->assertFalse($valid->fails());

        $invalid = Validator::make([
            'login' => 'ab',
            'password' => '123',
            'device_name' => '',
        ], $rules, $messages);
        $this->assertTrue($invalid->fails());
        $this->assertSame('El identificador de acceso no es válido.', $invalid->errors()->first('login'));
        $this->assertSame('La contraseña no cumple el formato requerido.', $invalid->errors()->first('password'));

        // Probar failedValidation -> HttpResponseException 422 JSON
        $ref = new \ReflectionMethod($request, 'failedValidation');
        try {
            $ref->invoke($request, $invalid);
            $this->fail('Se esperaba HttpResponseException');
        } catch (HttpResponseException $e) {
            $response = $e->getResponse();
            $this->assertSame(422, $response->getStatusCode());
            $data = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertFalse($data['success']);
            $this->assertSame(422, $data['code']);
            $this->assertArrayHasKey('errors', $data);
        }
    }

    #[Test]
    public function audit_policy_request_normaliza_listas_booleans_alcance_y_reglas_unicas(): void
    {
        $existing = AuditPolicy::factory()->forPermission('users.update')->create();

        // Simular prepareForValidation con alcance 'permission' y campos sucios de otros alcances
        $req = AuditPolicyRequest::create('/admin/auditoria/politicas', 'POST', [
            'name' => 'Política Prueba',
            'scope_type' => AuditPolicyScope::Permission->value,
            'permission_slug' => '  users.create  ',
            'module' => 'DebeAnularse',
            'event_key' => 'DebeAnularse',
            'is_active' => '1',
            'is_auditable' => 'true',
            'inherit_global_pii' => '0',
            'legal_hold_default' => '1',
            'capture_mode' => AuditCaptureMode::PayloadFiltered->value,
            'allowlist' => "nombres, correo\ncorreo, rfc",
            'denylist' => '["password", "secret", "password"]',
            'masked_fields' => [' telefono ', '', 'telefono'],
            'sampling_rate' => 100,
            'retention_days' => '',
            'priority' => '',
        ]);

        $prepare = new \ReflectionMethod($req, 'prepareForValidation');
        $prepare->invoke($req);

        $this->assertSame('users.create', $req->input('permission_slug'));
        $this->assertNull($req->input('module'));
        $this->assertNull($req->input('event_key'));
        $this->assertTrue($req->input('is_active'));
        $this->assertTrue($req->input('is_auditable'));
        $this->assertFalse($req->input('inherit_global_pii'));
        $this->assertTrue($req->input('legal_hold_default'));
        $this->assertSame(['nombres', 'correo', 'rfc'], $req->input('allowlist'));
        $this->assertSame(['password', 'secret'], $req->input('denylist'));
        $this->assertSame(['telefono'], $req->input('masked_fields'));
        $this->assertNull($req->input('retention_days'));
        $this->assertSame(0, $req->input('priority'));

        $this->assertTrue($req->authorize());
        $validator = Validator::make($req->all(), $req->rules(), $req->messages());
        $this->assertFalse($validator->fails());

        // Duplicado en creación falla
        $dupData = array_merge($req->all(), ['permission_slug' => 'users.update']);
        $dupValidator = Validator::make($dupData, $req->rules(), $req->messages());
        $this->assertTrue($dupValidator->fails());
        $this->assertArrayHasKey('permission_slug', $dupValidator->errors()->toArray());

        // En actualización ignorando su propio ID pasa
        $route = new Route('PUT', '/admin/auditoria/politicas/{policy}', static fn () => null);
        $route->bind($req);
        $route->setParameter('policy', $existing);
        $req->setRouteResolver(static fn (): Route => $route);

        $updateValidator = Validator::make($dupData, $req->rules(), $req->messages());
        $this->assertFalse($updateValidator->fails());
    }
}
