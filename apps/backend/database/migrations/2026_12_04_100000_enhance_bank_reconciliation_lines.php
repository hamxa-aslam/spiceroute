<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_reconciliation_lines', function (Blueprint $table) {
            $table->string('match_status')->default('unmatched')->after('cleared'); // unmatched, matched, ignored
            $table->unsignedBigInteger('matched_journal_line_id')->nullable()->after('source_id');
            $table->string('statement_hash', 64)->nullable()->after('matched_journal_line_id');
            $table->index(['bank_reconciliation_id', 'match_status'], 'bank_rec_lines_match_status_idx');
            $table->index('statement_hash');
        });
    }

    public function down(): void
    {
        Schema::table('bank_reconciliation_lines', function (Blueprint $table) {
            $table->dropIndex('bank_rec_lines_match_status_idx');
            $table->dropIndex(['statement_hash']);
            $table->dropColumn(['matched_journal_line_id', 'match_status', 'statement_hash']);
        });
    }
};
