<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class HseReportAttachment extends Model
{
    public const DISK = 'local';

    public const MAX_FILES = 10;

    public const MAX_KB = 10240;

    public const MIMES = 'jpg,jpeg,png,webp,gif,heic,pdf,doc,docx,xls,xlsx,txt';

    protected $fillable = ['hse_report_id', 'user_id', 'original_name', 'path', 'mime_type', 'size'];

    protected $appends = ['is_image', 'url'];

    protected $hidden = ['path'];

    /** Validation rules for an `attachments` array input. */
    public static function rules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:' . self::MAX_FILES],
            'attachments.*' => ['file', 'mimes:' . self::MIMES, 'max:' . self::MAX_KB],
        ];
    }

    public static function storeFor(HseReport $report, UploadedFile $file, ?int $userId): self
    {
        $path = $file->store('hse-reports/' . $report->id, self::DISK);

        $attachment = $report->attachments()->create([
            'user_id' => $userId,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'path' => $path,
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
        ]);
        HseReportAudit::record($report, 'attachment_added', ['name' => $attachment->original_name]);

        return $attachment;
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $attachment) => Storage::disk(self::DISK)->delete($attachment->path));
    }

    public function report()
    {
        return $this->belongsTo(HseReport::class, 'hse_report_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getIsImageAttribute(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function getUrlAttribute(): string
    {
        return route('hse-reports.attachments.show', [$this->hse_report_id, $this->id]);
    }
}
