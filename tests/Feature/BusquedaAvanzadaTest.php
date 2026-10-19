<?php

namespace Tests\Feature;

use App\Models\Barrio;
use App\Models\Ciudad;
use App\Models\Cliente;
use App\Models\EstadoCliente;
use App\Models\Isp;
use App\Models\Plan;
use App\Models\TipoPlan;
use App\Models\TipoServicio;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Búsqueda avanzada de Clientes (campo + operador + valor), en cualquier ISP.
 */
class BusquedaAvanzadaTest extends TestCase
{
    use RefreshDatabase;

    private Isp $isp;

    private User $user;

    private Barrio $centro;

    private Barrio $norte;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        TipoPlan::create(['nombre' => 'Hogar']);
        TipoServicio::create(['nombre' => 'TV']);

        $this->isp = Isp::create(['nombre' => 'ISP A', 'tipo' => 'cliente', 'activo' => true]);
        $this->user = User::create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => bcrypt('password'),
            'isp_id' => $this->isp->id, 'is_super_admin' => false, 'activo' => true, 'email_verified_at' => now(),
        ]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->isp->id);
        $this->user->assignRole('Administrador');

        $ciudad = Ciudad::firstOrCreate(['nombre' => 'Bogotá']);
        $this->centro = Barrio::create(['isp_id' => $this->isp->id, 'ciudad_id' => $ciudad->id, 'nombre' => 'Centro', 'prefijo' => 'C']);
        $this->norte = Barrio::create(['isp_id' => $this->isp->id, 'ciudad_id' => $ciudad->id, 'nombre' => 'Norte', 'prefijo' => 'N']);

        $this->crear('A-100', '111', 'Ana', 'Ruiz', $this->centro, '2026-01-15', 5, '3001111111');
        $this->crear('A-200', '222', 'Luis', 'Mora', $this->norte, '2026-06-20', 15, '3002222222');
        $this->crear('B-300', '333', 'Ana', 'Gómez', $this->norte, '2026-09-01', 30, '3003333333');
    }

    private function crear(string $codigo, string $cedula, string $nombre, string $apellido, Barrio $barrio, string $fecha, int $dia, string $tel): Cliente
    {
        return Cliente::crearConTitular([
            'isp_id' => $this->isp->id,
            'codigo_cliente' => $codigo,
            'tipo_identificacion' => 'CC',
            'identificacion' => $cedula,
            'primer_nombre' => $nombre,
            'primer_apellido' => $apellido,
            'telefono_1' => $tel,
            'ciudad_id' => $barrio->ciudad_id,
            'barrio_id' => $barrio->id,
            'direccion' => "Calle {$cedula}",
            'plan_id' => Plan::withoutGlobalScopes()->where('isp_id', $this->isp->id)->value('id'),
            'estado_id' => EstadoCliente::where('isp_id', $this->isp->id)->where('nombre', 'Activo')->value('id'),
            'fecha_instalacion' => $fecha,
            'dia_corte' => $dia,
        ]);
    }

    /**
     * Identificaciones de los titulares que devuelve la búsqueda.
     *
     * @param  list<array{campo: string, operador: string, valor: string}>  $condiciones
     * @return list<string>
     */
    private function buscar(array $condiciones): array
    {
        $f = base64_encode(json_encode(['avanzado' => json_encode($condiciones)]));
        $ids = [];

        $this->withoutVite()->actingAs($this->user)->get('/clientes?f='.$f)
            ->assertOk()
            ->assertInertia(function (Assert $p) use (&$ids) {
                $ids = collect($p->toArray()['props']['titulares']['data'])->pluck('identificacion')->sort()->values()->all();
            });

        return $ids;
    }

    public function test_filtra_por_codigo_nombre_barrio_y_telefono(): void
    {
        $this->assertSame(['111', '222'], $this->buscar([['campo' => 'codigo', 'operador' => 'empieza', 'valor' => 'A-']]));
        $this->assertSame(['111', '333'], $this->buscar([['campo' => 'nombre', 'operador' => 'igual', 'valor' => 'Ana']]));
        $this->assertSame(['222', '333'], $this->buscar([['campo' => 'barrio', 'operador' => 'igual', 'valor' => (string) $this->norte->id]]));
        $this->assertSame(['111'], $this->buscar([['campo' => 'barrio', 'operador' => 'distinto', 'valor' => (string) $this->norte->id]]));
        $this->assertSame(['222'], $this->buscar([['campo' => 'telefono_1', 'operador' => 'termina', 'valor' => '2222']]));
    }

    public function test_varias_condiciones_deben_cumplirse_todas(): void
    {
        $this->assertSame(['333'], $this->buscar([
            ['campo' => 'nombre', 'operador' => 'igual', 'valor' => 'Ana'],
            ['campo' => 'barrio', 'operador' => 'igual', 'valor' => (string) $this->norte->id],
        ]));
    }

    public function test_fechas_y_dia_de_corte_por_rango(): void
    {
        $this->assertSame(['222', '333'], $this->buscar([['campo' => 'fecha_instalacion', 'operador' => 'desde', 'valor' => '2026-06-01']]));
        $this->assertSame(['111'], $this->buscar([['campo' => 'dia_corte', 'operador' => 'hasta', 'valor' => '10']]));
        $this->assertSame(['222'], $this->buscar([['campo' => 'dia_corte', 'operador' => 'igual', 'valor' => '15']]));
    }

    public function test_estado_y_tipo_de_plan(): void
    {
        $this->assertSame(['111', '222', '333'], $this->buscar([['campo' => 'estado', 'operador' => 'igual', 'valor' => 'Activo']]));
        $this->assertSame([], $this->buscar([['campo' => 'estado', 'operador' => 'distinto', 'valor' => 'Activo']]));
        $hogar = (string) TipoPlan::where('nombre', 'Hogar')->value('id');
        $this->assertSame(['111', '222', '333'], $this->buscar([['campo' => 'tipo_plan', 'operador' => 'igual', 'valor' => $hogar]]));
    }

    public function test_ignora_campos_y_valores_no_permitidos(): void
    {
        // Campo inventado y valor vacío: se descartan (no filtran ni dan error).
        $this->assertSame(['111', '222', '333'], $this->buscar([
            ['campo' => 'password', 'operador' => 'igual', 'valor' => 'x'],
            ['campo' => 'codigo', 'operador' => 'igual', 'valor' => ''],
        ]));
        // Comodines escritos por el usuario se toman literales.
        $this->assertSame([], $this->buscar([['campo' => 'codigo', 'operador' => 'contiene', 'valor' => '%']]));
    }
}
