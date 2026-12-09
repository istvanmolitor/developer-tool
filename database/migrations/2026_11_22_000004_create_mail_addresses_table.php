<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every address seen in incoming and outgoing mail, kept unique so each one
     * can be named and flagged as spam, and so its whole conversation is reachable.
     */
    public function up(): void
    {
        Schema::create('mail_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('mail')->unique();
            $table->string('name')->nullable();
            $table->boolean('is_spam')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_addresses');
    }
};
