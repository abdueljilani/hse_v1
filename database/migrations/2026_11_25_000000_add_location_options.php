<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Location becomes an admin-managed dropdown; "Other" lets the user type a location of their own. */
return new class extends Migration
{
    private const ITEMS = [
        ['office', 'Office', 'مكتب'],
        ['field', 'Field', 'حقل'],
        ['road', 'Road', 'طريق'],
        ['other', 'Other', 'أخرى'],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::ITEMS as $i => [$key, $en, $ar]) {
            DB::table('hse_options')->updateOrInsert(
                ['group' => 'location', 'key' => $key],
                ['label_en' => $en, 'label_ar' => $ar, 'sort_order' => ($i + 1) * 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        DB::table('hse_options')->where('group', 'location')->whereIn('key', array_column(self::ITEMS, 0))->delete();
    }
};
