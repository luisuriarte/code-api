<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOrigenSsoIdentitiesTable extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('origen_sso_identities')) {
            Schema::create('origen_sso_identities', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedBigInteger('origen_user_id');
                $table->unsignedBigInteger('origen_org_id');
                $table->string('origen_org_code', 64);
                $table->string('origen_org_legal_name', 200);
                // 191 para mantener el índice compatible con MySQL utf8mb4 (igual que App\Email).
                $table->string('email', 191);
                $table->unsignedInteger('freescout_customer_id');
                $table->string('role_code', 64);
                $table->timestamp('last_login_at')->nullable();
                $table->timestamps();

                $table->unique(['origen_org_id', 'origen_user_id'], 'uq_origen_sso_org_user');
                $table->index(['origen_org_id', 'freescout_customer_id'], 'idx_origen_sso_org_customer');
                $table->index('freescout_customer_id', 'idx_origen_sso_customer');
                $table->index('email', 'idx_origen_sso_email');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('origen_sso_identities');
    }
}
