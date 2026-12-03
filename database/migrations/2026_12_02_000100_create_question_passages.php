<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bacaan/stimulus yang dipakai bersama oleh beberapa nomor soal berurutan (mis. mapel bahasa).
        Schema::create('question_passages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('package_id')->constrained('question_packages')->cascadeOnDelete();
            $table->longText('body');
            $table->json('images')->nullable();
            $table->timestamps();
        });

        Schema::table('question_items', function (Blueprint $table): void {
            // Tanpa foreign key (kompatibel SQLite saat tes); pembersihan bacaan yatim dilakukan di aplikasi.
            $table->unsignedBigInteger('passage_id')->nullable()->after('package_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('question_items', function (Blueprint $table): void {
            $table->dropIndex(['passage_id']);
            $table->dropColumn('passage_id');
        });

        Schema::dropIfExists('question_passages');
    }
};
