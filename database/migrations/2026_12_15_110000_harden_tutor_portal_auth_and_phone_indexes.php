<?php

use App\Services\Notification\WhatsApp\WhatsAppPhoneNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tutors')) {
            Schema::table('tutors', function (Blueprint $table) {
                if (!Schema::hasColumn('tutors', 'phone_normalized')) {
                    $table->string('phone_normalized', 20)->nullable()->index('tutors_phone_normalized_idx');
                }
                if (!Schema::hasColumn('tutors', 'phone_secondary_normalized')) {
                    $table->string('phone_secondary_normalized', 20)->nullable()->index('tutors_phone_secondary_normalized_idx');
                }
            });

            // Backfill seguro dos telefones já cadastrados sem alterar o valor exibido em phone/phone_secondary.
            DB::table('tutors')
                ->select('id', 'phone', 'phone_secondary')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        $primary = WhatsAppPhoneNormalizer::normalize($row->phone);
                        $secondary = WhatsAppPhoneNormalizer::normalize($row->phone_secondary);

                        if ($primary !== null || $secondary !== null) {
                            DB::table('tutors')
                                ->where('id', $row->id)
                                ->update([
                                    'phone_normalized' => $primary,
                                    'phone_secondary_normalized' => $secondary,
                                ]);
                        }
                    }
                });
        }

        if (Schema::hasTable('tutor_portal_sessions')) {
            Schema::table('tutor_portal_sessions', function (Blueprint $table) {
                if (!Schema::hasColumn('tutor_portal_sessions', 'ip_address')) {
                    $table->string('ip_address', 45)->nullable();
                }
                if (!Schema::hasColumn('tutor_portal_sessions', 'user_agent')) {
                    $table->string('user_agent', 255)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tutor_portal_sessions')) {
            Schema::table('tutor_portal_sessions', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['ip_address', 'user_agent'],
                    fn (string $c) => Schema::hasColumn('tutor_portal_sessions', $c)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('tutors')) {
            Schema::table('tutors', function (Blueprint $table) {
                if (Schema::hasColumn('tutors', 'phone_normalized')) {
                    $table->dropIndex('tutors_phone_normalized_idx');
                    $table->dropColumn('phone_normalized');
                }
                if (Schema::hasColumn('tutors', 'phone_secondary_normalized')) {
                    $table->dropIndex('tutors_phone_secondary_normalized_idx');
                    $table->dropColumn('phone_secondary_normalized');
                }
            });
        }
    }
};
