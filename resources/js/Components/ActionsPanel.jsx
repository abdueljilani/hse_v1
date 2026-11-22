import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import TrashIcon from './TrashIcon';
import PencilIcon from './PencilIcon';

const CheckIcon = ({ size = 16 }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>
);
const ListIcon = () => (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="m4 6.5 1.5 1.5L8 5.5" /><path d="m4 12.5 1.5 1.5L8 11.5" /><path d="m4 18.5 1.5 1.5L8 17.5" /><path d="M11 7h9" /><path d="M11 13h9" /><path d="M11 19h9" />
    </svg>
);

const fmtDate = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString() : '');
const emptyDraft = { description: '', assigned_to: '', due_date: '' };

function ActionForm({ initial = emptyDraft, users, labels: l, onSubmit, onCancel, submitLabel, processing, errors = {} }) {
    const [draft, setDraft] = useState(initial);
    const set = (k) => (e) => setDraft({ ...draft, [k]: e.target.value });

    return (
        <form className="act-form" onSubmit={(e) => { e.preventDefault(); onSubmit(draft, () => setDraft(emptyDraft)); }}>
            <div className="sn-field act-form-desc">
                <label>{l.action_description}<span className="sn-star">*</span></label>
                <textarea className="sn-input sn-area" rows={2} required maxLength={2000} value={draft.description} onChange={set('description')} />
                {errors.description && <small className="sn-error">{errors.description}</small>}
            </div>
            <div className="sn-field">
                <label>{l.assigned_to}</label>
                <select className="sn-input" value={draft.assigned_to ?? ''} onChange={set('assigned_to')}>
                    <option value="">{l.unassigned}</option>
                    {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                </select>
            </div>
            <div className="sn-field">
                <label>{l.due_date}</label>
                <input className="sn-input" type="date" value={draft.due_date ?? ''} onChange={set('due_date')} />
            </div>
            <div className="act-form-buttons">
                <button className="react-primary" disabled={processing}>{submitLabel}</button>
                {onCancel && <button type="button" className="react-secondary" onClick={onCancel}>{l.cancel}</button>}
            </div>
        </form>
    );
}

/** Status chip for an action (open / overdue / done). */
export function ActionStatus({ action, labels: l }) {
    if (action.status === 'done') return <span className="act-chip act-chip-done"><CheckIcon size={12} />{l.action_done}</span>;
    if (action.is_overdue) return <span className="act-chip act-chip-overdue">{l.overdue}</span>;
    return <span className="act-chip act-chip-open">{l.action_open}</span>;
}

/** Corrective actions of one report (shown on the report details page). */
export default function ActionsPanel({ report, labels: l, canManage, users = [] }) {
    const { auth, errors = {} } = usePage().props;
    const user = auth?.user;
    const [adding, setAdding] = useState(false);
    const [editingId, setEditingId] = useState(null);
    const [completingId, setCompletingId] = useState(null);
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);
    const actions = report.actions || [];
    const done = actions.filter((a) => a.status === 'done').length;
    const pct = actions.length ? Math.round((done / actions.length) * 100) : 0;
    const base = `/hse-reports/${report.id}/actions`;
    const opts = (extra = {}) => ({ preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false), ...extra });
    const canComplete = (a) => canManage || Number(a.assigned_to) === Number(user?.id);

    const toggle = (a, completionNote = '') => router.post(`${base}/${a.id}/toggle`, { completion_note: completionNote }, opts({
        onSuccess: () => { setCompletingId(null); setNote(''); },
    }));

    return (
        <section className="sn-section act-section">
            <header className="sn-section-head">
                <span className="sn-section-icon"><ListIcon /></span>
                <div>
                    <h2>{l.corrective_actions}{actions.length > 0 && <span className="att-count">{actions.length}</span>}</h2>
                    <p>{l.corrective_actions_hint}</p>
                </div>
                {actions.length > 0 && (
                    <div className="sn-section-aside act-progress">
                        <small>{(l.actions_progress || '').replace(':done', done).replace(':total', actions.length)}</small>
                        <span className="act-progress-bar"><span style={{ width: `${pct}%` }} /></span>
                    </div>
                )}
            </header>
            <div className="sn-section-body">
                {actions.length === 0 && !adding && <p className="att-empty">{l.no_actions}</p>}
                {actions.length > 0 && (
                    <ul className="act-list">
                        {actions.map((a) => (
                            <li key={a.id} className={`act-item${a.status === 'done' ? ' is-done' : ''}${a.is_overdue ? ' is-overdue' : ''}`}>
                                {editingId === a.id ? (
                                    <ActionForm
                                        initial={{ description: a.description, assigned_to: a.assigned_to ?? '', due_date: a.due_date ?? '' }}
                                        users={users} labels={l} errors={errors} processing={processing} submitLabel={l.save_changes}
                                        onCancel={() => setEditingId(null)}
                                        onSubmit={(draft) => router.put(`${base}/${a.id}`, draft, opts({ onSuccess: () => setEditingId(null) }))}
                                    />
                                ) : (
                                    <>
                                        <button
                                            type="button"
                                            className={`act-check${a.status === 'done' ? ' checked' : ''}`}
                                            disabled={!canComplete(a) || processing}
                                            aria-label={a.status === 'done' ? l.reopen : l.mark_done}
                                            title={a.status === 'done' ? l.reopen : l.mark_done}
                                            onClick={() => (a.status === 'done' ? toggle(a) : setCompletingId(completingId === a.id ? null : a.id))}
                                        >
                                            {a.status === 'done' && <CheckIcon />}
                                        </button>
                                        <div className="act-body">
                                            <p className="act-desc">{a.description}</p>
                                            <div className="act-meta">
                                                <ActionStatus action={a} labels={l} />
                                                <span className="act-meta-item"><b>{l.assigned_to}:</b> {a.assignee?.name || l.unassigned}</span>
                                                <span className={`act-meta-item${a.is_overdue ? ' act-late' : ''}`}><b>{l.due_date}:</b> {a.due_date ? fmtDate(a.due_date) : l.no_due_date}</span>
                                            </div>
                                            {a.status === 'done' && (
                                                <div className="act-done-info">
                                                    {(l.completed_by_on || '').replace(':name', a.completer?.name || '—').replace(':date', a.completed_at ? new Date(a.completed_at).toLocaleDateString() : '')}
                                                    {a.completion_note && <q>{a.completion_note}</q>}
                                                </div>
                                            )}
                                            {completingId === a.id && (
                                                <div className="act-complete-box">
                                                    <textarea className="sn-input sn-area" rows={2} placeholder={l.completion_note} value={note} onChange={(e) => setNote(e.target.value)} maxLength={2000} />
                                                    <div className="act-form-buttons">
                                                        <button type="button" className="react-primary" disabled={processing} onClick={() => toggle(a, note)}><CheckIcon size={14} />{l.mark_done}</button>
                                                        <button type="button" className="react-secondary" onClick={() => { setCompletingId(null); setNote(''); }}>{l.cancel}</button>
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                        {canManage && (
                                            <div className="act-tools">
                                                <button type="button" className="react-icon-btn react-icon-edit" title={l.edit_action} aria-label={l.edit_action} onClick={() => setEditingId(a.id)}><PencilIcon size={14} /></button>
                                                <button type="button" className="react-small-danger react-icon-btn" title={l.remove} aria-label={l.remove}
                                                    onClick={() => confirm(l.confirm_delete_action) && router.delete(`${base}/${a.id}`, opts())}><TrashIcon size={14} /></button>
                                            </div>
                                        )}
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {canManage && (adding ? (
                    <ActionForm
                        users={users} labels={l} errors={errors} processing={processing} submitLabel={l.add_action}
                        onCancel={() => setAdding(false)}
                        onSubmit={(draft, reset) => router.post(base, draft, opts({ onSuccess: () => { reset(); setAdding(false); } }))}
                    />
                ) : (
                    <button type="button" className="act-add" onClick={() => setAdding(true)}>＋ {l.add_action}</button>
                ))}
            </div>
        </section>
    );
}
