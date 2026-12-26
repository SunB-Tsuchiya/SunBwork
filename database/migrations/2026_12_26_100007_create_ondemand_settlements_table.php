<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ondemand_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sheet_id')->unique()->constrained('ondemand_sheets')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('order_number', 64)->nullable();
            $table->date('plate_date')->nullable();
            $table->boolean('confirmed')->default(false);
            $table->mediumText('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_settlements');
    }
};
