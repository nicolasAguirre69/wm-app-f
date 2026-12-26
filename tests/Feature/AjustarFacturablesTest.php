<?php

namespace Tests\Feature;

use App\Models\Barrio;
use App\Models\Ciudad;
use App\Models\Cliente;
use App\Models\EstadoCliente;
use App\Models\Isp;
use App\Models\TipoPlan;
use App\Models\TipoServicio;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AjustarFacturablesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        TipoPlan::create(['nombre' => 'Hogar']);
        TipoServicio::create(['nombre' => 'TV']);
    }

    private function isp(string $nombre, int $activos, int $retirados = 0): Isp
    {
        $isp = Isp::create(['nombre' => $nombre, 'tipo' => 'cliente', 'activo' => true]);
        $ciudad = Ciudad::firstOrCreate(['nombre' => 'Bogotá']);
        $barrio = Barrio::create(['isp_id' => $isp->id, 'ciudad_id' => $ciudad->id, 'nombre' => 'CENTRO', 'prefijo' => 'CEN']);

        $n = 0;
        foreach (['Activo' => $activos, 'Retirado' => $retirados] as $estado => $cantidad) {
            for ($i = 0; $i < $cantidad; $i++) {
                $n++;
                Cliente::crearConTitular([
                    'isp_id' => $isp->id,
                    'codigo_cliente' => sprintf('TV-%04d', $n),
                    'tipo_identificacion' => 'CC',
                    'identificacion' => $isp->id.str_pad((string) $n, 6, '0', STR_PAD_LEFT),
                    'primer_nombre' => 'Ana',
                    'primer_apellido' => 'Ruiz',
                    'telefono_1' => '3000000000',
                    'barrio_id' => $barrio->id,
                    'direccion' => "CL {$n}",
                    'plan_id' => $isp->planTv()->id,
                    'estado_id' => EstadoCliente::where('isp_id', $isp->id)->where('nombre', $estado)->value('id'),
                    'facturable' => $estado === 'Activo',
                    // El más antiguo es el TV-0001.
                    'fecha_instalacion' => now()->subDays(100 - $n)->toDateString(),
                ]);
            }
        }

        return $isp;
    }

    private function facturables(Isp $isp): int
    {
        return Cliente::withoutGlobalScopes()->where('isp_id', $isp->id)->where('facturable', true)->count();
    }

    public function test_la_simulacion_no_escribe_nada(): void
    {
        $a = $this->isp('Uno', 6);

        $this->artisan('clientes:ajustar-facturables', ['total' => 2])->assertSuccessful();

        $this->assertSame(6, $this->facturables($a));
    }

    public function test_reparte_en_proporcion_a_los_activos_y_deja_los_mas_antiguos(): void
    {
        $a = $this->isp('Uno', 6, 2);
        $b = $this->isp('Dos', 4);

        $this->artisan('clientes:ajustar-facturables', ['total' => 5, '--aplicar' => true, '--motivo' => 'Cupo diciembre'])->assertSuccessful();

        $this->assertSame(3, $this->facturables($a));
        $this->assertSame(2, $this->facturables($b));

        $elegidos = Cliente::withoutGlobalScopes()->where('isp_id', $a->id)->where('facturable', true)->orderBy('codigo_cliente')->pluck('codigo_cliente')->all();
        $this->assertSame(['TV-0001', 'TV-0002', 'TV-0003'], $elegidos);

        $otro = Cliente::withoutGlobalScopes()->where('isp_id', $a->id)->where('codigo_cliente', 'TV-0004')->first();
        $this->assertSame('Cupo diciembre', $otro->motivo_no_facturable);
    }

    public function test_no_acepta_mas_que_los_activos(): void
    {
        $this->isp('Uno', 3, 5);

        $this->artisan('clientes:ajustar-facturables', ['total' => 4])->assertFailed();
    }
}
