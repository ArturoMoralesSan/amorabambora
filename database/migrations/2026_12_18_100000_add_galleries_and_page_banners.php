<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gallery_images', function (Blueprint $table) {
            $table->id();
            $table->morphs('imageable');
            $table->string('image');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Página del sitio donde aparece el hero.
        Schema::table('banners', function (Blueprint $table) {
            $table->string('page', 20)->default('home')->after('id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            $table->dropIndex(['page']);
            $table->dropColumn('page');
        });

        Schema::dropIfExists('gallery_images');
    }
};
