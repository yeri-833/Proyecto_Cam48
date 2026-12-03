<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FotoPrivadaService
{
    private const EXTENSIONES_PERMITIDAS = ['jpg', 'jpeg', 'png', 'webp'];

    public function guardar(UploadedFile $archivo, string $categoria, ?string $rutaAnterior = null): string
    {
        $carpeta = match ($categoria) {
            'alumnos', 'tutores', 'personal' => $categoria,
            default => throw new RuntimeException('Categoría de fotografía no autorizada.'),
        };

        $extension = strtolower((string) ($archivo->guessExtension() ?: $archivo->getClientOriginalExtension()));
        if (! in_array($extension, self::EXTENSIONES_PERMITIDAS, true)) {
            throw new RuntimeException('Formato de imagen no permitido.');
        }

        $nombreSeguro = bin2hex(random_bytes(16)).'.'.$extension;
        $rutaRelativa = "fotos/{$carpeta}/{$nombreSeguro}";

        $guardado = $archivo->storeAs("fotos/{$carpeta}", $nombreSeguro, 'local');
        if ($guardado === false) {
            throw new RuntimeException('No se pudo almacenar la fotografía en disco privado.');
        }

        if ($rutaAnterior !== null && $rutaAnterior !== '' && $rutaAnterior !== $rutaRelativa) {
            $this->eliminar($rutaAnterior);
        }

        return $rutaRelativa;
    }

    public function eliminar(?string $rutaRelativa): void
    {
        if ($rutaRelativa === null || $rutaRelativa === '') {
            return;
        }

        $normalizada = $this->normalizarRutaPermitida($rutaRelativa);
        if ($normalizada !== null && Storage::disk('local')->exists($normalizada)) {
            Storage::disk('local')->delete($normalizada);
        }
    }

    public function responderArchivo(?string $rutaRelativa): BinaryFileResponse
    {
        $normalizada = $this->normalizarRutaPermitida($rutaRelativa);
        if ($normalizada === null || ! Storage::disk('local')->exists($normalizada)) {
            abort(404, 'Fotografía no disponible.');
        }

        $rutaAbsoluta = Storage::disk('local')->path($normalizada);
        $mime = Storage::disk('local')->mimeType($normalizada) ?: 'application/octet-stream';

        return response()->file($rutaAbsoluta, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function normalizarRutaPermitida(?string $rutaRelativa): ?string
    {
        if ($rutaRelativa === null || $rutaRelativa === '') {
            return null;
        }

        $limpia = str_replace('\\', '/', ltrim($rutaRelativa, '/'));
        if (str_contains($limpia, '..')) {
            return null;
        }

        if (! preg_match('#^fotos/(alumnos|tutores|personal)/[a-f0-9]{32}\.(jpg|jpeg|png|webp)$#', $limpia)) {
            return null;
        }

        return $limpia;
    }
}
