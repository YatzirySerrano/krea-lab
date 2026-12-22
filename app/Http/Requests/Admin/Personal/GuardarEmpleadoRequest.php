<?php

namespace App\Http\Requests\Admin\Personal;

use App\Http\Requests\Admin\Compras\GuardarProveedorRequest;
use App\Models\Empleado;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de empleados. Los datos personales sensibles solo se aceptan si el actor tiene
 * `personal.datos_sensibles.consultar`; de lo contrario se descartan aunque vengan en la solicitud.
 */
class GuardarEmpleadoRequest extends FormRequest
{
    /**
     * CURP: 4 letras, fecha AAMMDD, sexo (H/M/X), entidad (2 letras), 3 consonantes internas, homoclave y dígito.
     */
    public const string PATRON_CURP = '/^[A-Z][AEIOUX][A-Z]{2}\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])[HMX][A-Z]{2}[B-DF-HJ-NP-TV-Z]{3}[A-Z\d]\d$/';

    public function authorize(): bool
    {
        $empleado = $this->empleado();

        return $empleado === null
            ? $this->user()?->can('create', Empleado::class) ?? false
            : $this->user()?->can('update', $empleado) ?? false;
    }

    public function puedeCapturarDatosSensibles(): bool
    {
        return $this->user()?->can('personal.datos_sensibles.consultar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['curp', 'rfc'] as $campo) {
            if (is_string($this->input($campo))) {
                $this->merge([$campo => mb_strtoupper((string) preg_replace('/[\s-]+/', '', $this->input($campo)))]);
            }
        }

        if (is_string($this->input('numero_empleado'))) {
            $this->merge(['numero_empleado' => mb_strtoupper((string) preg_replace('/\s+/', '', $this->input('numero_empleado')))]);
        }

        if (is_string($this->input('nss'))) {
            $this->merge(['nss' => (string) preg_replace('/\D+/', '', $this->input('nss'))]);
        }

        if (is_string($this->input('correo_laboral'))) {
            $this->merge(['correo_laboral' => mb_strtolower(trim($this->input('correo_laboral')))]);
        }

        foreach ([...Empleado::CAMPOS_SENSIBLES, 'numero_empleado', 'correo_laboral', 'telefono_laboral', 'usuario_id', 'departamento_id', 'puesto_id', 'jefe_id', 'horario_trabajo_id'] as $campo) {
            if ($this->input($campo) === '') {
                $this->merge([$campo => null]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $empleado = $this->empleado();

        $reglas = [
            'numero_empleado' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9._\/-]+$/', Rule::unique('empleados', 'numero_empleado')->ignore($empleado?->id)],
            'nombres' => ['required', 'string', 'max:120'],
            'apellidos' => ['required', 'string', 'max:160'],
            'correo_laboral' => ['nullable', 'email', 'max:255'],
            'telefono_laboral' => ['nullable', 'string', 'max:30'],
            'usuario_id' => ['nullable', 'integer', Rule::exists('users', 'id'), Rule::unique('empleados', 'usuario_id')->ignore($empleado?->id)],
            'departamento_id' => ['nullable', 'integer', Rule::exists('departamentos', 'id')->where('activo', true)],
            'puesto_id' => ['nullable', 'integer', Rule::exists('puestos', 'id')->where('activo', true)],
            'jefe_id' => ['nullable', 'integer', Rule::exists('empleados', 'id'), ...($empleado ? [Rule::notIn([$empleado->id])] : [])],
            'horario_trabajo_id' => ['nullable', 'integer', Rule::exists('horarios_trabajo', 'id')->where('activo', true)],
            'fecha_ingreso' => ['required', 'date_format:Y-m-d'],
        ];

        if ($empleado !== null) {
            // Un catálogo desactivado después de asignarse se conserva en el empleado.
            $reglas['departamento_id'] = ['nullable', 'integer', Rule::exists('departamentos', 'id')->where(fn ($q) => $q->where('activo', true)->orWhere('id', $empleado->departamento_id))];
            $reglas['puesto_id'] = ['nullable', 'integer', Rule::exists('puestos', 'id')->where(fn ($q) => $q->where('activo', true)->orWhere('id', $empleado->puesto_id))];
            $reglas['horario_trabajo_id'] = ['nullable', 'integer', Rule::exists('horarios_trabajo', 'id')->where(fn ($q) => $q->where('activo', true)->orWhere('id', $empleado->horario_trabajo_id))];
        }

        if ($this->puedeCapturarDatosSensibles()) {
            $reglas += [
                'curp' => ['nullable', 'string', 'size:18', 'regex:'.self::PATRON_CURP],
                'rfc' => ['nullable', 'string', 'min:12', 'max:13', 'regex:'.GuardarProveedorRequest::PATRON_RFC],
                'nss' => ['nullable', 'string', 'regex:/^\d{11}$/'],
                'fecha_nacimiento' => ['nullable', 'date_format:Y-m-d', 'before:today'],
                'domicilio' => ['nullable', 'string', 'max:500'],
                'contacto_emergencia_nombre' => ['nullable', 'string', 'max:160'],
                'contacto_emergencia_telefono' => ['nullable', 'string', 'max:30'],
                'contacto_emergencia_parentesco' => ['nullable', 'string', 'max:60'],
            ];
        }

        return $reglas;
    }

    /**
     * Datos validados; los sensibles solo si el actor puede capturarlos.
     *
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        /** @var array<string, mixed> $datos */
        $datos = $this->validated();

        if (! $this->puedeCapturarDatosSensibles()) {
            $datos = array_diff_key($datos, array_flip(Empleado::CAMPOS_SENSIBLES));
        }

        return $datos;
    }

    private function empleado(): ?Empleado
    {
        $empleado = $this->route('empleado');

        return $empleado instanceof Empleado ? $empleado : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'numero_empleado' => 'número de empleado',
            'correo_laboral' => 'correo laboral',
            'telefono_laboral' => 'teléfono laboral',
            'usuario_id' => 'cuenta de usuario',
            'departamento_id' => 'departamento',
            'puesto_id' => 'puesto',
            'jefe_id' => 'responsable',
            'horario_trabajo_id' => 'horario',
            'fecha_ingreso' => 'fecha de ingreso',
            'curp' => 'CURP',
            'rfc' => 'RFC',
            'nss' => 'NSS',
            'fecha_nacimiento' => 'fecha de nacimiento',
            'contacto_emergencia_nombre' => 'nombre del contacto de emergencia',
            'contacto_emergencia_telefono' => 'teléfono del contacto de emergencia',
            'contacto_emergencia_parentesco' => 'parentesco',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'curp.regex' => 'La CURP no tiene un formato válido (18 caracteres).',
            'curp.size' => 'La CURP debe tener 18 caracteres.',
            'rfc.regex' => 'El RFC no tiene un formato válido.',
            'nss.regex' => 'El NSS debe tener 11 dígitos.',
            'numero_empleado.regex' => 'El número de empleado solo admite letras, dígitos, punto, guion, guion bajo y diagonal.',
            'usuario_id.unique' => 'Esa cuenta ya está ligada a otro empleado.',
            'jefe_id.not_in' => 'El empleado no puede ser su propio responsable.',
        ];
    }
}
