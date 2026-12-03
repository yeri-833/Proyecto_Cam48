<?php

namespace Tests\Unit;

use App\Services\FirmaQr;
use PHPUnit\Framework\TestCase;

class FirmaQrTest extends TestCase
{
    /**
     * Vector sintético independiente calculado externamente con .NET HMACSHA256
     * sobre la cadena literal de APP_KEY (incluyendo prefijo `base64:`).
     */
    private const CLAVE_SINTETICA = 'base64:RkFNSUxZTE9DS19WRUNUT1JfVjE0OF9TWU5USEVUSUM=';

    public function test_compatibilidad_historica_v148_con_vector_independiente_ceros_iniciales_y_rol_docente(): void
    {
        $servicio = new FirmaQr;

        // 1. Alumno con ceros a la izquierda ('001' != '1')
        $firma001 = $servicio->firmar('001', 'Alumno', self::CLAVE_SINTETICA);
        $firma1 = $servicio->firmar('1', 'Alumno', self::CLAVE_SINTETICA);

        $this->assertSame('6e8cdc2bc3131462c7db20b837c7d2449416154481322cb723255c9fdbfb85fb', $firma001);
        $this->assertSame('b82ca5fd7f75bef99a1a8d3f0c24b37aa834004342de91e0025ae07f6a0f6bfe', $firma1);
        $this->assertNotSame($firma001, $firma1);

        // 2. Personal con rol histórico 'Docente' en QR existente y cero inicial '007'
        $firmaDocente = $servicio->firmar('007', 'Docente', self::CLAVE_SINTETICA);
        $this->assertSame('a49c227e166654ab61fc4d36a76783389016bbda7b55e3c504450f938cdc1a37', $firmaDocente);

        // 3. Tutor
        $firmaTutor = $servicio->firmar('012', 'Tutor', self::CLAVE_SINTETICA);
        $this->assertSame('933319b38e752aaeb2a1a4b2b765cd129d3d4b77a305d72ae754705ceb5a8864', $firmaTutor);

        // 4. Parseo y verificación completa mapea 'Docente' -> tipo_sujeto 'Personal' preservando '007'
        $payloadDocente = json_encode([
            'id' => '007',
            'rol' => 'Docente',
            'signature' => $firmaDocente,
        ], JSON_THROW_ON_ERROR);

        $resultado = $servicio->parsearYVerificar($payloadDocente, self::CLAVE_SINTETICA);
        $this->assertTrue($resultado['ok']);
        $this->assertSame('007', $resultado['id']);
        $this->assertSame('Docente', $resultado['rol']);
        $this->assertSame('Personal', $resultado['tipo_sujeto']);
    }

    public function test_rechaza_firmas_alteradas_vacias_texto_plano_y_roles_no_autorizados(): void
    {
        $servicio = new FirmaQr;
        $firma001 = $servicio->firmar('001', 'Alumno', self::CLAVE_SINTETICA);

        // Alterar ID '001' -> '1' con la misma firma falla
        $this->assertFalse($servicio->verificar('1', 'Alumno', $firma001, self::CLAVE_SINTETICA));

        // Alterar rol 'Alumno' -> 'Tutor' con la misma firma falla
        $this->assertFalse($servicio->verificar('001', 'Tutor', $firma001, self::CLAVE_SINTETICA));

        // Firma vacía o nula falla
        $this->assertFalse($servicio->verificar('001', 'Alumno', '', self::CLAVE_SINTETICA));
        $this->assertFalse($servicio->verificar('001', 'Alumno', null, self::CLAVE_SINTETICA));

        // QR en texto plano sin firma es rechazado
        $plano = $servicio->parsearYVerificar('001', self::CLAVE_SINTETICA);
        $this->assertFalse($plano['ok']);

        // Rol desconocido es rechazado aunque la firma HMAC coincidiera
        $firmaInvalida = hash_hmac('sha256', '001Director', self::CLAVE_SINTETICA);
        $this->assertFalse($servicio->verificar('001', 'Director', $firmaInvalida, self::CLAVE_SINTETICA));
    }
}
