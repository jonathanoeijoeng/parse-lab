<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('instrument_logs', function (Blueprint $table) {
            $table->id();
            $table->string('instrument_name');
            $table->longText('raw_payload');
            $table->string('sample_id')->nullable();
            $table->string('patient_id')->nullable();
            $table->string('patient_name')->nullable();
            $table->string('patient_gender')->nullable();
            $table->date('patient_dob')->nullable();
            $table->longText('json_result')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('instrument_logs');
    }
};
