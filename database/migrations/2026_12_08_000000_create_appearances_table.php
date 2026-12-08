<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * heimdall-gusgato: per-user look of the Glass dashboard. The desktop
 * background stays in upstream's background_image setting so /classic matches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appearances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('phone_image')->nullable();
            $table->unsignedTinyInteger('focus_x')->default(50);
            $table->unsignedTinyInteger('focus_y')->default(50);
            $table->unsignedTinyInteger('dim')->default(25);
            $table->unsignedTinyInteger('blur')->default(18);
            $table->string('accent', 7)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appearances');
    }
};
