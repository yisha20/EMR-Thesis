<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class RemoveEmailVerificationFromUsers extends Migration
{
    public function up()
    {
        foreach (['email_verification_required', 'email_verified_at'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                Schema::table('users', function (Blueprint $table) use ($column) {
                    $table->dropIndex([$column]);
                    $table->dropColumn($column);
                });
            }
        }
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable()->index();
            $table->boolean('email_verification_required')->default(false)->index();
        });
    }
}
