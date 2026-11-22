import React from 'react';
import SafeNetSheet from '../../Components/SafeNetSheet';

export default function ReportForm({ labels: l, form, submitLabel, submit, editing, employeeMode, options, users, refNo, children }) {
    const status = form.data.status || 'in_progress';
    const statusOptions = editing
        ? (status === 'in_progress' ? ['in_progress', 'processed'] : status === 'processed' ? ['processed', 'closed'] : ['closed'])
        : null;

    return (
        <div className="react-page sn-page">
            <form onSubmit={(e) => { e.preventDefault(); submit(); }}>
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
