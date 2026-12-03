import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import TrashIcon from '../../Components/TrashIcon';
import PencilIcon from '../../Components/PencilIcon';
import SafeNetSheet from '../../Components/SafeNetSheet';
import { AttachmentGallery } from '../../Components/Attachments';
import ActionsPanel from '../../Components/ActionsPanel';
import AuditTimeline from '../../Components/AuditTimeline';
import WorkflowPanel from '../../Components/WorkflowPanel';

export default function Show({ report: r, canEdit, canDelete, canAttach, attachmentLimits, canManageActions, users, audits, showAuthor, workflow, labels: l, success }) {
    return (
        <>
            <Head title={`${r.report_number} | HSE`} />
            <div className="react-page sn-page">
                <div className="react-actions" style={{ marginBottom: 18 }}>
                    <Link className="react-secondary" href="/hse-reports">{l.reports}</Link>
                    {canEdit && <Link className="react-icon-btn react-icon-edit" href={`/hse-reports/${r.id}/edit`} title={l.edit_report} aria-label={l.edit_report}><PencilIcon /></Link>}
                    {canDelete && <button className="react-small-danger react-icon-btn" title={l.delete_report} aria-label={l.delete_report} onClick={() => confirm(l.confirm_delete_report) && router.delete(`/hse-reports/${r.id}`)}><TrashIcon /></button>}
                </div>
                {success && <div className="react-message">{success}</div>}
                <div className="sn-before"><WorkflowPanel report={r} workflow={workflow} labels={l} canEdit={canEdit} /></div>
                {showAuthor && (
                    <div className="sn-author">
                        <span>{l.created_by}:</span> <strong>{r.user?.name || '—'}</strong>
                    </div>
                )}
                <SafeNetSheet
                    readOnly
                    data={r}
                    labels={l}
                    refNo={r.report_number}
                    status={r.status}
                    names={{ reported_by_id: r.reported_by?.name, notify_user_id: r.notify_user?.name }}
                />
                <div className="sn-after"><ActionsPanel report={r} labels={l} canManage={canManageActions} users={users} /></div>
                <div className="sn-after"><AttachmentGallery report={r} labels={l} limits={attachmentLimits} canAttach={canAttach} /></div>
                {showAuthor && <div className="sn-after"><AuditTimeline audits={audits} labels={l} /></div>}
                <section className="react-export">
                    <div><strong>{l.report_number}: {r.report_number}</strong><small>{l.export_report_hint}</small></div>
                    <div className="react-actions">
                        <a href={`/hse-reports/${r.id}/export/excel`}>{l.export_excel}</a>
                        <a href={`/hse-reports/${r.id}/export/pdf`} target="_blank" rel="noreferrer">{l.export_pdf}</a>
                    </div>
                </section>
            </div>
        </>
    );
}
