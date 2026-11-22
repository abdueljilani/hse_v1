import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import Pagination from '../../Components/Pagination';
import { ActionStatus } from '../../Components/ActionsPanel';

const fmtDate = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString() : '');

export default function ActionsIndex({ actions, counts, filters, isStaff, labels: l, success }) {
    const go = (changes) => router.get('/actions', { ...filters, ...changes }, { preserveState: true, preserveScroll: true, replace: true });
    const tabs = [
        ['open', l.filter_open, counts.open],
        ['overdue', l.filter_overdue, counts.overdue],
        ['done', l.filter_done, counts.done],
        ['any', l.filter_any, null],
    ];

    return (
        <>
            <Head title={l.my_actions} />
            <div className="react-page act-page">
                <header className="react-page-heading">
                    <div>
                        <h1>{filters.scope === 'all' ? l.all_actions : l.my_actions}</h1>
                        <p>{l.my_actions_hint}</p>
                    </div>
                    {isStaff && (
                        <div className="act-scope" role="tablist">
                            {[['mine', l.my_actions], ['all', l.all_actions]].map(([k, label]) => (
                                <button key={k} type="button" role="tab" aria-selected={filters.scope === k} className={filters.scope === k ? 'active' : ''} onClick={() => go({ scope: k, page: undefined })}>{label}</button>
                            ))}
                        </div>
                    )}
                </header>
                {success && <div className="react-message">{success}</div>}

                <div className="act-tabs" role="tablist">
                    {tabs.map(([k, label, count]) => (
                        <button key={k} type="button" role="tab" aria-selected={filters.status === k} className={`act-tab act-tab-${k}${filters.status === k ? ' active' : ''}`} onClick={() => go({ status: k, page: undefined })}>
                            {label}{count !== null && <span>{count}</span>}
                        </button>
                    ))}
                </div>

                {actions.data.length ? (
                    <ul className="act-cards">
                        {actions.data.map((a) => (
                            <li key={a.id} className={`act-card${a.is_overdue ? ' is-overdue' : ''}${a.status === 'done' ? ' is-done' : ''}`}>
                                <div className="act-card-top">
                                    <ActionStatus action={a} labels={l} />
                                    <Link className="act-card-report" href={`/hse-reports/${a.report?.id}`}>{a.report?.report_number}</Link>
                                </div>
                                <p className="act-desc">{a.description}</p>
                                <small className="act-card-title">{a.report?.title}</small>
                                <div className="act-meta">
                                    {filters.scope === 'all' && <span className="act-meta-item"><b>{l.assigned_to}:</b> {a.assignee?.name || l.unassigned}</span>}
                                    <span className={`act-meta-item${a.is_overdue ? ' act-late' : ''}`}><b>{l.due_date}:</b> {a.due_date ? fmtDate(a.due_date) : l.no_due_date}</span>
                                </div>
                                <Link className="react-small-link act-card-open" href={`/hse-reports/${a.report?.id}`}>{l.open_report}</Link>
                            </li>
                        ))}
                    </ul>
                ) : <div className="react-panel react-empty">{l.no_actions_found}</div>}

                <Pagination paginator={actions} preserveScroll />
            </div>
        </>
    );
}
