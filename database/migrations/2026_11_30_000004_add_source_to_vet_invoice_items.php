<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vet_invoice_items', function (Blueprint $table) {
            if (!Schema::hasColumn('vet_invoice_items', 'source')) {
                $table->string('source', 20)->default('manual')->after('item_type');
            }
        });

        // Tag previously synced SOAP items so future resyncs preserve Kasir manual entries
        DB::table('vet_invoice_items')
            ->where(function ($q) {
                $q->whereNotNull('prescription_item_id')
                    ->orWhere('item_type', 'compounding');
            })
            ->update(['source' => 'soap']);
    }

    public function down(): void
    {
        Schema::table('vet_invoice_items', function (Blueprint $table) {
            if (Schema::hasColumn('vet_invoice_items', 'source')) {
                $table->dropColumn('source');
            }
        });
    }
};
