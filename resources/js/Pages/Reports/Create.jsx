import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import ReportForm, { emptyReport } from './Form';
import { toLocalInput } from '../../Components/SafeNetSheet';

export default function Create({ labels, options, users, currentUserId, employeeMode, attachmentLimits }) {
    const form = useForm({ ...emptyReport, reported_by_id: currentUserId || '', reported_at: toLocalInput(), attachments: [] });

    return (
        <>
            <Head title={labels.new_report} />
            <ReportForm attachmentLimits={attachmentLimits} employeeMode={employeeMode} labels={labels} form={form} options={options} users={users} submitLabel={labels.save} submit={() => form.post('/hse-reports')}>
                <Link className="react-secondary" href="/hse-reports">{labels.cancel}</Link>
            </ReportForm>
        </>
    );
}
