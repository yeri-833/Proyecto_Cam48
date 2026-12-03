<?php

namespace App\Services\Proveedores;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ClienteMensajeriaExterna
{
    public function enviar(string $canal, string $destinatario, string $titulo, string $mensaje): ResultadoEnvio
    {
        // Por seguridad operativa local, jamás se envían mensajes reales salvo habilitación explícita
        if (! (bool) config('notificaciones.enviar_real', false)) {
            return ResultadoEnvio::enviado(200, 'Simulación local segura (NOTIFICACIONES_ENVIAR_REAL=false).');
        }

        return match ($canal) {
            'telegram' => $this->enviarTelegram($destinatario, $titulo, $mensaje),
            'whatsapp' => $this->enviarWhatsApp($destinatario, $titulo, $mensaje),
            default => ResultadoEnvio::fallidoPermanente(null, 'Canal de notificación no soportado.'),
        };
    }

    private function enviarTelegram(string $chatId, string $titulo, string $mensaje): ResultadoEnvio
    {
        $baseUrl = rtrim((string) config('notificaciones.telegram.base_url', ''), '/');
        $token = trim((string) config('notificaciones.telegram.bot_token', ''));

        if ($token === '') {
            return ResultadoEnvio::fallidoPermanente(null, 'Token de Telegram no configurado.');
        }

        if (! $this->esUrlExternaSegura($baseUrl)) {
            return ResultadoEnvio::fallidoPermanente(null, 'URL base de Telegram rechazada por política SSRF.');
        }

        $url = "{$baseUrl}/bot{$token}/sendMessage";

        return $this->ejecutarPostSeguro($url, [
            'chat_id' => $chatId,
            'text' => trim($titulo."\n\n".$mensaje),
        ]);
    }

    private function enviarWhatsApp(string $telefono, string $titulo, string $mensaje): ResultadoEnvio
    {
        $baseUrl = rtrim((string) config('notificaciones.whatsapp.base_url', ''), '/');
        $phoneId = trim((string) config('notificaciones.whatsapp.phone_number_id', ''));
        $token = trim((string) config('notificaciones.whatsapp.access_token', ''));

        if ($phoneId === '' || $token === '') {
            return ResultadoEnvio::fallidoPermanente(null, 'Credenciales de WhatsApp no configuradas.');
        }

        if (! $this->esUrlExternaSegura($baseUrl)) {
            return ResultadoEnvio::fallidoPermanente(null, 'URL base de WhatsApp rechazada por política SSRF.');
        }

        $url = "{$baseUrl}/{$phoneId}/messages";

        return $this->ejecutarPostSeguro(
            $url,
            [
                'messaging_product' => 'whatsapp',
                'to' => preg_replace('/\D+/', '', $telefono) ?: $telefono,
                'type' => 'text',
                'text' => ['body' => trim($titulo."\n\n".$mensaje)],
            ],
            ['Authorization' => 'Bearer '.$token],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function ejecutarPostSeguro(string $url, array $payload, array $headers = []): ResultadoEnvio
    {
        try {
            $respuesta = Http::withHeaders($headers)
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(5)
                ->acceptJson()
                ->post($url, $payload);

            $status = $respuesta->status();

            if ($status >= 200 && $status < 300) {
                return ResultadoEnvio::enviado($status, 'Entrega confirmada por proveedor.');
            }

            // 429 o 503: el proveedor rechazó explícitamente antes de entregar -> reintento seguro
            if (in_array($status, [429, 503], true)) {
                return ResultadoEnvio::fallidoReintentable($status, "Proveedor temporalmente no disponible (HTTP {$status}).");
            }

            // 502 o 504: timeout/gateway intermedio -> resultado incierto, no reenviar automáticamente
            if (in_array($status, [502, 504], true)) {
                return ResultadoEnvio::incierto($status, "Respuesta incierta de pasarela (HTTP {$status}). Requiere revisión humana.");
            }

            // 4xx u otros errores definitivos
            return ResultadoEnvio::fallidoPermanente($status, "Rechazo definitivo del proveedor (HTTP {$status}).");
        } catch (ConnectionException $e) {
            $msg = mb_strtolower($e->getMessage());

            // Si falló al conectar antes de transmitir (refused / could not resolve), reintento seguro
            if (str_contains($msg, 'refused') || str_contains($msg, 'could not resolve') || str_contains($msg, 'connect')) {
                return ResultadoEnvio::fallidoReintentable(null, 'Fallo previo al envío: '.$e->getMessage());
            }

            // Timeout de lectura o corte tras transmitir: estado incierto para evitar mensajes duplicados
            return ResultadoEnvio::incierto(null, 'Entrega incierta tras envío (timeout/corte de red): '.$e->getMessage());
        }
    }

    public function esUrlExternaSegura(string $url): bool
    {
        $partes = parse_url($url);
        if (! is_array($partes)) {
            return false;
        }

        if (isset($partes['user']) || isset($partes['pass'])) {
            return false;
        }

        $esquema = strtolower((string) ($partes['scheme'] ?? ''));
        $hostBruto = strtolower((string) ($partes['host'] ?? ''));
        $host = trim($hostBruto, '[]');

        if ($esquema !== 'https' || $host === '') {
            return false;
        }

        if (
            in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.localhost')
        ) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return true;
    }
}
