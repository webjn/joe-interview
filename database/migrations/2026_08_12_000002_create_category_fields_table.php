<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('attribute');
            $table->string('name');
            $table->string('type');
            $table->boolean('is_required')->default(false);
            $table->string('section')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['category_id', 'external_id']);
            $table->unique(['category_id', 'attribute']);
            $table->index(['category_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_fields');
    }
};
