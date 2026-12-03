import React, { useState } from 'react';

const HistoryIcon = () => (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="M3 12a9 9 0 1 0 3-6.7L3 8" /><path d="M3 3v5h5" /><path d="M12 7v5l3 2" />
    </svg>
);

const OPTION_FIELDS = ['location', 'department', 'event_class', 'direct_cause', 'underlying_cause', 'root_cause'];
const LABEL_FIELDS = ['report_type', 'risk_level', 'status'];
const BOOL_FIELDS = ['hipo', 'confirmed_by_investigation'];
const FIELD_LABEL_KEY = {
    report_type: 'type', risk_level: 'severity', corrective_action: 'immediate_actions',
    notify_user_id: 'notify', reported_by_id: 'reported_by', reported_at: 'date_reported', user_id: 'created_by',
    owner_id: 'wf_owner', approved_by: 'wf_approved_by', workflow_note: 'wf_note_label', closure_summary: 'wf_closure_summary',
};
const VISIBLE = 4;

function fieldLabel(field, l) {
    if (field.endsWith('_comment')) return `${l[field.replace('_comment', '')]} – ${l.comments}`;
    return l[FIELD_LABEL_KEY[field] || field] || field;
}

function formatValue(field, value, l) {
    if (value === null || value === undefined || value === '') return <em className="aud-empty">{l.empty_value}</em>;
    if (OPTION_FIELDS.includes(field)) return l.opt?.[field]?.[value] || value;
    if (LABEL_FIELDS.includes(field)) return l[value] || value;
    if (BOOL_FIELDS.includes(field)) return ['1', 'true', true, 1].includes(value) ? l.yes : l.no;
    // Raw DB datetimes are stored in UTC without a zone marker.
    if (field === 'reported_at') return new Date(`${String(value).replace(' ', 'T')}Z`).toLocaleString();
    if (field === 'event_time') return String(value).slice(0, 5);
    if (field === 'event_date') return String(value).slice(0, 10);
    const text = String(value);
    return text.length > 160 ? `${text.slice(0, 160)}…` : text;
}

/** Edit history of a report (visible to HSE staff). */
export default function AuditTimeline({ audits = [], labels: l }) {
    const [expanded, setExpanded] = useState(false);
    const items = expanded ? audits : audits.slice(0, VISIBLE);

    return (
        <section className="sn-section aud-section">
            <header className="sn-section-head">
                <span className="sn-section-icon"><HistoryIcon /></span>
                <div><h2>{l.audit_log}{audits.length > 0 && <span className="att-count">{audits.length}</span>}</h2><p>{l.audit_hint}</p></div>
            </header>
            <div className="sn-section-body">
                {audits.length === 0 ? <p className="att-empty">{l.no_history}</p> : (
                    <ol className="aud-list">
                        {items.map((a) => (
                            <li key={a.id} className={`aud-item aud-${a.event}`}>
                                <span className="aud-dot" aria-hidden="true" />
                                <div className="aud-body">
                                    <div className="aud-line">
                                        <strong>{a.user_name || l.system}</strong> <span>{l[`ev_${a.event}`] || a.event}</span>
                                        <time dateTime={a.created_at}>{new Date(a.created_at).toLocaleString()}</time>
                                    </div>
                                    {a.event === 'updated' && a.changes && (
                                        <ul className="aud-changes">
                                            {Object.entries(a.changes).map(([field, [from, to]]) => (
                                                <li key={field}>
                                                    <b>{fieldLabel(field, l)}:</b>
                                                    <span className="aud-from">{formatValue(field, from, l)}</span>
                                                    <span className="aud-arrow" aria-hidden="true">→</span>
                                                    <span className="aud-to">{formatValue(field, to, l)}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {a.event !== 'updated' && a.changes?.name && (
                                        <div className="aud-note">{a.changes.name}{a.changes.assignee ? ` — ${l.assigned_to}: ${a.changes.assignee}` : ''}</div>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ol>
                )}
                {audits.length > VISIBLE && (
                    <button type="button" className="act-add aud-more" onClick={() => setExpanded(!expanded)}>
                        {expanded ? l.show_less : `${l.show_more} (${audits.length - VISIBLE})`}
                    </button>
                )}
            </div>
        </section>
    );
}
