<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_degrees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->string('level', 50)->nullable(); // e.g. highest, bachelor, master
            $table->string('degree_name', 150);
            $table->string('university', 150);
            $table->integer('passing_year')->nullable();
            $table->string('marks_grade', 50)->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['staff_member_id', 'sort_order']);
        });

        Schema::create('staff_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['cnic', 'degree', 'experience', 'other']);
            $table->string('original_name', 255);
            $table->string('stored_path', 255);
            $table->string('mime', 100)->nullable();
            $table->integer('size')->default(0);
            $table->timestamps();

            $table->index(['staff_member_id', 'type']);
        });

        Schema::table('staff_members', function (Blueprint $table) {
            $table->string('photo_path', 255)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('staff_members', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });
        Schema::dropIfExists('staff_documents');
        Schema::dropIfExists('staff_degrees');
    }
};
