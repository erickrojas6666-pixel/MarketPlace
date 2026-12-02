<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Baneo de cuentas (moderación). Una cuenta baneada no puede iniciar sesión ni usar la API,
     * y sus servicios dejan de aparecer en el catálogo. Reactivarla quita el baneo y todo vuelve.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'baneado_en')) {
                $table->timestamp('baneado_en')->nullable();
            }
            if (! Schema::hasColumn('users', 'motivo_baneo')) {
                $table->string('motivo_baneo', 500)->nullable();
            }
            if (! Schema::hasColumn('users', 'baneado_por')) {
                $table->unsignedBigInteger('baneado_por')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['baneado_en', 'motivo_baneo', 'baneado_por']);
        });
    }
};
