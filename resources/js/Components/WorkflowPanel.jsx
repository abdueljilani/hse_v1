import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';

const FlowIcon = () => (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <circle cx="5" cy="6" r="2.5" /><circle cx="19" cy="18" r="2.5" /><path d="M7.5 6H14a3 3 0 0 1 3 3v6.5" /><path d="m14.5 13 2.5 2.5 2.5-2.5" />
    </svg>
);

/** Actions that need the user to type something before they are sent. */
const NEEDS_FORM = ['reject', 'return', 'send_back', 'triage', 'approve'];
/** Secondary (non-primary) look for the "negative" actions. */
const SECONDARY = ['reject', 'return', 'send_back'];

const fmt = (d) => (d ? new Date(d).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '');

/** The main path a report follows; investigation only appears when the report needs one (or went through it). */
function steps(report, wf) {
    const visitedInvestigation = wf.history.some((h) => h.new_status === 'under_investigation');
    return ['new', 'under_review', ...(wf.requires_investigation || visitedInvestigation ? ['under_investigation'] : []), 'actions_in_progress', 'pending_approval', 'closed'];
}

function ActionForm({ action, report, wf, labels: l, onDone }) {
    const { errors = {} } = usePage().props;
    const [data, setData] = useState(action === 'triage'
        ? { owner_id: report.owner_id ?? '', report_type: report.report_type, risk_level: report.risk_level, hipo: !!report.hipo }
        : action === 'approve' ? { closure_summary: '' } : { note: '' });
    const [processing, setProcessing] = useState(false);
    const set = (k) => (e) => setData({ ...data, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value });

    const submit = (e) => {
        e.preventDefault();
        router.post(`/hse-reports/${report.id}/workflow`, { action, ...data }, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: onDone,
        });
    };

    return (
        <form className="wf-form" onSubmit={submit}>
            {action === 'triage' ? (
                <>
                    <p className="wf-hint">{l.wf_hint_triage}</p>
                    <div className="wf-form-grid">
                        <div className="sn-field">
                            <label htmlFor="wf-owner">{l.wf_owner}<span className="sn-star">*</span></label>
                            <select id="wf-owner" className="sn-input" required value={data.owner_id} onChange={set('owner_id')}>
                                <option value="">{l.select_employee}</option>
                                {wf.team.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                            </select>
                            {errors.owner_id && <small className="sn-error">{errors.owner_id}</small>}
                        </div>
                        <div className="sn-field">
                            <label htmlFor="wf-type">{l.type}</label>
                            <select id="wf-type" className="sn-input" value={data.report_type} onChange={set('report_type')}>
                                {['hazard', 'incident', 'near_miss', 'observation'].map((k) => <option key={k} value={k}>{l[k]}</option>)}
                            </select>
                        </div>
                        <div className="sn-field">
                            <label htmlFor="wf-risk">{l.severity}</label>
                            <select id="wf-risk" className="sn-input" value={data.risk_level} onChange={set('risk_level')}>
                                {['low', 'medium', 'high', 'critical'].map((k) => <option key={k} value={k}>{l[k]}</option>)}
                            </select>
                        </div>
                        <label className="wf-check">
                            <input type="checkbox" checked={data.hipo} onChange={set('hipo')} /> {l.hipo}
                        </label>
                    </div>
                </>
            ) : action === 'approve' ? (
                <div className="sn-field">
                    <label htmlFor="wf-summary">{l.wf_closure_summary}<span className="sn-star">*</span></label>
                    <textarea id="wf-summary" className="sn-input sn-area" rows={4} required maxLength={5000} value={data.closure_summary} onChange={set('closure_summary')} placeholder={l.wf_closure_hint} />
                    {errors.closure_summary && <small className="sn-error">{errors.closure_summary}</small>}
                </div>
            ) : (
                <div className="sn-field">
                    <label htmlFor="wf-note">{l.wf_note_label}<span className="sn-star">*</span></label>
                    <textarea id="wf-note" className="sn-input sn-area" rows={3} required maxLength={2000} value={data.note} onChange={set('note')} placeholder={l[`wf_hint_${action}`]} />
                    {errors.note && <small className="sn-error">{errors.note}</small>}
                </div>
            )}
            <div className="react-actions">
                <button className="react-primary" disabled={processing}>{processing ? '…' : l[`wf_action_${action}`]}</button>
                <button type="button" className="react-secondary" onClick={onDone}>{l.wf_cancel}</button>
            </div>
        </form>
    );
}

