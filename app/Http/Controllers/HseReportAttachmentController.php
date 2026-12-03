<?php

namespace App\Http\Controllers;

use App\Models\HseReport;
use App\Models\HseReportAttachment;
use App\Models\HseReportAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

class HseReportAttachmentController extends Controller
{
    public function store(Request $request, HseReport $hseReport)
    {
        abort_unless($hseReport->isVisibleTo($request->user()) && $hseReport->acceptsAttachmentsFrom($request->user()), 403);

        $request->validate(['attachments' => ['required', 'array', 'min:1']] + HseReportAttachment::rules());

        $remaining = HseReportAttachment::MAX_FILES * 3 - $hseReport->attachments()->count();
        if (count($request->file('attachments', [])) > $remaining) {
            return back()->withErrors(['attachments' => __('messages.attachments_limit_reached')]);
        }

        foreach ($request->file('attachments', []) as $file) {
            HseReportAttachment::storeFor($hseReport, $file, $request->user()->id);
        }

        return back()->with('success', __('messages.attachments_uploaded'));
    }

    public function show(Request $request, HseReport $hseReport, HseReportAttachment $attachment)
    {
        abort_unless((int) $attachment->hse_report_id === (int) $hseReport->id, 404);
        abort_unless($hseReport->isVisibleTo($request->user()), 403);

        $disk = Storage::disk(HseReportAttachment::DISK);
        abort_unless($disk->exists($attachment->path), 404);

        $headers = ['Content-Type' => $attachment->mime_type, 'X-Content-Type-Options' => 'nosniff'];

        // Images and PDFs open in the browser; everything else downloads.
        if ($attachment->is_image || $attachment->mime_type === 'application/pdf') {
            return response()->file($disk->path($attachment->path), $headers + [
                // RFC 6266: an ASCII fallback plus the UTF-8 name, so Arabic file names survive.
                'Content-Disposition' => HeaderUtils::makeDisposition('inline', $attachment->original_name, $this->asciiName($attachment->original_name)),
            ]);
        }

        return $disk->download($attachment->path, $attachment->original_name, $headers);
    }

    public function destroy(Request $request, HseReport $hseReport, HseReportAttachment $attachment)
    {
        abort_unless((int) $attachment->hse_report_id === (int) $hseReport->id, 404);

        $user = $request->user();
        $canDelete = $user?->isStaff()
            || ((int) $attachment->user_id === (int) $user?->id && in_array($hseReport->status, HseReport::AUTHOR_EDITABLE_STATUSES, true));
        abort_unless($canDelete, 403);

        $attachment->delete();
        HseReportAudit::record($hseReport, 'attachment_deleted', ['name' => $attachment->original_name]);

        return back()->with('success', __('messages.attachment_deleted'));
    }

    /** ASCII-only fallback file name for old clients (keeps the extension). */
    private function asciiName(string $name): string
    {
        $ascii = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', Str::ascii($name)), '_');

        return trim($ascii, '_.') !== '' ? $ascii : 'file.' . pathinfo($name, PATHINFO_EXTENSION);
    }
}
