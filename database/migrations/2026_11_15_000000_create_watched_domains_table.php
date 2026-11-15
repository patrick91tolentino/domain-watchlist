<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('watched_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 253);
            $table->string('registrar', 120)->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('statuses');
            $table->string('last_outcome')->nullable();
            $table->string('last_failure')->nullable();
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->timestamp('check_queued_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'name']);
            $table->index(['user_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watched_domains');
    }
};
