<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_field_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_field_id')->constrained()->cascadeOnDelete();
            $table->string('external_value');
            $table->string('parent_external_value')->nullable();
            $table->string('label');
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['category_field_id', 'external_value']);
            $table->index(['category_field_id', 'sort_order']);
            $table->index(['category_field_id', 'parent_external_value'], 'category_field_option_parent_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_field_options');
    }
};