export default function WorkflowPanel({ report: r, workflow: wf, labels: l, canEdit }) {
    const { errors = {} } = usePage().props;
    const [open, setOpen] = useState(null);
    const path = steps(r, wf);
    const current = r.status === 'returned' ? 'new' : r.status;
    const currentIndex = path.indexOf(current);
    const reachedAt = (s) => (s === 'new' ? r.created_at : [...wf.history].reverse().find((h) => h.new_status === s)?.created_at);

    const run = (action) => {
        if (NEEDS_FORM.includes(action)) { setOpen(open === action ? null : action); return; }
        router.post(`/hse-reports/${r.id}/workflow`, { action }, { preserveScroll: true });
    };

    const stageHint = { under_investigation: l.wf_hint_investigation, actions_in_progress: l.wf_hint_actions }[r.status];

    return (
        <section className="sn-section wf-panel">
            <header className="sn-section-head">
                <span className="sn-section-icon"><FlowIcon /></span>
                <div><h2>{l.wf_title}</h2></div>
                <div className="sn-section-aside"><span className={`react-badge ${r.status}`}>{l[r.status] || r.status}</span></div>
            </header>
            <div className="sn-section-body">
                {r.status !== 'rejected' && (
                    <ol className="wf-steps">
                        {path.map((s, i) => {
                            const state = r.status === 'closed' || i < currentIndex ? 'done' : i === currentIndex ? 'current' : 'todo';
                            const at = state !== 'todo' ? reachedAt(s) : null;
                            return (
                                <li key={s} className={`wf-step is-${state}${state === 'current' && wf.is_overdue ? ' is-late' : ''}`} aria-current={state === 'current' ? 'step' : undefined}>
                                    <span className="wf-dot" aria-hidden="true">{state === 'done' ? '✓' : i + 1}</span>
                                    <span className="wf-step-name">{l[s]}</span>
                                    {at && <small>{fmt(at)}</small>}
                                </li>
                            );
                        })}
                    </ol>
                )}

                <dl className="wf-facts">
                    <div><dt>{l.wf_owner}</dt><dd>{r.owner?.name || l.wf_no_owner}</dd></div>
                    {wf.sla_due_at && (
                        <div className={wf.is_overdue ? 'is-late' : ''}>
                            <dt>{l.wf_due}</dt>
                            <dd>{fmt(wf.sla_due_at)}{wf.is_overdue && <span className="wf-late-chip">{l.wf_overdue}</span>}</dd>
                        </div>
                    )}
                    {['actions_in_progress', 'pending_approval'].includes(r.status) && (
                        <div><dt>{l.corrective_actions || l.actions}</dt><dd>{(l.wf_open_actions_count || '').replace(':count', wf.open_actions)}</dd></div>
                    )}
                    {wf.requires_investigation && !['new', 'returned', 'rejected'].includes(r.status) && (
                        <div><dt>{l.wf_next_step}</dt><dd>{l.wf_requires_investigation}</dd></div>
                    )}
                </dl>

                {r.status === 'returned' && r.workflow_note && (
                    <div className="wf-callout is-warn"><strong>{l.wf_returned_note_title}</strong><p>{r.workflow_note}</p></div>
                )}
                {r.status === 'rejected' && (
                    <div className="wf-callout is-bad"><strong>{l.wf_rejected_note_title}</strong><p>{r.workflow_note || '—'}</p></div>
                )}
                {r.status === 'closed' && r.closure_summary && (
                    <div className="wf-callout is-good">
                        <strong>{l.wf_closure_summary}</strong>
                        <p>{r.closure_summary}</p>
                        {r.approver && <small>{l.wf_approved_by}: {r.approver.name} · {fmt(r.approved_at)}</small>}
                    </div>
                )}

                {stageHint && wf.actions.length > 0 && <p className="wf-hint">{stageHint}</p>}
                {errors.workflow && <div role="alert" className="sn-error wf-error">{errors.workflow}</div>}

                {wf.actions.length > 0 && (
                    <div className="react-actions wf-buttons">
                        {r.status === 'returned' && canEdit && <Link className="react-primary" href={`/hse-reports/${r.id}/edit`}>{l.wf_edit_and_resubmit}</Link>}
                        {wf.actions.map((a) => (
                            <button
                                key={a}
                                type="button"
                                className={SECONDARY.includes(a) ? 'react-secondary' : 'react-primary'}
                                aria-expanded={NEEDS_FORM.includes(a) ? open === a : undefined}
                                onClick={() => run(a)}
                            >
                                {l[`wf_action_${a}`]}
                            </button>
                        ))}
                    </div>
                )}
                {wf.actions.length === 0 && r.status !== 'closed' && r.status !== 'rejected' && <p className="wf-hint">{l.wf_waiting}</p>}

                {open && <ActionForm key={open} action={open} report={r} wf={wf} labels={l} onDone={() => setOpen(null)} />}

                {wf.history.length > 0 && (
                    <details className="wf-history">
                        <summary>{l.wf_history} ({wf.history.length})</summary>
                        <ol>
                            {[...wf.history].reverse().map((h) => (
                                <li key={h.id}>
                                    <div><strong>{l[h.new_status] || h.new_status}</strong> <span className="wf-from">← {l[h.old_status] || h.old_status}</span></div>
                                    <small>{h.changed_by_name} · {fmt(h.created_at)}</small>
                                    {h.note && <p>{h.note}</p>}
                                </li>
                            ))}
                        </ol>
                    </details>
                )}
            </div>
        </section>
    );
}
