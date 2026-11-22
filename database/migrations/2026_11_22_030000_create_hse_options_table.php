<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Initial list values (previously hard-coded in HseReport::OPTIONS + lang files). */
    private const SEED = [
        'department' => [
            ['operations', 'Operations', 'العمليات'], ['production', 'Production', 'الإنتاج'], ['maintenance', 'Maintenance', 'الصيانة'],
            ['drilling', 'Drilling', 'الحفر'], ['engineering', 'Engineering', 'الهندسة'], ['hse', 'HSE', 'الصحة والسلامة والبيئة'],
            ['logistics', 'Logistics', 'الإمداد والنقل'], ['security', 'Security', 'الأمن'], ['administration', 'Administration', 'الإدارة'],
            ['other', 'Other', 'أخرى'],
        ],
        'event_class' => [
            ['struck_by_moving_vehicle', 'Struck by moving vehicle', 'اصطدام بمركبة متحركة'], ['struck_by_object', 'Struck by object', 'اصطدام بجسم'],
            ['slip_trip_fall', 'Slip / trip / fall', 'انزلاق / تعثر / سقوط'], ['fall_from_height', 'Fall from height', 'سقوط من ارتفاع'],
            ['caught_in_between', 'Caught in / between', 'انحشار بين أجسام'], ['fire_explosion', 'Fire / explosion', 'حريق / انفجار'],
            ['electrical', 'Electrical', 'كهربائي'], ['chemical_exposure', 'Chemical exposure', 'تعرض لمواد كيميائية'],
            ['spill_leak', 'Spill / leak', 'انسكاب / تسرب'], ['manual_handling', 'Manual handling', 'مناولة يدوية'],
            ['environmental_release', 'Environmental release', 'انبعاث بيئي'], ['other', 'Other', 'أخرى'],
        ],
        'direct_cause' => [
            ['human_error', 'Human error', 'خطأ بشري'], ['unsafe_act', 'Unsafe act', 'تصرف غير آمن'], ['unsafe_condition', 'Unsafe condition', 'ظرف غير آمن'],
            ['equipment_failure', 'Equipment failure', 'عطل في المعدات'], ['inadequate_ppe', 'Inadequate PPE', 'معدات وقاية غير كافية'],
            ['procedure_not_followed', 'Procedure not followed', 'عدم اتباع الإجراءات'], ['environmental_conditions', 'Environmental conditions', 'ظروف بيئية'],
            ['other', 'Other', 'أخرى'],
        ],
        'underlying_cause' => [
            ['lack_of_training', 'Lack of training', 'نقص التدريب'], ['inadequate_supervision', 'Inadequate supervision', 'إشراف غير كافٍ'],
            ['inadequate_procedures', 'Inadequate procedures', 'إجراءات غير كافية'], ['poor_communication', 'Poor communication', 'ضعف التواصل'],
            ['fatigue', 'Fatigue', 'الإرهاق'], ['inadequate_maintenance', 'Inadequate maintenance', 'صيانة غير كافية'],
            ['time_pressure', 'Time pressure', 'ضغط الوقت'], ['other', 'Other', 'أخرى'],
        ],
        'root_cause' => [
            ['management_system_failure', 'Management system failure', 'خلل في نظام الإدارة'], ['inadequate_risk_assessment', 'Inadequate risk assessment', 'تقييم مخاطر غير كافٍ'],
            ['inadequate_design', 'Inadequate design', 'تصميم غير ملائم'], ['inadequate_standards', 'Inadequate standards', 'معايير غير كافية'],
            ['lack_of_resources', 'Lack of resources', 'نقص الموارد'], ['organizational_culture', 'Organizational culture', 'الثقافة التنظيمية'],
            ['other', 'Other', 'أخرى'],
        ],
    ];

    public function up(): void
    {
        Schema::create('hse_options', function (Blueprint $table) {
            $table->id();
            $table->string('group', 50);
            $table->string('key', 100);
            $table->string('label_en');
            $table->string('label_ar');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['group', 'key']);
            $table->index(['group', 'is_active', 'sort_order']);
        });

        $now = now();
        foreach (self::SEED as $group => $items) {
            foreach ($items as $i => [$key, $en, $ar]) {
                DB::table('hse_options')->insert([
                    'group' => $group, 'key' => $key, 'label_en' => $en, 'label_ar' => $ar,
                    'sort_order' => ($i + 1) * 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hse_options');
    }
};
