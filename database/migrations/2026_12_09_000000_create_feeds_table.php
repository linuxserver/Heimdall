<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * heimdall-gusgato: the server-side cache behind live widgets. The scheduler
 * fills one row per source; the dashboard only ever reads these rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feeds', function (Blueprint $table) {
            $table->string('key', 32)->primary();
            $table->boolean('ok')->default(false);
            $table->json('data')->nullable();
            $table->string('error', 200)->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamp('attempted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feeds');
    }
};
