<?php

namespace App\Http\Controllers;

use App\Models\Alumno;
use App\Models\Personal;
use App\Models\Tutor;
use App\Services\FotoPrivadaService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FotoPrivadaController extends Controller
{
    public function __construct(private readonly FotoPrivadaService $fotos) {}

    public function alumno(string $matricula): BinaryFileResponse
    {
        Gate::authorize('alumnos.consultar');

        $alumno = Alumno::query()
            ->with('persona')
            ->where('matricula', $matricula)
            ->firstOrFail();

        return $this->fotos->responderArchivo($alumno->persona->foto_perfil);
    }

    public function tutor(Tutor $tutor): BinaryFileResponse
    {
        Gate::authorize('tutores.consultar');

        $tutor->load('persona');

        return $this->fotos->responderArchivo($tutor->persona->foto_perfil);
    }

    public function personal(Personal $personal): BinaryFileResponse
    {
        Gate::authorize('personal.consultar');

        $personal->load('persona');

        return $this->fotos->responderArchivo($personal->persona->foto_perfil);
    }
}
