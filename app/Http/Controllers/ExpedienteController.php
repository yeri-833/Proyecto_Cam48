<?php

namespace App\Http\Controllers;

use App\Models\Alumno;
use App\Models\Expediente;
use App\Models\User;
use App\Services\AuditoriaAcceso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpedienteController extends Controller
{
    private const EXTENSIONES_PERMITIDAS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx'];

    private const MIMES_INLINE_SEGUROS = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function index(Request $request): Response
    {
        Gate::authorize('expedientes.consultar');

        $busqueda = trim((string) $request->query('busqueda', ''));

        $archivos = Expediente::query()
            ->with(['alumno.persona'])
            ->when($busqueda !== '', static function ($query) use ($busqueda): void {
                $query->where(function ($sub) use ($busqueda): void {
                    $sub->where('nombre_original', 'LIKE', "%{$busqueda}%")
                        ->orWhereHas('alumno', static function ($aq) use ($busqueda): void {
                            $aq->where('matricula', 'LIKE', "%{$busqueda}%")
                                ->orWhereHas('persona', static fn ($pq) => $pq->where('nombre_completo', 'LIKE', "%{$busqueda}%"));
                        });
                });
            })
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (Expediente $exp): array => [
                'id' => $exp->id,
                'matricula' => $exp->alumno->matricula,
                'alumno_nombre' => $exp->alumno->persona->nombre_completo,
                'nombre_original' => $exp->nombre_original,
                'tipo_mime' => $exp->tipo_mime,
                'tamano_legible' => self::formatearTamano($exp->tamano_bytes),
                'fecha_subida' => $exp->created_at?->format('d/m/Y h:i A') ?? '',
                'ver_url' => route('expedientes.ver', $exp->id),
                'descargar_url' => route('expedientes.descargar', $exp->id),
            ]);

        $alumnos = Alumno::query()
            ->where('activo', true)
            ->with('persona')
            ->orderBy('matricula')
            ->get()
            ->map(static fn (Alumno $a): array => [
                'matricula' => $a->matricula,
                'nombre_completo' => $a->persona->nombre_completo,
            ])
            ->values()
            ->all();

        return Inertia::render('Expedientes/Index', [
            'archivos' => $archivos,
            'alumnos' => $alumnos,
            'filtros' => ['busqueda' => $busqueda],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('expedientes.gestionar');

        $validated = $request->validate([
            'matricula' => ['required', 'string', 'exists:alumnos,matricula'],
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:10240'],
        ], [
            'archivo.mimes' => 'Solo se permiten archivos PDF, JPG, PNG, WEBP o Word.',
            'archivo.max' => 'El documento no debe superar 10 MB.',
        ]);

        $alumno = Alumno::query()->where('matricula', $validated['matricula'])->firstOrFail();
        $archivo = $request->file('archivo');
        if ($archivo === null) {
            return redirect()->back()->withErrors(['archivo' => 'Archivo no recibido.']);
        }

        $extension = strtolower((string) ($archivo->guessExtension() ?: $archivo->getClientOriginalExtension()));
        if (! in_array($extension, self::EXTENSIONES_PERMITIDAS, true)) {
            return redirect()->back()->withErrors(['archivo' => 'Tipo de archivo no autorizado.']);
        }

        $claveArchivo = bin2hex(random_bytes(16)).'_'.time().'.'.$extension;
        $archivo->storeAs('expedientes', $claveArchivo, 'local');

        $rutaReal = Storage::disk('local')->path('expedientes/'.$claveArchivo);
        $sha256 = is_file($rutaReal) ? (hash_file('sha256', $rutaReal) ?: str_repeat('0', 64)) : str_repeat('0', 64);

        /** @var User|null $actor */
        $actor = $request->user();

        $expediente = Expediente::query()->create([
            'alumno_id' => $alumno->id,
            'nombre_original' => mb_substr($this->limpiarNombreArchivo($archivo->getClientOriginalName()), 0, 255),
            'clave_archivo' => $claveArchivo,
            'tipo_mime' => (string) ($archivo->getMimeType() ?: 'application/octet-stream'),
            'tamano_bytes' => (int) ($archivo->getSize() ?: 0),
            'sha256' => $sha256,
            'actor_usuario_id' => $actor?->id,
        ]);

        AuditoriaAcceso::registrar(
            actorUsuarioId: $actor?->id,
            accion: 'expediente.subido',
            entidad: 'expedientes',
            referenciaInterna: "expediente:{$expediente->id}:alumno:{$alumno->matricula}",
        );

        return redirect()->back()->with('success', 'Documento resguardado en almacenamiento privado.');
    }

    public function ver(Request $request, Expediente $expediente): BinaryFileResponse
    {
        Gate::authorize('expedientes.consultar');

        $rutaRelativa = 'expedientes/'.basename($expediente->clave_archivo);
        if (! Storage::disk('local')->exists($rutaRelativa)) {
            abort(404, 'Documento no encontrado en almacenamiento privado.');
        }

        /** @var User|null $actor */
        $actor = $request->user();
        AuditoriaAcceso::registrar(
            actorUsuarioId: $actor?->id,
            accion: 'expediente.visto',
            entidad: 'expedientes',
            referenciaInterna: "expediente:{$expediente->id}",
        );

        $nombreSeguro = $this->limpiarNombreArchivo($expediente->nombre_original);
        $esInline = in_array($expediente->tipo_mime, self::MIMES_INLINE_SEGUROS, true);
        $disposicion = ($esInline ? 'inline' : 'attachment').'; filename="'.$nombreSeguro.'"';

        return response()->file(Storage::disk('local')->path($rutaRelativa), [
            'Content-Type' => $esInline ? $expediente->tipo_mime : 'application/octet-stream',
            'Content-Disposition' => $disposicion,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function descargar(Request $request, Expediente $expediente): StreamedResponse
    {
        Gate::authorize('expedientes.consultar');

        $rutaRelativa = 'expedientes/'.basename($expediente->clave_archivo);
        if (! Storage::disk('local')->exists($rutaRelativa)) {
            abort(404, 'Documento no encontrado en almacenamiento privado.');
        }

        /** @var User|null $actor */
        $actor = $request->user();
        AuditoriaAcceso::registrar(
            actorUsuarioId: $actor?->id,
            accion: 'expediente.descargado',
            entidad: 'expedientes',
            referenciaInterna: "expediente:{$expediente->id}",
        );

        $nombreSeguro = $this->limpiarNombreArchivo($expediente->nombre_original);

        return Storage::disk('local')->download($rutaRelativa, $nombreSeguro, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, Expediente $expediente): RedirectResponse
    {
        Gate::authorize('expedientes.gestionar');

        $rutaRelativa = 'expedientes/'.basename($expediente->clave_archivo);
        if (Storage::disk('local')->exists($rutaRelativa)) {
            Storage::disk('local')->delete($rutaRelativa);
        }

        $idEliminado = $expediente->id;
        $expediente->delete();

        /** @var User|null $actor */
        $actor = $request->user();
        AuditoriaAcceso::registrar(
            actorUsuarioId: $actor?->id,
            accion: 'expediente.eliminado',
            entidad: 'expedientes',
            referenciaInterna: "expediente:{$idEliminado}",
        );

        return redirect()->back()->with('success', 'Documento eliminado del expediente privado.');
    }

    private function limpiarNombreArchivo(string $nombre): string
    {
        $limpio = preg_replace('/[^\p{L}\p{N}._\- ]/u', '_', basename($nombre)) ?? 'documento';

        return trim($limpio) !== '' ? trim($limpio) : 'documento';
    }

    private static function formatearTamano(int $bytes): string
    {
        $unidades = ['B', 'KB', 'MB', 'GB'];
        $valor = (float) max(0, $bytes);
        $indice = 0;
        while ($valor >= 1024 && $indice < count($unidades) - 1) {
            $valor /= 1024;
            $indice++;
        }

        return round($valor, 2).' '.$unidades[$indice];
    }
}
