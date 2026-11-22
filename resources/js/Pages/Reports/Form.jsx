import React from 'react';
import SafeNetSheet from '../../Components/SafeNetSheet';
import { AttachmentPicker } from '../../Components/Attachments';

const CameraIcon = () => (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="M4 8h3l2-3h6l2 3h3v11H4z" /><circle cx="12" cy="13" r="3.5" />
    </svg>
);

export default function ReportForm({ labels: l, form, submitLabel, submit, editing, employeeMode, options, users, refNo, attachmentLimits, children }) {
    const status = form.data.status || 'in_progress';
    const statusOptions = editing
        ? (status === 'in_progress' ? ['in_progress', 'processed'] : status === 'processed' ? ['processed', 'closed'] : ['closed'])
        : null;
    const attachmentError = form.errors.attachments || Object.entries(form.errors).find(([k]) => k.startsWith('attachments.'))?.[1];

    return (
        <div className="react-page sn-page">
            <form onSubmit={(e) => {
                e.preventDefault();
                // <input type="datetime-local"> is in the browser's time zone; send an absolute (UTC) instant
                // so the server stores the moment the user picked, whatever the server's time zone is.
                form.transform((data) => ({ ...data, reported_at: data.reported_at ? new Date(data.reported_at).toISOString() : '' }));
                submit();
            }}>
                <SafeNetSheet
                    data={form.data}
                    setData={form.setData}
                    errors={form.errors}
                    labels={l}
                    options={options}
                    users={users}
                    refNo={refNo}
                    status={status}
                    statusOptions={statusOptions}
                    employeeMode={employeeMode}
                />
                {!editing && (
                    <section className="sn-section att-section">
                        <header className="sn-section-head">
                            <span className="sn-section-icon"><CameraIcon /></span>
                            <div><h2>{l.attachments}</h2><p>{l.attachments_hint}</p></div>
                        </header>
                        <div className="sn-section-body">
                            <AttachmentPicker files={form.data.attachments || []} onChange={(files) => form.setData('attachments', files)} labels={l} limits={attachmentLimits} error={attachmentError} />
                            {form.progress && <progress className="att-progress" value={form.progress.percentage} max="100" />}
                        </div>
                    </section>
                )}
                {Object.keys(form.errors).length > 0 && <div role="alert" className="react-error-summary">{l.please_correct}</div>}
                <div className="react-actions sn-actions">
                    <button className="react-primary" disabled={form.processing}>{form.processing ? '…' : submitLabel}</button>
                    {children}
                </div>
            </form>
        </div>
    );
}

export const emptyReport = {
    title: '', report_type: '', location: '', department: '', event_date: '', event_time: '',
    risk_level: '', event_class: '', hipo: false, description: '',
    direct_cause: '', direct_cause_comment: '', underlying_cause: '', underlying_cause_comment: '',
    root_cause: '', root_cause_comment: '', confirmed_by_investigation: false,
    corrective_action: '', notify_user_id: '', reported_by_id: '', reported_at: '',
};
