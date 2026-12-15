<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            return;
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_rh_id')->nullable()->index();
            $table->string('name', 100)->nullable();
            $table->string('first_last_name')->nullable();
            $table->string('second_last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedTinyInteger('type_user')->nullable()->default(7);
            $table->unsignedTinyInteger('type_person')->nullable()->default(4);

            $table->string('phone')->nullable();
            $table->string('collaborator_number')->nullable();

            $table->date('birth_date')->nullable();
            $table->string('curp', 18)->nullable();
            $table->string('rfc', 13)->nullable();

            $table->string('razon_social')->nullable();
            $table->string('representante_legal')->nullable();
            $table->string('domicilio_fiscal')->nullable();

            $table->string('position')->nullable();
            $table->string('url')->nullable();

            $table->unsignedBigInteger('category_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('cascade');

            $table->tinyInteger('estado')
                ->default(2)
                ->comment('0=Eliminado, 1=Inactivo, 2=Activo');

            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
