import React, { useEffect, useRef, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import ReportForm, { emptyReport } from './Form';
import { toLocalInput } from '../../Components/SafeNetSheet';

// The unsent report is kept in this browser (not the server) so nothing is lost if the page is closed.
// Attachments cannot be stored this way and are not part of the draft.
const draftKey = (userId) => `hse-report-draft:${userId}`;
const readDraft = (key) => { try { return JSON.parse(window.localStorage.getItem(key) || 'null'); } catch { return null; } };
const writeDraft = (key, value) => { try { window.localStorage.setItem(key, JSON.stringify(value)); } catch { /* storage unavailable */ } };
const clearDraft = (key) => { try { window.localStorage.removeItem(key); } catch { /* storage unavailable */ } };
const hasContent = (data) => ['title', 'location', 'description', 'report_type', 'risk_level', 'event_date'].some((k) => data?.[k]);

export default function Create({ labels, options, users, currentUserId, employeeMode, attachmentLimits }) {
    const { auth } = usePage().props;
    const key = draftKey(auth?.user?.id || 'guest');
    const defaults = { ...emptyReport, reported_by_id: currentUserId || '', reported_at: toLocalInput(), attachments: [] };
    const [restored] = useState(() => {
        const draft = readDraft(key);
        return draft && hasContent(draft.data) ? draft : null;
    });
    const [showRestored, setShowRestored] = useState(Boolean(restored));
    const form = useForm(restored ? { ...defaults, ...restored.data, attachments: [] } : defaults);
    const [savedAt, setSavedAt] = useState(restored?.savedAt || null);
    const submitted = useRef(false);

    // Save the draft shortly after the user stops typing.
    useEffect(() => {
        if (submitted.current) return undefined;
        const timer = window.setTimeout(() => {
            const { attachments, ...data } = form.data;
            if (hasContent(data)) {
                const at = new Date().toISOString();
                writeDraft(key, { data, savedAt: at });
                setSavedAt(at);
            }
        }, 700);
        return () => window.clearTimeout(timer);
    }, [form.data, key]);

    const discard = () => {
        clearDraft(key);
        form.setData(defaults);
        form.clearErrors();
        setShowRestored(false);
        setSavedAt(null);
    };

    const submit = () => form.post('/hse-reports', {
        onSuccess: () => { submitted.current = true; clearDraft(key); },
    });

    return (
        <>
            <Head title={labels.new_report} />
            {showRestored && (
                <div className="react-page sn-page draft-banner-wrap">
                    <div className="draft-banner" role="status">
                        <span>{(labels.draft_restored || '').replace(':time', new Date(restored.savedAt).toLocaleString())}</span>
                        <div>
                            <button type="button" className="react-secondary" onClick={() => setShowRestored(false)}>{labels.keep_draft}</button>
                            <button type="button" className="react-secondary draft-discard" onClick={discard}>{labels.discard_draft}</button>
                        </div>
                    </div>
                </div>
            )}
            <ReportForm attachmentLimits={attachmentLimits} employeeMode={employeeMode} labels={labels} form={form} options={options} users={users} submitLabel={labels.save} submit={submit}>
                <Link className="react-secondary" href="/hse-reports">{labels.cancel}</Link>
                {savedAt && <span className="draft-saved">✓ {labels.draft_saved}</span>}
            </ReportForm>
        </>
    );
}
