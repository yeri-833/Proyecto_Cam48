<?php

namespace App\Services;

use RuntimeException;

class FirmaQr
{
    /**
     * Roles aceptados en el contrato histórico v1.4.8 de credenciales QR.
     * 'Docente' se conserva en credenciales impresas de Personal para compatibilidad total.
     */
    private const ROLES_A_TIPO_SUJETO = [
        'Alumno' => 'Alumno',
        'Tutor' => 'Tutor',
        'Docente' => 'Personal',
        'Personal' => 'Personal',
    ];

    public function firmar(string $id, string $rol, ?string $clave = null): string
    {
        $llave = $clave ?? (string) config('app.key');
        if ($llave === '') {
            throw new RuntimeException('APP_KEY no configurada para firmar credenciales QR.');
        }

        // Contrato criptográfico v1.4.8: HMAC-SHA256 sobre concatenación directa id . rol
        // usando la cadena literal de APP_KEY (incluyendo prefijo base64: si existe).
        return hash_hmac('sha256', $id.$rol, $llave);
    }

    public function verificar(string $id, string $rol, ?string $firma, ?string $clave = null): bool
    {
        if ($id === '' || $rol === '' || $firma === null || $firma === '') {
            return false;
        }

        if (! isset(self::ROLES_A_TIPO_SUJETO[$rol])) {
            return false;
        }

        if (strlen($firma) !== 64 || ! ctype_xdigit($firma)) {
            return false;
        }

        $esperada = $this->firmar($id, $rol, $clave);

        return hash_equals($esperada, strtolower($firma));
    }

    /**
     * @return array{id: string, rol: string, signature: string}
     */
    public function payloadCredencial(string $id, string $rol, ?string $clave = null): array
    {
        return [
            'id' => $id,
            'rol' => $rol,
            'signature' => $this->firmar($id, $rol, $clave),
        ];
    }

    /**
     * @return array{ok: bool, id?: string, rol?: string, tipo_sujeto?: string, error?: string}
     */
    public function parsearYVerificar(mixed $qrData, ?string $clave = null): array
    {
        if ($qrData === null || $qrData === '') {
            return ['ok' => false, 'error' => 'Código QR ilegible o vacío.'];
        }

        $decoded = null;
        if (is_string($qrData)) {
            $parsed = json_decode($qrData, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($parsed)) {
                return ['ok' => false, 'error' => 'Formato de QR no soportado. Utilice una credencial oficial firmada.'];
            }
            $decoded = $parsed;
        } elseif (is_array($qrData)) {
            $decoded = $qrData;
        } else {
            return ['ok' => false, 'error' => 'Formato de entrada QR no válido.'];
        }

        $rawId = $decoded['id'] ?? null;
        $rawRol = $decoded['rol'] ?? null;
        $rawSig = $decoded['signature'] ?? null;

        if ((! is_string($rawId) && ! is_int($rawId)) || ! is_string($rawRol) || ! is_string($rawSig)) {
            return ['ok' => false, 'error' => 'El código QR no contiene los campos obligatorios firmados.'];
        }

        // Preserva ceros a la izquierda sin convertir a entero
        $id = trim((string) $rawId);
        $rol = trim($rawRol);
        $signature = trim($rawSig);

        if ($id === '' || ! isset(self::ROLES_A_TIPO_SUJETO[$rol])) {
            return ['ok' => false, 'error' => 'Identificador o perfil de credencial no reconocido.'];
        }

        if (! $this->verificar($id, $rol, $signature, $clave)) {
            return ['ok' => false, 'error' => 'Código QR inválido o falsificado (firma incorrecta).'];
        }

        return [
            'ok' => true,
            'id' => $id,
            'rol' => $rol,
            'tipo_sujeto' => self::ROLES_A_TIPO_SUJETO[$rol],
        ];
    }
}
