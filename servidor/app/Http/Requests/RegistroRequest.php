<?php

namespace App\Http\Requests;

use App\Validacion\Contrasena;
use App\Validacion\CorreoSinCuenta;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Los datos del registro: el nombre, el correo y la contraseña. Cualquier otro campo, como un rol, se ignora
 * (registro-E01).
 *
 * El nombre es obligatorio desde el 2026-12-15 (registro-E36; grado D,
 * openspec/changes/registro-e-inicio-de-sesion/design.md): la lavandería y el repartidor necesitan saber a quién
 * recogen. Laravel quita los espacios de los lados y deja vacío lo que queda en blanco, así que un nombre de puros
 * espacios se rechaza igual que uno que falta. Las reglas y los mensajes son los del perfil (CambiarPerfilRequest).
 */
class RegistroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['bail', 'required', 'string', 'email', 'max:255', new CorreoSinCuenta],
            'password' => Contrasena::reglas(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Escribe tu nombre.',
            'nombre.string' => 'El nombre va en texto.',
            'nombre.max' => 'El nombre es demasiado largo.',
            'correo.required' => 'Escribe tu correo.',
            'correo.string' => 'El correo no es válido.',
            'correo.email' => 'El correo no es válido.',
            'correo.max' => 'El correo no puede tener más de :max caracteres.',
            ...Contrasena::mensajes(),
        ];
    }
}
