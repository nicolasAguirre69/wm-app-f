<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índice de clientes por titular_id.
 *
 * El único índice con titular_id era (isp_id, titular_id): sirve a los usuarios
 * de una ISP, pero no al Super Admin, cuyas consultas no filtran por isp_id. Sin
 * este índice, la lista de clientes puede recorrer toda la tabla por cada titular.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->index(['titular_id', 'deleted_at'], 'clientes_titular_id_deleted_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->dropIndex('clientes_titular_id_deleted_at_index');
        });
    }
};
