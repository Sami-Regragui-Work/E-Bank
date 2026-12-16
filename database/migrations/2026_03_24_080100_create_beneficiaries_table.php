<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            // RIB of the destination account (24 chars for accounts here,
            // shorter values are accepted for external beneficiaries).
            $table->string('rib', 24);
            $table->string('bank_name', 100)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'rib']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiaries');
    }
};
