<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('unique_key');
            $table->text('product_title');
            $table->text('product_description');
            $table->string('style');
            $table->string('sanmar_mainframe_color');
            $table->string('size');
            $table->string('color_name');
            $table->decimal('piece_price', 8, 2);
            $table->timestamps();
            
            $table->index('style');
            $table->index('color_name');
            $table->index('size');
            $table->index(['style', 'color_name', 'size']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};