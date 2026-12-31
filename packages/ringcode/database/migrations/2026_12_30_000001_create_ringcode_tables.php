<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->string('device_id', 191);
            $table->string('fcm_token', 512)->nullable();
            $table->string('platform', 32)->default('android');
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'device_id']);
            $table->index('device_id');
        });

        Schema::create('doorbells', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('owner_id')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->foreignId('parent_doorbell_id')
                ->nullable()
                ->constrained('doorbells')
                ->cascadeOnDelete();
            $table->string('unit_label', 100)->nullable();
            $table->string('name', 150);
            $table->string('type', 32)->default('individual');
            $table->string('asset_category', 64)->default('home');
            $table->string('qr_hash', 64)->unique();
            $table->json('qr_style_config')->nullable();
            $table->boolean('geofence_enabled')->default(false);
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedInteger('radius_meters')->default(100);
            $table->timestamp('paused_until')->nullable();
            $table->string('pause_message', 500)->nullable();
            $table->boolean('is_indefinitely_paused')->default(false);
            $table->timestamps();

            $table->index('owner_id');
            $table->index('parent_doorbell_id');
            $table->index('type');
        });

        Schema::create('doorbell_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doorbell_id')
                ->constrained('doorbells')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->string('role', 32)->default('member');
            $table->timestamp('created_at')->nullable();

            $table->unique(['doorbell_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doorbell_id')
                ->constrained('doorbells')
                ->cascadeOnDelete();
            $table->foreignId('inviter_id')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->string('invitee_email', 255)->index();
            $table->string('status', 32)->default('pending');
            $table->timestamps();

            $table->index(['doorbell_id', 'invitee_email', 'status']);
        });

        Schema::create('call_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('doorbell_id')
                ->constrained('doorbells')
                ->cascadeOnDelete();
            $table->string('status', 32)->default('ringing');
            $table->foreignId('answered_by_user_id')
                ->nullable()
                ->constrained('usuarios')
                ->nullOnDelete();
            $table->string('snapshot_path', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['doorbell_id', 'started_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_logs');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('doorbell_members');
        Schema::dropIfExists('doorbells');
        Schema::dropIfExists('user_devices');
    }
};
