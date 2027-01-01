<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_logs', function (Blueprint $table): void {
            $table->string('visitor_device_id', 128)->nullable()->after('doorbell_id');
            $table->string('visitor_fingerprint', 128)->nullable()->after('visitor_device_id');
            $table->string('caller_label', 150)->nullable()->after('visitor_fingerprint');
            $table->string('visitor_ip_hash', 64)->nullable()->after('caller_label');
            $table->string('visitor_ip_subnet_hash', 64)->nullable()->after('visitor_ip_hash');

            $table->index(['doorbell_id', 'visitor_device_id'], 'call_logs_doorbell_visitor_device_idx');
            $table->index(['doorbell_id', 'visitor_fingerprint'], 'call_logs_doorbell_visitor_fp_idx');
        });

        Schema::create('blocked_callers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doorbell_id')
                ->nullable()
                ->constrained('doorbells')
                ->cascadeOnDelete();
            $table->foreignId('blocked_by_user_id')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->string('caller_id', 128)->nullable();
            $table->string('fingerprint_hash', 128)->nullable();
            $table->string('ip_subnet_hash', 64)->nullable();
            $table->string('caller_label', 150)->nullable();
            $table->string('reason', 255)->nullable();
            $table->uuid('source_call_uuid')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('fingerprint_expires_at')->nullable();
            $table->unsignedInteger('blocked_attempts_count')->default(0);
            $table->timestamp('last_blocked_at')->nullable();
            $table->timestamps();

            $table->index(['doorbell_id', 'caller_id'], 'blocked_callers_doorbell_caller_idx');
            $table->index(['doorbell_id', 'fingerprint_hash'], 'blocked_callers_doorbell_fp_idx');
            $table->index(['doorbell_id', 'ip_subnet_hash'], 'blocked_callers_doorbell_subnet_idx');
            $table->index(['blocked_by_user_id', 'caller_id'], 'blocked_callers_user_caller_idx');
            $table->index(['blocked_by_user_id', 'fingerprint_hash'], 'blocked_callers_user_fp_idx');
            $table->index('expires_at', 'blocked_callers_expires_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_callers');

        Schema::table('call_logs', function (Blueprint $table): void {
            $table->dropIndex('call_logs_doorbell_visitor_device_idx');
            $table->dropIndex('call_logs_doorbell_visitor_fp_idx');
            $table->dropColumn([
                'visitor_device_id',
                'visitor_fingerprint',
                'caller_label',
                'visitor_ip_hash',
                'visitor_ip_subnet_hash',
            ]);
        });
    }
};
