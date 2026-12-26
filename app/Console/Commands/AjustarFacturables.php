<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deja exactamente N servicios facturables entre todas las ISP, repartidos
 * en proporción a los servicios ACTIVOS de cada una (método del mayor resto:
 * la suma da exactamente N).
 *
 * Dentro de cada ISP quedan facturables los servicios activos más antiguos
 * (fecha de instalación; los que no tienen fecha van al final, por código).
 * El resto de activos queda NO facturable con el motivo indicado. Los
 * servicios no activos no se tocan.
 *
 *   php artisan clientes:ajustar-facturables 1667
 *   php artisan clientes:ajustar-facturables 1667 --aplicar
 */
class AjustarFacturables extends Command
{
    protected $signature = 'clientes:ajustar-facturables
        {total : Cuántos servicios deben quedar facturables entre todas las ISP}
        {--motivo=Ajuste del total facturable : Motivo para los que quedan no facturables}
        {--aplicar : Escribir los cambios (sin esto solo muestra el reparto)}';

    protected $description = 'Reparte N servicios facturables entre las ISP en proporción a sus activos.';

    public function handle(): int
    {
        $total = (int) $this->argument('total');
        $aplicar = (bool) $this->option('aplicar');
        $motivo = trim((string) $this->option('motivo')) ?: 'Ajuste del total facturable';

        $activos = $this->serviciosActivos();
        $totalActivos = $activos->count();

        if ($total < 0 || $total > $totalActivos) {
            $this->error("El total debe estar entre 0 y {$totalActivos} (servicios activos).");

            return self::FAILURE;
        }

        $porIsp = $activos->groupBy('isp_id');
        $cupos = $this->repartir($porIsp->map->count()->all(), $total);

        $filas = [];
        $si = [];
        $no = [];

        foreach ($porIsp as $ispId => $servicios) {
            $ordenados = $servicios->sortBy([
                fn ($a, $b) => ($a->fecha_instalacion === null) <=> ($b->fecha_instalacion === null),
                fn ($a, $b) => strcmp((string) $a->fecha_instalacion, (string) $b->fecha_instalacion),
                fn ($a, $b) => strcmp($a->codigo_cliente, $b->codigo_cliente),
            ])->values();

            $cupo = $cupos[$ispId];
            $elegidos = $ordenados->take($cupo);
            $resto = $ordenados->slice($cupo);

            $si = array_merge($si, $elegidos->pluck('id')->all());
            $no = array_merge($no, $resto->pluck('id')->all());

            $filas[] = [
                $ispId,
                $servicios->first()->isp_nombre,
                $servicios->count(),
                $servicios->where('facturable', 1)->count(),
                $cupo,
                $elegidos->where('facturable', 0)->count(),
                $resto->where('facturable', 1)->count(),
            ];
        }

        $this->info(($aplicar ? 'APLICANDO' : 'SIMULACIÓN (no se escribe nada)')." — total facturable: {$total} de {$totalActivos} activos");
        $this->table(
            ['ID', 'ISP', 'Activos', 'Facturables hoy', 'Quedarán', 'Pasan a sí', 'Pasan a no'],
            collect($filas)->sortBy(0)->values()->push(['', 'TOTAL', $totalActivos, $activos->where('facturable', 1)->count(), $total, '', ''])
        );

        if (! $aplicar) {
            $this->info('Fue una simulación: no se escribió nada. Si está de acuerdo, repita el comando con --aplicar.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($si, $no, $motivo) {
            $ahora = now();
            foreach (array_chunk($si, 500) as $ids) {
                DB::table('clientes')->whereIn('id', $ids)
                    ->update(['facturable' => true, 'motivo_no_facturable' => null, 'updated_at' => $ahora]);
            }
            foreach (array_chunk($no, 500) as $ids) {
                DB::table('clientes')->whereIn('id', $ids)
                    ->update(['facturable' => false, 'motivo_no_facturable' => $motivo, 'updated_at' => $ahora]);
            }
        });

        $this->info('Cambios APLICADOS.');

        return self::SUCCESS;
    }

    /**
     * Servicios activos (estado "Activo" de su propia ISP), sin eliminados.
     *
     * @return Collection<int, object>
     */
    private function serviciosActivos(): Collection
    {
        return DB::table('clientes as c')
            ->join('estados_cliente as e', 'e.id', '=', 'c.estado_id')
            ->join('isps as i', 'i.id', '=', 'c.isp_id')
            ->whereNull('c.deleted_at')
            ->whereNull('i.deleted_at')
            ->where('e.nombre', 'Activo')
            ->select('c.id', 'c.isp_id', 'c.codigo_cliente', 'c.fecha_instalacion', 'c.facturable', 'i.nombre as isp_nombre')
            ->get()
            ->map(function ($c) {
                $c->facturable = (int) $c->facturable;

                return $c;
            });
    }

    /**
     * Reparto proporcional por mayor resto. La suma da exactamente $total.
     *
     * @param  array<int, int>  $pesos  isp_id => activos
     * @return array<int, int> isp_id => cupo
     */
    private function repartir(array $pesos, int $total): array
    {
        $suma = array_sum($pesos);
        $cupos = [];
        $restos = [];

        foreach ($pesos as $id => $peso) {
            $exacto = $suma > 0 ? $total * $peso / $suma : 0;
            $cupos[$id] = (int) floor($exacto);
            $restos[$id] = $exacto - $cupos[$id];
        }

        arsort($restos);
        $faltan = $total - array_sum($cupos);
        foreach (array_keys($restos) as $id) {
            if ($faltan <= 0) {
                break;
            }
            $cupos[$id]++;
            $faltan--;
        }

        return $cupos;
    }
}
