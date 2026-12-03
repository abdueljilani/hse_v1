<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One entry of a report's edit history.
 * event: created | updated | attachment_added | attachment_deleted | action_added | action_updated | action_completed | action_reopened | action_deleted
 * changes: for "updated" => { field: [old, new] }; for other events a small payload (e.g. { name: "photo.jpg" }).
 */
class HseReportAudit extends Model
{
    public const UPDATED_AT = null;

    /** Fields that are never worth showing in the history. */
    private const IGNORED = ['updated_at', 'created_at', 'id', 'stage_started_at', 'last_escalated_at', 'approved_at'];

    protected $fillable = ['hse_report_id', 'user_id', 'user_name', 'event', 'changes'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(HseReport $report, string $event, ?array $changes = null): void
    {
        $user = auth()->user();

        static::create([
            'hse_report_id' => $report->id,
            'user_id' => $user?->id,
            'user_name' => $user?->name,
            'event' => $event,
            'changes' => $changes,
        ]);
    }

    /** Field-level diff of a report that was just updated (call from the "updated" model event). */
    public static function diff(HseReport $report): array
    {
        $changes = [];
        foreach (array_keys($report->getChanges()) as $field) {
            if (in_array($field, self::IGNORED, true)) {
                continue;
            }
            $old = $report->getRawOriginal($field);
            $new = $report->getAttributes()[$field] ?? null;
            // The report number is assigned right after creation (TEMP-… → HSE-…): not an edit.
            if ($field === 'report_number' && str_starts_with((string) $old, 'TEMP-')) {
                continue;
            }
            if ((string) $old === (string) $new) {
                continue;
            }
            $changes[$field] = [$old, $new];
        }

        return $changes;
    }

    public function report()
    {
        return $this->belongsTo(HseReport::class, 'hse_report_id');
    }
}
