<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periods', function (Blueprint $table) {
            $table->id();
            $table->integer('period_number')->nullable(); // 1, 2, 3, etc. (NULL for breaks)
            $table->time('start_time'); // 08:00
            $table->time('end_time'); // 09:00
            $table->boolean('is_break')->default(false); // Is this a break period?
            $table->string('label')->nullable(); // "Morning Break", "Lunch", etc.
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periods');
    }
};