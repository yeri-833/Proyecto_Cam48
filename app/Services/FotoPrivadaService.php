<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FotoPrivadaService
{
    private const EXTENSIONES_PERMITIDAS = ['jpg', 'jpeg', 'png', 'webp'];

    private const MAX_DIMENSION_ENTRADA = 6000;

    private const MAX_PIXELES_ENTRADA = 25_000_000;

    private const MAX_LADO_SALIDA = 800;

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

        $extensionSalida = $extension === 'jpeg' ? 'jpg' : $extension;
        $nombreSeguro = bin2hex(random_bytes(16)).'.'.$extensionSalida;
        $rutaRelativa = "fotos/{$carpeta}/{$nombreSeguro}";

        $bytesSaneados = $this->sanearYComprimirImagen($archivo, $extensionSalida);
        if ($bytesSaneados !== null) {
            $guardado = Storage::disk('local')->put($rutaRelativa, $bytesSaneados);
        } else {
            $guardado = $archivo->storeAs("fotos/{$carpeta}", $nombreSeguro, 'local') !== false;
        }

        if (! $guardado) {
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

    /**
     * Re-codifica la imagen con GD para eliminar metadatos EXIF/GPS (privacidad de menores),
     * corrige rotación EXIF cuando está disponible y redimensiona a máx. 800 px por lado.
     */
    private function sanearYComprimirImagen(UploadedFile $archivo, string $extensionSalida): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $rutaTemporal = $archivo->getRealPath();
        if ($rutaTemporal === false || ! is_file($rutaTemporal)) {
            return null;
        }

        $info = @getimagesize($rutaTemporal);
        if ($info === false) {
            throw ValidationException::withMessages([
                'foto_perfil' => 'El archivo de imagen está dañado o no es válido.',
            ]);
        }

        $anchoOriginal = (int) $info[0];
        $altoOriginal = (int) $info[1];

        if (
            $anchoOriginal <= 0
            || $altoOriginal <= 0
            || $anchoOriginal > self::MAX_DIMENSION_ENTRADA
            || $altoOriginal > self::MAX_DIMENSION_ENTRADA
            || ($anchoOriginal * $altoOriginal) > self::MAX_PIXELES_ENTRADA
        ) {
            throw ValidationException::withMessages([
                'foto_perfil' => 'Las dimensiones de la imagen exceden el límite seguro permitido.',
            ]);
        }

        $contenidoCrudo = file_get_contents($rutaTemporal);
        if ($contenidoCrudo === false) {
            return null;
        }

        $imagen = @imagecreatefromstring($contenidoCrudo);
        if (! $imagen instanceof GdImage) {
            throw ValidationException::withMessages([
                'foto_perfil' => 'No se pudo procesar la fotografía proporcionada.',
            ]);
        }

        $imagen = $this->corregirOrientacionExif($imagen, $rutaTemporal, $extensionSalida);

        $anchoActual = imagesx($imagen);
        $altoActual = imagesy($imagen);
        $ladoMayor = max($anchoActual, $altoActual);

        $destino = $imagen;
        if ($ladoMayor > self::MAX_LADO_SALIDA) {
            $escala = self::MAX_LADO_SALIDA / $ladoMayor;
            $nuevoAncho = max(1, (int) round($anchoActual * $escala));
            $nuevoAlto = max(1, (int) round($altoActual * $escala));

            $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
            if ($lienzo instanceof GdImage) {
                if ($extensionSalida === 'png' || $extensionSalida === 'webp') {
                    imagealphablending($lienzo, false);
                    imagesavealpha($lienzo, true);
                    $transparente = imagecolorallocatealpha($lienzo, 0, 0, 0, 127);
                    if ($transparente !== false) {
                        imagefilledrectangle($lienzo, 0, 0, $nuevoAncho, $nuevoAlto, $transparente);
                    }
                }
                imagecopyresampled(
                    $lienzo,
                    $imagen,
                    0,
                    0,
                    0,
                    0,
                    $nuevoAncho,
                    $nuevoAlto,
                    $anchoActual,
                    $altoActual,
                );
                $destino = $lienzo;
            }
        }

        if ($extensionSalida === 'png' || $extensionSalida === 'webp') {
            imagesavealpha($destino, true);
        }

        ob_start();
        $ok = match ($extensionSalida) {
            'png' => imagepng($destino, null, 7),
            'webp' => function_exists('imagewebp') ? imagewebp($destino, null, 84) : imagejpeg($destino, null, 85),
            default => imagejpeg($destino, null, 85),
        };
        $resultado = ob_get_clean();

        if (! $ok || ! is_string($resultado) || $resultado === '') {
            throw new RuntimeException('Error al sanear la fotografía.');
        }

        return $resultado;
    }

    private function corregirOrientacionExif(GdImage $imagen, string $rutaTemporal, string $extensionSalida): GdImage
    {
        if ($extensionSalida !== 'jpg' || ! function_exists('exif_read_data')) {
            return $imagen;
        }

        $exif = @exif_read_data($rutaTemporal);
        if (! is_array($exif) || ! isset($exif['Orientation'])) {
            return $imagen;
        }

        $grados = match ((int) $exif['Orientation']) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($grados === 0) {
            return $imagen;
        }

        $rotada = imagerotate($imagen, $grados, 0);

        return $rotada instanceof GdImage ? $rotada : $imagen;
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
