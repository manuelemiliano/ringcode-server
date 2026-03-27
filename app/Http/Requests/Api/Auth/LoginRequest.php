<?php

namespace App\Http\Requests\Api\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * LoginRequest
 *
 * Valida las credenciales de acceso a la API.
 * Usa el campo 'usuario' (username) o 'correo' (email) como identificador,
 * adaptado al modelo App\Models\Usuario del sistema Mañutí v12.
 *
 * @property-read string $login    Valor del campo de acceso (usuario o correo)
 * @property-read string $password Contraseña en texto plano
 * @property-read string $device_name Nombre del dispositivo (requerido por Sanctum para tokens nombrados)
 */
class LoginRequest extends FormRequest
{
    /**
     * Cualquier cliente de API puede hacer login.
     * La autorización real se maneja en el controlador (credenciales + estatus).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación estrictas.
     *
     * @return array<string, list<string|\Illuminate\Contracts\Validation\Rule>>
     */
    public function rules(): array
    {
        return [
            // Aceptamos 'usuario' (username) o 'correo' (email) como login
            'login'       => ['required', 'string', 'min:3', 'max:255'],
            'password'    => ['required', 'string', 'min:8', 'max:128'],
            // Sanctum: el nombre del token identifica al dispositivo en personal_access_tokens
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * Mensajes de error en español, sin revelar qué campo falló por seguridad.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'login.required'       => 'El campo de acceso (usuario o correo) es obligatorio.',
            'login.min'            => 'El identificador de acceso no es válido.',
            'password.required'    => 'La contraseña es obligatoria.',
            'password.min'         => 'La contraseña no cumple el formato requerido.',
            'device_name.required' => 'Se requiere el nombre del dispositivo para emitir el token.',
            'device_name.max'      => 'El nombre del dispositivo no debe exceder 100 caracteres.',
        ];
    }

    /**
     * Intercepta el fallo de validación y devuelve JSON 422.
     * Garantiza que NUNCA se retorne una redirección (stateless puro).
     */
    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(
            response()->json([
                'success' => false,
                'code'    => 422,
                'message' => 'Los datos proporcionados no son válidos.',
                'errors'  => $validator->errors(),
            ], 422)
        );
    }
}
