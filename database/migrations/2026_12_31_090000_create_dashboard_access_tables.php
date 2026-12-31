<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who sees which part of the dashboard (page "Hak Akses Dashboard").
     * dashboard_role_sections: one row per role and section that role may see.
     * dashboard_user_sections: one person allowed or denied a section, whatever the role says.
     * Superadmin sees everything and has no rows.
     *
     * The rows below are what each role could open before this page existed, so nobody
     * gains or loses anything when it ships.
     *
     * @var array<string, list<string>>
     */
    private const START = [
        'admin' => [
            'machines', 'cgv_codes', 'frames_check', 'sales_summary', 'orders_table', 'customer_outlet',
            'export_orders', 'export_code_usage', 'marketing_insights', 'key_generator',
            'absensi', 'absensi_monitor', 'absensi_export', 'server_status',
        ],
        'marketing' => [
            'machines', 'cgv_codes', 'frames_check', 'export_orders', 'export_code_usage', 'marketing_insights',
            'absensi', 'absensi_monitor', 'absensi_export',
        ],
        'hrd' => ['absensi', 'absensi_monitor', 'absensi_export'],
        'key-generator' => ['key_generator'],
    ];

    public function up(): void
    {
        Schema::create('dashboard_role_sections', function (Blueprint $table) {
            $table->id();
            $table->string('role', 40);
            $table->string('section', 40);
            $table->timestamps();
            $table->unique(['role', 'section']);
        });

        Schema::create('dashboard_user_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('section', 40);
            $table->boolean('allowed');
            $table->timestamps();
            $table->unique(['user_id', 'section']);
        });

        $now = now();
        $rows = [];
        foreach (self::START as $role => $sections) {
            foreach ($sections as $section) {
                $rows[] = ['role' => $role, 'section' => $section, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('dashboard_role_sections')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_user_sections');
        Schema::dropIfExists('dashboard_role_sections');
    }
};
