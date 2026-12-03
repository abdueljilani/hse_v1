import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import ReportForm, { emptyReport } from './Form';
import { toLocalInput } from '../../Components/SafeNetSheet';

export default function Edit({ report, labels: l, options, users, employeeMode }) {
    const initial = Object.fromEntries(Object.keys(emptyReport).map((k) => [k, report[k] ?? emptyReport[k]]));
    const form = useForm({
        ...initial,
        report_number: report.report_number,
        status: report.status,
        event_time: report.event_time ? report.event_time.slice(0, 5) : '',
        reported_at: report.reported_at ? toLocalInput(report.reported_at) : '',
        hipo: !!report.hipo,
        confirmed_by_investigation: !!report.confirmed_by_investigation,
    });

    return (
        <>
            <Head title={l.edit_report} />
            <ReportForm labels={l} form={form} options={options} users={users} refNo={report.report_number} editing employeeMode={employeeMode} submitLabel={employeeMode ? l.wf_action_resubmit : l.save_changes} submit={() => form.put(`/hse-reports/${report.id}`)}>
                <Link className="react-secondary" href={`/hse-reports/${report.id}`}>{l.back}</Link>
            </ReportForm>
        </>
    );
}
