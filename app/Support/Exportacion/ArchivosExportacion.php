<?php

namespace App\Support\Exportacion;

use App\Models\User;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Archivos de exportación en el disco privado (`local` → storage/app/private), uno por carpeta de usuario:
 * `exportaciones/{usuario_id}/{uuid}.{csv|xlsx}` con su ficha `{uuid}.json` (estado, reporte, filas, vigencia).
 *
 * No requiere tabla: la ficha vive junto al archivo y la propiedad la da la carpeta. La descarga exige un enlace
 * firmado y temporal **y** que el archivo esté en la carpeta del usuario autenticado (un enlace ajeno da 404).
 */
class ArchivosExportacion
{
    public const string DISCO = 'local';

    public const string CARPETA = 'exportaciones';

    public const int HORAS_VIGENCIA = 24;

    public const string PENDIENTE = 'pendiente';

    public const string LISTA = 'lista';

    public const string FALLIDA = 'fallida';

    /**
     * @param  array<string, string>  $filtros
     * @return array<string, mixed>
     */
    public function registrarPendiente(User $usuario, string $reporte, string $titulo, string $formato, array $filtros): array
    {
        $ficha = [
            'uuid' => (string) Str::uuid(),
            'usuario_id' => $usuario->id,
            'reporte' => $reporte,
            'titulo' => $titulo,
            'formato' => $formato,
            'filtros' => $filtros,
            'estado' => self::PENDIENTE,
            'filas' => null,
            'solicitada_en' => CarbonImmutable::now()->toIso8601String(),
            'generada_en' => null,
            'expira_en' => CarbonImmutable::now()->addHours(self::HORAS_VIGENCIA)->toIso8601String(),
        ];

        $this->guardarFicha($ficha);

        return $ficha;
    }

    /**
     * @param  array<string, mixed>  $ficha
     * @param  list<string>|null  $columnas  Claves de las columnas incluidas en el archivo (al quedar lista).
     * @return array<string, mixed>
     */
    public function marcar(array $ficha, string $estado, ?int $filas = null, ?array $columnas = null): array
    {
        $ficha['estado'] = $estado;
        $ficha['filas'] = $filas;
        $ficha['columnas'] = $columnas;
        $ficha['generada_en'] = $estado === self::LISTA ? CarbonImmutable::now()->toIso8601String() : null;

        if ($estado === self::LISTA) {
            $ficha['expira_en'] = CarbonImmutable::now()->addHours(self::HORAS_VIGENCIA)->toIso8601String();
        }

        $this->guardarFicha($ficha);

        return $ficha;
    }

    /**
     * Ficha de una exportación del usuario (null si no existe en su carpeta).
     *
     * @return array<string, mixed>|null
     */
    public function ficha(int $usuarioId, string $uuid): ?array
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        $ruta = $this->ruta($usuarioId, $uuid, 'json');

        if (! $this->disco()->exists($ruta)) {
            return null;
        }

        $ficha = json_decode((string) $this->disco()->get($ruta), true);

        return is_array($ficha) && ($ficha['usuario_id'] ?? null) === $usuarioId ? $ficha : null;
    }

    /**
     * Exportaciones vigentes del usuario, más recientes primero.
     *
     * @return list<array<string, mixed>>
     */
    public function delUsuario(int $usuarioId): array
    {
        $fichas = [];

        foreach ($this->disco()->files(self::CARPETA.'/'.$usuarioId) as $archivo) {
            if (! str_ends_with($archivo, '.json')) {
                continue;
            }

            $ficha = $this->ficha($usuarioId, basename($archivo, '.json'));

            if ($ficha !== null && ! $this->expirada($ficha)) {
                $fichas[] = $ficha;
            }
        }

        usort($fichas, fn (array $a, array $b): int => strcmp((string) $b['solicitada_en'], (string) $a['solicitada_en']));

        return $fichas;
    }

    /**
     * @param  array<string, mixed>  $ficha
     */
    public function expirada(array $ficha): bool
    {
        return CarbonImmutable::parse((string) $ficha['expira_en'])->isPast();
    }

    /**
     * Ruta absoluta del archivo de datos (para escribirlo o descargarlo).
     *
     * @param  array<string, mixed>  $ficha
     */
    public function rutaAbsoluta(array $ficha): string
    {
        $relativa = $this->rutaArchivo($ficha);
        $this->disco()->makeDirectory(dirname($relativa));

        return $this->disco()->path($relativa);
    }

    /**
     * @param  array<string, mixed>  $ficha
     */
    public function rutaArchivo(array $ficha): string
    {
        return $this->ruta((int) $ficha['usuario_id'], (string) $ficha['uuid'], (string) $ficha['formato']);
    }

    /**
     * @param  array<string, mixed>  $ficha
     */
    public function nombreDescarga(array $ficha): string
    {
        $fecha = CarbonImmutable::parse((string) ($ficha['generada_en'] ?? $ficha['solicitada_en']))->setTimezone(Formato::zonaHoraria());

        return Str::slug((string) $ficha['titulo']).'-'.$fecha->format('Y-m-d-His').'.'.$ficha['formato'];
    }

    /**
     * Enlace firmado y temporal (vence con la exportación).
     *
     * @param  array<string, mixed>  $ficha
     */
    public function enlaceDescarga(array $ficha): string
    {
        return URL::temporarySignedRoute(
            'admin.reportes.exportaciones.descargar',
            CarbonImmutable::parse((string) $ficha['expira_en']),
            ['exportacion' => $ficha['uuid']],
        );
    }

    /**
     * Elimina archivos y fichas vencidos de todos los usuarios. Devuelve cuántas exportaciones borró.
     */
    public function depurar(): int
    {
        $borradas = 0;

        foreach ($this->disco()->directories(self::CARPETA) as $carpeta) {
            foreach ($this->disco()->files($carpeta) as $archivo) {
                if (! str_ends_with($archivo, '.json')) {
                    continue;
                }

                $ficha = json_decode((string) $this->disco()->get($archivo), true);

                if (! is_array($ficha) || ! isset($ficha['expira_en'], $ficha['formato']) || $this->expirada($ficha)) {
                    $this->disco()->delete([$archivo, preg_replace('/\.json$/', '.'.(is_array($ficha) ? ($ficha['formato'] ?? 'csv') : 'csv'), $archivo)]);
                    $borradas++;
                }
            }
        }

        return $borradas;
    }

    /**
     * @param  array<string, mixed>  $ficha
     */
    private function guardarFicha(array $ficha): void
    {
        $this->disco()->put($this->ruta((int) $ficha['usuario_id'], (string) $ficha['uuid'], 'json'), (string) json_encode($ficha, JSON_UNESCAPED_UNICODE));
    }

    private function ruta(int $usuarioId, string $uuid, string $extension): string
    {
        return self::CARPETA."/{$usuarioId}/{$uuid}.{$extension}";
    }

    private function disco(): Filesystem
    {
        return Storage::disk(self::DISCO);
    }
}
