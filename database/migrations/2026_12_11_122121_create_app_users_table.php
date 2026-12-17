<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();

            $table->foreignId('agent_id')
                  ->constrained('agents')
                  ->cascadeOnDelete();

            $table->string('email')->unique();
            $table->string('password');

            $table->enum('type_compte', [
                'personnel',
                'gestion'
            ]);

            $table->string('role');

            $table->rememberToken();
            $table->timestamps();

            $table->unique(['agent_id', 'type_compte']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
