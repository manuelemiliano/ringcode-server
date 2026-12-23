<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sso_sessions')) {
            return;
        }

        $addRefreshToken = ! Schema::hasColumn('sso_sessions', 'refresh_token');
        $addIdToken = ! Schema::hasColumn('sso_sessions', 'id_token');

        if (! $addRefreshToken && ! $addIdToken) {
            return;
        }

        Schema::table('sso_sessions', function (Blueprint $table) use ($addRefreshToken, $addIdToken): void {
            if ($addRefreshToken) {
                $table->text('refresh_token')
                    ->nullable()
                    ->after('access_token')
                    ->comment('Refresh token OAuth 2.1 cifrado con APP_KEY (cast: encrypted).');
            }

            if ($addIdToken) {
                $table->text('id_token')
                    ->nullable()
                    ->after('refresh_token')
                    ->comment('ID token OIDC cifrado con APP_KEY (cast: encrypted) para id_token_hint en SLO.');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sso_sessions')) {
            return;
        }

        $columnsToDrop = [];

        if (Schema::hasColumn('sso_sessions', 'id_token')) {
            $columnsToDrop[] = 'id_token';
        }

        if (Schema::hasColumn('sso_sessions', 'refresh_token')) {
            $columnsToDrop[] = 'refresh_token';
        }

        if ($columnsToDrop === []) {
            return;
        }

        Schema::table('sso_sessions', function (Blueprint $table) use ($columnsToDrop): void {
            $table->dropColumn($columnsToDrop);
        });
    }
};
