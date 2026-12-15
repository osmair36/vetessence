<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pets')) {
            Schema::table('pets', function (Blueprint $table) {
                if (!Schema::hasColumn('pets', 'created_via_portal')) {
                    $table->boolean('created_via_portal')->default(false)->index('pets_created_via_portal_idx');
                }
                if (!Schema::hasColumn('pets', 'portal_review_status')) {
                    $table->string('portal_review_status', 20)->default('approved')->index('pets_portal_review_status_idx');
                }
                if (!Schema::hasColumn('pets', 'portal_reviewed_by')) {
                    $table->foreignId('portal_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('pets', 'portal_reviewed_at')) {
                    $table->timestamp('portal_reviewed_at')->nullable();
                }
                if (!Schema::hasColumn('pets', 'portal_notes')) {
                    $table->text('portal_notes')->nullable();
                }
                if (!Schema::hasColumn('pets', 'deactivated_by_tutor_at')) {
                    $table->timestamp('deactivated_by_tutor_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('pet_tutor')) {
            Schema::table('pet_tutor', function (Blueprint $table) {
                if (!Schema::hasColumn('pet_tutor', 'can_edit')) {
                    $table->boolean('can_edit')->default(true);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pet_tutor') && Schema::hasColumn('pet_tutor', 'can_edit')) {
            Schema::table('pet_tutor', function (Blueprint $table) {
                $table->dropColumn('can_edit');
            });
        }

        if (Schema::hasTable('pets')) {
            Schema::table('pets', function (Blueprint $table) {
                if (Schema::hasColumn('pets', 'portal_reviewed_by')) {
                    $table->dropConstrainedForeignId('portal_reviewed_by');
                }
                if (Schema::hasColumn('pets', 'created_via_portal')) {
                    $table->dropIndex('pets_created_via_portal_idx');
                }
                if (Schema::hasColumn('pets', 'portal_review_status')) {
                    $table->dropIndex('pets_portal_review_status_idx');
                }

                $cols = array_values(array_filter(
                    ['created_via_portal', 'portal_review_status', 'portal_reviewed_at', 'portal_notes', 'deactivated_by_tutor_at'],
                    fn (string $c) => Schema::hasColumn('pets', $c)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
