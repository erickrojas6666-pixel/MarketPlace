<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - comentarios: descripción del lugar o notas del cliente para el prestador.
     * - moderacion_*: un pedido cuyo texto parece sospechoso queda "en_revision" y el prestador
     *   no lo ve hasta que un administrador lo aprueba (o lo rechaza y el pedido se cancela).
     *   NULL = el filtro no encontró nada.
     */
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            if (! Schema::hasColumn('pedidos', 'comentarios')) {
                $table->text('comentarios')->nullable();
            }
            if (! Schema::hasColumn('pedidos', 'moderacion_estado')) {
                $table->string('moderacion_estado', 20)->nullable()->index();
            }
            if (! Schema::hasColumn('pedidos', 'moderacion_motivos')) {
                $table->json('moderacion_motivos')->nullable();
            }
            if (! Schema::hasColumn('pedidos', 'moderado_por')) {
                $table->unsignedBigInteger('moderado_por')->nullable();
            }
            if (! Schema::hasColumn('pedidos', 'moderado_en')) {
                $table->timestamp('moderado_en')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropIndex(['moderacion_estado']);
        });

        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropColumn(['comentarios', 'moderacion_estado', 'moderacion_motivos', 'moderado_por', 'moderado_en']);
        });
    }
};
