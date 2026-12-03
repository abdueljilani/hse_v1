import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import Pagination from '../../Components/Pagination';

const ICON = { report_created: '▤', action: '✓', status_changed: '◷', workflow: '⚑', other: '•' };

function timeAgo(iso, locale) {
    const seconds = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
    const rtf = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    const steps = [[60, 'second'], [60, 'minute'], [24, 'hour'], [7, 'day'], [4.35, 'week'], [12, 'month'], [Infinity, 'year']];
    let value = seconds;
    for (const [size, unit] of steps) {
        if (Math.abs(value) < size) return rtf.format(Math.round(value), unit);
        value /= size;
    }
    return '';
}

function message(n, l) {
    const d = n.data || {};
    const fill = (text) => (text || '').replace(':actor', d.actor || d.created_by || '').replace(':status', l[d.new_status] || d.new_status || '');
    if (n.kind === 'report_created') return d.created_by ? fill(l.nt_report_created).replace(':actor', d.created_by) : l.nt_report_created_noactor;
    if (n.kind === 'status_changed') return fill(l.nt_status_changed);
    if (n.kind === 'action') return fill(l[`nt_action_${d.kind}`]);
    if (n.kind === 'workflow') return fill(l[`nt_workflow_${d.event}`]);
    return d.title || '';
}

export default function NotificationsIndex({ notifications, filter, unreadCount, labels: l }) {
    const locale = document.documentElement.lang || 'ar';
    const kindClass = (n) => (n.kind === 'action' ? `nt-action-${n.data?.kind}` : `nt-${n.kind}`);

    return (
        <>
            <Head title={l.notifications} />
            <div className="react-page nt-page">
                <header className="react-page-heading">
                    <div><h1>{l.notifications}</h1><p>{l.notifications_hint}</p></div>
                    {unreadCount > 0 && <button type="button" className="react-secondary" onClick={() => router.post('/notifications/read-all', {}, { preserveScroll: true })}>{l.mark_all_read}</button>}
                </header>

                <div className="act-tabs" role="tablist">
                    {[['all', l.all, null], ['unread', l.unread, unreadCount]].map(([k, label, count]) => (
                        <button key={k} type="button" role="tab" aria-selected={filter === k} className={`act-tab${filter === k ? ' active' : ''}`}
                            onClick={() => router.get('/notifications', k === 'all' ? {} : { filter: k }, { preserveState: true, replace: true })}>
                            {label}{count !== null && <span>{count}</span>}
                        </button>
                    ))}
                </div>

                {notifications.data.length ? (
                    <ul className="nt-list">
                        {notifications.data.map((n) => (
                            <li key={n.id}>
                                <Link href={`/notifications/${n.id}/open`} className={`nt-item ${kindClass(n)}${n.read ? '' : ' is-unread'}`}>
                                    <span className="nt-icon" aria-hidden="true">{ICON[n.kind] || ICON.other}</span>
                                    <span className="nt-body">
                                        <strong>{message(n, l)}</strong>
                                        <span className="nt-sub">
                                            {n.data?.report_number && <b>{n.data.report_number}</b>}
                                            {n.data?.title && <span> · {n.data.title}</span>}
                                        </span>
                                        {n.data?.description && <span className="nt-desc">{n.data.description}</span>}
                                        {n.data?.due_date && n.kind === 'action' && <span className="nt-due">{(l.nt_due || '').replace(':date', new Date(`${n.data.due_date}T00:00:00`).toLocaleDateString())}</span>}
                                    </span>
                                    <time dateTime={n.created_at}>{timeAgo(n.created_at, locale)}</time>
                                    {!n.read && <span className="nt-dot" aria-label={l.unread} />}
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : <div className="react-panel react-empty">{l.no_notifications}</div>}

                <Pagination paginator={notifications} preserveScroll />
            </div>
        </>
    );
}
