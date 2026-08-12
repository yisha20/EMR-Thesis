<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCategoryAndStatusToServices extends Migration
{
    public function up()
    {
        Schema::table('services', function (Blueprint $table) {
            if (! Schema::hasColumn('services', 'category')) {
                $table->string('category', 50)->default('Consultation')->after('name');
            }
            if (! Schema::hasColumn('services', 'status')) {
                $table->string('status', 20)->default('Active')->after('description');
            }
            if (! Schema::hasColumn('services', 'archived_by')) {
                $table->unsignedBigInteger('archived_by')->nullable()->after('added_by');
            }
        });
    }

    public function down()
    {
        Schema::table('services', function (Blueprint $table) {
            $columns = collect(['category', 'status', 'archived_by'])
                ->filter(function ($column) { return Schema::hasColumn('services', $column); })
                ->all();
            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
}
