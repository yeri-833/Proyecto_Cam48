<?php

namespace App\Services;

use App\Models\Tutor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de dominio para resolver la unidad familiar canónica (componente conexo BFS)
 * sobre el grafo bipartito Alumnos activos <-> Tutores activos en `alumno_tutor`.
 *
 * Evita duplicar familias cuando ambos padres asisten a una junta o tienen varios hijos inscritos.
 */
class FamiliaService
{
    /** @var array<int, string>|null */
    private ?array $cacheTutorAClave = null;

    /** @var array<int, list<string>> */
    private array $alumnosPorTutor = [];

    /** @var array<string, list<int>> */
    private array $tutoresPorAlumno = [];

    public function limpiarCache(): void
    {
        $this->cacheTutorAClave = null;
        $this->alumnosPorTutor = [];
        $this->tutoresPorAlumno = [];
    }

    public function obtenerClaveFamilia(Tutor $tutor): string
    {
        $this->asegurarGrafoCargado();

        if (isset($this->cacheTutorAClave[$tutor->id])) {
            return $this->cacheTutorAClave[$tutor->id];
        }

        $matriculasIniciales = $this->alumnosPorTutor[$tutor->id] ?? [];
        if ($matriculasIniciales !== []) {
            $componente = $this->expandirComponenteConexo($matriculasIniciales, [$tutor->id]);
            sort($componente);
            $clave = 'FAM:'.implode(',', $componente);
            $this->cacheTutorAClave[$tutor->id] = $clave;

            return $clave;
        }

        // Fallback determinista aislado para tutores sin alumnos activos vinculados
        $tutor->loadMissing('persona');
        $nombre = mb_strtoupper(trim($tutor->persona->nombre_completo), 'UTF-8');
        $contacto = trim((string) ($tutor->persona->telefono ?? '')).'|'.trim((string) ($tutor->persona->correo ?? ''));
        $clave = 'FAM-ISOLATED:'.hash('sha256', "tutor:{$tutor->id}|{$nombre}|{$contacto}");
        $this->cacheTutorAClave[$tutor->id] = $clave;

        return $clave;
    }

    /**
     * @param  iterable<Tutor>  $tutores
     */
    public function contarFamiliasUnicas(iterable $tutores): int
    {
        $claves = [];
        foreach ($tutores as $tutor) {
            $claves[$this->obtenerClaveFamilia($tutor)] = true;
        }

        return count($claves);
    }

    /**
     * @param  iterable<Tutor>  $tutores
     * @return Collection<string, Collection<int, Tutor>>
     */
    public function agruparPorFamilia(iterable $tutores): Collection
    {
        return collect($tutores)->groupBy(fn (Tutor $t): string => $this->obtenerClaveFamilia($t));
    }

    private function asegurarGrafoCargado(): void
    {
        if ($this->cacheTutorAClave !== null) {
            return;
        }

        $this->cacheTutorAClave = [];
        $this->alumnosPorTutor = [];
        $this->tutoresPorAlumno = [];

        $aristas = DB::table('alumno_tutor as at')
            ->join('alumnos as a', 'a.id', '=', 'at.alumno_id')
            ->join('tutores as t', 't.id', '=', 'at.tutor_id')
            ->where('at.activo', true)
            ->where('a.activo', true)
            ->where('t.activo', true)
            ->select(['at.tutor_id', 'a.matricula'])
            ->get();

        foreach ($aristas as $arista) {
            $tutorId = (int) $arista->tutor_id;
            $matricula = (string) $arista->matricula;

            $this->alumnosPorTutor[$tutorId][] = $matricula;
            $this->tutoresPorAlumno[$matricula][] = $tutorId;
        }
    }

    /**
     * @param  list<string>  $matriculasSemilla
     * @param  list<int>  $tutoresSemilla
     * @return list<string>
     */
    private function expandirComponenteConexo(array $matriculasSemilla, array $tutoresSemilla): array
    {
        $alumnosVisitados = [];
        $tutoresVisitados = [];
        $colaAlumnos = [];
        $colaTutores = [];

        foreach ($matriculasSemilla as $m) {
            if ($m !== '' && ! isset($alumnosVisitados[$m])) {
                $alumnosVisitados[$m] = true;
                $colaAlumnos[] = $m;
            }
        }

        foreach ($tutoresSemilla as $tId) {
            if ($tId > 0 && ! isset($tutoresVisitados[$tId])) {
                $tutoresVisitados[$tId] = true;
                $colaTutores[] = $tId;
            }
        }

        while ($colaAlumnos !== [] || $colaTutores !== []) {
            if ($colaAlumnos !== []) {
                $loteAlumnos = $colaAlumnos;
                $colaAlumnos = [];

                foreach ($loteAlumnos as $mat) {
                    foreach ($this->tutoresPorAlumno[$mat] ?? [] as $tId) {
                        if (! isset($tutoresVisitados[$tId])) {
                            $tutoresVisitados[$tId] = true;
                            $colaTutores[] = $tId;
                        }
                    }
                }
            }

            if ($colaTutores !== []) {
                $loteTutores = $colaTutores;
                $colaTutores = [];

                foreach ($loteTutores as $tId) {
                    foreach ($this->alumnosPorTutor[$tId] ?? [] as $mat) {
                        if (! isset($alumnosVisitados[$mat])) {
                            $alumnosVisitados[$mat] = true;
                            $colaAlumnos[] = $mat;
                        }
                    }
                }
            }
        }

        return array_keys($alumnosVisitados);
    }
}
