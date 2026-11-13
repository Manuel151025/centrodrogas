<?php

use Illuminate\Support\Facades\Schema;

/*
 * Los nombres de tabla y columna son los del doc 03 §6.3, exactamente. Si
 * esta prueba falla, cambió el esquema o cambió el documento, y uno de los
 * dos tiene que alcanzar al otro.
 */

it('crea la tabla con las columnas exactas del doc 03 §6.3', function (string $tabla, array $columnas) {
    expect(Schema::getColumnListing($tabla))->toEqualCanonicalizing($columnas);
})->with([
    'users' => ['users', [
        'id', 'drogueria_id', 'nombre', 'apellidos', 'tipo_documento', 'numero_documento',
        'numero_documento_hash', 'email', 'telefono', 'password',
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'email_verified_at', 'telefono_verificado_at',
        'mayoria_edad_declarada_at',
        'activo', 'ultimo_acceso_at', 'remember_token', 'created_at', 'updated_at', 'deleted_at',
    ]],
    'personal_sanitario' => ['personal_sanitario', [
        'id', 'user_id', 'tipo', 'numero_registro', 'entidad_expide', 'vigencia_hasta', 'activo',
        'created_at', 'updated_at',
    ]],
    'direcciones' => ['direcciones', [
        'id', 'user_id', 'alias', 'direccion', 'complemento', 'barrio', 'zona_domicilio_id',
        'latitud', 'longitud', 'telefono_contacto', 'indicaciones', 'es_principal',
        'created_at', 'updated_at', 'deleted_at',
    ]],
    'consentimientos' => ['consentimientos', [
        'id', 'user_id', 'tipo', 'version_documento', 'hash_texto', 'aceptado_at', 'ip',
        'user_agent', 'revocado_at', 'created_at', 'updated_at',
    ]],
]);
