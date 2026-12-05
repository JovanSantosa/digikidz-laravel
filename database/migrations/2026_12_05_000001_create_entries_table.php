<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entries', function (Blueprint $table): void {
            $table->string('code', 64)->primary();
            $table->string('name', 255);
            $table->integer('limit_minutes')->default(30);
            $table->bigInteger('started')->nullable();
            $table->bigInteger('finished')->nullable();
            $table->longText('answers');
            $table->integer('revision')->default(0);
            $table->integer('score')->nullable();
            $table->text('checks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entries');
    }
};
